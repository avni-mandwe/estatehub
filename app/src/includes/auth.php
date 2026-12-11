<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';

if (!function_exists('current_user')) {
    function current_user(): ?array
    {
        return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
    }
}

/**
 * Return the landing dashboard URL for a given user role.
 */
function role_dashboard_url(string $role): string
{
    return match ($role) {
        'Admin'  => base_url('admin/dashboard.php'),
        'Agent'  => base_url('agent/dashboard.php'),
        'Owner'  => base_url('owner/dashboard.php'),
        'Client' => base_url('client/dashboard.php'),
        default  => base_url('index.php'),
    };
}

/**
 * Store authenticated user (plus subtype ID) in session after regenerating session ID.
 */
function establish_user_session(array $userRow, PDO $pdo): array
{
    session_regenerate_id(true);

    $role    = (string) $userRow['role'];
    $userId  = (int) $userRow['user_id'];
    $profile = [
        'user_id'   => $userId,
        'name'      => (string) $userRow['name'],
        'email'     => (string) $userRow['email'],
        'phone'     => (string) ($userRow['phone'] ?? ''),
        'role'      => $role,
        'owner_id'  => null,
        'agent_id'  => null,
        'client_id' => null,
    ];

    if ($role === 'Owner') {
        $stmt = $pdo->prepare('SELECT owner_id FROM owners WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $id = $stmt->fetchColumn();
        $profile['owner_id'] = $id !== false ? (int) $id : null;
    } elseif ($role === 'Agent') {
        $stmt = $pdo->prepare('SELECT agent_id FROM agents WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $id = $stmt->fetchColumn();
        $profile['agent_id'] = $id !== false ? (int) $id : null;
    } elseif ($role === 'Client') {
        $stmt = $pdo->prepare('SELECT client_id FROM clients WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $id = $stmt->fetchColumn();
        $profile['client_id'] = $id !== false ? (int) $id : null;
    }

    $_SESSION['user'] = $profile;
    return $profile;
}

/**
 * Require any authenticated user; redirect guests to auth/login.php.
 */
function require_login(): array
{
    $user = current_user();
    if ($user !== null) {
        return $user;
    }

    flash('warning', 'Please sign in to access this page.');

    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $loginUrl = base_url('auth/login.php');
    if ($requestUri !== '' && str_starts_with($requestUri, '/') && !str_starts_with($requestUri, '//')) {
        $loginUrl .= '?next=' . rawurlencode($requestUri);
    }

    redirect($loginUrl);
}

/**
 * Require the authenticated user to hold one of the allowed roles; render styled 403 otherwise.
 *
 * @param string|array<int, string> $allowedRoles
 */
function require_role(string|array $allowedRoles): array
{
    $user = require_login();
    $roles = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];

    if (in_array($user['role'], $roles, true)) {
        return $user;
    }

    render_forbidden_page($user, $roles);
}

/**
 * Render a styled HTTP 403 Access Denied page matching the EstateHub design system.
 *
 * @param array<string, mixed> $user
 * @param array<int, string>   $requiredRoles
 */
function render_forbidden_page(array $user, array $requiredRoles): never
{
    http_response_code(403);
    $pageTitle = '403 Access Denied';
    $activeNav = '';
    $requestedUrl = (string) ($_SERVER['REQUEST_URI'] ?? '');
    require __DIR__ . '/header.php';
    ?>
    <div class="row justify-content-center py-4">
        <div class="col-md-8 col-lg-6">
            <div class="eh-card eh-card-pad text-center py-5">
                <div class="eh-empty-icon mb-3" style="background-color: var(--eh-danger-soft); color: var(--eh-danger);">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line>
                    </svg>
                </div>
                <span class="eh-badge eh-badge-danger mb-2">HTTP 403 &middot; Forbidden</span>
                <h1 class="h4 fw-semibold mb-2">Access Denied</h1>
                <p class="small eh-muted mb-3">
                    You are currently signed in as <strong><?= e($user['role']) ?></strong> (<?= e($user['email']) ?>).
                    This page is restricted to: <strong><?= e(implode(', ', $requiredRoles)) ?></strong>.
                </p>
                <?php if ($requestedUrl !== ''): ?>
                    <p class="small eh-muted mb-3">You asked for:</p>
                    <p class="eh-panel small mb-4" style="word-break: break-all;"><?= e($requestedUrl) ?></p>
                <?php endif; ?>
                <div class="d-flex flex-wrap justify-content-center gap-2 mb-3">
                    <a href="<?= e(role_dashboard_url((string) $user['role'])) ?>" class="btn btn-primary">
                        Go to my dashboard
                    </a>
                    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-secondary">
                        Search properties
                    </a>
                </div>
                <div class="small eh-muted">
                    <a href="<?= e(base_url('auth/login.php')) ?>">Login</a>
                    <span aria-hidden="true">&middot;</span>
                    <a href="<?= e(base_url('how-it-works.php')) ?>">How it works</a>
                    <span aria-hidden="true">&middot;</span>
                    <a href="<?= e(base_url('contact.php')) ?>">Contact</a>
                </div>
            </div>
        </div>
    </div>
    <?php
    require __DIR__ . '/footer.php';
    exit;
}
