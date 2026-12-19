<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db_errors.php';

$user = require_login();
$role = (string) $user['role'];

/** @var PDO $pdo */
$pdo = require __DIR__ . '/config/db.php';

$dealId = max(0, (int) ($_GET['id'] ?? 0));
$isPrint = isset($_GET['print']);

$stmt = $pdo->prepare(
    'SELECT d.*, p.title, p.status AS property_status, p.listing_type,
            l.locality_name, c.city_name,
            cu.name AS client_name, cu.email AS client_email,
            au.name AS agent_name,
            o.owner_id, ou.name AS owner_name
       FROM deals d
       JOIN properties p ON p.property_id = d.property_id
       JOIN localities l ON l.locality_id = p.locality_id
       JOIN pincodes pc  ON pc.pincode = l.pincode
       JOIN cities c     ON c.city_id = pc.city_id
       JOIN clients cl   ON cl.client_id = d.client_id
       JOIN users cu     ON cu.user_id = cl.user_id
       JOIN agents a     ON a.agent_id = d.agent_id
       JOIN users au     ON au.user_id = a.user_id
       JOIN owners o     ON o.owner_id = p.owner_id
       JOIN users ou     ON ou.user_id = o.user_id
      WHERE d.deal_id = ? LIMIT 1'
);
$stmt->execute([$dealId]);
$deal = $stmt->fetch();

$canView = $deal !== false && (
    $role === 'Admin'
    || ($role === 'Agent' && (int) $deal['agent_id'] === (int) ($user['agent_id'] ?? 0))
    || ($role === 'Client' && (int) $deal['client_id'] === (int) ($user['client_id'] ?? 0))
    || ($role === 'Owner' && (int) $deal['owner_id'] === (int) ($user['owner_id'] ?? 0))
);

