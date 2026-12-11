<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$stmt = $pdo->prepare(
    'SELECT l.locality_id, l.locality_name, l.pincode,
            c.city_name, c.state, COUNT(p.property_id) AS properties
       FROM localities l
       JOIN pincodes pc ON pc.pincode = l.pincode
       JOIN cities c    ON c.city_id = pc.city_id
       LEFT JOIN properties p ON p.locality_id = l.locality_id
      GROUP BY l.locality_id, l.locality_name, l.pincode, c.city_name, c.state
      ORDER BY c.city_name ASC, l.locality_name ASC'
);
$stmt->execute();
$localities = $stmt->fetchAll();

$pageTitle = 'Localities';
$activeNav = 'masters';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Localities <span class="eh-page-count">(<?= count($localities) ?>)</span></h1>
        <div class="small eh-muted">Locality, pincode and city are linked in a normalised hierarchy.</div>
    </div>
    <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<?php $masterTab = 'localities'; require __DIR__ . '/_masters_nav.php'; ?>

<div class="eh-card eh-card-pad">
    <?php if ($localities === []): ?>
        <p class="small eh-muted mb-0">No localities are saved yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>#</th><th>Locality</th><th>Pincode</th><th>City</th><th>State</th><th>Properties</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($localities as $row): ?>
                        <tr>
                            <td class="small eh-muted"><?= (int) $row['locality_id'] ?></td>
                            <td class="small fw-semibold"><?= e($row['locality_name']) ?></td>
                            <td class="small"><?= e($row['pincode']) ?></td>
                            <td class="small"><?= e($row['city_name']) ?></td>
                            <td class="small"><?= e($row['state']) ?></td>
                            <td class="small"><?= (int) $row['properties'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
