<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$stmt = $pdo->prepare(
    'SELECT pc.pincode, c.city_name, c.state,
            (SELECT COUNT(*) FROM localities l WHERE l.pincode = pc.pincode) AS localities,
            (SELECT COUNT(*) FROM properties p
               JOIN localities l ON l.locality_id = p.locality_id
              WHERE l.pincode = pc.pincode) AS properties
       FROM pincodes pc
       JOIN cities c ON c.city_id = pc.city_id
      ORDER BY c.city_name ASC, pc.pincode ASC'
);
$stmt->execute();
$pincodes = $stmt->fetchAll();

$pageTitle = 'Pincodes';
$activeNav = 'masters';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Pincodes <span class="eh-page-count">(<?= count($pincodes) ?>)</span></h1>
        <div class="small eh-muted">Each pincode belongs to one city.</div>
    </div>
    <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<?php $masterTab = 'pincodes'; require __DIR__ . '/_masters_nav.php'; ?>

<div class="eh-card eh-card-pad">
    <?php if ($pincodes === []): ?>
        <p class="small eh-muted mb-0">No pincodes are saved yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>Pincode</th><th>City</th><th>State</th><th>Localities</th><th>Properties</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pincodes as $row): ?>
                        <tr>
                            <td class="small fw-semibold"><?= e($row['pincode']) ?></td>
                            <td class="small"><?= e($row['city_name']) ?></td>
                            <td class="small"><?= e($row['state']) ?></td>
                            <td class="small"><?= (int) $row['localities'] ?></td>
                            <td class="small"><?= (int) $row['properties'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
