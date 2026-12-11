<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Client');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$clientId = (int) ($user['client_id'] ?? 0);
$pageUrl  = base_url('client/visits.php');

if (is_post()) {
    require_csrf();
    $visitId = max(0, (int) ($_POST['visit_id'] ?? 0));

    if ($visitId > 0 && ($_POST['action'] ?? '') === 'cancel') {
        $stmt = $pdo->prepare("UPDATE site_visits SET status = 'Cancelled' WHERE visit_id = ? AND client_id = ? AND status = 'Scheduled'");
        $stmt->execute([$visitId, $clientId]);
        flash($stmt->rowCount() > 0 ? 'success' : 'warning',
            $stmt->rowCount() > 0 ? 'Visit cancelled.' : 'That visit could not be cancelled.');
    }
    redirect($pageUrl);
}

$stmt = $pdo->prepare(
    "SELECT s.visit_id, s.property_id, s.visit_datetime, s.status,
            p.title, p.listing_type, l.locality_name, c.city_name, u.name AS agent_name
       FROM site_visits s
       JOIN properties p ON p.property_id = s.property_id
       JOIN localities l ON l.locality_id = p.locality_id
       JOIN pincodes pc  ON pc.pincode = l.pincode
       JOIN cities c     ON c.city_id = pc.city_id
       JOIN agents a     ON a.agent_id = s.agent_id
       JOIN users u      ON u.user_id = a.user_id
      WHERE s.client_id = ?
      ORDER BY s.visit_datetime DESC"
);
$stmt->execute([$clientId]);
$visits = $stmt->fetchAll();

$pageTitle = 'My Visits';
$activeNav = 'visits';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">My Visits <span class="eh-page-count">(<?= count($visits) ?>)</span></h1>
    </div>
    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Find Properties</a>
</div>

<?php if ($visits === []): ?>
    <div class="eh-empty-state">
        <div class="eh-empty-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                <line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line>
            </svg>
        </div>
        <h2 class="h6 fw-semibold mb-1">No Visits Booked</h2>
        <p class="small eh-muted mb-3">Open a property and use Book visit to pick a time slot.</p>
        <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Browse Properties</a>
    </div>
<?php else: ?>
    <div class="eh-card eh-card-pad">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>Property</th><th>Agent</th><th>Date and time</th><th>Status</th><th></th>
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
                            <td class="small"><?= e($visit['agent_name']) ?></td>
                            <td class="small"><?= e(date('d M Y, g:i A', strtotime((string) $visit['visit_datetime']))) ?></td>
                            <td><span class="eh-badge <?= e(status_badge_class($visit['status'])) ?>"><?= e($visit['status']) ?></span></td>
                            <td class="text-end">
                                <?php if ($visit['status'] === 'Scheduled'): ?>
                                    <form method="POST" action="<?= e($pageUrl) ?>" class="m-0"
                                          onsubmit="return confirm('Cancel this visit?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="visit_id" value="<?= (int) $visit['visit_id'] ?>">
                                        <button type="submit" class="btn btn-outline-primary btn-sm">Cancel</button>
                                    </form>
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
