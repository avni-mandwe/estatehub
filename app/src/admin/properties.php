<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db_errors.php';
require_once __DIR__ . '/../includes/property_upload.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$pageUrl = base_url('admin/properties.php');

if (is_post()) {
    require_csrf();
    $action     = (string) ($_POST['action'] ?? '');
    $propertyId = max(0, (int) ($_POST['property_id'] ?? 0));

    if ($propertyId > 0 && $action === 'approve') {
        try {
            $stmt = $pdo->prepare("UPDATE properties SET status = 'Available' WHERE property_id = ? AND status = 'Pending'");
            $stmt->execute([$propertyId]);
            flash($stmt->rowCount() > 0 ? 'success' : 'warning',
                $stmt->rowCount() > 0 ? 'Property approved and now Available.' : 'Only Pending properties can be approved.');
        } catch (PDOException $e) {
            flash('danger', friendly_db_error($e));
        }
    } elseif ($propertyId > 0 && $action === 'reject') {
        try {
            $imagePaths = property_image_paths($pdo, $propertyId);
            $stmt = $pdo->prepare("DELETE FROM properties WHERE property_id = ? AND status = 'Pending'");
            $stmt->execute([$propertyId]);
            if ($stmt->rowCount() > 0) {
                delete_uploaded_files($imagePaths);
                flash('success', 'Pending property rejected and deleted.');
            } else {
                flash('warning', 'Only Pending properties can be rejected.');
            }
        } catch (PDOException $e) {
            flash('danger', friendly_db_error($e));
        }
    } elseif ($propertyId > 0 && $action === 'assign_agent') {
        $agentId = max(0, (int) ($_POST['agent_id'] ?? 0));
        try {
            if ($agentId > 0) {
                $check = $pdo->prepare('SELECT COUNT(*) FROM agents WHERE agent_id = ?');
                $check->execute([$agentId]);
                if ((int) $check->fetchColumn() === 0) {
                    throw new RuntimeException('That agent does not exist.');
                }
            }
            $pdo->prepare('UPDATE properties SET agent_id = ? WHERE property_id = ?')
                ->execute([$agentId > 0 ? $agentId : null, $propertyId]);
            flash('success', $agentId > 0 ? 'Agent assigned.' : 'Agent removed.');
        } catch (RuntimeException $e) {
            flash('danger', $e->getMessage());
        } catch (PDOException $e) {
            flash('danger', friendly_db_error($e));
        }
    }
    redirect($pageUrl);
}

$pending = $pdo->query(
    "SELECT p.property_id, p.title, p.price, p.listing_type, p.bedrooms, p.area_sqft, p.created_at,
            t.type_name, l.locality_name, l.pincode, c.city_name,
            u.name AS owner_name,
            COALESCE(
                (SELECT pi.file_path FROM property_images pi
                  WHERE pi.property_id = p.property_id
                  ORDER BY pi.is_cover DESC, pi.image_id ASC LIMIT 1),
                'assets/img/placeholder.svg'
            ) AS cover_image
       FROM properties p
       JOIN property_types t ON t.type_id = p.type_id
       JOIN localities l     ON l.locality_id = p.locality_id
       JOIN pincodes pc      ON pc.pincode = l.pincode
       JOIN cities c         ON c.city_id = pc.city_id
       JOIN owners o         ON o.owner_id = p.owner_id
       JOIN users u          ON u.user_id = o.user_id
      WHERE p.status = 'Pending'
      ORDER BY p.property_id ASC"
)->fetchAll();

$agents = $pdo->query(
    'SELECT a.agent_id, u.name, a.agency_name
       FROM agents a JOIN users u ON u.user_id = a.user_id
      ORDER BY u.name ASC'
)->fetchAll();

$allProperties = $pdo->query(
    'SELECT p.property_id, p.title, p.price, p.listing_type, p.status, p.agent_id,
            l.locality_name, c.city_name,
            u.name AS owner_name
       FROM properties p
       JOIN localities l ON l.locality_id = p.locality_id
       JOIN pincodes pc  ON pc.pincode = l.pincode
       JOIN cities c     ON c.city_id = pc.city_id
       JOIN owners o     ON o.owner_id = p.owner_id
       JOIN users u      ON u.user_id = o.user_id
      ORDER BY p.property_id DESC'
)->fetchAll();