if (!$canView) {
    http_response_code(404);
    $pageTitle = 'Deal Not Found';
    $activeNav = 'dashboard';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="eh-empty-state">
        <h1 class="h6 fw-semibold mb-1">Deal Not Found</h1>
        <p class="small eh-muted mb-3">This deal does not exist, or it is not yours to view.</p>
        <a href="<?= e(role_dashboard_url($role)) ?>" class="btn btn-primary btn-sm">Back to Dashboard</a>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$canManage = $role === 'Admin'
    || ($role === 'Agent' && (int) $deal['agent_id'] === (int) ($user['agent_id'] ?? 0));

$modes     = ['Cash', 'UPI', 'Bank Transfer', 'Cheque', 'Card'];
$payTypes  = ['Booking', 'Instalment', 'Final', 'Rent'];
$pageError = '';

if (is_post() && $canManage) {
    require_csrf();
    $amount = trim((string) ($_POST['amount'] ?? ''));
    $mode   = (string) ($_POST['mode'] ?? '');
    $type   = (string) ($_POST['payment_type'] ?? '');

    if (!is_numeric($amount) || (float) $amount <= 0) {
        $pageError = 'Enter a payment amount greater than 0.';
    } elseif (!in_array($mode, $modes, true) || !in_array($type, $payTypes, true)) {
        $pageError = 'Choose a valid payment mode and type.';
    } else {
        try {
            // Plain INSERT: trg_payment_limit blocks overpayment.
            $ins = $pdo->prepare(
                'INSERT INTO payments (deal_id, amount, payment_date, mode, payment_type) VALUES (?, ?, ?, ?, ?)'
            );
            $ins->execute([$dealId, (float) $amount, date('Y-m-d'), $mode, $type]);
            flash('success', 'Payment recorded.');
            redirect(base_url('deal.php?id=' . $dealId));
        } catch (PDOException $e) {
            $pageError = friendly_db_error($e);
        }
    }
}

$payStmt = $pdo->prepare('SELECT * FROM payments WHERE deal_id = ? ORDER BY payment_date ASC, payment_id ASC');
$payStmt->execute([$dealId]);
$payments = $payStmt->fetchAll();

$paid = 0.0;
foreach ($payments as $payment) {
    $paid += (float) $payment['amount'];
}
$balance = (float) $deal['deal_amount'] - $paid;

$commStmt = $pdo->prepare(
    'SELECT amount, rate_applied, paid_status, paid_on, payment_ref
       FROM commissions WHERE deal_id = ? LIMIT 1'
);
$commStmt->execute([$dealId]);
$commission = $commStmt->fetch();

$payoutStmt = $pdo->prepare(
    'SELECT gross_amount, commission_amount, net_amount, status, paid_on
       FROM owner_payouts WHERE deal_id = ? LIMIT 1'
);
$payoutStmt->execute([$dealId]);
$payout = $payoutStmt->fetch();

$pageTitle = 'Deal #' . $dealId;
$activeNav = $role === 'Client' ? 'deals' : ($role === 'Owner' ? 'deals' : 'deals');
require_once __DIR__ . '/includes/header.php';
?>

<div class="eh-page-header<?= $isPrint ? ' eh-no-print' : '' ?>">
    <div>
        <h1 class="eh-page-title">Deal #<?= $dealId ?></h1>
        <div class="small eh-muted"><?= e($deal['title']) ?> &middot; <?= e($deal['locality_name'] . ', ' . $deal['city_name']) ?></div>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-secondary btn-sm" onclick="window.print()">Print receipt</button>
        <a href="<?= e(base_url('deal.php?id=' . $dealId . '&print=1')) ?>" class="btn btn-outline-primary btn-sm">Receipt view</a>
    </div>
</div>

<?php if ($pageError !== ''): ?>
    <div class="alert alert-danger eh-card-pad mb-3 small"><?= e($pageError) ?></div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-1">Money flow</h2>
            <p class="small eh-muted mb-3">The owner pays the commission out of the sale proceeds.</p>

            <div class="eh-money-flow">
                <div class="eh-flow-card">
                    <div class="eh-flow-label">Client</div>
                    <div class="eh-flow-value"><?= e(money($deal['deal_amount'])) ?></div>
                    <div class="small eh-muted">Paid <?= e(money($paid)) ?></div>
                </div>
                <span class="eh-flow-arrow" aria-hidden="true">&rarr;</span>
                <div class="eh-flow-card">
                    <div class="eh-flow-label">Agency</div>
                    <div class="eh-flow-value">
                        <?= $commission && $commission['rate_applied'] !== null
                            ? e(rtrim(rtrim(number_format((float) $commission['rate_applied'], 2, '.', ''), '0'), '.')) . '%'
                            : '—' ?>
                    </div>
                    <div class="small eh-muted">Commission rate</div>
                </div>
                <span class="eh-flow-arrow" aria-hidden="true">&rarr;</span>
                <div class="eh-flow-card is-accent">
                    <div class="eh-flow-label">Agent commission</div>
                    <div class="eh-flow-value"><?= $commission ? e(money($commission['amount'])) : '—' ?></div>
                    <?php if ($commission): ?>
                        <span class="eh-badge <?= e(status_badge_class((string) $commission['paid_status'])) ?>"><?= e($commission['paid_status']) ?></span>
                    <?php endif; ?>
                </div>
                <span class="eh-flow-arrow" aria-hidden="true">&rarr;</span>
                <div class="eh-flow-card">
                    <div class="eh-flow-label">Owner net</div>
                    <div class="eh-flow-value"><?= $payout ? e(money($payout['net_amount'])) : '—' ?></div>
                    <?php if ($payout): ?>
                        <span class="eh-badge <?= e(status_badge_class((string) $payout['status'])) ?>"><?= e($payout['status']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-3">Deal Summary</h2>
            <div class="row g-3 small">
                <div class="col-sm-6">
                    <div class="eh-muted">Deal type</div>
                    <div class="fw-semibold"><?= e($deal['deal_type']) ?></div>
                </div>
                <div class="col-sm-6">
                    <div class="eh-muted">Deal date</div>
                    <div class="fw-semibold"><?= e(date('d M Y', strtotime((string) $deal['deal_date']))) ?></div>
                </div>
                <div class="col-sm-6">
                    <div class="eh-muted">Client</div>
                    <div class="fw-semibold"><?= e($deal['client_name']) ?></div>
                </div>
                <div class="col-sm-6">
                    <div class="eh-muted">Agent</div>
                    <div class="fw-semibold"><?= e($deal['agent_name']) ?></div>
                </div>
                <div class="col-sm-6">
                    <div class="eh-muted">Owner</div>
                    <div class="fw-semibold"><?= e($deal['owner_name']) ?></div>
                </div>
                <div class="col-sm-6">
                    <div class="eh-muted">Property status</div>
                    <?= status_badge((string) $deal['property_status']) ?>
                </div>
                <div class="col-sm-6">
                    <div class="eh-muted">Deal status</div>
                    <span class="eh-badge <?= e(status_badge_class((string) $deal['status'])) ?>"><?= e($deal['status']) ?></span>
                </div>
                <div class="col-sm-6">
                    <div class="eh-muted">Commission</div>
                    <div class="fw-semibold">
                        <?php if ($commission): ?>
                            <?= e(money($commission['amount'])) ?>
                            <span class="eh-badge <?= e(status_badge_class((string) $commission['paid_status'])) ?>"><?= e($commission['paid_status']) ?></span>
                        <?php else: ?>
                            <span class="eh-muted">None</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <hr>

            <div class="row g-3 small">
                <div class="col-4">
                    <div class="eh-muted">Deal amount</div>
                    <div class="eh-price"><?= e(money($deal['deal_amount'])) ?></div>
                </div>
                <div class="col-4">
                    <div class="eh-muted">Total paid</div>
                    <div class="eh-price"><?= e(money($paid)) ?></div>
                </div>
                <div class="col-4">
                    <div class="eh-muted">Balance</div>
                    <div class="eh-price"><?= e(money($balance)) ?></div>
                </div>
            </div>
        </div>

        <div class="eh-card eh-card-pad">
            <h2 class="h6 fw-semibold mb-3">Payment History</h2>
            <?php if ($payments === []): ?>
                <p class="small eh-muted mb-0">No payments recorded yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr class="small eh-muted"><th>Date</th><th>Type</th><th>Mode</th><th class="text-end">Amount</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td class="small"><?= e(date('d M Y', strtotime((string) $payment['payment_date']))) ?></td>
                                    <td class="small"><?= e($payment['payment_type']) ?></td>
                                    <td class="small"><?= e($payment['mode']) ?></td>
                                    <td class="small text-end fw-semibold"><?= e(money($payment['amount'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canManage && !$isPrint): ?>
        <div class="col-lg-5 eh-no-print">
            <div class="eh-card eh-card-pad">
                <h2 class="h6 fw-semibold mb-1">Add a Payment</h2>
                <p class="small eh-muted mb-3">A payment can never make the total paid larger than the deal amount.</p>

                <form method="POST" action="<?= e(base_url('deal.php?id=' . $dealId)) ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label" for="amount">Amount (INR)</label>
                        <input type="number" class="form-control" id="amount" name="amount" min="1" step="0.01"
                               max="<?= e((string) max(0, $balance)) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="mode">Mode</label>
                        <select class="form-select" id="mode" name="mode">
                            <?php foreach ($modes as $mode): ?>
                                <option value="<?= e($mode) ?>"><?= e($mode) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="payment_type">Type</label>
                        <select class="form-select" id="payment_type" name="payment_type">
                            <?php foreach ($payTypes as $type): ?>
                                <option value="<?= e($type) ?>"<?= $type === 'Instalment' ? ' selected' : '' ?>><?= e($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Record Payment</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($isPrint): ?>
    <script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
