<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_role('Admin');

header('Content-Type: application/json; charset=utf-8');

try {
    /** @var PDO $pdo */
    $pdo = require __DIR__ . '/config/db.php';

    $tablesStmt = $pdo->query(
        "SELECT TABLE_NAME
           FROM INFORMATION_SCHEMA.TABLES
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_TYPE = 'BASE TABLE'
          ORDER BY TABLE_NAME"
    );
    $tableNames = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);

    $viewsStmt = $pdo->query(
        "SELECT TABLE_NAME
           FROM INFORMATION_SCHEMA.VIEWS
          WHERE TABLE_SCHEMA = DATABASE()
          ORDER BY TABLE_NAME"
    );
    $viewNames = $viewsStmt->fetchAll(PDO::FETCH_COLUMN);

    $triggersStmt = $pdo->query(
        "SELECT TRIGGER_NAME
           FROM INFORMATION_SCHEMA.TRIGGERS
          WHERE TRIGGER_SCHEMA = DATABASE()
          ORDER BY TRIGGER_NAME"
    );
    $triggerNames = $triggersStmt->fetchAll(PDO::FETCH_COLUMN);

    $procsStmt = $pdo->query(
        "SELECT ROUTINE_NAME
           FROM INFORMATION_SCHEMA.ROUTINES
          WHERE ROUTINE_SCHEMA = DATABASE()
            AND ROUTINE_TYPE = 'PROCEDURE'
          ORDER BY ROUTINE_NAME"
    );
    $procedureNames = $procsStmt->fetchAll(PDO::FETCH_COLUMN);

    $seedCounts = [
        'users'      => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'properties' => (int) $pdo->query('SELECT COUNT(*) FROM properties')->fetchColumn(),
        'deals'      => (int) $pdo->query('SELECT COUNT(*) FROM deals')->fetchColumn(),
        'audit_log'  => (int) $pdo->query('SELECT COUNT(*) FROM audit_log')->fetchColumn(),
    ];

    echo json_encode([
        'status'          => 'ok',
        'database'        => $pdo->query('SELECT DATABASE()')->fetchColumn(),
        'tables'          => count($tableNames),
        'triggers'        => count($triggerNames),
        'views'           => count($viewNames),
        'procedures'      => count($procedureNames),
        'table_names'     => $tableNames,
        'trigger_names'   => $triggerNames,
        'view_names'      => $viewNames,
        'procedure_names' => $procedureNames,
        'seed_counts'     => $seedCounts,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Health check failed. See the server log.',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}
