<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Agent');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$agentId = (int) ($user['agent_id'] ?? 0);
$pageUrl = base_url('agent/inquiries.php');

if (is_post()) {
    require_csrf();
    $inquiryId = max(0, (int) ($_POST['inquiry_id'] ?? 0));
    $status    = (string) ($_POST['status'] ?? '');

    if ($inquiryId > 0 && in_array($status, ['Replied', 'Closed'], true)) {
        $stmt = $pdo->prepare(
            'UPDATE inquiries i
               JOIN properties p ON p.property_id = i.property_id
                SET i.status = ?
              WHERE i.inquiry_id = ? AND p.agent_id = ?'
        );
        $stmt->execute([$status, $inquiryId, $agentId]);
        flash($stmt->rowCount() > 0 ? 'success' : 'warning',
            $stmt->rowCount() > 0 ? 'Inquiry marked as ' . $status . '.' : 'That inquiry could not be updated.');
    }
    redirect($pageUrl);
}

$stmt = $pdo->prepare(
    'SELECT i.inquiry_id, i.property_id, i.message, i.status, i.created_at,
            p.title, u.name AS client_name, l.locality_name, c.city_name
       FROM inquiries i
       JOIN properties p ON p.property_id = i.property_id
       JOIN clients cl   ON cl.client_id = i.client_id
       JOIN users u      ON u.user_id = cl.user_id
       JOIN localities l ON l.locality_id = p.locality_id
       JOIN pincodes pc  ON pc.pincode = l.pincode
       JOIN cities c     ON c.city_id = pc.city_id
      WHERE p.agent_id = ?
      ORDER BY i.created_at DESC'
);
$stmt->execute([$agentId]);
$inquiries = $stmt->fetchAll();

$pageTitle = 'Inquiry Inbox';
$activeNav = 'inquiries';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Inquiry Inbox <span class="eh-page-count">(<?= count($inquiries) ?>)</span></h1>
        <div class="small eh-muted">Client questions on the properties assigned to you.</div>
    </div>
    <a href="<?= e(base_url('agent/properties.php')) ?>" class="btn btn-secondary btn-sm">My Properties</a>
</div>

<?php if ($inquiries === []): ?>
    <div class="eh-empty-state">
        <div class="eh-empty-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
            </svg>
        </div>
        <h2 class="h6 fw-semibold mb-1">Inbox Is Empty</h2>
        <p class="small eh-muted mb-0">Client questions on your assigned properties will appear here.</p>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($inquiries as $row): ?>
            <div class="col-lg-6">
                <div class="eh-card eh-card-pad h-100">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <a href="<?= e(base_url('property.php?id=' . (int) $row['property_id'])) ?>"
                           class="fw-semibold text-decoration-none" style="color: var(--eh-text);">
                            <?= e($row['title']) ?>
                        </a>
                        <span class="eh-badge <?= e(status_badge_class($row['status'])) ?>"><?= e($row['status']) ?></span>
                    </div>
                    <div class="small eh-muted mb-2">
                        From <?= e($row['client_name']) ?> &middot; <?= e($row['locality_name'] . ', ' . $row['city_name']) ?>
                    </div>
                    <p class="small mb-2" style="white-space: pre-line;"><?= e($row['message']) ?></p>
                    <div class="small eh-muted mb-3">Received <?= e(date('d M Y, H:i', strtotime((string) $row['created_at']))) ?></div>

                    <div class="d-flex gap-2">
                        <form method="POST" action="<?= e($pageUrl) ?>" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="inquiry_id" value="<?= (int) $row['inquiry_id'] ?>">
                            <input type="hidden" name="status" value="Replied">
                            <button type="submit" class="btn btn-primary btn-sm"<?= $row['status'] === 'Replied' ? ' disabled' : '' ?>>Replied</button>
                        </form>
                        <form method="POST" action="<?= e($pageUrl) ?>" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="inquiry_id" value="<?= (int) $row['inquiry_id'] ?>">
                            <input type="hidden" name="status" value="Closed">
                            <button type="submit" class="btn btn-secondary btn-sm"<?= $row['status'] === 'Closed' ? ' disabled' : '' ?>>Closed</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
