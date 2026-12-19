<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
if ($user === null || !in_array($user['role'], ['Agent', 'Owner', 'Admin'], true)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sign in as an agent, owner or admin.']);
    exit;
}

$role = (string) $user['role'];

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$propertyId = max(0, (int) ($_GET['property_id'] ?? 0));
$clientId   = max(0, (int) ($_GET['client_id'] ?? 0));
$week       = trim((string) ($_GET['week'] ?? ''));
$agentInput = max(0, (int) ($_GET['agent_id'] ?? 0));

$weekDay = DateTime::createFromFormat('Y-m-d', $week);
if ($propertyId <= 0 || $clientId <= 0 || $week === '' || $weekDay === false) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Choose a property, a client and a week.']);
    exit;
}

try {
    $clientCheck = $pdo->prepare('SELECT COUNT(*) FROM clients WHERE client_id = ?');
    $clientCheck->execute([$clientId]);
    if ((int) $clientCheck->fetchColumn() === 0) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Client not found.']);
        exit;
    }

    $sql = "SELECT p.property_id, p.agent_id
              FROM properties p
             WHERE p.property_id = ? AND p.status = 'Available'";
    $params = [$propertyId];
    if ($role === 'Agent') {
        $sql .= ' AND p.agent_id = ?';
        $params[] = (int) ($user['agent_id'] ?? 0);
    } elseif ($role === 'Owner') {
        $sql .= ' AND p.owner_id = ?';
        $params[] = (int) ($user['owner_id'] ?? 0);
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $property = $stmt->fetch();

    if ($property === false) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'This property is not open for visits.']);
        exit;
    }

    $agentId = $property['agent_id'] !== null ? (int) $property['agent_id'] : null;
    if ($agentId === null && $role === 'Admin' && $agentInput > 0) {
        $agentCheck = $pdo->prepare('SELECT COUNT(*) FROM agents WHERE agent_id = ?');
        $agentCheck->execute([$agentInput]);
        if ((int) $agentCheck->fetchColumn() > 0) {
            $agentId = $agentInput;
        }
    }
    if ($agentId === null) {
        echo json_encode([
            'ok' => false,
            'no_agent' => true,
            'items' => [],
            'message' => 'Ask the admin to assign an agent first.',
        ]);
        exit;
    }

    $start = new DateTime($weekDay->format('Y-m-d') . ' 00:00:00');
    $end = (clone $start)->modify('+7 days');

    // A Cancelled visit still occupies the slot because of the UNIQUE keys,
    // so it is shown as taken here too.
    $takenStmt = $pdo->prepare(
        'SELECT DATE_FORMAT(visit_datetime, "%Y-%m-%dT%H:%i") AS slot
           FROM site_visits
          WHERE visit_datetime >= ? AND visit_datetime < ?
            AND (agent_id = ? OR client_id = ?)'
    );
    $takenStmt->execute([$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $agentId, $clientId]);
    $taken = array_flip(array_map('strval', $takenStmt->fetchAll(PDO::FETCH_COLUMN)));

    $now = new DateTime();
    $items = [];
    for ($dayOffset = 0; $dayOffset < 7; $dayOffset++) {
        $day = (clone $start)->modify('+' . $dayOffset . ' days');
        for ($hour = 10; $hour <= 18; $hour++) {
            $slot = new DateTime($day->format('Y-m-d') . ' ' . sprintf('%02d:00:00', $hour));
            $value = $day->format('Y-m-d') . 'T' . sprintf('%02d:00', $hour);
            $items[] = [
                'value'   => $value,
                'date'    => $day->format('Y-m-d'),
                'hour'    => sprintf('%02d:00', $hour),
                'taken'   => isset($taken[$value]),
                'past'    => $slot < $now,
            ];
        }
    }

    echo json_encode(['ok' => true, 'agent_id' => $agentId, 'items' => $items]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Slots are not available right now.']);
}
