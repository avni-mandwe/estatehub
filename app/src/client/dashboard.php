<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Client');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$clientId = (int) ($user['client_id'] ?? 0);

$favorites = (int) $pdo->query('SELECT COUNT(*) FROM favorites WHERE client_id = ' . $clientId)->fetchColumn();
$openInquiries = (int) $pdo->query("SELECT COUNT(*) FROM inquiries WHERE client_id = {$clientId} AND status = 'Open'")->fetchColumn();
$activeDeals = (int) $pdo->query("SELECT COUNT(*) FROM deals WHERE client_id = {$clientId} AND status = 'Active'")->fetchColumn();
$upcomingCount = (int) $pdo->query("SELECT COUNT(*) FROM site_visits WHERE client_id = {$clientId} AND status = 'Scheduled' AND visit_datetime >= NOW()")->fetchColumn();

$visitStmt = $pdo->prepare(
    "SELECT s.visit_id, s.visit_datetime, s.status, p.property_id, p.title, u.name AS agent_name
       FROM site_visits s
       JOIN properties p ON p.property_id = s.property_id
       JOIN agents a     ON a.agent_id = s.agent_id
       JOIN users u      ON u.user_id = a.user_id
      WHERE s.client_id = ? AND s.visit_datetime >= NOW()
      ORDER BY s.visit_datetime ASC LIMIT 5"
);
$visitStmt->execute([$clientId]);
$upcomingVisits = $visitStmt->fetchAll();

$inqStmt = $pdo->prepare(
    'SELECT i.inquiry_id, i.message, i.status, i.created_at, p.title, p.property_id
       FROM inquiries i JOIN properties p ON p.property_id = i.property_id
      WHERE i.client_id = ?
      ORDER BY i.created_at DESC LIMIT 5'
);
$inqStmt->execute([$clientId]);
$recentInquiries = $inqStmt->fetchAll();

$dealStmt = $pdo->prepare(
    'SELECT d.deal_id, d.deal_amount, d.deal_type, d.status, p.title,
            COALESCE((SELECT SUM(pm.amount) FROM payments pm WHERE pm.deal_id = d.deal_id), 0) AS paid
       FROM deals d JOIN properties p ON p.property_id = d.property_id
      WHERE d.client_id = ?
      ORDER BY d.deal_id DESC LIMIT 5'
);
$dealStmt->execute([$clientId]);
$recentDeals = $dealStmt->fetchAll();

$pageTitle = 'Client Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Client Dashboard</h1>
        <div class="small eh-muted">Signed in as <?= e($user['name']) ?></div>
    </div>
    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Find Properties</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= $favorites ?></div>
            <div class="eh-stat-label">Saved favorites</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= $upcomingCount ?></div>
            <div class="eh-stat-label">Upcoming visits</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= $openInquiries ?></div>
            <div class="eh-stat-label">Open inquiries</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= $activeDeals ?></div>
            <div class="eh-stat-label">Active deals</div>
        </div></div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-semibold m-0">Upcoming visits</h2>
                <a href="<?= e(base_url('client/visits.php')) ?>" class="small">All visits</a>
            </div>
            <?php if ($upcomingVisits === []): ?>
                <p class="small eh-muted mb-0">No visits booked.</p>
            <?php else: ?>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($upcomingVisits as $visit): ?>
                        <li class="d-flex justify-content-between gap-2 py-2" style="border-bottom: 1px solid var(--eh-border);">
                            <span>
                                <a href="<?= e(base_url('property.php?id=' . (int) $visit['property_id'])) ?>" class="text-decoration-none" style="color: var(--eh-text);">
                                    <?= e($visit['title']) ?>
                                </a>
                                <span class="eh-muted">— <?= e($visit['agent_name']) ?></span>
                            </span>
                            <span class="eh-muted text-nowrap"><?= e(date('d M, g:i A', strtotime((string) $visit['visit_datetime']))) ?></span>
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
                <a href="<?= e(base_url('client/inquiries.php')) ?>" class="small">All inquiries</a>
            </div>
            <?php if ($recentInquiries === []): ?>
                <p class="small eh-muted mb-0">No inquiries sent.</p>
            <?php else: ?>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($recentInquiries as $inquiry): ?>
                        <li class="d-flex justify-content-between gap-2 py-2" style="border-bottom: 1px solid var(--eh-border);">
                            <a href="<?= e(base_url('property.php?id=' . (int) $inquiry['property_id'])) ?>" class="text-decoration-none" style="color: var(--eh-text);">
                                <?= e($inquiry['title']) ?>
                            </a>
                            <span class="eh-badge <?= e(status_badge_class($inquiry['status'])) ?>"><?= e($inquiry['status']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-12">
        <div class="eh-card eh-card-pad">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-semibold m-0">My deals</h2>
                <a href="<?= e(base_url('client/deals_payments.php')) ?>" class="small">All deals</a>
            </div>
            <?php if ($recentDeals === []): ?>
                <p class="small eh-muted mb-0">No deals yet.</p>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($recentDeals as $deal): ?>
                        <?php
                            $paid = (float) $deal['paid'];
                            $total = (float) $deal['deal_amount'];
                            $percent = $total > 0 ? min(100, (int) round($paid / $total * 100)) : 0;
                        ?>
                        <div class="col-md-6 col-xl-4">
                            <div class="eh-panel h-100">
                                <a href="<?= e(base_url('deal.php?id=' . (int) $deal['deal_id'])) ?>" class="fw-semibold small text-decoration-none" style="color: var(--eh-text);">
                                    <?= e($deal['title']) ?>
                                </a>
                                <div class="small eh-muted mb-2"><?= e($deal['deal_type']) ?> &middot; <?= e(money($paid)) ?> of <?= e(money($total)) ?></div>
                                <div class="progress" style="height: 8px;">
                                    <div class="progress-bar" style="width: <?= $percent ?>%;"></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
