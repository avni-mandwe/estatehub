<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Client');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$clientId = (int) ($user['client_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT d.deal_id, d.deal_type, d.deal_amount, d.deal_date, d.status,
            p.title, u.name AS agent_name,
            COALESCE((SELECT SUM(pm.amount) FROM payments pm WHERE pm.deal_id = d.deal_id), 0) AS paid
       FROM deals d
       JOIN properties p ON p.property_id = d.property_id
       JOIN agents a     ON a.agent_id = d.agent_id
       JOIN users u      ON u.user_id = a.user_id
      WHERE d.client_id = ?
      ORDER BY d.deal_date DESC, d.deal_id DESC'
);
$stmt->execute([$clientId]);
$deals = $stmt->fetchAll();

$pageTitle = 'My Deals & Payments';
$activeNav = 'deals';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">My Deals &amp; Payments <span class="eh-page-count">(<?= count($deals) ?>)</span></h1>
    </div>
    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Browse Properties</a>
</div>

<?php if ($deals === []): ?>
    <div class="eh-empty-state">
        <div class="eh-empty-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
            </svg>
        </div>
        <h2 class="h6 fw-semibold mb-1">No Deals Yet</h2>
        <p class="small eh-muted mb-0">Your deals and payment progress will appear here.</p>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($deals as $deal): ?>
            <?php
                $paid = (float) $deal['paid'];
                $total = (float) $deal['deal_amount'];
                $percent = $total > 0 ? min(100, (int) round($paid / $total * 100)) : 0;
            ?>
            <div class="col-lg-6">
                <div class="eh-card eh-card-pad h-100">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <a href="<?= e(base_url('deal.php?id=' . (int) $deal['deal_id'])) ?>" class="fw-semibold text-decoration-none" style="color: var(--eh-text);">
                            <?= e($deal['title']) ?>
                        </a>
                        <span class="eh-badge <?= e(status_badge_class($deal['status'])) ?>"><?= e($deal['status']) ?></span>
                    </div>
                    <div class="small eh-muted mb-3">Agent: <?= e($deal['agent_name']) ?> &middot; <?= e($deal['deal_type']) ?></div>

                    <div class="d-flex justify-content-between small mb-1">
                        <span class="eh-muted">Paid</span>
                        <span class="fw-semibold"><?= e(money($paid)) ?> / <?= e(money($total)) ?></span>
                    </div>
                    <div class="progress mb-3" style="height: 8px;">
                        <div class="progress-bar" style="width: <?= $percent ?>%;"></div>
                    </div>

                    <div class="d-flex gap-2">
                        <a href="<?= e(base_url('deal.php?id=' . (int) $deal['deal_id'])) ?>" class="btn btn-secondary btn-sm flex-grow-1">Details</a>
                        <a href="<?= e(base_url('deal.php?id=' . (int) $deal['deal_id'] . '&print=1')) ?>" class="btn btn-outline-primary btn-sm">Receipt</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
