<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
if ($user === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Please sign in to view notifications.']);
    exit;
}
$userId = (int) $user['user_id'];

/** @var PDO $pdo */
$pdo = eh_db();

try {
    if (is_post()) {
        require_csrf();
        $action = (string) ($_POST['action'] ?? '');
        $id = max(0, (int) ($_POST['id'] ?? 0));

        if ($action === 'read' && $id > 0) {
            $ok = notification_mark_read($pdo, $id, $userId);
            echo json_encode(['ok' => $ok, 'unread' => notifications_unread_count($pdo, $userId)]);
            exit;
        }
        if ($action === 'read_all') {
            $count = notification_mark_all_read($pdo, $userId);
            echo json_encode(['ok' => true, 'marked' => $count, 'unread' => 0]);
            exit;
        }
        if ($action === 'delete' && $id > 0) {
            $ok = notification_delete($pdo, $id, $userId);
            echo json_encode(['ok' => $ok, 'unread' => notifications_unread_count($pdo, $userId)]);
            exit;
        }

        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => 'Unknown action.']);
        exit;
    }

    $action = (string) ($_GET['action'] ?? 'count');
    if ($action === 'list') {
        echo json_encode([
            'ok'      => true,
            'unread'  => notifications_unread_count($pdo, $userId),
            'items'   => notifications_latest($pdo, $userId, 6),
        ]);
        exit;
    }

    echo json_encode([
        'ok'     => true,
        'unread' => notifications_unread_count($pdo, $userId),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Notifications are unavailable right now.']);
}
