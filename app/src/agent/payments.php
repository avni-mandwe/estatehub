<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Agent');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$agentId = (int) ($user['agent_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT pm.payment_id, pm.amount, pm.payment_date, pm.mode, pm.payment_type,
            d.deal_id, d.deal_amount, d.deal_type,
            p.title, u.name AS client_name
       FROM payments pm
       JOIN deals d      ON d.deal_id = pm.deal_id
       JOIN properties p ON p.property_id = d.property_id
       JOIN clients cl   ON cl.client_id = d.client_id
       JOIN users u      ON u.user_id = cl.user_id
      WHERE d.agent_id = ?
      ORDER BY pm.payment_date DESC, pm.payment_id DESC'
);
$stmt->execute([$agentId]);
$payments = $stmt->fetchAll();

$totalReceived = 0.0;
$dealIds = [];
foreach ($payments as $row) {
    $totalReceived += (float) $row['amount'];
    $dealIds[(int) $row['deal_id']] = true;
}

$pageTitle = 'Payments';
$activeNav = 'payments';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Payments <span class="eh-page-count">(<?= count($payments) ?>)</span></h1>
        <div class="small eh-muted">Money received on deals that you closed.</div>
    </div>
    <a href="<?= e(base_url('agent/deals.php')) ?>" class="btn btn-secondary btn-sm">My Deals</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-6">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($totalReceived)) ?></div>
                <div class="eh-stat-label">Total received</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= count($dealIds) ?></div>
                <div class="eh-stat-label">Deals with payments</div>
            </div>
        </div>
    </div>
</div>

<div class="eh-card eh-card-pad">
    <?php if ($payments === []): ?>
        <p class="small eh-muted mb-0">No payments yet. Payments appear when a client pays on one of your deals.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>#</th><th>Property</th><th>Client</th><th>Deal</th><th>Amount</th><th>Date</th><th>Mode</th><th>Type</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $row): ?>
                        <tr>
                            <td class="small eh-muted"><?= (int) $row['payment_id'] ?></td>
                            <td class="small fw-semibold"><?= e($row['title']) ?></td>
                            <td class="small"><?= e($row['client_name']) ?></td>
                            <td class="small">
                                <a href="<?= e(base_url('deal.php?id=' . (int) $row['deal_id'])) ?>">#<?= (int) $row['deal_id'] ?></a>
                                <span class="eh-muted">(<?= e(money($row['deal_amount'])) ?>)</span>
                            </td>
                            <td class="small eh-price"><?= e(money($row['amount'])) ?></td>
                            <td class="small"><?= e(date('d M Y', strtotime((string) $row['payment_date']))) ?></td>
                            <td class="small"><?= e($row['mode']) ?></td>
                            <td><span class="eh-badge eh-badge-primary"><?= e($row['payment_type']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
