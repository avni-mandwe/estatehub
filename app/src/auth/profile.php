<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db_errors.php';

$user = require_login();

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$userId = (int) $user['user_id'];

$stmt = $pdo->prepare(
    'SELECT u.user_id, u.name, u.email, u.phone, u.role, u.created_at,
            o.owner_id, o.address,
            a.agent_id, a.license_no, a.agency_name, a.commission_rate,
            c.client_id, c.preferred_budget
       FROM users u
       LEFT JOIN owners  o ON o.user_id = u.user_id
       LEFT JOIN agents  a ON a.user_id = u.user_id
       LEFT JOIN clients c ON c.user_id = u.user_id
      WHERE u.user_id = ?
      LIMIT 1'
);
$stmt->execute([$userId]);
$profile = $stmt->fetch();

if ($profile === false) {
    redirect('auth/logout.php');
}

$errors = [];
$success = '';

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'details') {
        $name  = trim((string) ($_POST['name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));

        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Enter a name of 1 to 100 characters.';
        }
        if ($phone !== '' && !preg_match('/^[0-9]{10}$/', $phone)) {
            $errors[] = 'Phone must be 10 digits, or leave it blank.';
        }

        if ($errors === []) {
            try {
                $pdo->prepare('UPDATE users SET name = ?, phone = ? WHERE user_id = ?')
                    ->execute([$name, $phone !== '' ? $phone : null, $userId]);
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['phone'] = $phone;
                $profile['name'] = $name;
                $profile['phone'] = $phone;
                $user['name'] = $name;
                $success = 'Your profile was updated.';
            } catch (PDOException $e) {
                $errors[] = friendly_db_error($e);
            }
        }
    } elseif ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $hashStmt = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = ? LIMIT 1');
        $hashStmt->execute([$userId]);
        $hash = (string) $hashStmt->fetchColumn();

        if ($current === '' || !password_verify($current, $hash)) {
            $errors[] = 'Your current password is not correct.';
        }
        if (strlen($new) < 8) {
            $errors[] = 'The new password must have at least 8 characters.';
        }
        if ($new !== $confirm) {
            $errors[] = 'The new passwords do not match.';
        }

        if ($errors === []) {
            try {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
                $success = 'Your password was changed.';
            } catch (PDOException $e) {
                $errors[] = friendly_db_error($e);
            }
        }
    }
}

// Role-specific summary.
$summary = [];
if ($profile['role'] === 'Owner') {
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM properties WHERE owner_id = ?');
    $countStmt->execute([(int) $profile['owner_id']]);
    $summary[] = ['label' => 'Properties', 'value' => (string) (int) $countStmt->fetchColumn()];
    $summary[] = ['label' => 'Address', 'value' => (string) ($profile['address'] ?? 'Not set')];
} elseif ($profile['role'] === 'Agent') {
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM properties WHERE agent_id = ?');
    $countStmt->execute([(int) $profile['agent_id']]);
    $summary[] = ['label' => 'Assigned properties', 'value' => (string) (int) $countStmt->fetchColumn()];
    $summary[] = ['label' => 'Licence', 'value' => (string) ($profile['license_no'] ?? 'Not set')];
    $summary[] = ['label' => 'Agency', 'value' => (string) ($profile['agency_name'] ?? 'Not set')];
    $summary[] = ['label' => 'Commission rate', 'value' => rtrim(rtrim(number_format((float) $profile['commission_rate'], 2, '.', ''), '0'), '.') . '%'];
} elseif ($profile['role'] === 'Client') {
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM deals WHERE client_id = ?');
    $countStmt->execute([(int) $profile['client_id']]);
    $summary[] = ['label' => 'Deals', 'value' => (string) (int) $countStmt->fetchColumn()];
    $summary[] = ['label' => 'Preferred budget', 'value' => money($profile['preferred_budget'])];
} else {
    $summary[] = ['label' => 'Access', 'value' => 'Full platform access'];
}

