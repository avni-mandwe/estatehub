<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$stmt = $pdo->prepare(
    'SELECT c.city_id, c.city_name, c.state,
            (SELECT COUNT(*) FROM localities l
               JOIN pincodes pc ON pc.pincode = l.pincode
              WHERE pc.city_id = c.city_id) AS localities,
            (SELECT COUNT(*) FROM properties p
               JOIN localities l ON l.locality_id = p.locality_id
               JOIN pincodes pc  ON pc.pincode = l.pincode
              WHERE pc.city_id = c.city_id) AS properties
       FROM cities c
      ORDER BY c.city_name ASC'
);
$stmt->execute();
$cities = $stmt->fetchAll();

$totalLocalities = 0;
$totalProperties = 0;
foreach ($cities as $city) {
    $totalLocalities += (int) $city['localities'];
    $totalProperties += (int) $city['properties'];
}

$pageTitle = 'Cities';
$activeNav = 'masters';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Cities <span class="eh-page-count">(<?= count($cities) ?>)</span></h1>
        <div class="small eh-muted">Master list of cities in the EstateHub catalogue.</div>
    </div>
    <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-sm-4">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= count($cities) ?></div>
                <div class="eh-stat-label">Cities</div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= $totalLocalities ?></div>
                <div class="eh-stat-label">Localities</div>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= $totalProperties ?></div>
                <div class="eh-stat-label">Properties</div>
            </div>
        </div>
    </div>
</div>

<?php $masterTab = 'cities'; require __DIR__ . '/_masters_nav.php'; ?>

<div class="eh-card eh-card-pad">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr class="small eh-muted">
                    <th>#</th><th>City</th><th>State</th><th>Localities</th><th>Properties</th><th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($cities as $city): ?>
                    <tr>
                        <td class="small eh-muted"><?= (int) $city['city_id'] ?></td>
                        <td class="small fw-semibold"><?= e($city['city_name']) ?></td>
                        <td class="small"><?= e($city['state']) ?></td>
                        <td class="small"><?= (int) $city['localities'] ?></td>
                        <td class="small"><?= (int) $city['properties'] ?></td>
                        <td class="text-end">
                            <a href="<?= e(base_url('search.php?city_id=' . (int) $city['city_id'])) ?>" class="btn btn-secondary btn-sm">View Listings</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
