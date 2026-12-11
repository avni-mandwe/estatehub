<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db_errors.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

if (current_user() !== null) {
    redirect(role_dashboard_url((string) current_user()['role']));
}

$allowedRoles = ['Client', 'Owner', 'Agent'];
$errors = [];
$form = [
    'name'             => '',
    'email'            => '',
    'phone'            => '',
    'role'             => $_GET['role'] ?? 'Client',
    'address'          => '',
    'license_no'       => '',
    'agency_name'      => '',
    'preferred_budget' => '',
];

if (!in_array($form['role'], $allowedRoles, true)) {
    $form['role'] = 'Client';
}

if (is_post()) {
    require_csrf();

    $form['name']             = trim((string) ($_POST['name'] ?? ''));
    $form['email']            = strtolower(trim((string) ($_POST['email'] ?? '')));
    $form['phone']            = trim((string) ($_POST['phone'] ?? ''));
    $form['role']             = trim((string) ($_POST['role'] ?? 'Client'));
    $form['address']          = trim((string) ($_POST['address'] ?? ''));
    $form['license_no']       = trim((string) ($_POST['license_no'] ?? ''));
    $form['agency_name']      = trim((string) ($_POST['agency_name'] ?? ''));
    $form['preferred_budget'] = trim((string) ($_POST['preferred_budget'] ?? ''));

    $password        = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($form['name'] === '' || mb_strlen($form['name']) < 2 || mb_strlen($form['name']) > 100) {
        $errors[] = 'Full name must be between 2 and 100 characters.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 150) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($form['phone'] !== '' && !preg_match('/^[0-9+\-\s]{7,15}$/', $form['phone'])) {
        $errors[] = 'Phone number must be 7 to 15 digits.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }
    if (!in_array($form['role'], $allowedRoles, true)) {
        $errors[] = 'Please choose Owner, Agent, or Client.';
    }

    if ($form['role'] === 'Agent') {
        if ($form['license_no'] === '' || mb_strlen($form['license_no']) > 40) {
            $errors[] = 'RERA / Agent license number is required (max 40 characters).';
        }
        if (mb_strlen($form['agency_name']) > 100) {
            $errors[] = 'Agency name must not exceed 100 characters.';
        }
    } elseif ($form['role'] === 'Owner') {
        if (mb_strlen($form['address']) > 255) {
            $errors[] = 'Address must not exceed 255 characters.';
        }
    } elseif ($form['role'] === 'Client') {
        if ($form['preferred_budget'] !== '') {
            if (!is_numeric($form['preferred_budget']) || (float) $form['preferred_budget'] < 0) {
                $errors[] = 'Preferred budget must be zero or a positive amount.';
            }
        }
    }

    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $pdo->beginTransaction();

            $userStmt = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, phone, role)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $userStmt->execute([
                $form['name'],
                $form['email'],
                $hash,
                $form['phone'] !== '' ? $form['phone'] : null,
                $form['role'],
            ]);

            $userId = (int) $pdo->lastInsertId();

            if ($form['role'] === 'Owner') {
                $ownerStmt = $pdo->prepare(
                    'INSERT INTO owners (user_id, address) VALUES (?, ?)'
                );
                $ownerStmt->execute([
                    $userId,
                    $form['address'] !== '' ? $form['address'] : null,
                ]);
            } elseif ($form['role'] === 'Agent') {
                // Commission rate is always fixed at 2.00 on self-registration
                $agentStmt = $pdo->prepare(
                    'INSERT INTO agents (user_id, license_no, commission_rate, agency_name)
                     VALUES (?, ?, 2.00, ?)'
                );
                $agentStmt->execute([
                    $userId,
                    $form['license_no'],
                    $form['agency_name'] !== '' ? $form['agency_name'] : null,
                ]);
            } elseif ($form['role'] === 'Client') {
                $clientStmt = $pdo->prepare(
                    'INSERT INTO clients (user_id, preferred_budget) VALUES (?, ?)'
                );
                $clientStmt->execute([
                    $userId,
                    $form['preferred_budget'] !== '' ? (float) $form['preferred_budget'] : null,
                ]);
            }

            $pdo->commit();

            flash('success', 'Account created successfully! Please sign in.');
            redirect(base_url('auth/login.php?email=' . rawurlencode($form['email'])));
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = friendly_db_error($e);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Could not complete registration. Please try again.';
        }
    }
}

