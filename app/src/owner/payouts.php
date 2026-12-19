<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Owner');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$ownerId = (int) ($user['owner_id'] ?? 0);
$isPrint = isset($_GET['print']);

$stmt = $pdo->prepare(
    'SELECT op.payout_id, op.gross_amount, op.commission_amount, op.net_amount,
            op.status, op.paid_on,
            d.deal_id, d.deal_date, d.deal_type,
            p.title, cu.name AS client_name, au.name AS agent_name,
            cm.rate_applied
       FROM owner_payouts op
       JOIN deals d      ON d.deal_id = op.deal_id
       JOIN properties p ON p.property_id = d.property_id
       JOIN clients cl   ON cl.client_id = d.client_id
       JOIN users cu     ON cu.user_id = cl.user_id
       JOIN agents a     ON a.agent_id = d.agent_id
       JOIN users au     ON au.user_id = a.user_id
       LEFT JOIN commissions cm ON cm.deal_id = d.deal_id
      WHERE op.owner_id = ?
      ORDER BY d.deal_date DESC, op.payout_id DESC'
);
$stmt->execute([$ownerId]);
$payouts = $stmt->fetchAll();

$pending = 0.0;
$paid = 0.0;
foreach ($payouts as $row) {
    if ($row['status'] === 'Paid') {
        $paid += (float) $row['net_amount'];
    } else {
        $pending += (float) $row['net_amount'];
    }
}

$pageTitle = 'Owner Payouts';
$activeNav = 'payouts';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header<?= $isPrint ? ' eh-no-print' : '' ?>">
    <div>
        <h1 class="eh-page-title">Owner Payouts <span class="eh-page-count">(<?= count($payouts) ?>)</span></h1>
        <div class="small eh-muted">Deal proceeds after the agent commission is deducted.</div>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-secondary btn-sm" onclick="window.print()">Print statement</button>
        <a href="<?= e(base_url('owner/payouts.php?print=1')) ?>" class="btn btn-outline-primary btn-sm">Print view</a>
    </div>
</div>

<div class="row g-3 mb-3<?= $isPrint ? ' eh-no-print' : '' ?>">
    <div class="col-sm-6">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($pending)) ?></div>
                <div class="eh-stat-label">Pending payout</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($paid)) ?></div>
                <div class="eh-stat-label">Paid to you</div>
            </div>
        </div>
    </div>
</div>

<div class="eh-card eh-card-pad">
    <?php if ($payouts === []): ?>
        <p class="small eh-muted mb-0">No payouts yet. A payout is created when a deal closes on your property.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>Deal</th><th>Property</th><th>Client</th><th>Agent</th><th>Rate</th>
                        <th class="text-end">Gross</th><th class="text-end">Commission</th>
                        <th class="text-end">Net</th><th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payouts as $row): ?>
                        <tr>
                            <td class="small">
                                <a href="<?= e(base_url('deal.php?id=' . (int) $row['deal_id'])) ?>">#<?= (int) $row['deal_id'] ?></a>
                                <div class="eh-muted"><?= e(date('d M Y', strtotime((string) $row['deal_date']))) ?></div>
                            </td>
                            <td class="small fw-semibold"><?= e($row['title']) ?></td>
                            <td class="small"><?= e($row['client_name']) ?></td>
                            <td class="small"><?= e($row['agent_name']) ?></td>
                            <td class="small">
                                <?= $row['rate_applied'] !== null
                                    ? e(rtrim(rtrim(number_format((float) $row['rate_applied'], 2, '.', ''), '0'), '.')) . '%'
                                    : '—' ?>
                            </td>
                            <td class="small text-end"><?= e(money($row['gross_amount'])) ?></td>
                            <td class="small text-end"><?= e(money($row['commission_amount'])) ?></td>
                            <td class="small text-end fw-semibold eh-price"><?= e(money($row['net_amount'])) ?></td>
                            <td>
                                <span class="eh-badge <?= e(status_badge_class((string) $row['status'])) ?>"><?= e($row['status']) ?></span>
                                <?php if ($row['paid_on']): ?>
                                    <div class="small eh-muted"><?= e(date('d M Y', strtotime((string) $row['paid_on']))) ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <p class="small eh-muted mb-0 mt-3">
        Statement for <?= e($user['name']) ?>. The owner pays the commission out of the deal amount.
    </p>
</div>

<?php if ($isPrint): ?>
    <script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
