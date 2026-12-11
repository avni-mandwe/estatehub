<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Owner');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$ownerId = (int) ($user['owner_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT d.deal_id, d.deal_type, d.deal_amount, d.deal_date, d.status,
            p.title,
            cu.name AS client_name,
            au.name AS agent_name,
            COALESCE((SELECT SUM(pm.amount) FROM payments pm WHERE pm.deal_id = d.deal_id), 0) AS paid
       FROM deals d
       JOIN properties p ON p.property_id = d.property_id
       JOIN clients cl   ON cl.client_id = d.client_id
       JOIN users cu     ON cu.user_id = cl.user_id
       JOIN agents a     ON a.agent_id = d.agent_id
       JOIN users au     ON au.user_id = a.user_id
      WHERE p.owner_id = ?
      ORDER BY d.deal_date DESC, d.deal_id DESC'
);
$stmt->execute([$ownerId]);
$deals = $stmt->fetchAll();

$totalValue = 0.0;
$totalPaid = 0.0;
$active = 0;
foreach ($deals as $deal) {
    $totalValue += (float) $deal['deal_amount'];
    $totalPaid += (float) $deal['paid'];
    if ($deal['status'] === 'Active') {
        $active++;
    }
}

$pageTitle = 'Deals';
$activeNav = 'deals';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Deals <span class="eh-page-count">(<?= count($deals) ?>)</span></h1>
        <div class="small eh-muted">Every deal closed on your properties.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(base_url('owner/deals_payments.php')) ?>" class="btn btn-secondary btn-sm">Payment Progress</a>
        <a href="<?= e(base_url('owner/properties.php')) ?>" class="btn btn-primary btn-sm">My Properties</a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= count($deals) ?></div>
            <div class="eh-stat-label">Total deals</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= $active ?></div>
            <div class="eh-stat-label">Active deals</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= e(money($totalValue)) ?></div>
            <div class="eh-stat-label">Deal value</div>
        </div></div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card"><div>
            <div class="eh-stat-value"><?= e(money($totalPaid)) ?></div>
            <div class="eh-stat-label">Received</div>
        </div></div>
    </div>
</div>

<div class="eh-card eh-card-pad">
    <?php if ($deals === []): ?>
        <div class="eh-empty-state border-0 py-4">
            <h2 class="h6 fw-semibold mb-1">No Deals Yet</h2>
            <p class="small eh-muted mb-0">Deals closed on your properties will appear here.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>Deal</th><th>Property</th><th>Client</th><th>Agent</th><th>Type</th>
                        <th>Amount</th><th>Received</th><th>Date</th><th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($deals as $deal): ?>
                        <tr>
                            <td class="small">#<?= (int) $deal['deal_id'] ?></td>
                            <td class="small fw-semibold"><?= e($deal['title']) ?></td>
                            <td class="small"><?= e($deal['client_name']) ?></td>
                            <td class="small"><?= e($deal['agent_name']) ?></td>
                            <td class="small"><?= e($deal['deal_type']) ?></td>
                            <td class="small eh-price"><?= e(money($deal['deal_amount'])) ?></td>
                            <td class="small"><?= e(money($deal['paid'])) ?></td>
                            <td class="small"><?= e(date('d M Y', strtotime((string) $deal['deal_date']))) ?></td>
                            <td><span class="eh-badge <?= e(status_badge_class($deal['status'])) ?>"><?= e($deal['status']) ?></span></td>
                            <td class="text-end">
                                <a href="<?= e(base_url('deal.php?id=' . (int) $deal['deal_id'])) ?>" class="btn btn-secondary btn-sm">Open</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
