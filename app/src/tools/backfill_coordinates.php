<?php
declare(strict_types=1);

/**
 * Backfill missing property coordinates (CLI only).
 * Run: docker compose exec web php tools/backfill_coordinates.php
 *
 * Properties with NULL latitude/longitude get a point near the centre of their
 * city. A deterministic offset per locality spreads the pins, and a small
 * deterministic offset per property keeps pins of one locality apart.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script runs from the command line only.');
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$centres = [
    'Indore'    => [22.7196, 75.8577],
    'Bhopal'    => [23.2599, 77.4126],
    'Pune'      => [18.5204, 73.8567],
    'Jaipur'    => [26.9124, 75.7873],
    'Mumbai'    => [19.0760, 72.8777],
    'Nagpur'    => [21.1458, 79.0882],
    'Ahmedabad' => [23.0225, 72.5714],
    'Lucknow'   => [26.8467, 80.9462],
];

// Deterministic value in [0, 1) from a seed string.
function ehSeed01(string $seed): float
{
    return (crc32($seed) % 100000) / 100000;
}

$rows = $pdo->query(
    "SELECT p.property_id, p.locality_id, l.locality_name, c.city_name
       FROM properties p
       JOIN localities l ON l.locality_id = p.locality_id
       JOIN pincodes pc ON pc.pincode = l.pincode
       JOIN cities c ON c.city_id = pc.city_id
      WHERE p.latitude IS NULL OR p.longitude IS NULL
      ORDER BY p.property_id ASC"
)->fetchAll();

$update = $pdo->prepare(
    'UPDATE properties SET latitude = ?, longitude = ?
      WHERE property_id = ? AND (latitude IS NULL OR longitude IS NULL)'
);

$total   = count($rows);
$updated = 0;
$unknown = 0;

foreach ($rows as $row) {
    $city = (string) $row['city_name'];
    if (!isset($centres[$city])) {
        $unknown++;
        continue;
    }

    [$baseLat, $baseLng] = $centres[$city];
    $localityId = (int) $row['locality_id'];

    // Locality offset: radius 0.008 to 0.030 degrees.
    $locAngle  = ehSeed01('loc-angle-' . $localityId) * 2 * M_PI;
    $locRadius = 0.008 + ehSeed01('loc-radius-' . $localityId) * 0.022;

    // Property jitter: radius 0 to 0.004 degrees, so nearby pins do not stack.
    $propertyId = (int) $row['property_id'];
    $pinAngle   = ehSeed01('pin-angle-' . $propertyId) * 2 * M_PI;
    $pinRadius  = ehSeed01('pin-radius-' . $propertyId) * 0.004;

    $lat = $baseLat
        + ($locRadius * cos($locAngle))
        + ($pinRadius * cos($pinAngle));
    $lng = $baseLng
        + (($locRadius * sin($locAngle)) / max(0.2, cos(deg2rad($baseLat))))
        + (($pinRadius * sin($pinAngle)) / max(0.2, cos(deg2rad($baseLat))));

    $update->execute([round($lat, 6), round($lng, 6), $propertyId]);
    $updated += $update->rowCount();
}

echo "Properties with missing coordinates: {$total}\n";
echo "Rows updated: {$updated}\n";
if ($unknown > 0) {
    echo "Skipped (city not in list): {$unknown}\n";
}

$remaining = (int) $pdo->query(
    'SELECT COUNT(*) FROM properties WHERE latitude IS NULL OR longitude IS NULL'
)->fetchColumn();
echo "Still missing coordinates: {$remaining}\n";
