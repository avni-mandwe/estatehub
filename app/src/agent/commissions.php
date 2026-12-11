<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Agent');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$agentId = (int) ($user['agent_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT cm.commission_id, cm.amount, cm.paid_status, cm.created_at, cm.deal_id,
            d.deal_amount, p.title
       FROM commissions cm
       JOIN deals d      ON d.deal_id = cm.deal_id
       JOIN properties p ON p.property_id = d.property_id
      WHERE cm.agent_id = ?
      ORDER BY cm.paid_status ASC, cm.commission_id DESC'
);
$stmt->execute([$agentId]);
$commissions = $stmt->fetchAll();

$pending = 0.0;
$paid = 0.0;
foreach ($commissions as $row) {
    if ($row['paid_status'] === 'Paid') {
        $paid += (float) $row['amount'];
    } else {
        $pending += (float) $row['amount'];
    }
}

$pageTitle = 'My Commissions';
$activeNav = 'commissions';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">My Commissions <span class="eh-page-count">(<?= count($commissions) ?>)</span></h1>
    </div>
    <a href="<?= e(base_url('agent/deals.php')) ?>" class="btn btn-secondary btn-sm">My Deals</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-6">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($pending)) ?></div>
                <div class="eh-stat-label">Pending</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($paid)) ?></div>
                <div class="eh-stat-label">Paid</div>
            </div>
        </div>
    </div>
</div>

<div class="eh-card eh-card-pad">
    <?php if ($commissions === []): ?>
        <p class="small eh-muted mb-0">No commissions yet. Close a deal to create one.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted"><th>Deal</th><th>Property</th><th>Deal amount</th><th>Commission</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($commissions as $row): ?>
                        <tr>
                            <td class="small"><a href="<?= e(base_url('deal.php?id=' . (int) $row['deal_id'])) ?>">#<?= (int) $row['deal_id'] ?></a></td>
                            <td class="small fw-semibold"><?= e($row['title']) ?></td>
                            <td class="small"><?= e(money($row['deal_amount'])) ?></td>
                            <td class="small eh-price"><?= e(money($row['amount'])) ?></td>
                            <td><span class="eh-badge <?= e(status_badge_class($row['paid_status'])) ?>"><?= e($row['paid_status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
