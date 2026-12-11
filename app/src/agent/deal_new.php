<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db_errors.php';

$user = require_role(['Agent', 'Admin']);
$role = (string) $user['role'];

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$errors = [];
$form = [
    'property_id' => max(0, (int) ($_POST['property_id'] ?? $_GET['property_id'] ?? 0)),
    'client_id'   => max(0, (int) ($_POST['client_id'] ?? 0)),
    'deal_amount' => trim((string) ($_POST['deal_amount'] ?? '')),
    'pay_amount'  => trim((string) ($_POST['pay_amount'] ?? '')),
    'pay_mode'    => (string) ($_POST['pay_mode'] ?? 'Cash'),
    'pay_type'    => (string) ($_POST['pay_type'] ?? 'Booking'),
];

$propertySql = "SELECT p.property_id, p.title, p.listing_type, p.price, p.agent_id,
                       l.locality_name, c.city_name, t.type_name
                  FROM properties p
                  JOIN property_types t ON t.type_id = p.type_id
                  JOIN localities l ON l.locality_id = p.locality_id
                  JOIN pincodes pc  ON pc.pincode = l.pincode
                  JOIN cities c     ON c.city_id = pc.city_id
                 WHERE p.status = 'Available' AND p.agent_id IS NOT NULL";
$propertyParams = [];
if ($role === 'Agent') {
    $propertySql .= ' AND p.agent_id = ?';
    $propertyParams[] = (int) ($user['agent_id'] ?? 0);
}
$propertySql .= ' ORDER BY p.property_id DESC';

$propStmt = $pdo->prepare($propertySql);
$propStmt->execute($propertyParams);
$properties = $propStmt->fetchAll();

$selectedProperty = null;
foreach ($properties as $property) {
    if ((int) $property['property_id'] === $form['property_id']) {
        $selectedProperty = $property;
        break;
    }
}

$clients = $pdo->query(
    'SELECT cl.client_id, u.name, u.email FROM clients cl JOIN users u ON u.user_id = cl.user_id ORDER BY u.name ASC'
)->fetchAll();

$modes = ['Cash', 'UPI', 'Bank Transfer', 'Cheque', 'Card'];
$payTypes = ['Booking', 'Instalment', 'Final', 'Rent'];

if (is_post()) {
    require_csrf();

    $dealType = $selectedProperty['listing_type'] ?? '';

    if ($selectedProperty === null) {
        $errors[] = 'Choose an Available property that has an agent.';
    }
    $clientOk = false;
    foreach ($clients as $client) {
        if ((int) $client['client_id'] === $form['client_id']) {
            $clientOk = true;
            break;
        }
    }
    if (!$clientOk) {
        $errors[] = 'Choose a client.';
    }
    if (!is_numeric($form['deal_amount']) || (float) $form['deal_amount'] <= 0) {
        $errors[] = 'Deal amount must be greater than 0.';
    }
    if (!is_numeric($form['pay_amount']) || (float) $form['pay_amount'] <= 0) {
        $errors[] = 'First payment must be greater than 0.';
    } elseif (is_numeric($form['deal_amount']) && (float) $form['pay_amount'] > (float) $form['deal_amount']) {
        $errors[] = 'The first payment cannot be more than the deal amount.';
    }
    if (!in_array($form['pay_mode'], $modes, true)) {
        $errors[] = 'Choose a valid payment mode.';
    }
    if (!in_array($form['pay_type'], $payTypes, true)) {
        $errors[] = 'Choose a valid payment type.';
    }

    if ($errors === []) {
        try {
            $call = $pdo->prepare('CALL sp_close_deal(?, ?, ?, ?, ?, ?, ?, ?)');
            $call->execute([
                (int) $selectedProperty['property_id'],
                $form['client_id'],
                (int) $selectedProperty['agent_id'],
                $dealType,
                (float) $form['deal_amount'],
                (float) $form['pay_amount'],
                $form['pay_mode'],
                $form['pay_type'],
            ]);
            $call->closeCursor();

            $dealStmt = $pdo->prepare('SELECT deal_id FROM deals WHERE property_id = ? ORDER BY deal_id DESC LIMIT 1');
            $dealStmt->execute([(int) $selectedProperty['property_id']]);
            $dealId = (int) $dealStmt->fetchColumn();

            flash('success', 'Deal closed successfully.');
            redirect(base_url('deal.php?id=' . $dealId));
        } catch (PDOException $e) {
            $errors[] = friendly_db_error($e);
        }
    }
}

