<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Agent');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$agentId = (int) ($user['agent_id'] ?? 0);

$properties = (int) $pdo->query('SELECT COUNT(*) FROM properties WHERE agent_id = ' . $agentId)->fetchColumn();
$available  = (int) $pdo->query("SELECT COUNT(*) FROM properties WHERE agent_id = {$agentId} AND status = 'Available'")->fetchColumn();
$openInquiries = (int) $pdo->query("SELECT COUNT(*) FROM inquiries i JOIN properties p ON p.property_id = i.property_id WHERE p.agent_id = {$agentId} AND i.status = 'Open'")->fetchColumn();
$commissionTotal = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE agent_id = {$agentId}")->fetchColumn();
$commissionPending = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE agent_id = {$agentId} AND paid_status = 'Pending'")->fetchColumn();

$visitStmt = $pdo->prepare(
    "SELECT s.visit_id, s.visit_datetime, s.status, p.title, u.name AS client_name, p.property_id
       FROM site_visits s
       JOIN properties p ON p.property_id = s.property_id
       JOIN clients cl   ON cl.client_id = s.client_id
       JOIN users u      ON u.user_id = cl.user_id
      WHERE s.agent_id = ? AND s.visit_datetime >= NOW()
      ORDER BY s.visit_datetime ASC
      LIMIT 5"
);
$visitStmt->execute([$agentId]);
$upcomingVisits = $visitStmt->fetchAll();

$inquiryStmt = $pdo->prepare(
    "SELECT i.inquiry_id, i.message, i.status, i.created_at, p.title, u.name AS client_name
       FROM inquiries i
       JOIN properties p ON p.property_id = i.property_id
       JOIN clients cl   ON cl.client_id = i.client_id
       JOIN users u      ON u.user_id = cl.user_id
      WHERE p.agent_id = ?
      ORDER BY i.created_at DESC
      LIMIT 5"
);
$inquiryStmt->execute([$agentId]);
$recentInquiries = $inquiryStmt->fetchAll();

$dealStmt = $pdo->prepare(
    'SELECT d.deal_id, d.deal_amount, d.status, p.title
       FROM deals d JOIN properties p ON p.property_id = d.property_id
      WHERE d.agent_id = ?
      ORDER BY d.deal_id DESC LIMIT 5'
);
$dealStmt->execute([$agentId]);
$recentDeals = $dealStmt->fetchAll();

$pageTitle = 'Agent Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Agent Dashboard</h1>
        <div class="small eh-muted">Signed in as <?= e($user['name']) ?></div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(base_url('agent/deal_new.php')) ?>" class="btn btn-primary btn-sm">Close a Deal</a>
        <a href="<?= e(base_url('agent/properties.php')) ?>" class="btn btn-secondary btn-sm">My Properties</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= $properties ?></div>
            <div class="eh-stat-label">Assigned properties (<?= $available ?> available)</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= count($upcomingVisits) ?></div>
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
            <div class="eh-stat-value"><?= e(money($commissionPending)) ?></div>
            <div class="eh-stat-label">Pending commission of <?= e(money($commissionTotal)) ?></div>
        </div></div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-semibold m-0">Upcoming visits</h2>
                <a href="<?= e(base_url('agent/visits.php')) ?>" class="small">All visits</a>
            </div>
            <?php if ($upcomingVisits === []): ?>
                <p class="small eh-muted mb-0">No upcoming visits.</p>
            <?php else: ?>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($upcomingVisits as $visit): ?>
                        <li class="d-flex justify-content-between gap-2 py-2" style="border-bottom: 1px solid var(--eh-border);">
                            <span>
                                <a href="<?= e(base_url('property.php?id=' . (int) $visit['property_id'])) ?>" class="text-decoration-none" style="color: var(--eh-text);">
                                    <?= e($visit['title']) ?>
                                </a>
                                <span class="eh-muted">— <?= e($visit['client_name']) ?></span>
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
                <a href="<?= e(base_url('agent/inquiries.php')) ?>" class="small">Inbox</a>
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

    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-semibold m-0">Recent deals</h2>
                <a href="<?= e(base_url('agent/deals.php')) ?>" class="small">All deals</a>
            </div>
            <?php if ($recentDeals === []): ?>
                <p class="small eh-muted mb-0">No deals closed yet.</p>
            <?php else: ?>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($recentDeals as $deal): ?>
                        <li class="d-flex justify-content-between gap-2 py-2" style="border-bottom: 1px solid var(--eh-border);">
                            <a href="<?= e(base_url('deal.php?id=' . (int) $deal['deal_id'])) ?>" class="text-decoration-none" style="color: var(--eh-text);">
                                <?= e($deal['title']) ?>
                            </a>
                            <span class="eh-price"><?= e(money($deal['deal_amount'])) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Commission</h2>
            <div class="d-flex justify-content-between small mb-2">
                <span class="eh-muted">Pending</span>
                <span class="fw-semibold"><?= e(money($commissionPending)) ?></span>
            </div>
            <div class="d-flex justify-content-between small mb-3">
                <span class="eh-muted">Total earned</span>
                <span class="fw-semibold"><?= e(money($commissionTotal)) ?></span>
            </div>
            <a href="<?= e(base_url('agent/commissions.php')) ?>" class="btn btn-secondary btn-sm">My commissions</a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
