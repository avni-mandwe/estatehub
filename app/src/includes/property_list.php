<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db_errors.php';
require_once __DIR__ . '/property_upload.php';
require_once __DIR__ . '/notifications.php';

$user = require_role(['Owner', 'Agent']);
$role = (string) $user['role'];

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$listUrl   = base_url(strtolower($role) . '/properties.php');
$formUrl   = base_url(strtolower($role) . '/property_form.php');
$newUrl    = $role === 'Owner' ? $formUrl : base_url('agent/property_new.php');
$ownerId   = (int) ($user['owner_id'] ?? 0);
$agentId   = (int) ($user['agent_id'] ?? 0);

if (is_post()) {
    require_csrf();
    $action     = (string) ($_POST['action'] ?? '');
    $propertyId = max(0, (int) ($_POST['property_id'] ?? 0));

    if ($role === 'Owner' && in_array($action, ['confirm_owner', 'dispute_owner'], true) && $propertyId > 0) {
        $ownStmt = $pdo->prepare(
            'SELECT p.title, p.owner_confirmed, p.listed_by_user_id
               FROM properties p WHERE p.property_id = ? AND p.owner_id = ? LIMIT 1'
        );
        $ownStmt->execute([$propertyId, $ownerId]);
        $owned = $ownStmt->fetch();

        if ($owned === false) {
            flash('danger', 'Property not found, or it is not yours.');
        } elseif ($action === 'confirm_owner') {
            $pdo->prepare('UPDATE properties SET owner_confirmed = 1 WHERE property_id = ? AND owner_id = ?')
                ->execute([$propertyId, $ownerId]);
            flash('success', 'Thank you. You confirmed this listing.');
        } else {
            $pdo->prepare('UPDATE properties SET owner_confirmed = 0 WHERE property_id = ? AND owner_id = ?')
                ->execute([$propertyId, $ownerId]);
            $admins = $pdo->query("SELECT user_id FROM users WHERE role = 'Admin'")->fetchAll();
            foreach ($admins as $admin) {
                notification_create(
                    $pdo,
                    (int) $admin['user_id'],
                    'status',
                    'Owner disputed a listing',
                    'Owner ' . $user['name'] . ' disputed "' . $owned['title'] . '"',
                    'admin/properties.php'
                );
            }
            flash('warning', 'Dispute sent to the admin.');
        }
    } elseif ($action === 'delete' && $propertyId > 0) {
        $check = $pdo->prepare(
            'SELECT property_id FROM properties WHERE property_id = ? AND ' .
            ($role === 'Owner' ? 'owner_id = ?' : 'agent_id = ?')
        );
        $check->execute([$propertyId, $role === 'Owner' ? $ownerId : $agentId]);

        if ((int) $check->fetchColumn() === 0) {
            flash('danger', 'Property not found, or it is not yours to delete.');
        } else {
            try {
                $imagePaths = property_image_paths($pdo, $propertyId);
                $pdo->prepare('DELETE FROM properties WHERE property_id = ?')->execute([$propertyId]);
                delete_uploaded_files($imagePaths);
                flash('success', 'Property deleted.');
            } catch (PDOException $e) {
                flash('danger', friendly_db_error($e));
            }
        }
    }
    redirect($listUrl);
}

$sql = "SELECT p.property_id, p.title, p.price, p.listing_type, p.status, p.bedrooms, p.area_sqft, p.created_at,
               t.type_name, l.locality_name, l.pincode, c.city_name,
               p.listed_by_user_id, p.owner_confirmed,
               lb.name AS listed_by_name, lb.role AS listed_by_role,
               COALESCE(
                   (SELECT pi.file_path FROM property_images pi
                     WHERE pi.property_id = p.property_id
                     ORDER BY pi.is_cover DESC, pi.image_id ASC LIMIT 1),
                   'assets/img/sample-sale.svg'
               ) AS cover_image
          FROM properties p
          JOIN property_types t ON t.type_id = p.type_id
          JOIN localities l     ON l.locality_id = p.locality_id
          JOIN pincodes pc      ON pc.pincode = l.pincode
          JOIN cities c         ON c.city_id = pc.city_id
          LEFT JOIN users lb    ON lb.user_id = p.listed_by_user_id
         WHERE " . ($role === 'Owner' ? 'p.owner_id = ?' : 'p.agent_id = ?') . "
         ORDER BY p.property_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute([$role === 'Owner' ? $ownerId : $agentId]);
$properties = $stmt->fetchAll();

