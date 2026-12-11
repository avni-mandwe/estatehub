<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

http_response_code(403);

$user         = current_user();
$requestedUrl = (string) ($_SERVER['REQUEST_URI'] ?? '');
$pageTitle    = '403 Access Denied';
$activeNav    = '';

require_once __DIR__ . '/includes/header.php';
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
                <?= $user !== null
                    ? 'Your role (' . e($user['role']) . ') cannot open this page.'
                    : 'Please sign in to open this page.' ?>
            </p>

            <?php if ($requestedUrl !== ''): ?>
                <p class="small eh-muted mb-3">You asked for:</p>
                <p class="eh-panel small mb-4" style="word-break: break-all;"><?= e($requestedUrl) ?></p>
            <?php endif; ?>

            <div class="d-flex flex-wrap justify-content-center gap-2 mb-3">
                <?php if ($user !== null): ?>
                    <a href="<?= e(role_dashboard_url((string) $user['role'])) ?>" class="btn btn-primary">
                        Go to my dashboard
                    </a>
                <?php else: ?>
                    <a href="<?= e(base_url('index.php')) ?>" class="btn btn-primary">Back to Home</a>
                <?php endif; ?>
                <a href="<?= e(base_url('search.php')) ?>" class="btn btn-secondary">Search properties</a>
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

<?php require_once __DIR__ . '/includes/footer.php'; ?>
