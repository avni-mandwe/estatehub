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
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'mark_paid') {
        $commissionId = max(0, (int) ($_POST['commission_id'] ?? 0));
        $paymentRef = trim((string) ($_POST['payment_ref'] ?? ''));

        if ($commissionId <= 0 || $paymentRef === '' || mb_strlen($paymentRef) > 60) {
            flash('danger', 'Enter a payment reference of 60 characters or fewer.');
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE commissions
                        SET paid_status = 'Paid', payment_ref = ?
                      WHERE commission_id = ? AND paid_status = 'Pending'"
                );
                $stmt->execute([$paymentRef, $commissionId]);
                flash($stmt->rowCount() > 0 ? 'success' : 'warning',
                    $stmt->rowCount() > 0 ? 'Commission marked as Paid.' : 'That commission was already paid.');
            } catch (PDOException $e) {
                flash('danger', friendly_db_error($e));
            }
        }
    } elseif ($action === 'release_payout') {
        $payoutId = max(0, (int) ($_POST['payout_id'] ?? 0));
        try {
            $stmt = $pdo->prepare(
                "UPDATE owner_payouts
                    SET status = 'Paid', paid_on = CURDATE()
                  WHERE payout_id = ? AND status = 'Pending'"
            );
            $stmt->execute([$payoutId]);
            flash($stmt->rowCount() > 0 ? 'success' : 'warning',
                $stmt->rowCount() > 0 ? 'Owner payout released.' : 'That payout was already released.');
        } catch (PDOException $e) {
            flash('danger', friendly_db_error($e));
        }
    }

    redirect($pageUrl);
}

$commissions = $pdo->query(
    'SELECT cm.commission_id, cm.amount, cm.rate_applied, cm.paid_status,
            cm.paid_on, cm.payment_ref, cm.created_at, cm.deal_id,
            d.deal_amount, d.deal_type, p.title,
            u.name AS agent_name, ou.name AS owner_name,
            op.payout_id, op.net_amount, op.status AS payout_status
       FROM commissions cm
       JOIN deals d       ON d.deal_id = cm.deal_id
       JOIN properties p  ON p.property_id = d.property_id
       JOIN agents a      ON a.agent_id = cm.agent_id
       JOIN users u       ON u.user_id = a.user_id
       JOIN owners o      ON o.owner_id = p.owner_id
       JOIN users ou      ON ou.user_id = o.user_id
       LEFT JOIN owner_payouts op ON op.deal_id = cm.deal_id
      ORDER BY cm.paid_status ASC, cm.commission_id DESC'
)->fetchAll();

$payouts = $pdo->query(
    'SELECT op.payout_id, op.gross_amount, op.commission_amount, op.net_amount,
            op.status, op.paid_on, d.deal_id, d.deal_date, p.title, ou.name AS owner_name
       FROM owner_payouts op
       JOIN deals d      ON d.deal_id = op.deal_id
       JOIN properties p ON p.property_id = d.property_id
       JOIN owners o     ON o.owner_id = op.owner_id
       JOIN users ou     ON ou.user_id = o.user_id
      ORDER BY op.status ASC, op.payout_id DESC'
)->fetchAll();

$totals = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN paid_status = 'Pending' THEN amount END), 0) AS pending_commission,
        COALESCE(SUM(CASE WHEN paid_status = 'Paid' THEN amount END), 0) AS paid_commission
       FROM commissions"
)->fetch();

$payoutTotals = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN status = 'Pending' THEN net_amount END), 0) AS pending_payout,
        COALESCE(SUM(CASE WHEN status = 'Paid' THEN net_amount END), 0) AS paid_payout
       FROM owner_payouts"
)->fetch();

$pageTitle = 'Commissions';
$activeNav = 'commissions';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Commissions <span class="eh-page-count">(<?= count($commissions) ?>)</span></h1>
        <div class="small eh-muted">Rate applied × deal amount at deal time. The owner pays the commission.</div>
    </div>
    <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-4">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($totals['pending_commission'])) ?></div>
                <div class="eh-stat-label">Pending commission</div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($payoutTotals['pending_payout'])) ?></div>
                <div class="eh-stat-label">Pending owner payouts</div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($totals['paid_commission'])) ?></div>
                <div class="eh-stat-label">Commission paid</div>
            </div>
        </div>
    </div>