$pageTitle = 'My Profile';
$activeNav = '';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">My Profile</h1>
        <div class="small eh-muted">Your account details and sign-in settings.</div>
    </div>
    <a href="<?= e(role_dashboard_url((string) $profile['role'])) ?>" class="btn btn-secondary btn-sm">My Dashboard</a>
</div>

<?php foreach ($errors as $error): ?>
    <div class="alert alert-danger border-0 rounded-4 small" role="alert"
         style="background-color: var(--eh-danger-soft); color: var(--eh-danger);"><?= e($error) ?></div>
<?php endforeach; ?>
<?php if ($success !== ''): ?>
    <div class="alert alert-success border-0 rounded-4 small" role="status"
         style="background-color: var(--eh-success-soft); color: var(--eh-success);"><?= e($success) ?></div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="eh-card eh-card-pad h-100">
            <div class="d-flex align-items-center gap-3 mb-3">
                <span class="eh-avatar" style="width: 52px; height: 52px; font-size: 1rem;">
                    <?= e(strtoupper(mb_substr((string) $profile['name'], 0, 1))) ?>
                </span>
                <div>
                    <h2 class="h6 fw-semibold mb-0"><?= e($profile['name']) ?></h2>
                    <div class="small eh-muted"><?= e($profile['email']) ?></div>
                </div>
            </div>

            <div class="d-flex justify-content-between small py-2" style="border-bottom: 1px solid var(--eh-border);">
                <span class="eh-muted">Role</span>
                <span class="eh-badge <?= e(status_badge_class($profile['role'])) ?>"><?= e($profile['role']) ?></span>
            </div>
            <div class="d-flex justify-content-between small py-2" style="border-bottom: 1px solid var(--eh-border);">
                <span class="eh-muted">Phone</span>
                <span class="fw-semibold"><?= e($profile['phone'] !== null && $profile['phone'] !== '' ? $profile['phone'] : 'Not set') ?></span>
            </div>
            <div class="d-flex justify-content-between small py-2" style="border-bottom: 1px solid var(--eh-border);">
                <span class="eh-muted">Joined</span>
                <span class="fw-semibold"><?= e(date('d M Y', strtotime((string) $profile['created_at']))) ?></span>
            </div>
            <?php foreach ($summary as $item): ?>
                <div class="d-flex justify-content-between small py-2" style="border-bottom: 1px solid var(--eh-border);">
                    <span class="eh-muted"><?= e($item['label']) ?></span>
                    <span class="fw-semibold text-end"><?= e($item['value']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-1">Account Details</h2>
            <p class="small eh-muted mb-3">Change your display name or contact number.</p>

            <form method="POST" action="<?= e(base_url('auth/profile.php')) ?>" class="row g-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="details">
                <div class="col-sm-6">
                    <label class="form-label" for="name">Full name</label>
                    <input type="text" class="form-control" id="name" name="name" maxlength="100" required
                           value="<?= e($profile['name']) ?>">
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="phone">Phone</label>
                    <input type="tel" class="form-control" id="phone" name="phone" maxlength="10"
                           pattern="[0-9]{10}" placeholder="10 digits"
                           value="<?= e($profile['phone'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label" for="email">Email (cannot be changed)</label>
                    <input type="email" class="form-control" id="email" value="<?= e($profile['email']) ?>" disabled>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary btn-sm">Save Details</button>
                </div>
            </form>
        </div>

        <div class="eh-card eh-card-pad">
            <h2 class="h6 fw-semibold mb-1">Change Password</h2>
            <p class="small eh-muted mb-3">Use at least 8 characters.</p>

            <form method="POST" action="<?= e(base_url('auth/profile.php')) ?>" class="row g-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password">
                <div class="col-12">
                    <label class="form-label" for="current_password">Current password</label>
                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="new_password">New password</label>
                    <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="confirm_password">Confirm new password</label>
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="8" required>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-secondary btn-sm">Change Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
