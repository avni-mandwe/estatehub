<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Agent');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$agentId = (int) ($user['agent_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT d.deal_id, d.deal_type, d.deal_amount, d.deal_date, d.status,
            p.title, u.name AS client_name
       FROM deals d
       JOIN properties p ON p.property_id = d.property_id
       JOIN clients cl   ON cl.client_id = d.client_id
       JOIN users u      ON u.user_id = cl.user_id
      WHERE d.agent_id = ?
      ORDER BY d.deal_date DESC, d.deal_id DESC'
);
$stmt->execute([$agentId]);
$deals = $stmt->fetchAll();

$pageTitle = 'My Deals';
$activeNav = 'deals';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">My Deals <span class="eh-page-count">(<?= count($deals) ?>)</span></h1>
    </div>
    <a href="<?= e(base_url('agent/deal_new.php')) ?>" class="btn btn-primary btn-sm">Close a Deal</a>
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
        <p class="small eh-muted mb-3">Close a deal when a client is ready to buy or rent.</p>
        <a href="<?= e(base_url('agent/deal_new.php')) ?>" class="btn btn-primary btn-sm">Close a Deal</a>
    </div>
<?php else: ?>
    <div class="eh-card eh-card-pad">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>#</th><th>Property</th><th>Client</th><th>Type</th><th>Amount</th><th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($deals as $deal): ?>
                        <tr>
                            <td class="small eh-muted"><?= (int) $deal['deal_id'] ?></td>
                            <td class="small fw-semibold"><?= e($deal['title']) ?></td>
                            <td class="small"><?= e($deal['client_name']) ?></td>
                            <td class="small"><?= e($deal['deal_type']) ?></td>
                            <td class="small eh-price"><?= e(money($deal['deal_amount'])) ?></td>
                            <td><span class="eh-badge <?= e(status_badge_class($deal['status'])) ?>"><?= e($deal['status']) ?></span></td>
                            <td class="text-end">
                                <a href="<?= e(base_url('deal.php?id=' . (int) $deal['deal_id'])) ?>" class="btn btn-secondary btn-sm">Open</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
