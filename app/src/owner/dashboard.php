<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Owner');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$ownerId = (int) ($user['owner_id'] ?? 0);

$propStmt = $pdo->prepare('SELECT COUNT(*) FROM properties WHERE owner_id = ?');
$propStmt->execute([$ownerId]);

$availStmt = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE owner_id = ? AND status = 'Available'");
$availStmt->execute([$ownerId]);

$inqStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM inquiries i JOIN properties p ON p.property_id = i.property_id WHERE p.owner_id = ?'
);
$inqStmt->execute([$ownerId]);

$dealStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM deals d JOIN properties p ON p.property_id = d.property_id WHERE p.owner_id = ?'
);
$dealStmt->execute([$ownerId]);

$pageTitle = 'Owner Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Owner Dashboard</h1>
        <div class="small eh-muted">Signed in as <?= e($user['name']) ?> (<?= e($user['email']) ?>)</div>
    </div>
    <span class="eh-badge eh-badge-primary">Owner Portal</span>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $propStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">My Listings</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $availStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">Approved &amp; Available</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $inqStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">Inquiries Received</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= (int) $dealStmt->fetchColumn() ?></div>
                <div class="eh-stat-label">Property Deals</div>
            </div>
        </div>
    </div>
</div>

<div class="eh-card eh-card-pad">
    <h2 class="h6 fw-semibold mb-1">Owner Workspace</h2>
    <p class="small eh-muted mb-3">Access control is active via <code>require_role('Owner')</code>. Property submission, inquiry responses, and payment tracking will appear here.</p>
    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-secondary btn-sm">Browse Marketplace</a>
    <a href="<?= e(base_url('auth/logout.php')) ?>" class="btn btn-outline-primary btn-sm ms-2">Sign Out</a>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
