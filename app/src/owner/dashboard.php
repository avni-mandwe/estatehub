<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Owner');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$ownerId = (int) ($user['owner_id'] ?? 0);

$statusRows = $pdo->query("SELECT status, COUNT(*) AS cnt FROM properties WHERE owner_id = {$ownerId} GROUP BY status")->fetchAll();
$counts = ['Pending' => 0, 'Available' => 0, 'Booked' => 0, 'Sold' => 0, 'Rented' => 0];
foreach ($statusRows as $row) {
    $counts[$row['status']] = (int) $row['cnt'];
}
$totalProperties = array_sum($counts);

$inquiries = (int) $pdo->query(
    "SELECT COUNT(*) FROM inquiries i JOIN properties p ON p.property_id = i.property_id WHERE p.owner_id = {$ownerId}"
)->fetchColumn();

$received = (float) $pdo->query(
    "SELECT COALESCE(SUM(pm.amount), 0)
       FROM payments pm
       JOIN deals d      ON d.deal_id = pm.deal_id
       JOIN properties p ON p.property_id = d.property_id
      WHERE p.owner_id = {$ownerId}"
)->fetchColumn();

$dealValue = (float) $pdo->query(
    "SELECT COALESCE(SUM(d.deal_amount), 0)
       FROM deals d JOIN properties p ON p.property_id = d.property_id
      WHERE p.owner_id = {$ownerId} AND d.status <> 'Cancelled'"
)->fetchColumn();

$propStmt = $pdo->prepare(
    'SELECT p.property_id, p.title, p.status, p.price, p.listing_type, l.locality_name
       FROM properties p JOIN localities l ON l.locality_id = p.locality_id
      WHERE p.owner_id = ?
      ORDER BY p.property_id DESC LIMIT 5'
);
$propStmt->execute([$ownerId]);
$recentProperties = $propStmt->fetchAll();

$inqStmt = $pdo->prepare(
    "SELECT i.inquiry_id, i.message, i.status, i.created_at, p.title, u.name AS client_name
       FROM inquiries i
       JOIN properties p ON p.property_id = i.property_id
       JOIN clients cl   ON cl.client_id = i.client_id
       JOIN users u      ON u.user_id = cl.user_id
      WHERE p.owner_id = ?
      ORDER BY i.created_at DESC LIMIT 5"
);
$inqStmt->execute([$ownerId]);
$recentInquiries = $inqStmt->fetchAll();

$pageTitle = 'Owner Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Owner Dashboard</h1>
        <div class="small eh-muted">Signed in as <?= e($user['name']) ?></div>
    </div>
    <a href="<?= e(base_url('owner/property_form.php')) ?>" class="btn btn-primary btn-sm">Add New Property</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= $totalProperties ?></div>
            <div class="eh-stat-label">My properties (<?= $counts['Available'] ?> available, <?= $counts['Pending'] ?> pending)</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= $inquiries ?></div>
            <div class="eh-stat-label">Inquiries received</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= e(money($dealValue)) ?></div>
            <div class="eh-stat-label">Deal value</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= e(money($received)) ?></div>
            <div class="eh-stat-label">Payments received</div>
        </div></div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-semibold m-0">My properties</h2>
                <a href="<?= e(base_url('owner/properties.php')) ?>" class="small">Manage</a>
            </div>
            <?php if ($recentProperties === []): ?>
                <p class="small eh-muted mb-0">No properties yet.</p>
            <?php else: ?>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($recentProperties as $property): ?>
                        <li class="d-flex justify-content-between gap-2 py-2" style="border-bottom: 1px solid var(--eh-border);">
                            <span>
                                <a href="<?= e(base_url('property.php?id=' . (int) $property['property_id'])) ?>" class="text-decoration-none" style="color: var(--eh-text);">
                                    <?= e($property['title']) ?>
                                </a>
                                <span class="eh-muted">— <?= e($property['locality_name']) ?></span>
                            </span>
                            <span class="eh-badge <?= e(status_badge_class($property['status'])) ?>"><?= e($property['status']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-semibold m-0">Recent inquiries</h2>
                <a href="<?= e(base_url('owner/inquiries.php')) ?>" class="small">All inquiries</a>
            </div>
            <?php if ($recentInquiries === []): ?>
                <p class="small eh-muted mb-0">No inquiries yet.</p>
            <?php else: ?>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($recentInquiries as $inquiry): ?>
                        <li class="py-2" style="border-bottom: 1px solid var(--eh-border);">
                            <div class="d-flex justify-content-between gap-2">
                                <span class="fw-semibold"><?= e($inquiry['title']) ?></span>
                                <span class="eh-badge <?= e(status_badge_class($inquiry['status'])) ?>"><?= e($inquiry['status']) ?></span>
                            </div>
                            <div class="eh-muted"><?= e($inquiry['client_name']) ?>: <?= e(mb_strimwidth($inquiry['message'], 0, 70, '…')) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-12">
        <div class="eh-card eh-card-pad">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-semibold m-0">Deals and payments</h2>
                <a href="<?= e(base_url('owner/deals_payments.php')) ?>" class="small">Open</a>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($counts as $status => $count): ?>
                    <span class="eh-chip"><?= e($status) ?>: <strong><?= $count ?></strong></span>
                <?php endforeach; ?>
                <span class="eh-chip">Received: <strong><?= e(money($received)) ?></strong></span>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
