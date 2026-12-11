<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

if (current_user() !== null) {
    redirect(role_dashboard_url((string) current_user()['role']));
}

$email = strtolower(trim((string) ($_GET['email'] ?? '')));
$next  = trim((string) ($_GET['next'] ?? ''));
$error = '';

if (is_post()) {
    require_csrf();

    // Simple failed-login limit: 5 tries, then a 10 minute pause.
    $failCount = (int) ($_SESSION['_login_fail_count'] ?? 0);
    $failTime  = (int) ($_SESSION['_login_fail_time'] ?? 0);
    $lockedOut = $failCount >= 5 && (time() - $failTime) < 600;

    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $next     = trim((string) ($_POST['next'] ?? ''));

    if ($lockedOut) {
        $error = 'Too many failed sign-in attempts. Please wait 10 minutes and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Please enter both a valid email address and your password.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT user_id, name, email, password_hash, phone, role
               FROM users
              WHERE email = ?
              LIMIT 1'
        );
        $stmt->execute([$email]);
        $userRow = $stmt->fetch();

        if ($userRow && password_verify($password, (string) $userRow['password_hash'])) {
            unset($_SESSION['_login_fail_count'], $_SESSION['_login_fail_time']);
            $sessionUser = establish_user_session($userRow, $pdo);
            flash('success', 'Welcome back, ' . $sessionUser['name'] . '.');

            // Only honour safe relative paths for ?next=
            if ($next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//')) {
                redirect($next);
            }

            redirect(role_dashboard_url($sessionUser['role']));
        } else {
            $_SESSION['_login_fail_count'] = $failCount + 1;
            $_SESSION['_login_fail_time']  = time();
            $error = 'Invalid email or password.';
        }
    }
}

$pageTitle = 'Sign In';
$activeNav = '';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center py-4">
    <div class="col-md-7 col-lg-5">
        <div class="eh-card eh-card-pad p-4">
            <div class="mb-4">
                <span class="eh-badge eh-badge-primary mb-2">Role Portal Access</span>
                <h1 class="h4 fw-semibold mb-1">Sign in to EstateHub</h1>
                <p class="small eh-muted mb-0">
                    Access your Admin, Agent, Owner, or Client portal.
                </p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger border-0 rounded-4 small" role="alert"
                     style="background-color: var(--eh-danger-soft); color: var(--eh-danger);">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(base_url('auth/login.php')) ?>" novalidate>
                <?= csrf_field() . "\n" ?>
                <?php if ($next !== ''): ?>
                    <input type="hidden" name="next" value="<?= e($next) ?>">
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label" for="loginEmail">Email Address</label>
                    <input type="email" id="loginEmail" name="email" class="form-control" required
                           value="<?= e($email) ?>" placeholder="name@estatehub.test" autofocus>
                </div>

                <div class="mb-4">
                    <label class="form-label" for="loginPassword">Password</label>
                    <input type="password" id="loginPassword" name="password" class="form-control" required
                           placeholder="Enter your password">
                </div>

                <button type="submit" class="btn btn-primary w-100 mb-3">Sign In</button>

                <div class="text-center small eh-muted">
                    New to EstateHub? <a href="<?= e(base_url('auth/register.php')) ?>" class="fw-medium">Create an account</a>
                </div>
            </form>

            <div class="eh-panel mt-4">
                <div class="small fw-semibold mb-2">Seeded Test Accounts (Password: <code>Password@123</code>)</div>
                <div class="row g-1 small eh-muted">
                    <div class="col-6"><code>admin@estatehub.test</code> (Admin)</div>
                    <div class="col-6"><code>agent1@estatehub.test</code> (Agent)</div>
                    <div class="col-6"><code>owner1@estatehub.test</code> (Owner)</div>
                    <div class="col-6"><code>client1@estatehub.test</code> (Client)</div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
