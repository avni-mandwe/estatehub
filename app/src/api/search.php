<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$user     = current_user();
$clientId = ($user !== null && $user['role'] === 'Client') ? (int) ($user['client_id'] ?? 0) : 0;

$cityId     = max(0, (int) ($_GET['city_id'] ?? 0));
$localityId = max(0, (int) ($_GET['locality_id'] ?? 0));
$typeId     = max(0, (int) ($_GET['type_id'] ?? 0));
$listing    = (string) ($_GET['listing_type'] ?? '');
$listing    = in_array($listing, ['Sale', 'Rent'], true) ? $listing : '';
$minPrice   = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? max(0, (float) $_GET['min_price']) : null;
$maxPrice   = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? max(0, (float) $_GET['max_price']) : null;
$bedrooms   = max(0, (int) ($_GET['bedrooms'] ?? 0));
$sort       = (string) ($_GET['sort'] ?? 'newest');
$page       = max(1, (int) ($_GET['page'] ?? 1));
$perPage    = 9;

$where  = [];
$params = [$clientId];

if ($cityId > 0) {
    $where[]  = 'v.city_id = ?';
    $params[] = $cityId;
}
if ($localityId > 0) {
    $where[]  = 'v.locality_id = ?';
    $params[] = $localityId;
}
if ($typeId > 0) {
    $where[]  = 'v.type_id = ?';
    $params[] = $typeId;
}
if ($listing !== '') {
    $where[]  = 'v.listing_type = ?';
    $params[] = $listing;
}
if ($minPrice !== null && $minPrice > 0) {
    $where[]  = 'v.price >= ?';
    $params[] = $minPrice;
}
if ($maxPrice !== null && $maxPrice > 0) {
    $where[]  = 'v.price <= ?';
    $params[] = $maxPrice;
}
if ($bedrooms > 0) {
    $where[]  = 'v.bedrooms >= ?';
    $params[] = $bedrooms;
}

$orderBy = match ($sort) {
    'price_asc'  => 'v.price ASC, v.property_id ASC',
    'price_desc' => 'v.price DESC, v.property_id ASC',
    default      => 'v.created_at DESC, v.property_id DESC',
};

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$offset   = ($page - 1) * $perPage;

// ONE prepared query: window COUNT gives the total in the same result set.
$sql = "SELECT v.property_id, v.title, v.price, v.listing_type, v.bedrooms, v.area_sqft,
               v.type_id, v.type_name, v.locality_id, v.locality_name, v.pincode,
               v.city_id, v.city_name, v.cover_image_path, v.latitude, v.longitude,
               v.agent_name, v.created_at,
               COUNT(*) OVER () AS total_count,
               EXISTS(SELECT 1 FROM favorites f
                       WHERE f.property_id = v.property_id AND f.client_id = ?) AS is_favorite
          FROM v_available_properties v
          {$whereSql}
         ORDER BY {$orderBy}
         LIMIT {$perPage} OFFSET {$offset}";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Search is not available right now.']);
    exit;
}

$total = $rows !== [] ? (int) $rows[0]['total_count'] : 0;

// All matching points for the map (the cards stay paginated).
$mapSql = "SELECT v.property_id, v.title, v.price, v.listing_type, v.bedrooms,
                  v.locality_name, v.city_name, v.cover_image_path, v.latitude, v.longitude
             FROM v_available_properties v
             {$whereSql}
            ORDER BY {$orderBy}";

$mapItems = [];
try {
    $mapStmt = $pdo->prepare($mapSql);
    // The first parameter is the client id for the favorites EXISTS check.
    $mapStmt->execute(array_slice($params, 1));
    foreach ($mapStmt->fetchAll() as $row) {
        if ($row['latitude'] === null || $row['longitude'] === null) {
            continue;
        }
        $mapItems[] = [
            'property_id'  => (int) $row['property_id'],
            'title'        => (string) $row['title'],
            'price_text'   => money($row['price']),
            'listing_type' => (string) $row['listing_type'],
            'locality'     => (string) $row['locality_name'],
            'city'         => (string) $row['city_name'],
            'cover_image'  => base_url((string) $row['cover_image_path']),
            'latitude'     => (float) $row['latitude'],
            'longitude'    => (float) $row['longitude'],
            'url'          => base_url('property.php?id=' . (int) $row['property_id']),
        ];
    }
} catch (PDOException $e) {
    $mapItems = [];
}

$items = [];
foreach ($rows as $row) {
    $items[] = [
        'property_id'  => (int) $row['property_id'],
        'title'        => (string) $row['title'],
        'price'        => (float) $row['price'],
        'price_text'   => money($row['price']),
        'listing_type' => (string) $row['listing_type'],
        'bedrooms'     => (int) $row['bedrooms'],
        'area_sqft'    => (float) $row['area_sqft'],
        'type_name'    => (string) $row['type_name'],
        'locality'     => (string) $row['locality_name'],
        'pincode'      => (string) $row['pincode'],
        'city'         => (string) $row['city_name'],
        'cover_image'  => base_url((string) $row['cover_image_path']),
        'latitude'     => $row['latitude'] !== null ? (float) $row['latitude'] : null,
        'longitude'    => $row['longitude'] !== null ? (float) $row['longitude'] : null,
        'is_favorite'  => (bool) $row['is_favorite'],
        'url'          => base_url('property.php?id=' . (int) $row['property_id']),
    ];
}

echo json_encode([
    'ok'        => true,
    'items'     => $items,
    'map_items' => $mapItems,
    'total'    => $total,
    'page'     => $page,
    'per_page' => $perPage,
    'pages'    => (int) ceil($total / $perPage),
]);
