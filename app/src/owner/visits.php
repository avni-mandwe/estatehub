<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Owner');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$ownerId = (int) ($user['owner_id'] ?? 0);
$pageUrl = base_url('owner/visits.php');

if (is_post()) {
    require_csrf();
    $visitId = max(0, (int) ($_POST['visit_id'] ?? 0));
    $status = (string) ($_POST['status'] ?? '');

    if ($visitId > 0 && in_array($status, ['Completed', 'Cancelled'], true)) {
        $stmt = $pdo->prepare(
            "UPDATE site_visits s
               JOIN properties p ON p.property_id = s.property_id
                SET s.status = ?
              WHERE s.visit_id = ? AND p.owner_id = ? AND s.status = 'Scheduled'"
        );
        $stmt->execute([$status, $visitId, $ownerId]);
        flash($stmt->rowCount() > 0 ? 'success' : 'warning',
            $stmt->rowCount() > 0 ? 'Visit marked as ' . $status . '.' : 'That visit could not be updated.');
    }
    redirect($pageUrl);
}

$stmt = $pdo->prepare(
    "SELECT s.visit_id, s.property_id, s.client_id, s.visit_datetime, s.status,
            s.booked_by_role, bu.name AS booked_by_name,
            p.title, l.locality_name, c.city_name, u.name AS client_name
       FROM site_visits s
       JOIN properties p ON p.property_id = s.property_id
       JOIN localities l ON l.locality_id = p.locality_id
       JOIN pincodes pc  ON pc.pincode = l.pincode
       JOIN cities c     ON c.city_id = pc.city_id
       JOIN clients cl   ON cl.client_id = s.client_id
       JOIN users u      ON u.user_id = cl.user_id
       LEFT JOIN users bu ON bu.user_id = s.booked_by_user_id
      WHERE p.owner_id = ?
      ORDER BY s.visit_datetime DESC"
);
$stmt->execute([$ownerId]);
$visits = $stmt->fetchAll();

$pageTitle = 'Property Visits';
$activeNav = 'visits';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Property Visits <span class="eh-page-count">(<?= count($visits) ?>)</span></h1>
        <div class="small eh-muted">Visits booked on your properties.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(base_url('visits/book.php')) ?>" class="btn btn-primary btn-sm">Book a Visit</a>
        <a href="<?= e(base_url('owner/properties.php')) ?>" class="btn btn-secondary btn-sm">My Properties</a>
    </div>
</div>

<?php if ($visits === []): ?>
    <div class="eh-empty-state">
        <div class="eh-empty-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                <line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line>
            </svg>
        </div>
        <h2 class="h6 fw-semibold mb-1">No Visits Yet</h2>
        <p class="small eh-muted mb-0">Visits on your properties will appear here.</p>
    </div>
<?php else: ?>
    <div class="eh-card eh-card-pad">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>Property</th><th>Client</th><th>Date and time</th><th>Status</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($visits as $visit): ?>
                        <tr>
                            <td>
                                <a href="<?= e(base_url('property.php?id=' . (int) $visit['property_id'])) ?>" class="fw-semibold small text-decoration-none" style="color: var(--eh-text);">
                                    <?= e($visit['title']) ?>
                                </a>
                                <div class="small eh-muted"><?= e($visit['locality_name'] . ', ' . $visit['city_name']) ?></div>
                            </td>
                            <td class="small">
                                <?= e($visit['client_name']) ?>
                                <div class="eh-muted">
                                    Booked by <?= e($visit['booked_by_role'] ?: 'Client') ?><?= $visit['booked_by_name'] ? ' (' . e($visit['booked_by_name']) . ')' : '' ?>, for client <?= e($visit['client_name']) ?>
                                </div>
                            </td>
                            <td class="small"><?= e(date('d M Y, g:i A', strtotime((string) $visit['visit_datetime']))) ?></td>
                            <td><span class="eh-badge <?= e(status_badge_class($visit['status'])) ?>"><?= e($visit['status']) ?></span></td>
                            <td class="text-end">
                                <?php if ($visit['status'] === 'Scheduled'): ?>
                                    <div class="d-flex gap-2 justify-content-end">
                                        <form method="POST" action="<?= e($pageUrl) ?>" class="m-0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="visit_id" value="<?= (int) $visit['visit_id'] ?>">
                                            <input type="hidden" name="status" value="Completed">
                                            <button type="submit" class="btn btn-primary btn-sm">Completed</button>
                                        </form>
                                        <form method="POST" action="<?= e($pageUrl) ?>" class="m-0">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="visit_id" value="<?= (int) $visit['visit_id'] ?>">
                                            <input type="hidden" name="status" value="Cancelled">
                                            <button type="submit" class="btn btn-secondary btn-sm">Cancelled</button>
                                        </form>
                                    </div>
                                <?php elseif ($visit['status'] === 'Cancelled'): ?>
                                    <a class="btn btn-secondary btn-sm"
                                       href="<?= e(base_url('visits/book.php?property_id=' . (int) $visit['property_id'] . '&client_id=' . (int) $visit['client_id'])) ?>">Rebook</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
