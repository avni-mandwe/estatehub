<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db_errors.php';

header('Content-Type: application/json; charset=utf-8');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$user = current_user();
if ($user === null || $user['role'] !== 'Client') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Please sign in as a Client to save favorites.']);
    exit;
}
if (!is_post()) {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Use POST for this action.']);
    exit;
}
if (!verify_csrf()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Invalid or expired security token. Please refresh.']);
    exit;
}

$clientId   = (int) ($user['client_id'] ?? 0);
$propertyId = max(0, (int) ($_POST['property_id'] ?? 0));

if ($clientId <= 0 || $propertyId <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Invalid property.']);
    exit;
}

try {
    $check = $pdo->prepare('SELECT COUNT(*) FROM properties WHERE property_id = ?');
    $check->execute([$propertyId]);
    if ((int) $check->fetchColumn() === 0) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Property not found.']);
        exit;
    }

    $exists = $pdo->prepare('SELECT COUNT(*) FROM favorites WHERE client_id = ? AND property_id = ?');
    $exists->execute([$clientId, $propertyId]);

    if ((int) $exists->fetchColumn() > 0) {
        $pdo->prepare('DELETE FROM favorites WHERE client_id = ? AND property_id = ?')->execute([$clientId, $propertyId]);
        echo json_encode(['ok' => true, 'favorited' => false, 'message' => 'Removed from favorites.']);
    } else {
        $pdo->prepare('INSERT INTO favorites (client_id, property_id) VALUES (?, ?)')->execute([$clientId, $propertyId]);
        echo json_encode(['ok' => true, 'favorited' => true, 'message' => 'Saved to favorites.']);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => friendly_db_error($e)]);
}