$pageTitle = 'Close a Deal';
$activeNav = 'deals';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Close a Deal</h1>
        <div class="small eh-muted">Creates the deal, the first payment and the commission in one transaction.</div>
    </div>
    <a href="<?= e(base_url('agent/deals.php')) ?>" class="btn btn-secondary btn-sm">All Deals</a>
</div>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger eh-card-pad mb-3">
        <ul class="mb-0 small">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($properties === []): ?>
    <div class="eh-empty-state">
        <div class="eh-empty-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
            </svg>
        </div>
        <h2 class="h6 fw-semibold mb-1">No Available Properties</h2>
        <p class="small eh-muted mb-0">You need an Available property with an assigned agent to close a deal.</p>
    </div>
<?php else: ?>
    <form method="POST" class="row g-3" novalidate>
        <?= csrf_field() ?>
        <div class="col-lg-8">
            <div class="eh-card eh-card-pad mb-3">
                <h2 class="h6 fw-semibold mb-3">Deal Details</h2>

                <div class="mb-3">
                    <label class="form-label" for="property_id">Property</label>
                    <select class="form-select" id="property_id" name="property_id" required>
                        <option value="">Choose an Available property</option>
                        <?php foreach ($properties as $property): ?>
                            <option value="<?= (int) $property['property_id'] ?>"
                                    data-type="<?= e($property['listing_type']) ?>"
                                    data-price="<?= e($property['price']) ?>"
                                    data-agent="<?= (int) $property['agent_id'] ?>"
                                    <?= (int) $form['property_id'] === (int) $property['property_id'] ? 'selected' : '' ?>>
                                <?= e($property['title'] . ' — ' . $property['locality_name'] . ', ' . $property['city_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="client_id">Client</label>
                        <select class="form-select" id="client_id" name="client_id" required>
                            <option value="">Choose a client</option>
                            <?php foreach ($clients as $client): ?>
                                <option value="<?= (int) $client['client_id'] ?>"<?= $form['client_id'] === (int) $client['client_id'] ? ' selected' : '' ?>>
                                    <?= e($client['name'] . ' (' . $client['email'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="deal_type">Deal Type</label>
                        <input type="text" class="form-control" id="deal_type" readonly
                               value="<?= e($selectedProperty['listing_type'] ?? 'Matches the property') ?>">
                        <div class="small eh-muted mt-1">Must equal the property listing type.</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="deal_amount">Deal Amount (INR)</label>
                    <input type="number" class="form-control" id="deal_amount" name="deal_amount" min="1" step="0.01" required
                           value="<?= e($form['deal_amount'] !== ''
                               ? $form['deal_amount']
                               : (string) ($selectedProperty
                                   ? ($selectedProperty['listing_type'] === 'Rent'
                                       ? (float) $selectedProperty['price'] * 11
                                       : $selectedProperty['price'])
                                   : '')) ?>">
                    <div class="small eh-muted mt-1">Rent deals use 11 months of rent. Sale deals use the full price.</div>
                </div>
            </div>

            <div class="eh-card eh-card-pad">
                <h2 class="h6 fw-semibold mb-3">First Payment</h2>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="pay_amount">Amount (INR)</label>
                        <input type="number" class="form-control" id="pay_amount" name="pay_amount" min="1" step="0.01" required
                               value="<?= e($form['pay_amount']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="pay_mode">Mode</label>
                        <select class="form-select" id="pay_mode" name="pay_mode">
                            <?php foreach ($modes as $mode): ?>
                                <option value="<?= e($mode) ?>"<?= $form['pay_mode'] === $mode ? ' selected' : '' ?>><?= e($mode) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="pay_type">Type</label>
                        <select class="form-select" id="pay_type" name="pay_type">
                            <?php foreach ($payTypes as $type): ?>
                                <option value="<?= e($type) ?>"<?= $form['pay_type'] === $type ? ' selected' : '' ?>><?= e($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="eh-card eh-card-pad">
                <button type="submit" class="btn btn-primary w-100 mb-2">Close Deal</button>
                <a href="<?= e(base_url('agent/deals.php')) ?>" class="btn btn-secondary w-100">Cancel</a>
                <div class="small eh-muted mt-3">
                    The database sets the property to Sold or Rented and creates a Pending commission automatically.
                </div>
            </div>
        </div>
    </form>

    <script>
    $(function () {
        $('#property_id').on('change', function () {
            var opt = $(this).find('option:selected');
            $('#deal_type').val(opt.data('type') || 'Matches the property');
            var price = opt.data('price');
            if (price) {
                var amount = opt.data('type') === 'Rent' ? Number(price) * 11 : price;
                $('#deal_amount').val(amount);
            }
        });
    });
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
