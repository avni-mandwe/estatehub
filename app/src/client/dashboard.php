<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Client');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$clientId = (int) ($user['client_id'] ?? 0);

$favStmt = $pdo->prepare('SELECT COUNT(*) FROM favorites WHERE client_id = ?');
$favStmt->execute([$clientId]);

$inqStmt = $pdo->prepare('SELECT COUNT(*) FROM inquiries WHERE client_id = ?');
$inqStmt->execute([$clientId]);

$visitStmt = $pdo->prepare("SELECT COUNT(*) FROM site_visits WHERE client_id = ? AND status = 'Scheduled'");
$visitStmt->execute([$clientId]);

$dealStmt = $pdo->prepare('SELECT COUNT(*) FROM deals WHERE client_id = ?');
$dealStmt->execute([$clientId]);

$pageTitle = 'Client Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Client Dashboard</h1>
        <div class="small eh-muted">Signed in as <?= e($user['name']) ?> (<?= e($user['email']) ?>)</div>
    </div>
    <span class="eh-badge eh-badge-primary">Client Portal</span>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $favStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">Saved Favorites</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $inqStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">Sent Inquiries</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $visitStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">Upcoming Visits</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $dealStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">My Deals</div>
            </div>
        </div>
    </div>
</div>

<div class="eh-card eh-card-pad">
    <h2 class="h6 fw-semibold mb-1">Client Workspace</h2>
    <p class="small eh-muted mb-3">Access control is active via <code>require_role('Client')</code>. Search properties, save favorites, and manage visits and deals from here.</p>
    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Search Properties</a>
    <a href="<?= e(base_url('auth/logout.php')) ?>" class="btn btn-outline-primary btn-sm ms-2">Sign Out</a>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
