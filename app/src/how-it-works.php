<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/config/db.php';

$user      = current_user();
$pageTitle = 'How it works';
$activeNav = 'how';

$stats = [
    'listings' => (int) $pdo->query('SELECT COUNT(*) FROM v_available_properties')->fetchColumn(),
    'cities'   => (int) $pdo->query('SELECT COUNT(*) FROM cities')->fetchColumn(),
    'agents'   => (int) $pdo->query('SELECT COUNT(*) FROM agents')->fetchColumn(),
    'deals'    => (int) $pdo->query("SELECT COUNT(*) FROM deals WHERE status IN ('Active', 'Completed')")->fetchColumn(),
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">How EstateHub Works</h1>
        <div class="small eh-muted">One connected workflow for owners, admins, agents and clients.</div>
    </div>
    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Browse Properties</a>
</div>

<section class="eh-hero-card mb-4">
    <div class="row g-4 align-items-center">
        <div class="col-lg-7">
            <span class="eh-hero-eyebrow">Verified Real Estate Platform</span>
            <h2 class="eh-hero-title">From a property listing to a signed deal, in four clear steps.</h2>
            <p class="eh-hero-subtitle mb-0">
                EstateHub keeps every role in one place. Owners list properties, admins approve them,
                clients search and book visits, and agents close the deal. The database enforces the rules.
            </p>
        </div>
        <div class="col-lg-5">
            <div class="row g-3">
                <div class="col-6">
                    <div class="eh-stat-card">
                        <div>
                            <div class="eh-stat-value"><?= $stats['listings'] ?></div>
                            <div class="eh-stat-label">Available listings</div>
                        </div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="eh-stat-card">
                        <div>
                            <div class="eh-stat-value"><?= $stats['cities'] ?></div>
                            <div class="eh-stat-label">Cities covered</div>
                        </div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="eh-stat-card">
                        <div>
                            <div class="eh-stat-value"><?= $stats['agents'] ?></div>
                            <div class="eh-stat-label">Licensed agents</div>
                        </div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="eh-stat-card">
                        <div>
                            <div class="eh-stat-value"><?= $stats['deals'] ?></div>
                            <div class="eh-stat-label">Deals closed</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="mb-4">
    <div class="eh-section-header">
        <div>
            <h2 class="eh-section-title">The Four Steps</h2>
            <p class="small eh-muted m-0">Each step has its own role and its own checks.</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-sm-6 col-xl-3">
            <div class="eh-step-card h-100">
                <span class="eh-step-num">01</span>
                <h3 class="h6 fw-semibold mb-2">Owner Lists</h3>
                <p class="small eh-muted mb-0">
                    An owner adds a property with price, area, bedrooms, locality, amenities and photos.
                    New listings start as Pending, so they are not public yet.
                </p>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="eh-step-card h-100">
                <span class="eh-step-num">02</span>
                <h3 class="h6 fw-semibold mb-2">Admin Approves</h3>
                <p class="small eh-muted mb-0">
                    An admin checks the details, assigns a licensed agent and marks the property Available.
                    Only Available listings appear in search.
                </p>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="eh-step-card h-100">
                <span class="eh-step-num">03</span>
                <h3 class="h6 fw-semibold mb-2">Client Books</h3>
                <p class="small eh-muted mb-0">
                    A client compares homes, saves favorites, sends an inquiry and books a site visit.
                    The database stops two visits from using the same agent at the same time.
                </p>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="eh-step-card h-100">
                <span class="eh-step-num">04</span>
                <h3 class="h6 fw-semibold mb-2">Agent Closes</h3>
                <p class="small eh-muted mb-0">
                    The agent closes the deal in one transaction. The property becomes Sold or Rented,
                    the commission is created, and the first payment is recorded together.
                </p>
            </div>
        </div>
    </div>
</section>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">What each role can do</h2>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr class="small eh-muted"><th>Role</th><th>Main pages</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><span class="eh-badge eh-badge-neutral">Guest</span></td>
                            <td class="small">Home, search with map, compare, how it works, contact</td>
                        </tr>
                        <tr>
                            <td><span class="eh-badge eh-badge-primary">Client</span></td>
                            <td class="small">Dashboard, favorites, inquiries, visits, deals and payments</td>
                        </tr>
                        <tr>
                            <td><span class="eh-badge eh-badge-success">Owner</span></td>
                            <td class="small">Dashboard, my properties, inquiries, deals and payments</td>
                        </tr>
                        <tr>
                            <td><span class="eh-badge eh-badge-warning">Agent</span></td>
                            <td class="small">Dashboard, properties, inquiries, visits, deals, payments, commissions</td>
                        </tr>
                        <tr>
                            <td><span class="eh-badge eh-badge-danger">Admin</span></td>
                            <td class="small">Dashboard, master data, users, properties, commissions, reports, audit log</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Rules the database enforces</h2>
            <ul class="small eh-muted mb-0 ps-3">
                <li class="mb-2">A deal can only start on an Available property.</li>
                <li class="mb-2">The deal type must match the listing type (Sale or Rent).</li>
                <li class="mb-2">Payments can never add up to more than the deal amount.</li>
                <li class="mb-2">An agent and a client cannot have two visits at the same time.</li>
                <li class="mb-2">A deal creates a commission from the agent rate at that moment.</li>
                <li>Every price change is written to the audit log by a trigger.</li>
            </ul>
        </div>
    </div>
</div>

<div class="eh-card eh-card-pad text-center">
    <h2 class="h6 fw-semibold mb-1">Ready to start?</h2>
    <p class="small eh-muted mb-3">Create an account, or sign in to a role portal.</p>
    <div class="d-flex flex-wrap justify-content-center gap-2">
        <?php if ($user === null): ?>
            <a href="<?= e(base_url('auth/register.php')) ?>" class="btn btn-primary btn-sm">Create an Account</a>
            <a href="<?= e(base_url('auth/login.php')) ?>" class="btn btn-secondary btn-sm">Sign In</a>
        <?php else: ?>
            <a href="<?= e(role_dashboard_url((string) $user['role'])) ?>" class="btn btn-primary btn-sm">Go to My Dashboard</a>
        <?php endif; ?>
        <a href="<?= e(base_url('search.php')) ?>" class="btn btn-secondary btn-sm">Search Properties</a>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
