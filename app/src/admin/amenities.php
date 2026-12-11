<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$stmt = $pdo->prepare(
    'SELECT a.amenity_id, a.amenity_name, COUNT(pa.property_id) AS properties
       FROM amenities a
       LEFT JOIN property_amenities pa ON pa.amenity_id = a.amenity_id
      GROUP BY a.amenity_id, a.amenity_name
      ORDER BY a.amenity_name ASC'
);
$stmt->execute();
$amenities = $stmt->fetchAll();

$pageTitle = 'Amenities';
$activeNav = 'masters';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Amenities <span class="eh-page-count">(<?= count($amenities) ?>)</span></h1>
        <div class="small eh-muted">Amenities link to listings through property_amenities.</div>
    </div>
    <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<?php $masterTab = 'amenities'; require __DIR__ . '/_masters_nav.php'; ?>

<div class="eh-card eh-card-pad">
    <?php if ($amenities === []): ?>
        <p class="small eh-muted mb-0">No amenities are saved yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>#</th><th>Amenity</th><th>Listings that use it</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($amenities as $row): ?>
                        <tr>
                            <td class="small eh-muted"><?= (int) $row['amenity_id'] ?></td>
                            <td class="small fw-semibold"><?= e($row['amenity_name']) ?></td>
                            <td class="small"><?= (int) $row['properties'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