</div>

<div class="eh-card eh-card-pad mb-3">
    <h2 class="h6 fw-semibold mb-3">Agent commissions</h2>
    <?php if ($commissions === []): ?>
        <p class="small eh-muted mb-0">No commissions yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>Deal</th><th>Property</th><th>Agent</th><th>Owner</th><th>Rate</th>
                        <th>Amount</th><th>Reference</th><th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($commissions as $row): ?>
                        <tr>
                            <td class="small"><a href="<?= e(base_url('deal.php?id=' . (int) $row['deal_id'])) ?>">#<?= (int) $row['deal_id'] ?></a></td>
                            <td class="small fw-semibold"><?= e($row['title']) ?></td>
                            <td class="small"><?= e($row['agent_name']) ?></td>
                            <td class="small"><?= e($row['owner_name']) ?></td>
                            <td class="small">
                                <?= $row['rate_applied'] !== null
                                    ? e(rtrim(rtrim(number_format((float) $row['rate_applied'], 2, '.', ''), '0'), '.')) . '%'
                                    : '—' ?>
                            </td>
                            <td class="small eh-price"><?= e(money($row['amount'])) ?></td>
                            <td class="small">
                                <?= $row['payment_ref'] !== null && $row['payment_ref'] !== '' ? e($row['payment_ref']) : '—' ?>
                                <?php if ($row['paid_on']): ?>
                                    <div class="eh-muted"><?= e(date('d M Y', strtotime((string) $row['paid_on']))) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="eh-badge <?= e(status_badge_class((string) $row['paid_status'])) ?>"><?= e($row['paid_status']) ?></span></td>
                            <td class="text-end">
                                <?php if ($row['paid_status'] === 'Pending'): ?>
                                    <form method="POST" action="<?= e($pageUrl) ?>" class="d-flex gap-2 m-0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="mark_paid">
                                        <input type="hidden" name="commission_id" value="<?= (int) $row['commission_id'] ?>">
                                        <input type="text" class="form-control form-control-sm" name="payment_ref"
                                               maxlength="60" placeholder="Reference" required style="min-width: 120px;">
                                        <button type="submit" class="btn btn-primary btn-sm" style="white-space: nowrap;">Mark Paid</button>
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

<div class="eh-card eh-card-pad">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 fw-semibold mb-0">Owner payouts</h2>
        <span class="small eh-muted">Net = gross − commission</span>
    </div>

    <?php if ($payouts === []): ?>
        <p class="small eh-muted mb-0">No owner payouts yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>Deal</th><th>Property</th><th>Owner</th><th class="text-end">Gross</th>
                        <th class="text-end">Commission</th><th class="text-end">Net</th>
                        <th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payouts as $row): ?>
                        <tr>
                            <td class="small"><a href="<?= e(base_url('deal.php?id=' . (int) $row['deal_id'])) ?>">#<?= (int) $row['deal_id'] ?></a></td>
                            <td class="small fw-semibold"><?= e($row['title']) ?></td>
                            <td class="small"><?= e($row['owner_name']) ?></td>
                            <td class="small text-end"><?= e(money($row['gross_amount'])) ?></td>
                            <td class="small text-end"><?= e(money($row['commission_amount'])) ?></td>
                            <td class="small text-end eh-price"><?= e(money($row['net_amount'])) ?></td>
                            <td>
                                <span class="eh-badge <?= e(status_badge_class((string) $row['status'])) ?>"><?= e($row['status']) ?></span>
                                <?php if ($row['paid_on']): ?>
                                    <div class="small eh-muted"><?= e(date('d M Y', strtotime((string) $row['paid_on']))) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($row['status'] === 'Pending'): ?>
                                    <form method="POST" action="<?= e($pageUrl) ?>" class="m-0"
                                          onsubmit="return confirm('Release this payout to the owner?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="release_payout">
                                        <input type="hidden" name="payout_id" value="<?= (int) $row['payout_id'] ?>">
                                        <button type="submit" class="btn btn-primary btn-sm">Release payout</button>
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
