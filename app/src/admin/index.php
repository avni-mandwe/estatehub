<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

// 1. Users by role (COUNT)
$usersByRole = ['Admin' => 0, 'Agent' => 0, 'Owner' => 0, 'Client' => 0];
$roleStmt = $pdo->query('SELECT role, COUNT(*) AS cnt FROM users GROUP BY role');
foreach ($roleStmt->fetchAll() as $row) {
    $usersByRole[$row['role']] = (int) $row['cnt'];
}
$totalUsers = array_sum($usersByRole);

// 2. Properties by status (COUNT)
$propsByStatus = ['Pending' => 0, 'Available' => 0, 'Booked' => 0, 'Sold' => 0, 'Rented' => 0];
$propStmt = $pdo->query('SELECT status, COUNT(*) AS cnt FROM properties GROUP BY status');
foreach ($propStmt->fetchAll() as $row) {
    $propsByStatus[$row['status']] = (int) $row['cnt'];
}
$totalProps = array_sum($propsByStatus);

// 3. Deals summary (COUNT + SUM)
$dealStats = $pdo->query(
    "SELECT COUNT(*) AS total_deals,
            COALESCE(SUM(status = 'Active'), 0) AS active_deals,
            COALESCE(SUM(status = 'Completed'), 0) AS completed_deals,
            COALESCE(SUM(status = 'Cancelled'), 0) AS cancelled_deals,
            COALESCE(SUM(deal_amount), 0) AS total_volume
       FROM deals"
)->fetch();

// 4. Commissions summary (COUNT + SUM)
$commStats = $pdo->query(
    "SELECT COUNT(*) AS total_commissions,
            COALESCE(SUM(paid_status = 'Pending'), 0) AS pending_count,
            COALESCE(SUM(paid_status = 'Paid'), 0) AS paid_count,
            COALESCE(SUM(amount), 0) AS total_amount,
            COALESCE(SUM(IF(paid_status = 'Pending', amount, 0)), 0) AS pending_amount
       FROM commissions"
)->fetch();

// 5. Master table counts
$masterCounts = [
    'cities'         => (int) $pdo->query('SELECT COUNT(*) FROM cities')->fetchColumn(),
    'pincodes'       => (int) $pdo->query('SELECT COUNT(*) FROM pincodes')->fetchColumn(),
    'localities'     => (int) $pdo->query('SELECT COUNT(*) FROM localities')->fetchColumn(),
    'property_types' => (int) $pdo->query('SELECT COUNT(*) FROM property_types')->fetchColumn(),
    'amenities'      => (int) $pdo->query('SELECT COUNT(*) FROM amenities')->fetchColumn(),
];

$pageTitle = 'Admin Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Admin Dashboard</h1>
        <div class="small eh-muted">Signed in as <?= e($user['name']) ?> (<?= e($user['email']) ?>)</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(base_url('admin/cities.php')) ?>" class="btn btn-primary btn-sm">Manage Master Data</a>
        <a href="<?= e(base_url('admin/users.php')) ?>" class="btn btn-secondary btn-sm">View Users</a>
    </div>
</div>

