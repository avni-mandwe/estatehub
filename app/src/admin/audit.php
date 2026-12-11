<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$tableName = trim((string) ($_GET['table_name'] ?? ''));
$recordId  = max(0, (int) ($_GET['record_id'] ?? 0));
$start     = trim((string) ($_GET['start'] ?? ''));
$end       = trim((string) ($_GET['end'] ?? ''));

$where  = [];
$params = [];
if ($tableName !== '') {
    $where[]  = 'table_name = ?';
    $params[] = $tableName;
}
if ($recordId > 0) {
    $where[]  = 'record_id = ?';
    $params[] = $recordId;
}
if ($start !== '') {
    $where[]  = 'changed_at >= ?';
    $params[] = $start . ' 00:00:00';
}
if ($end !== '') {
    $where[]  = 'changed_at <= ?';
    $params[] = $end . ' 23:59:59';
}

$sql = 'SELECT log_id, table_name, record_id, action, old_value, new_value, changed_at
          FROM audit_log'
    . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY changed_at DESC, log_id DESC LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$entries = $stmt->fetchAll();

$tables = $pdo->query('SELECT DISTINCT table_name FROM audit_log ORDER BY table_name ASC')->fetchAll(PDO::FETCH_COLUMN);

// Link only records that still exist, so the audit log never points to a 404.
$existingPropertyIds = [];
$propertyIds = [];
foreach ($entries as $entry) {
    if ($entry['table_name'] === 'properties') {
        $propertyIds[(int) $entry['record_id']] = true;
    }
}
if ($propertyIds !== []) {
    $ids = array_keys($propertyIds);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $propStmt = $pdo->prepare("SELECT property_id FROM properties WHERE property_id IN ({$placeholders})");
    $propStmt->execute($ids);
    foreach ($propStmt->fetchAll(PDO::FETCH_COLUMN) as $foundId) {
        $existingPropertyIds[(int) $foundId] = true;
    }
}

$pageTitle = 'Audit Log';
$activeNav = 'audit';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Audit Log <span class="eh-page-count">(<?= count($entries) ?>)</span></h1>
        <div class="small eh-muted">Newest first. Written by triggers only.</div>
    </div>
    <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<form method="GET" action="<?= e(base_url('admin/audit.php')) ?>" class="eh-card eh-card-pad mb-3">
    <div class="row g-3 align-items-end">
        <div class="col-sm-6 col-lg-3">
            <label class="form-label" for="table_name">Table</label>
            <select class="form-select" id="table_name" name="table_name">
                <option value="">All Tables</option>
                <?php foreach ($tables as $table): ?>
                    <option value="<?= e($table) ?>"<?= $tableName === $table ? ' selected' : '' ?>><?= e($table) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label class="form-label" for="record_id">Record ID</label>
            <input type="number" min="0" class="form-control" id="record_id" name="record_id"
                   value="<?= $recordId > 0 ? (int) $recordId : '' ?>">
        </div>
        <div class="col-sm-6 col-lg-2">
            <label class="form-label" for="start">From</label>
            <input type="date" class="form-control" id="start" name="start" value="<?= e($start) ?>">
        </div>
        <div class="col-sm-6 col-lg-2">
            <label class="form-label" for="end">To</label>
            <input type="date" class="form-control" id="end" name="end" value="<?= e($end) ?>">
        </div>
        <div class="col-lg-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
            <a href="<?= e(base_url('admin/audit.php')) ?>" class="btn btn-secondary">Clear</a>
        </div>
    </div>
</form>

<div class="eh-card eh-card-pad">
    <?php if ($entries === []): ?>
        <p class="small eh-muted mb-0">No audit entries for these filters.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>Changed</th><th>Table</th><th>Record</th><th>Action</th><th>Old value</th><th>New value</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($entries as $entry): ?>
                        <tr>
                            <td class="small"><?= e(date('d M Y, H:i', strtotime((string) $entry['changed_at']))) ?></td>
                            <td class="small"><?= e($entry['table_name']) ?></td>
                            <td class="small">
                                <?php if ($entry['table_name'] === 'properties' && isset($existingPropertyIds[(int) $entry['record_id']])): ?>
                                    <a href="<?= e(base_url('property.php?id=' . (int) $entry['record_id'])) ?>">#<?= (int) $entry['record_id'] ?></a>
                                <?php else: ?>
                                    #<?= (int) $entry['record_id'] ?>
                                <?php endif; ?>
                            </td>
                            <td class="small"><span class="eh-badge eh-badge-primary"><?= e($entry['action']) ?></span></td>
                            <td class="small"><?= e($entry['old_value'] ?? '—') ?></td>
                            <td class="small"><?= e($entry['new_value'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
