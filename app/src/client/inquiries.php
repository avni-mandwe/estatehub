<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Client');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$clientId = (int) ($user['client_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT i.inquiry_id, i.property_id, i.message, i.status, i.created_at,
            p.title, p.status AS property_status, l.locality_name, c.city_name
       FROM inquiries i
       JOIN properties p ON p.property_id = i.property_id
       JOIN localities l ON l.locality_id = p.locality_id
       JOIN pincodes pc  ON pc.pincode = l.pincode
       JOIN cities c     ON c.city_id = pc.city_id
      WHERE i.client_id = ?
      ORDER BY i.created_at DESC'
);
$stmt->execute([$clientId]);
$inquiries = $stmt->fetchAll();

$pageTitle = 'My Inquiries';
$activeNav = 'inquiries';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">My Inquiries <span class="eh-page-count">(<?= count($inquiries) ?>)</span></h1>
    </div>
    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Browse Properties</a>
</div>

<?php if ($inquiries === []): ?>
    <div class="eh-empty-state">
        <div class="eh-empty-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
            </svg>
        </div>
        <h2 class="h6 fw-semibold mb-1">No Inquiries Yet</h2>
        <p class="small eh-muted mb-3">Open a property and use Send inquiry to contact its agent.</p>
        <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Find Properties</a>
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
                    <div class="small eh-muted mb-2"><?= e($row['locality_name'] . ', ' . $row['city_name']) ?></div>
                    <p class="small mb-2" style="white-space: pre-line;"><?= e($row['message']) ?></p>
                    <div class="small eh-muted">Sent on <?= e(date('d M Y, H:i', strtotime((string) $row['created_at']))) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
