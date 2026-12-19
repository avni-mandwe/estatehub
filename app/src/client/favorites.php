<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Client');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$clientId = (int) ($user['client_id'] ?? 0);
$tab = (string) ($_GET['tab'] ?? 'all');
$tab = in_array($tab, ['all', 'available', 'unavailable'], true) ? $tab : 'all';

$stmt = $pdo->prepare(
    "SELECT p.property_id, p.title, p.price, p.listing_type, p.bedrooms, p.area_sqft,
            p.status, p.type_id, p.locality_id,
            t.type_name, l.locality_name, pc.city_id, c.city_name,
            COALESCE(
                (SELECT pi.file_path FROM property_images pi
                  WHERE pi.property_id = p.property_id
                  ORDER BY pi.is_cover DESC, pi.image_id ASC LIMIT 1),
                'assets/img/sample-sale.svg'
            ) AS cover_image,
            (SELECT al.old_value FROM audit_log al
              WHERE al.table_name = 'properties' AND al.record_id = p.property_id
                AND al.action = 'PRICE_CHANGE'
              ORDER BY al.log_id DESC LIMIT 1) AS last_old_price,
            (SELECT al.new_value FROM audit_log al
              WHERE al.table_name = 'properties' AND al.record_id = p.property_id
                AND al.action = 'PRICE_CHANGE'
              ORDER BY al.log_id DESC LIMIT 1) AS last_new_price
       FROM favorites f
       JOIN properties p     ON p.property_id = f.property_id
       JOIN property_types t ON t.type_id = p.type_id
       JOIN localities l     ON l.locality_id = p.locality_id
       JOIN pincodes pc      ON pc.pincode = l.pincode
       JOIN cities c         ON c.city_id = pc.city_id
      WHERE f.client_id = ?
      ORDER BY f.saved_on DESC"
);
$stmt->execute([$clientId]);
$allFavorites = $stmt->fetchAll();

$counts = ['all' => count($allFavorites), 'available' => 0, 'unavailable' => 0];
foreach ($allFavorites as $row) {
    if ($row['status'] === 'Available') {
        $counts['available']++;
    } elseif (in_array($row['status'], ['Sold', 'Rented'], true)) {
        $counts['unavailable']++;
    }
}

$favorites = array_values(array_filter($allFavorites, static function (array $row) use ($tab): bool {
    if ($tab === 'available') {
        return $row['status'] === 'Available';
    }
    if ($tab === 'unavailable') {
        return in_array($row['status'], ['Sold', 'Rented'], true);
    }
    return true;
}));