$pageTitle = 'Manage Properties';
$activeNav = 'masters';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">
            Manage Properties <span class="eh-page-count">(<?= count($allProperties) ?>)</span>
        </h1>
        <div class="small eh-muted">Approve pending listings and assign agents.</div>
    </div>
    <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<div class="eh-card eh-card-pad mb-3">
    <h2 class="h6 fw-semibold mb-1">Pending Properties <span class="eh-page-count">(<?= count($pending) ?>)</span></h2>
    <p class="small eh-muted mb-3">Approve makes a listing Available. Reject deletes it.</p>

    <?php if ($pending === []): ?>
        <p class="small eh-muted mb-0">No properties are waiting for approval.</p>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($pending as $prop): ?>
                <div class="col-md-6 col-xl-4">
                    <article class="eh-property-card">
                        <div class="eh-property-media">
                            <img src="<?= e(base_url($prop['cover_image'])) ?>"
                                 alt="<?= e($prop['title']) ?>"
                                 loading="eager" decoding="async"
                                 onerror="this.onerror=null;this.src='<?= e(base_url('assets/img/placeholder.svg')) ?>';">
                            <span class="eh-listing-badge"><?= $prop['listing_type'] === 'Rent' ? 'For Rent' : 'For Sale' ?></span>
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
                            <span class="eh-chip">Owner: <?= e($prop['owner_name']) ?></span>
                        </div>

                        <div class="eh-property-footer">
                            <div class="eh-property-price">
                                <?= e(money($prop['price'])) ?><?php if ($prop['listing_type'] === 'Rent'): ?><small>/month</small><?php endif; ?>
                            </div>
                            <span class="eh-badge <?= e(status_badge_class($prop['status'] ?? 'Pending')) ?>">Pending</span>
                        </div>

                        <div class="d-flex gap-2 mt-3">
                            <form method="POST" action="<?= e($pageUrl) ?>" class="m-0 flex-grow-1">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="approve">
                                <input type="hidden" name="property_id" value="<?= (int) $prop['property_id'] ?>">
                                <button type="submit" class="btn btn-primary btn-sm w-100">Approve</button>
                            </form>
                            <form method="POST" action="<?= e($pageUrl) ?>" class="m-0"
                                  onsubmit="return confirm('Reject and delete this pending property?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reject">
                                <input type="hidden" name="property_id" value="<?= (int) $prop['property_id'] ?>">
                                <button type="submit" class="btn btn-outline-primary btn-sm">Reject</button>
                            </form>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="eh-card eh-card-pad">
    <h2 class="h6 fw-semibold mb-3">All Properties &amp; Agent Assignment</h2>

    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr class="small eh-muted">
                    <th>#</th>
                    <th>Property</th>
                    <th>Owner</th>
                    <th>Price</th>
                    <th>Status</th>
                    <th style="min-width: 260px;">Agent</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allProperties as $prop): ?>
                    <tr>
                        <td class="small eh-muted"><?= (int) $prop['property_id'] ?></td>
                        <td>
                            <div class="fw-semibold small"><?= e($prop['title']) ?></div>
                            <div class="small eh-muted"><?= e($prop['locality_name'] . ', ' . $prop['city_name']) ?></div>
                        </td>
                        <td class="small"><?= e($prop['owner_name']) ?></td>
                        <td class="small eh-price"><?= e(money($prop['price'])) ?></td>
                        <td><span class="eh-badge <?= e(status_badge_class($prop['status'])) ?>"><?= e($prop['status']) ?></span></td>
                        <td>
                            <form method="POST" action="<?= e($pageUrl) ?>" class="d-flex gap-2 m-0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="assign_agent">
                                <input type="hidden" name="property_id" value="<?= (int) $prop['property_id'] ?>">
                                <select class="form-select form-select-sm" name="agent_id" aria-label="Assign agent">
                                    <option value="0">Unassigned</option>
                                    <?php foreach ($agents as $agent): ?>
                                        <option value="<?= (int) $agent['agent_id'] ?>"
                                            <?= (int) $prop['agent_id'] === (int) $agent['agent_id'] ? 'selected' : '' ?>>
                                            <?= e($agent['name']) ?><?= $agent['agency_name'] ? ' (' . e($agent['agency_name']) . ')' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