<!-- Top Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-6 col-xl-3">
        <div class="eh-card eh-card-pad h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small fw-medium eh-muted">Users by Role</span>
                <span class="eh-badge eh-badge-primary"><?= (int) $totalUsers ?> Total</span>
            </div>
            <div class="eh-stat-value mb-3"><?= (int) $totalUsers ?></div>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($usersByRole as $role => $cnt): ?>
                    <span class="eh-chip"><?= e($role) ?>: <strong><?= (int) $cnt ?></strong></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="eh-card eh-card-pad h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small fw-medium eh-muted">Properties by Status</span>
                <span class="eh-badge eh-badge-success"><?= (int) $propsByStatus['Available'] ?> Live</span>
            </div>
            <div class="eh-stat-value mb-3"><?= (int) $totalProps ?></div>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($propsByStatus as $st => $cnt): ?>
                    <span class="eh-chip"><?= e($st) ?>: <strong><?= (int) $cnt ?></strong></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="eh-card eh-card-pad h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small fw-medium eh-muted">Deals</span>
                <span class="eh-badge eh-badge-primary"><?= (int) $dealStats['active_deals'] ?> Active</span>
            </div>
            <div class="eh-stat-value mb-1"><?= (int) $dealStats['total_deals'] ?></div>
            <div class="small eh-price mb-2"><?= e(money($dealStats['total_volume'])) ?> volume</div>
            <div class="d-flex flex-wrap gap-2">
                <span class="eh-chip">Active: <strong><?= (int) $dealStats['active_deals'] ?></strong></span>
                <span class="eh-chip">Completed: <strong><?= (int) $dealStats['completed_deals'] ?></strong></span>
                <span class="eh-chip">Cancelled: <strong><?= (int) $dealStats['cancelled_deals'] ?></strong></span>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="eh-card eh-card-pad h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small fw-medium eh-muted">Commissions</span>
                <span class="eh-badge eh-badge-warning"><?= (int) $commStats['pending_count'] ?> Pending</span>
            </div>
            <div class="eh-stat-value mb-1"><?= (int) $commStats['total_commissions'] ?></div>
            <div class="small eh-price mb-2"><?= e(money($commStats['total_amount'])) ?> total</div>
            <div class="d-flex flex-wrap gap-2">
                <span class="eh-chip">Pending: <strong><?= e(money($commStats['pending_amount'])) ?></strong></span>
                <span class="eh-chip">Paid: <strong><?= (int) $commStats['paid_count'] ?></strong></span>
            </div>
        </div>
    </div>
</div>

<!-- Master Data & Directory Quick Links -->
<div class="eh-card eh-card-pad">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h2 class="h6 fw-semibold m-0">Master Data &amp; User Directory</h2>
            <div class="small eh-muted">Normalized 3NF location hierarchy (City &rarr; Pincode &rarr; Locality) and listing taxonomies</div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-sm-6 col-lg-4 col-xl-2">
            <a href="<?= e(base_url('admin/cities.php')) ?>" class="eh-panel d-block text-decoration-none h-100">
                <div class="small eh-muted">Cities</div>
                <div class="h4 fw-bold mt-1 mb-1" style="color: var(--eh-text);"><?= $masterCounts['cities'] ?></div>
                <div class="small fw-medium" style="color: var(--eh-accent);">Manage &rarr;</div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl-2">
            <a href="<?= e(base_url('admin/pincodes.php')) ?>" class="eh-panel d-block text-decoration-none h-100">
                <div class="small eh-muted">Pincodes</div>
                <div class="h4 fw-bold mt-1 mb-1" style="color: var(--eh-text);"><?= $masterCounts['pincodes'] ?></div>
                <div class="small fw-medium" style="color: var(--eh-accent);">Manage &rarr;</div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl-2">
            <a href="<?= e(base_url('admin/localities.php')) ?>" class="eh-panel d-block text-decoration-none h-100">
                <div class="small eh-muted">Localities</div>
                <div class="h4 fw-bold mt-1 mb-1" style="color: var(--eh-text);"><?= $masterCounts['localities'] ?></div>
                <div class="small fw-medium" style="color: var(--eh-accent);">Manage &rarr;</div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl-2">
            <a href="<?= e(base_url('admin/property_types.php')) ?>" class="eh-panel d-block text-decoration-none h-100">
                <div class="small eh-muted">Property Types</div>
                <div class="h4 fw-bold mt-1 mb-1" style="color: var(--eh-text);"><?= $masterCounts['property_types'] ?></div>
                <div class="small fw-medium" style="color: var(--eh-accent);">Manage &rarr;</div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl-2">
            <a href="<?= e(base_url('admin/amenities.php')) ?>" class="eh-panel d-block text-decoration-none h-100">
                <div class="small eh-muted">Amenities</div>
                <div class="h4 fw-bold mt-1 mb-1" style="color: var(--eh-text);"><?= $masterCounts['amenities'] ?></div>
                <div class="small fw-medium" style="color: var(--eh-accent);">Manage &rarr;</div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-4 col-xl-2">
            <a href="<?= e(base_url('admin/users.php')) ?>" class="eh-panel d-block text-decoration-none h-100">
                <div class="small eh-muted">Users (Read-only)</div>
                <div class="h4 fw-bold mt-1 mb-1" style="color: var(--eh-text);"><?= $totalUsers ?></div>
                <div class="small fw-medium" style="color: var(--eh-accent);">Directory &rarr;</div>
            </a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
