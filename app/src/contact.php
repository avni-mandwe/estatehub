<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/config/db.php';

$pageTitle = 'Contact';
$activeNav = 'contact';
$user      = current_user();

$adminStmt = $pdo->prepare("SELECT name, email, phone FROM users WHERE role = 'Admin' ORDER BY user_id ASC LIMIT 1");
$adminStmt->execute();
$admin = $adminStmt->fetch();

$cityStmt = $pdo->prepare(
    'SELECT c.city_name, c.state, COUNT(l.locality_id) AS localities
       FROM cities c
       LEFT JOIN pincodes pc ON pc.city_id = c.city_id
       LEFT JOIN localities l ON l.pincode = pc.pincode
      GROUP BY c.city_id, c.city_name, c.state
      ORDER BY c.city_name ASC'
);
$cityStmt->execute();
$cities = $cityStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Contact EstateHub</h1>
        <div class="small eh-muted">Questions about a listing, a visit or a deal? Talk to the project team.</div>
    </div>
    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Browse Properties</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Project Team</h2>

            <div class="d-flex align-items-start gap-3 py-3" style="border-bottom: 1px solid var(--eh-border);">
                <span class="eh-avatar">AM</span>
                <div>
                    <div class="fw-semibold small">Avni Mandwe</div>
                    <div class="small eh-muted">Project lead &middot; database design, portals and reports</div>
                </div>
            </div>

            <div class="d-flex align-items-start gap-3 py-3" style="border-bottom: 1px solid var(--eh-border);">
                <span class="eh-avatar">BR</span>
                <div>
                    <div class="fw-semibold small">Bhavya Rathore</div>
                    <div class="small eh-muted">Project team &middot; listing workflow, search and testing</div>
                </div>
            </div>

            <?php if ($admin !== false): ?>
                <div class="d-flex align-items-start gap-3 pt-3">
                    <span class="eh-avatar">EH</span>
                    <div>
                        <div class="fw-semibold small"><?= e($admin['name']) ?></div>
                        <div class="small eh-muted">Platform support mailbox</div>
                        <a class="small fw-medium" href="mailto:<?= e($admin['email']) ?>"><?= e($admin['email']) ?></a>
                        <?php if (!empty($admin['phone'])): ?>
                            <div class="small eh-muted">Phone: <?= e($admin['phone']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">EstateHub</h2>
            <p class="small eh-muted">
                EstateHub is a real estate management system for buying and renting property.
                It is a minor project by Avni Mandwe and Bhavya Rathore.
            </p>
            <div class="small py-2" style="border-top: 1px solid var(--eh-border);">
                <span class="eh-muted">Team office</span><br>
                <span class="fw-semibold">Indore, Madhya Pradesh, India</span>
            </div>
            <div class="small py-2" style="border-top: 1px solid var(--eh-border);">
                <span class="eh-muted">Support hours</span><br>
                <span class="fw-semibold">Monday to Friday, 10:00 to 18:00 IST</span>
            </div>
            <div class="small py-2" style="border-top: 1px solid var(--eh-border);">
                <span class="eh-muted">Response time</span><br>
                <span class="fw-semibold">One working day</span>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-1">Where we work</h2>
            <p class="small eh-muted mb-3">EstateHub lists property in these cities.</p>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr class="small eh-muted"><th>City</th><th>State</th><th>Localities</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cities as $city): ?>
                            <tr>
                                <td class="small fw-semibold"><?= e($city['city_name']) ?></td>
                                <td class="small"><?= e($city['state']) ?></td>
                                <td class="small"><?= (int) $city['localities'] ?></td>
                                <td class="text-end">
                                    <a href="<?= e(base_url('search.php?city_id=' . (int) $city['city_id'])) ?>" class="btn btn-secondary btn-sm">Listings</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Quick Help</h2>

            <div class="py-2" style="border-bottom: 1px solid var(--eh-border);">
                <div class="small fw-semibold">How do I book a site visit?</div>
                <div class="small eh-muted">Open a listing, choose a time slot, then confirm. The agent sees the visit.</div>
            </div>
            <div class="py-2" style="border-bottom: 1px solid var(--eh-border);">
                <div class="small fw-semibold">How do I list my property?</div>
                <div class="small eh-muted">Create an Owner account. Add the property. An admin approves it before it is public.</div>
            </div>
            <div class="py-2" style="border-bottom: 1px solid var(--eh-border);">
                <div class="small fw-semibold">Where is my payment receipt?</div>
                <div class="small eh-muted">Open your deal. Use the Receipt button to print it.</div>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="<?= e(base_url('how-it-works.php')) ?>" class="btn btn-secondary btn-sm">How it works</a>
                <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Find a Home</a>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