$pageTitle = 'Create Account';
$activeNav = '';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center py-3">
    <div class="col-md-9 col-lg-7 col-xl-6">
        <div class="eh-card eh-card-pad p-4">
            <div class="mb-4">
                <span class="eh-badge eh-badge-primary mb-2">Role-Based Registration</span>
                <h1 class="h4 fw-semibold mb-1">Create your EstateHub account</h1>
                <p class="small eh-muted mb-0">
                    Choose your role below. Your account and role profile are created together in a single database transaction.
                </p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger border-0 rounded-4 small" role="alert"
                     style="background-color: var(--eh-danger-soft); color: var(--eh-danger);">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(base_url('auth/register.php')) ?>" id="registerForm" novalidate>
                <?= csrf_field() . "\n" ?>
                <input type="hidden" name="role" id="roleHiddenInput" value="<?= e($form['role']) ?>">

                <div class="mb-3">
                    <label class="form-label d-block">Select Role</label>
                    <div class="eh-segmented w-100 justify-content-between" role="group" aria-label="Account role">
                        <?php foreach ($allowedRoles as $r): ?>
                            <button type="button"
                                    class="eh-segmented-btn flex-grow-1<?= $form['role'] === $r ? ' active' : '' ?>"
                                    data-role-btn="<?= e($r) ?>">
                                <?= e($r) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="regName">Full Name</label>
                        <input type="text" id="regName" name="name" class="form-control" required maxlength="100"
                               value="<?= e($form['name']) ?>" placeholder="e.g. Aarav Sharma">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="regPhone">Phone Number</label>
                        <input type="text" id="regPhone" name="phone" class="form-control" maxlength="15"
                               value="<?= e($form['phone']) ?>" placeholder="e.g. 9876543210">
                    </div>

                    <div class="col-12">
                        <label class="form-label" for="regEmail">Email Address</label>
                        <input type="email" id="regEmail" name="email" class="form-control" required maxlength="150"
                               value="<?= e($form['email']) ?>" placeholder="you@example.com">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="regPass">Password</label>
                        <input type="password" id="regPass" name="password" class="form-control" required minlength="8"
                               placeholder="Minimum 8 characters">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="regPass2">Confirm Password</label>
                        <input type="password" id="regPass2" name="confirm_password" class="form-control" required minlength="8"
                               placeholder="Re-enter password">
                    </div>

                    <!-- Role-specific fields -->
                    <div class="col-12" data-role-fields="Client"<?= $form['role'] === 'Client' ? '' : ' style="display:none;"' ?>>
                        <div class="eh-panel">
                            <label class="form-label" for="regBudget">Preferred Budget (INR, optional)</label>
                            <input type="number" id="regBudget" name="preferred_budget" class="form-control" min="0" step="1000"
                                   value="<?= e($form['preferred_budget']) ?>" placeholder="e.g. 6000000">
                            <div class="small eh-muted mt-1">Used to highlight matching homes in your Client dashboard.</div>
                        </div>
                    </div>

                    <div class="col-12" data-role-fields="Owner"<?= $form['role'] === 'Owner' ? '' : ' style="display:none;"' ?>>
                        <div class="eh-panel">
                            <label class="form-label" for="regAddress">Owner Address (optional)</label>
                            <input type="text" id="regAddress" name="address" class="form-control" maxlength="255"
                                   value="<?= e($form['address']) ?>" placeholder="e.g. 12 Race Course Road, Indore">
                        </div>
                    </div>

                    <div class="col-12" data-role-fields="Agent"<?= $form['role'] === 'Agent' ? '' : ' style="display:none;"' ?>>
                        <div class="eh-panel">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="regLicense">License Number <span class="text-danger">*</span></label>
                                    <input type="text" id="regLicense" name="license_no" class="form-control" maxlength="40"
                                           value="<?= e($form['license_no']) ?>" placeholder="e.g. MP-RERA-A-2045">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="regAgency">Agency Name (optional)</label>
                                    <input type="text" id="regAgency" name="agency_name" class="form-control" maxlength="100"
                                           value="<?= e($form['agency_name']) ?>" placeholder="e.g. EstateHub Realty">
                                </div>
                                <div class="col-12">
                                    <div class="small eh-muted">Default commission rate is fixed at <strong>2.00%</strong> upon registration.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 pt-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <span class="small eh-muted">
                            Already registered? <a href="<?= e(base_url('auth/login.php')) ?>" class="fw-medium">Sign in</a>
                        </span>
                        <button type="submit" class="btn btn-primary px-4">Create Account</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    var roleInput = document.getElementById('roleHiddenInput');
    var roleBtns = document.querySelectorAll('[data-role-btn]');
    var roleBlocks = document.querySelectorAll('[data-role-fields]');

    function selectRole(role) {
        roleInput.value = role;
        roleBtns.forEach(function (btn) {
            btn.classList.toggle('active', btn.getAttribute('data-role-btn') === role);
        });
        roleBlocks.forEach(function (blk) {
            blk.style.display = blk.getAttribute('data-role-fields') === role ? '' : 'none';
        });
    }

    roleBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            selectRole(btn.getAttribute('data-role-btn') || 'Client');
        });
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
