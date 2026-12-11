<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$action = strtolower(trim((string) ($_GET['action'] ?? '')));
$items  = [];

try {
    if ($action === 'cities') {
        $stmt = $pdo->query('SELECT city_id, city_name, state FROM cities ORDER BY city_name ASC');
        foreach ($stmt->fetchAll() as $row) {
            $items[] = ['value' => (int) $row['city_id'], 'label' => $row['city_name'] . ', ' . $row['state']];
        }
    } elseif ($action === 'pincodes') {
        $cityId = max(0, (int) ($_GET['city_id'] ?? 0));
        $stmt = $pdo->prepare('SELECT pincode FROM pincodes WHERE city_id = ? ORDER BY pincode ASC');
        $stmt->execute([$cityId]);
        foreach ($stmt->fetchAll() as $row) {
            $items[] = ['value' => (string) $row['pincode'], 'label' => (string) $row['pincode']];
        }
    } elseif ($action === 'localities') {
        $cityId  = max(0, (int) ($_GET['city_id'] ?? 0));
        $pincode = trim((string) ($_GET['pincode'] ?? ''));

        $sql    = 'SELECT l.locality_id, l.locality_name, l.pincode
                     FROM localities l
                     JOIN pincodes pc ON pc.pincode = l.pincode
                    WHERE pc.city_id = ?';
        $params = [$cityId];
        if ($pincode !== '') {
            $sql .= ' AND l.pincode = ?';
            $params[] = $pincode;
        }
        $sql .= ' ORDER BY l.locality_name ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            $items[] = ['value' => (int) $row['locality_id'], 'label' => $row['locality_name']];
        }
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Unknown action.']);
        exit;
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Could not load locations.']);
    exit;
}

echo json_encode(['ok' => true, 'items' => $items]);
