<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db_errors.php';

$user = require_role(['Agent', 'Admin']);
$role = (string) $user['role'];

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$listUrl = base_url(strtolower($role) . '/properties.php');
$stepOneUrl = base_url('agent/property_new.php');
$errors = [];

// Step 2: reuse the shared property form with the chosen owner.
$ownerId = max(0, (int) ($_GET['owner_id'] ?? 0));
$onBehalf = (string) ($_GET['on_behalf'] ?? '') === '1';

if ($onBehalf && $ownerId > 0) {
    $check = $pdo->prepare('SELECT COUNT(*) FROM owners WHERE owner_id = ?');
    $check->execute([$ownerId]);
    if ((int) $check->fetchColumn() === 0) {
        flash('danger', 'That owner does not exist. Choose another owner.');
        redirect($stepOneUrl);
    }
    require __DIR__ . '/../includes/property_form.php';
    exit;
}

if (is_post() && ($_POST['action'] ?? '') === 'create_owner') {
    require_csrf();

    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));

    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Enter the owner name (100 characters or fewer).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $errors[] = 'Enter a valid e-mail address.';
    }
    if ($phone !== '' && (mb_strlen($phone) > 15 || !preg_match('/^[0-9+ -]+$/', $phone))) {
        $errors[] = 'Enter a valid phone number (15 characters or fewer).';
    }
    if (mb_strlen($address) > 255) {
        $errors[] = 'Address must be 255 characters or fewer.';
    }

    if ($errors === []) {
        $emailCheck = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $emailCheck->execute([$email]);
        if ((int) $emailCheck->fetchColumn() > 0) {
            $errors[] = 'That e-mail address is already registered.';
        }
    }

    if ($errors === []) {
        $password = bin2hex(random_bytes(5));
        try {
            $pdo->beginTransaction();

            $insUser = $pdo->prepare(
                "INSERT INTO users (name, email, password_hash, phone, role)
                 VALUES (?, ?, ?, ?, 'Owner')"
            );
            $insUser->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone !== '' ? $phone : null]);
            $newUserId = (int) $pdo->lastInsertId();

            $insOwner = $pdo->prepare('INSERT INTO owners (user_id, address) VALUES (?, ?)');
            $insOwner->execute([$newUserId, $address !== '' ? $address : null]);
            $newOwnerId = (int) $pdo->lastInsertId();

            $pdo->commit();

            $_SESSION['_on_behalf_credentials'] = [
                'owner_id' => $newOwnerId,
                'email'    => $email,
                'password' => $password,
            ];

            flash('success', 'Owner account created. Add the property details next.');
            redirect($stepOneUrl . '?owner_id=' . $newOwnerId . '&on_behalf=1');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e instanceof PDOException
                ? friendly_db_error($e)
                : 'The owner account could not be created. Please try again.';
        }
    }
}

$recentOwners = $pdo->query(
    'SELECT o.owner_id, u.name, u.email, u.phone, o.address
       FROM owners o JOIN users u ON u.user_id = o.user_id
      ORDER BY o.owner_id DESC LIMIT 6'
)->fetchAll();

$pageTitle = 'List a Property for an Owner';
$activeNav = 'properties';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">List a Property for an Owner</h1>
        <div class="small eh-muted">Step 1 of 2: choose the owner. Step 2 opens the property form.</div>
    </div>
    <a href="<?= e($listUrl) ?>" class="btn btn-secondary btn-sm">Back to My Properties</a>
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

<div class="row g-3">
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <span class="eh-badge eh-badge-primary mb-2">Step 1 · Option A</span>
            <h2 class="h6 fw-semibold mb-1">Choose an existing owner</h2>
            <p class="small eh-muted mb-3">Search by name, e-mail or phone. Select the owner to continue.</p>

            <label class="form-label" for="ownerSearch">Search owners</label>
            <input type="search" class="form-control mb-3" id="ownerSearch" placeholder="Name, e-mail or phone" autocomplete="off">

            <div id="ownerResults" class="d-flex flex-column gap-2">
                <?php foreach ($recentOwners as $owner): ?>
                    <div class="eh-panel p-2 d-flex align-items-center justify-content-between gap-2">
                        <div class="min-w-0">
                            <div class="small fw-semibold"><?= e($owner['name']) ?></div>
                            <div class="small eh-muted text-truncate"><?= e($owner['email']) ?><?= $owner['phone'] ? ' · ' . e($owner['phone']) : '' ?></div>
                        </div>
                        <a href="<?= e($stepOneUrl . '?owner_id=' . (int) $owner['owner_id'] . '&on_behalf=1') ?>"
                           class="btn btn-primary btn-sm flex-shrink-0">Select</a>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="small eh-muted mt-2">Showing recent owners. Type to search all owners.</div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <span class="eh-badge eh-badge-primary mb-2">Step 1 · Option B</span>
            <h2 class="h6 fw-semibold mb-1">Register a new owner</h2>
            <p class="small eh-muted mb-3">The account is created now. A one-time password is shown on the next screen.</p>

            <form method="POST" action="<?= e($stepOneUrl) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_owner">

                <div class="mb-3">
                    <label class="form-label" for="ownerName">Name</label>
                    <input type="text" class="form-control" id="ownerName" name="name" maxlength="100" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="ownerEmail">E-mail</label>
                    <input type="email" class="form-control" id="ownerEmail" name="email" maxlength="150" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="ownerPhone">Phone</label>
                    <input type="text" class="form-control" id="ownerPhone" name="phone" maxlength="15" placeholder="Optional">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="ownerAddress">Address</label>
                    <textarea class="form-control" id="ownerAddress" name="address" rows="2" maxlength="255" placeholder="Optional"></textarea>
                </div>
                <button type="submit" class="btn btn-primary w-100">Create owner and continue</button>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    var input = document.getElementById('ownerSearch');
    var box = document.getElementById('ownerResults');
    var api = <?= json_encode(base_url('api/owner_search.php')) ?>;
    var selectBase = <?= json_encode($stepOneUrl . '?on_behalf=1&owner_id=') ?>;
    var timer = null;

    function render(items) {
        box.innerHTML = '';
        if (!items.length) {
            var empty = document.createElement('div');
            empty.className = 'small eh-muted';
            empty.textContent = 'No owners match that search.';
            box.appendChild(empty);
            return;
        }
        items.forEach(function (item) {
            var row = document.createElement('div');
            row.className = 'eh-panel p-2 d-flex align-items-center justify-content-between gap-2';

            var text = document.createElement('div');
            text.className = 'min-w-0';
            var name = document.createElement('div');
            name.className = 'small fw-semibold';
            name.textContent = item.name;
            var meta = document.createElement('div');
            meta.className = 'small eh-muted text-truncate';
            meta.textContent = item.email + (item.phone ? ' · ' + item.phone : '');
            text.appendChild(name);
            text.appendChild(meta);

            var link = document.createElement('a');
            link.className = 'btn btn-primary btn-sm flex-shrink-0';
            link.textContent = 'Select';
            link.href = selectBase + encodeURIComponent(item.owner_id);

            row.appendChild(text);
            row.appendChild(link);
            box.appendChild(row);
        });
    }

    function search() {
        var q = input.value.trim();
        if (q.length < 2) { return; }
        fetch(api + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) { if (data && data.ok) { render(data.items || []); } })
            .catch(function () {});
    }

    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(search, 250);
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
