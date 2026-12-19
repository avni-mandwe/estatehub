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
    echo json_encode(['ok' => false, 'message' => 'Please sign in as a Client to send an inquiry.']);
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
$message    = trim((string) ($_POST['message'] ?? ''));

if ($message === '' || mb_strlen($message) > 1000) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Write a message of 1000 characters or fewer.']);
    exit;
}

try {
    $check = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE property_id = ? AND status = 'Available'");
    $check->execute([$propertyId]);
    if ((int) $check->fetchColumn() === 0) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'This property is no longer available for inquiries.']);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO inquiries (property_id, client_id, message, status) VALUES (?, ?, ?, 'Open')");
    $stmt->execute([$propertyId, $clientId, $message]);

    echo json_encode(['ok' => true, 'message' => 'Inquiry sent. You can follow it in My Inquiries.']);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => friendly_db_error($e)]);
}
