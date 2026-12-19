<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
if ($user === null || !in_array($user['role'], ['Agent', 'Admin'], true)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sign in as an agent or admin.']);
    exit;
}

$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) {
    echo json_encode(['ok' => true, 'items' => []]);
    exit;
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

try {
    $like = '%' . $q . '%';
    $stmt = $pdo->prepare(
        'SELECT o.owner_id, u.name, u.email, u.phone
           FROM owners o
           JOIN users u ON u.user_id = o.user_id
          WHERE u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?
          ORDER BY u.name ASC
          LIMIT 10'
    );
    $stmt->execute([$like, $like, $like]);
    echo json_encode(['ok' => true, 'items' => $stmt->fetchAll()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Owner search is unavailable right now.']);
}
