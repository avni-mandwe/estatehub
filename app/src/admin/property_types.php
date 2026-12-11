<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$stmt = $pdo->prepare(
    'SELECT t.type_id, t.type_name,
            COUNT(p.property_id) AS properties,
            COALESCE(SUM(p.status = \'Available\'), 0) AS available
       FROM property_types t
       LEFT JOIN properties p ON p.type_id = t.type_id
      GROUP BY t.type_id, t.type_name
      ORDER BY t.type_name ASC'
);
$stmt->execute();
$types = $stmt->fetchAll();

$pageTitle = 'Property Types';
$activeNav = 'masters';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Property Types <span class="eh-page-count">(<?= count($types) ?>)</span></h1>
        <div class="small eh-muted">Every listing uses one of these types.</div>
    </div>
    <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<?php $masterTab = 'property_types'; require __DIR__ . '/_masters_nav.php'; ?>

<div class="eh-card eh-card-pad">
    <?php if ($types === []): ?>
        <p class="small eh-muted mb-0">No property types are saved yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>#</th><th>Type</th><th>Properties</th><th>Available</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($types as $row): ?>
                        <tr>
                            <td class="small eh-muted"><?= (int) $row['type_id'] ?></td>
                            <td class="small fw-semibold"><?= e($row['type_name']) ?></td>
                            <td class="small"><?= (int) $row['properties'] ?></td>
                            <td class="small"><?= (int) $row['available'] ?></td>
                            <td class="text-end">
                                <a href="<?= e(base_url('search.php?type_id=' . (int) $row['type_id'])) ?>" class="btn btn-secondary btn-sm">View Listings</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
