<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reports_queries.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$key     = (string) ($_GET['report'] ?? '');
$filters = [
    'city_id' => max(0, (int) ($_GET['city_id'] ?? 0)),
    'start'   => (string) ($_GET['start'] ?? ''),
    'end'     => (string) ($_GET['end'] ?? ''),
];

$reports = build_reports($filters);
if (!isset($reports[$key])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unknown report.';
    exit;
}

$report = $reports[$key];

try {
    $rows = run_report($pdo, $report);
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'The report could not be generated.';
    exit;
}

$fileName = 'estatehub_' . $key . '_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $fileName . '"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows the rupee sign correctly
fputcsv($out, array_values($report['columns']));

foreach ($rows as $row) {
    $line = [];
    foreach (array_keys($report['columns']) as $column) {
        $line[] = $row[$column] ?? '';
    }
    fputcsv($out, $line);
}

fclose($out);
exit;