$pageTitle = 'My Favorites';
$activeNav = 'favorites';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">My Favorites <span class="eh-page-count">(<?= count($allFavorites) ?>)</span></h1>
    </div>
    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Browse Properties</a>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <?php
    $tabs = [
        'all'         => 'All (' . $counts['all'] . ')',
        'available'   => 'Available (' . $counts['available'] . ')',
        'unavailable' => 'Sold or Rented (' . $counts['unavailable'] . ')',
    ];
    ?>
    <?php foreach ($tabs as $key => $label): ?>
        <a href="<?= e(base_url('client/favorites.php?tab=' . $key)) ?>"
           class="btn btn-sm <?= $tab === $key ? 'btn-primary' : 'btn-secondary' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($favorites === []): ?>
    <div class="eh-empty-state">
        <div class="eh-empty-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 1 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path>
            </svg>
        </div>
        <h2 class="h6 fw-semibold mb-1">
            <?= $tab === 'unavailable' ? 'No Sold or Rented Favorites' : ($tab === 'available' ? 'No Available Favorites' : 'No Favorites Yet') ?>
        </h2>
        <p class="small eh-muted mb-3">Tap the heart on any property to save it here.</p>
        <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Find Properties</a>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($favorites as $prop): ?>
            <?php
            $isRent = $prop['listing_type'] === 'Rent';
            $isUnavailable = in_array($prop['status'], ['Sold', 'Rented'], true);
            $priceDropped = $prop['last_old_price'] !== null && $prop['last_new_price'] !== null
                && (float) $prop['last_new_price'] < (float) $prop['last_old_price'];
            $similarUrl = base_url('search.php?city_id=' . (int) $prop['city_id']
                . '&locality_id=' . (int) $prop['locality_id']
                . '&type_id=' . (int) $prop['type_id']);
            ?>
            <div class="col-md-6 col-xl-4">
                <article class="eh-property-card<?= $isUnavailable ? ' eh-fav-unavailable' : '' ?>">
                    <div class="eh-property-media">
                        <a href="<?= e(base_url('property.php?id=' . (int) $prop['property_id'])) ?>">
                            <img src="<?= e(base_url($prop['cover_image'])) ?>" alt="<?= e($prop['title']) ?>" loading="lazy">
                        </a>
                        <span class="eh-listing-badge"><?= $isRent ? 'For Rent' : 'For Sale' ?></span>
                        <?php if ($isUnavailable): ?>
                            <span class="eh-ribbon<?= $prop['status'] === 'Rented' ? ' is-rented' : '' ?>"><?= e($prop['status']) ?></span>
                        <?php endif; ?>
                    </div>

                    <a href="<?= e(base_url('property.php?id=' . (int) $prop['property_id'])) ?>" class="text-decoration-none">
                        <h3 class="eh-property-title"><?= e($prop['title']) ?></h3>
                    </a>

                    <div class="eh-property-locality">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                            <circle cx="12" cy="10" r="3"></circle>
                        </svg>
                        <span><?= e($prop['locality_name'] . ', ' . $prop['city_name']) ?></span>
                    </div>

                    <div class="eh-chips-row">
                        <span class="eh-chip"><?= e($prop['type_name']) ?></span>
                        <?php if ((int) $prop['bedrooms'] > 0): ?>
                            <span class="eh-chip"><?= (int) $prop['bedrooms'] ?> Beds</span>
                        <?php endif; ?>
                        <?= status_badge((string) $prop['status']) ?>
                        <?php if ($priceDropped): ?>
                            <span class="eh-chip" style="background: rgba(34,160,107,0.14); color: #1B7F55;">Price dropped</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($isUnavailable): ?>
                        <div class="small eh-muted mt-2">No longer available</div>
                    <?php endif; ?>

                    <div class="eh-property-footer">
                        <div class="eh-property-price">
                            <?php if ($priceDropped): ?>
                                <span class="eh-price-old"><?= e(money($prop['last_old_price'])) ?></span>
                            <?php endif; ?>
                            <?= e(money($prop['price'])) ?><?php if ($isRent): ?><small>/month</small><?php endif; ?>
                        </div>
                        <button type="button" class="eh-square-btn is-favorited fav-remove"
                                data-property="<?= (int) $prop['property_id'] ?>" aria-label="Remove from favorites">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 1 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path>
                            </svg>
                        </button>
                    </div>

                    <?php if ($isUnavailable): ?>
                        <div class="d-flex gap-2 mt-3">
                            <a href="<?= e($similarUrl) ?>" class="btn btn-primary btn-sm flex-grow-1">Find similar</a>
                            <button type="button" class="btn btn-secondary btn-sm fav-remove-text"
                                    data-property="<?= (int) $prop['property_id'] ?>">Remove</button>
                        </div>
                    <?php endif; ?>
                </article>
            </div>
        <?php endforeach; ?>
    </div>

    <script>
    $(function () {
        var csrf = <?= json_encode(csrf_token()) ?>;
        function removeFavorite(propertyId, onDone) {
            $.post(<?= json_encode(base_url('api/favorite_toggle.php')) ?>, { property_id: propertyId, csrf_token: csrf })
                .done(function (data) {
                    if (data.ok) {
                        ehToast(data.message, 'info');
                        if (onDone) { onDone(); }
                    } else {
                        ehToast(data.message || 'Could not remove the favorite.', 'danger');
                    }
                })
                .fail(function (xhr) {
                    ehToast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not remove the favorite.', 'danger');
                });
        }

        $('.fav-remove').on('click', function () {
            var btn = $(this);
            removeFavorite(btn.data('property'), function () {
                btn.closest('.col-md-6').remove();
                if ($('.fav-remove').length === 0) { window.location.reload(); }
            });
        });

        $('.fav-remove-text').on('click', function () {
            var btn = $(this);
            removeFavorite(btn.data('property'), function () {
                btn.closest('.col-md-6').remove();
                if ($('.fav-remove').length === 0) { window.location.reload(); }
            });
        });
    });
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
