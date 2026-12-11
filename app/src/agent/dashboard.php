<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Agent');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$agentId = (int) ($user['agent_id'] ?? 0);

$propStmt = $pdo->prepare('SELECT COUNT(*) FROM properties WHERE agent_id = ?');
$propStmt->execute([$agentId]);

$visitStmt = $pdo->prepare("SELECT COUNT(*) FROM site_visits WHERE agent_id = ? AND status = 'Scheduled'");
$visitStmt->execute([$agentId]);

$dealStmt = $pdo->prepare('SELECT COUNT(*) FROM deals WHERE agent_id = ?');
$dealStmt->execute([$agentId]);

$commStmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE agent_id = ?');
$commStmt->execute([$agentId]);

$pageTitle = 'Agent Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Agent Dashboard</h1>
        <div class="small eh-muted">Signed in as <?= e($user['name']) ?> (<?= e($user['email']) ?>)</div>
    </div>
    <span class="eh-badge eh-badge-primary">Agent Portal</span>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $propStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">Assigned Properties</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $visitStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">Scheduled Visits</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $dealStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">Deals Closed</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($commStmt->fetchColumn())) ?></div>
                <div class="eh-stat-label">Total Commissions</div>
            </div>
        </div>
    </div>
</div>

<div class="eh-card eh-card-pad">
    <h2 class="h6 fw-semibold mb-1">Agent Workspace</h2>
    <p class="small eh-muted mb-3">Access control is active via <code>require_role('Agent')</code>. Assigned listings, visit scheduling, and deal closure modules will connect here.</p>
    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-secondary btn-sm">Browse Properties</a>
    <a href="<?= e(base_url('auth/logout.php')) ?>" class="btn btn-outline-primary btn-sm ms-2">Sign Out</a>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
