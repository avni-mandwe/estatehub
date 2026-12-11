<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$propertyId = max(0, (int) ($_GET['property_id'] ?? 0));
$date       = trim((string) ($_GET['date'] ?? ''));

$day = DateTime::createFromFormat('Y-m-d', $date);
if ($propertyId <= 0 || $date === '' || $day === false) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Choose a valid property and date.']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT property_id, agent_id FROM properties WHERE property_id = ? AND status = 'Available'");
    $stmt->execute([$propertyId]);
    $property = $stmt->fetch();

    if ($property === false) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'This property is not open for visits.']);
        exit;
    }

    $agentId = $property['agent_id'] !== null ? (int) $property['agent_id'] : null;
    if ($agentId === null) {
        echo json_encode(['ok' => false, 'no_agent' => true, 'items' => [], 'message' => 'No agent assigned yet']);
        exit;
    }

    // Slots taken by this property or this agent on that day (cancelled visits free the slot here,
    // but the UNIQUE keys still block a re-insert of the same time).
    $takenStmt = $pdo->prepare(
        "SELECT TIME_FORMAT(visit_datetime, '%H:%i') AS slot_time
           FROM site_visits
          WHERE status <> 'Cancelled'
            AND DATE(visit_datetime) = ?
            AND (property_id = ? OR agent_id = ?)"
    );
    $takenStmt->execute([$date, $propertyId, $agentId]);
    $taken = array_flip(array_map('strval', $takenStmt->fetchAll(PDO::FETCH_COLUMN)));

    $now   = new DateTime('now');
    $items = [];
    for ($hour = 9; $hour <= 18; $hour++) {
        $time    = sprintf('%02d:00', $hour);
        $value   = $date . 'T' . $time;
        $slotDay = new DateTime($date . ' ' . $time);
        $items[] = [
            'value' => $value,
            'label' => $slotDay->format('g:i A'),
            'taken' => isset($taken[$time]),
            'past'  => $slotDay < $now,
        ];
    }

    echo json_encode(['ok' => true, 'items' => $items]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Slots are not available right now.']);
}