$pageTitle = 'My Properties';
$activeNav = 'properties';
require_once __DIR__ . '/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">
            My Properties <span class="eh-page-count">(<?= count($properties) ?>)</span>
        </h1>
    </div>
    <a href="<?= e($newUrl) ?>" class="btn btn-primary btn-sm">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
            <line x1="12" y1="5" x2="12" y2="19"></line>
            <line x1="5" y1="12" x2="19" y2="12"></line>
        </svg>
        Add New Property
    </a>
</div>

<?php if ($properties === []): ?>
    <div class="eh-empty-state">
        <div class="eh-empty-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                <polyline points="9 22 9 12 15 12 15 22"></polyline>
            </svg>
        </div>
        <h2 class="h6 fw-semibold mb-1">No Properties Yet</h2>
        <p class="small eh-muted mb-3">Add your first listing. An Admin will review it before it goes live.</p>
        <a href="<?= e($newUrl) ?>" class="btn btn-primary btn-sm">Add New Property</a>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($properties as $prop): ?>
            <?php $isRent = $prop['listing_type'] === 'Rent'; ?>
            <div class="col-md-6 col-xl-4">
                <article class="eh-property-card">
                    <div class="eh-property-media">
                        <img src="<?= e(base_url($prop['cover_image'])) ?>" alt="<?= e($prop['title']) ?>" loading="lazy">
                        <span class="eh-listing-badge"><?= $isRent ? 'For Rent' : 'For Sale' ?></span>
                    </div>

                    <h3 class="eh-property-title"><?= e($prop['title']) ?></h3>

                    <div class="eh-property-locality">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                            <circle cx="12" cy="10" r="3"></circle>
                        </svg>
                        <span><?= e($prop['locality_name'] . ', ' . $prop['city_name'] . ' (' . $prop['pincode'] . ')') ?></span>
                    </div>

                    <div class="eh-chips-row">
                        <span class="eh-chip"><?= e($prop['type_name']) ?></span>
                        <?php if ((int) $prop['bedrooms'] > 0): ?>
                            <span class="eh-chip"><?= (int) $prop['bedrooms'] ?> Beds</span>
                        <?php endif; ?>
                        <span class="eh-chip"><?= number_format((float) $prop['area_sqft']) ?> sq.ft</span>
                        <?php if (!empty($prop['listed_by_user_id'])): ?>
                            <span class="eh-chip" style="background: rgba(22,119,255,0.12); color: var(--eh-accent);">
                                Listed by <?= $prop['listed_by_role'] === 'Agent' ? 'agent' : 'admin' ?> for owner
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if ($role === 'Owner' && !empty($prop['listed_by_user_id']) && (int) $prop['owner_confirmed'] === 0): ?>
                        <div class="eh-panel p-2 mt-2">
                            <div class="small fw-semibold mb-1">Confirm this listing</div>
                            <div class="small eh-muted mb-2">
                                <?= e($prop['listed_by_name'] ?? 'An agent') ?> listed this property for you. Confirm it or send a dispute to the admin.
                            </div>
                            <div class="d-flex gap-2">
                                <form method="POST" action="<?= e($listUrl) ?>" class="m-0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="confirm_owner">
                                    <input type="hidden" name="property_id" value="<?= (int) $prop['property_id'] ?>">
                                    <button type="submit" class="btn btn-primary btn-sm">Confirm</button>
                                </form>
                                <form method="POST" action="<?= e($listUrl) ?>" class="m-0"
                                      onsubmit="return confirm('Send a dispute about this listing to the admin?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="dispute_owner">
                                    <input type="hidden" name="property_id" value="<?= (int) $prop['property_id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">Dispute</button>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="eh-property-footer">
                        <div class="eh-property-price">
                            <?= e(money($prop['price'])) ?><?php if ($isRent): ?><small>/month</small><?php endif; ?>
                        </div>
                        <?= status_badge((string) $prop['status']) ?>
                    </div>

                    <div class="d-flex gap-2 mt-3">
                        <a href="<?= e($formUrl . '?id=' . (int) $prop['property_id']) ?>" class="btn btn-secondary btn-sm flex-grow-1">Edit</a>
                        <form method="POST" action="<?= e($listUrl) ?>" class="m-0"
                              onsubmit="return confirm('Delete this property? This cannot be undone.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="property_id" value="<?= (int) $prop['property_id'] ?>">
                            <button type="submit" class="btn btn-outline-primary btn-sm">Delete</button>
                        </form>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
