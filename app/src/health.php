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
        'users'         => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'properties'    => (int) $pdo->query('SELECT COUNT(*) FROM properties')->fetchColumn(),
        'favorites'     => (int) $pdo->query('SELECT COUNT(*) FROM favorites')->fetchColumn(),
        'site_visits'   => (int) $pdo->query('SELECT COUNT(*) FROM site_visits')->fetchColumn(),
        'deals'         => (int) $pdo->query('SELECT COUNT(*) FROM deals')->fetchColumn(),
        'commissions'   => (int) $pdo->query('SELECT COUNT(*) FROM commissions')->fetchColumn(),
        'owner_payouts' => (int) $pdo->query('SELECT COUNT(*) FROM owner_payouts')->fetchColumn(),
        'notifications' => (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn(),
        'audit_log'     => (int) $pdo->query('SELECT COUNT(*) FROM audit_log')->fetchColumn(),
    ];

    $expectedCounts = [
        'tables'     => 21,
        'views'      => 1,
        'triggers'   => 15,
        'procedures' => 1,
    ];
    $actualCounts = [
        'tables'     => count($tableNames),
        'views'      => count($viewNames),
        'triggers'   => count($triggerNames),
        'procedures' => count($procedureNames),
    ];
    $countsMatch = true;
    foreach ($expectedCounts as $key => $expected) {
        if ($actualCounts[$key] !== $expected) {
            $countsMatch = false;
        }
    }

    $mentorTables = ['notifications', 'owner_payouts'];
    $mentorTriggers = [
        'trg_deal_commission', 'trg_deal_notify', 'trg_property_status_notify',
        'trg_payment_notify', 'trg_commission_paid_on', 'trg_commission_notify',
        'trg_visit_notify', 'trg_visit_status_notify', 'trg_inquiry_notify',
    ];
    $presentTables = array_values(array_intersect($mentorTables, $tableNames));
    $presentTriggers = array_values(array_intersect($mentorTriggers, $triggerNames));
    $mentorFeatures = [
        'tables_present'  => count($presentTables),
        'tables_expected' => count($mentorTables),
        'table_names'     => $presentTables,
        'triggers_present'  => count($presentTriggers),
        'triggers_expected' => count($mentorTriggers),
        'trigger_names'     => $presentTriggers,
        'notifications_rows' => in_array('notifications', $tableNames, true)
            ? (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn() : 0,
        'owner_payouts_rows' => in_array('owner_payouts', $tableNames, true)
            ? (int) $pdo->query('SELECT COUNT(*) FROM owner_payouts')->fetchColumn() : 0,
    ];

    echo json_encode([
        'status'          => 'ok',
        'database'        => $pdo->query('SELECT DATABASE()')->fetchColumn(),
        'tables'          => $actualCounts['tables'],
        'triggers'        => $actualCounts['triggers'],
        'views'           => $actualCounts['views'],
        'procedures'      => $actualCounts['procedures'],
        'expected_counts' => $expectedCounts,
        'counts_match'    => $countsMatch,
        'table_names'     => $tableNames,
        'trigger_names'   => $triggerNames,
        'view_names'      => $viewNames,
        'procedure_names' => $procedureNames,
        'seed_counts'     => $seedCounts,
        'mentor_features' => $mentorFeatures,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Health check failed. See the server log.',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}
