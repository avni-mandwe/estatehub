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
    echo json_encode(['ok' => false, 'message' => 'Please sign in as a Client to book a visit.']);
    exit;
}
if (!is_post() || !verify_csrf()) {
    http_response_code(is_post() ? 403 : 405);
    echo json_encode(['ok' => false, 'message' => 'This request could not be verified. Please refresh.']);
    exit;
}

$clientId   = (int) ($user['client_id'] ?? 0);
$propertyId = max(0, (int) ($_POST['property_id'] ?? 0));
$datetime   = trim((string) ($_POST['visit_datetime'] ?? ''));

$when = DateTime::createFromFormat('Y-m-d\TH:i', $datetime);
if ($datetime === '' || $when === false) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Choose a valid date and time slot.']);
    exit;
}
if ($when < new DateTime('now')) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Choose a time in the future.']);
    exit;
}
$visitAt = $when->format('Y-m-d H:i:s');

try {
    $stmt = $pdo->prepare(
        "SELECT property_id, agent_id, status FROM properties WHERE property_id = ? LIMIT 1"
    );
    $stmt->execute([$propertyId]);
    $property = $stmt->fetch();

    if ($property === false || $property['status'] !== 'Available') {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'This property is no longer available for visits.']);
        exit;
    }
    if ($property['agent_id'] === null) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => 'No agent assigned yet']);
        exit;
    }

    $slotTaken = $pdo->prepare(
        "SELECT COUNT(*) FROM site_visits
          WHERE property_id = ? AND visit_datetime = ? AND status <> 'Cancelled'"
    );
    $slotTaken->execute([$propertyId, $visitAt]);
    if ((int) $slotTaken->fetchColumn() > 0) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'message' => 'This time slot is already booked, please choose another']);
        exit;
    }

    $insert = $pdo->prepare(
        "INSERT INTO site_visits (property_id, client_id, agent_id, visit_datetime, status)
         VALUES (?, ?, ?, ?, 'Scheduled')"
    );
    $insert->execute([$propertyId, $clientId, (int) $property['agent_id'], $visitAt]);

    echo json_encode(['ok' => true, 'message' => 'Visit booked. It is listed in My Visits.']);
} catch (PDOException $e) {
    $driverCode = (int) ($e->errorInfo[1] ?? 0);
    http_response_code(409);
    echo json_encode([
        'ok'      => false,
        'message' => $driverCode === 1062
            ? 'This time slot is already booked, please choose another'
            : friendly_db_error($e),
    ]);
}
