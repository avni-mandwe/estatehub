<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reports_queries.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$filters = [
    'city_id' => max(0, (int) ($_GET['city_id'] ?? 0)),
    'start'   => trim((string) ($_GET['start'] ?? '')),
    'end'     => trim((string) ($_GET['end'] ?? '')),
];
$isPrint = isset($_GET['print']);

$cities = $pdo->query('SELECT city_id, city_name FROM cities ORDER BY city_name ASC')->fetchAll();
$reports = build_reports($filters);

$results = [];
$errors = [];
foreach ($reports as $key => $report) {
    try {
        $results[$key] = run_report($pdo, $report);
    } catch (PDOException $e) {
        $results[$key] = [];
        $errors[$key] = 'This report could not be generated.';
    }
}

$moneyColumns = ['revenue', 'avg_deal', 'total_commission', 'paid_commission', 'pending_commission',
                 'deal_amount', 'paid', 'pending'];

$exportParams = array_filter([
    'city_id' => $filters['city_id'] ?: null,
    'start'   => $filters['start'],
    'end'     => $filters['end'],
], static fn ($value) => $value !== '' && $value !== null);

$pageTitle = 'Reports';
$activeNav = 'reports';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header<?= $isPrint ? ' eh-no-print' : '' ?>">
    <div>
        <h1 class="eh-page-title">Reports</h1>
        <div class="small eh-muted">Five SQL reports. Each one is a single prepared statement.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(base_url('admin/reports.php?' . http_build_query(array_merge($exportParams, ['print' => 1])))) ?>"
           class="btn btn-secondary btn-sm">Print view</a>
        <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-outline-primary btn-sm">Back to Dashboard</a>
    </div>
</div>

<form method="GET" action="<?= e(base_url('admin/reports.php')) ?>" class="eh-card eh-card-pad mb-3 eh-no-print">
    <div class="row g-3 align-items-end">
        <div class="col-sm-4 col-lg-3">
            <label class="form-label" for="city_id">City</label>
            <select class="form-select" id="city_id" name="city_id">
                <option value="">All Cities</option>
                <?php foreach ($cities as $city): ?>
                    <option value="<?= (int) $city['city_id'] ?>"<?= $filters['city_id'] === (int) $city['city_id'] ? ' selected' : '' ?>>
                        <?= e($city['city_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-4 col-lg-3">
            <label class="form-label" for="start">Deals from</label>
            <input type="date" class="form-control" id="start" name="start" value="<?= e($filters['start']) ?>">
        </div>
        <div class="col-sm-4 col-lg-3">
            <label class="form-label" for="end">Deals to</label>
            <input type="date" class="form-control" id="end" name="end" value="<?= e($filters['end']) ?>">
        </div>
        <div class="col-lg-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Apply</button>
            <a href="<?= e(base_url('admin/reports.php')) ?>" class="btn btn-secondary">Clear</a>
        </div>
    </div>
</form>

<?php foreach ($reports as $key => $report): ?>
    <div class="eh-card eh-card-pad mb-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <div>
                <h2 class="h6 fw-semibold mb-0"><?= e($report['title']) ?></h2>
                <div class="small eh-muted"><?= e($report['description']) ?> &middot; <?= count($results[$key]) ?> rows</div>
            </div>
            <a class="btn btn-secondary btn-sm eh-no-print"
               href="<?= e(base_url('api/export_csv.php?' . http_build_query(array_merge($exportParams, ['report' => $key])))) ?>">
                Export CSV
            </a>
        </div>

        <?php if (isset($errors[$key])): ?>
            <p class="small text-danger mb-0"><?= e($errors[$key]) ?></p>
        <?php elseif ($results[$key] === []): ?>
            <p class="small eh-muted mb-0">No rows for these filters.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr class="small eh-muted">
                            <?php foreach ($report['columns'] as $label): ?>
                                <th><?= e($label) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results[$key] as $row): ?>
                            <tr>
                                <?php foreach (array_keys($report['columns']) as $column): ?>
                                    <td class="small">
                                        <?php
                                        $value = $row[$column] ?? '';
                                        if (in_array($column, $moneyColumns, true)) {
                                            echo e(money((float) $value));
                                        } elseif ($column === 'created_at') {
                                            echo e($value !== '' ? date('d M Y', strtotime((string) $value)) : '');
                                        } else {
                                            echo e((string) $value);
                                        }
                                        ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <details class="mt-3 eh-no-print">
            <summary class="small fw-semibold" style="cursor: pointer;">View SQL</summary>
            <pre class="small mt-2 mb-0" style="white-space: pre-wrap; background: var(--eh-panel); padding: 12px; border-radius: 10px;"><?= e($report['sql']) ?></pre>
        </details>
    </div>
<?php endforeach; ?>

<?php if ($isPrint): ?>
    <script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
