<?php
declare(strict_types=1);

/**
 * Seed/Reset utility:
 *  - Sets every existing user's password_hash to Password@123
 *  - Creates an Admin user if none exists
 *
 * Usage:
 *   CLI:     php tools/seed_users.php
 *   Browser: /tools/seed_users.php?token=<SEED_TOKEN from config/env.php>
 */

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    $envConfig = [];
    $envFile = __DIR__ . '/../config/env.php';
    if (is_file($envFile)) {
        $loaded = require $envFile;
        if (is_array($loaded)) {
            $envConfig = $loaded;
        }
    }

    $expectedToken = (string) ($envConfig['SEED_TOKEN'] ?? getenv('SEED_TOKEN') ?: '');
    $providedToken = (string) ($_GET['token'] ?? $_SERVER['HTTP_X_SEED_TOKEN'] ?? '');

    if ($expectedToken === '' || $providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'      => false,
            'message' => 'Forbidden: valid SEED_TOKEN from config/env.php is required.',
        ], JSON_PRETTY_PRINT) . PHP_EOL;
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

try {
    $pdo->beginTransaction();

    $newHash = password_hash('Password@123', PASSWORD_DEFAULT);

    $updateStmt = $pdo->prepare('UPDATE users SET password_hash = ?');
    $updateStmt->execute([$newHash]);
    $updatedCount = $updateStmt->rowCount();

    $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Admin'")->fetchColumn();
    $adminCreated = false;

    if ($adminCount === 0) {
        $insertAdmin = $pdo->prepare(
            "INSERT INTO users (name, email, password_hash, phone, role)
             VALUES (?, ?, ?, ?, 'Admin')"
        );
        $insertAdmin->execute([
            'Admin EstateHub',
            'admin@estatehub.test',
            $newHash,
            '9000000001',
        ]);
        $adminCreated = true;
    }

    $totalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $pdo->commit();

    $result = [
        'ok'            => true,
        'updated_users' => $updatedCount,
        'admin_created' => $adminCreated,
        'total_users'   => $totalUsers,
        'password'      => 'Password@123',
    ];

    if ($isCli) {
        echo "EstateHub seed_users complete:\n";
        echo "  Updated users : {$result['updated_users']}\n";
        echo "  Admin created : " . ($adminCreated ? 'yes' : 'no (already exists)') . "\n";
        echo "  Total users   : {$result['total_users']}\n";
    } else {
        echo json_encode($result, JSON_PRETTY_PRINT) . PHP_EOL;
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (!$isCli) {
        http_response_code(500);
        echo json_encode([
            'ok'      => false,
            'message' => $e->getMessage(),
        ], JSON_PRETTY_PRINT) . PHP_EOL;
    } else {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
}
