<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db_errors.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$pageUrl = base_url('admin/commissions.php');

if (is_post()) {
    require_csrf();
    $commissionId = max(0, (int) ($_POST['commission_id'] ?? 0));
    if ($commissionId > 0 && ($_POST['action'] ?? '') === 'mark_paid') {
        try {
            $stmt = $pdo->prepare("UPDATE commissions SET paid_status = 'Paid' WHERE commission_id = ? AND paid_status = 'Pending'");
            $stmt->execute([$commissionId]);
            flash($stmt->rowCount() > 0 ? 'success' : 'warning',
                $stmt->rowCount() > 0 ? 'Commission marked as Paid.' : 'That commission was already paid.');
        } catch (PDOException $e) {
            flash('danger', friendly_db_error($e));
        }
    }
    redirect($pageUrl);
}

$stmt = $pdo->query(
    'SELECT cm.commission_id, cm.amount, cm.paid_status, cm.created_at, cm.deal_id,
            d.deal_amount, d.deal_type, p.title,
            u.name AS agent_name, a.commission_rate
       FROM commissions cm
       JOIN deals d       ON d.deal_id = cm.deal_id
       JOIN properties p  ON p.property_id = d.property_id
       JOIN agents a      ON a.agent_id = cm.agent_id
       JOIN users u       ON u.user_id = a.user_id
      ORDER BY cm.paid_status ASC, cm.commission_id DESC'
);
$commissions = $stmt->fetchAll();

$pending = 0.0;
$paidTotal = 0.0;
foreach ($commissions as $row) {
    if ($row['paid_status'] === 'Paid') {
        $paidTotal += (float) $row['amount'];
    } else {
        $pending += (float) $row['amount'];
    }
}

$pageTitle = 'Commissions';
$activeNav = 'masters';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Commissions <span class="eh-page-count">(<?= count($commissions) ?>)</span></h1>
        <div class="small eh-muted">Snapshot of agent rate × deal amount at deal time.</div>
    </div>
    <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<div class="row g-3 mb-3">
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
                <div class="eh-stat-value"><?= e(money($paidTotal)) ?></div>
                <div class="eh-stat-label">Paid out</div>
            </div>
        </div>
    </div>
</div>

<div class="eh-card eh-card-pad">
    <?php if ($commissions === []): ?>
        <p class="small eh-muted mb-0">No commissions yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>Deal</th><th>Property</th><th>Agent</th><th>Rate</th><th>Amount</th><th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($commissions as $row): ?>
                        <tr>
                            <td class="small"><a href="<?= e(base_url('deal.php?id=' . (int) $row['deal_id'])) ?>">#<?= (int) $row['deal_id'] ?></a></td>
                            <td class="small fw-semibold"><?= e($row['title']) ?></td>
                            <td class="small"><?= e($row['agent_name']) ?></td>
                            <td class="small"><?= e(rtrim(rtrim(number_format((float) $row['commission_rate'], 2, '.', ''), '0'), '.')) ?>%</td>
                            <td class="small eh-price"><?= e(money($row['amount'])) ?></td>
                            <td><span class="eh-badge <?= e(status_badge_class($row['paid_status'])) ?>"><?= e($row['paid_status']) ?></span></td>
                            <td class="text-end">
                                <?php if ($row['paid_status'] === 'Pending'): ?>
                                    <form method="POST" action="<?= e($pageUrl) ?>" class="m-0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="mark_paid">
                                        <input type="hidden" name="commission_id" value="<?= (int) $row['commission_id'] ?>">
                                        <button type="submit" class="btn btn-primary btn-sm">Mark Paid</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
