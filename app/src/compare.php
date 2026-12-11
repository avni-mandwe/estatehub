<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/config/db.php';

$user = current_user();
$role = $user['role'] ?? 'Guest';

$rawIds = (string) ($_GET['ids'] ?? '');
$ids = [];
foreach (explode(',', $rawIds) as $part) {
    $id = (int) trim($part);
    if ($id > 0 && !in_array($id, $ids, true)) {
        $ids[] = $id;
    }
}
$ids = array_slice($ids, 0, 3);

$properties = [];
if ($ids !== []) {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT p.property_id, p.title, p.price, p.area_sqft, p.bedrooms, p.listing_type, p.status,
                p.owner_id, p.agent_id, t.type_name, l.locality_name, l.pincode, c.city_name,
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
          WHERE p.property_id IN ({$placeholders})
          ORDER BY FIELD(p.property_id, {$placeholders})"
    );
    $stmt->execute(array_merge($ids, $ids));
    foreach ($stmt->fetchAll() as $row) {
        $canSee = $row['status'] === 'Available'
            || $role === 'Admin'
            || ($role === 'Owner' && (int) $row['owner_id'] === (int) ($user['owner_id'] ?? 0))
            || ($role === 'Agent' && (int) $row['agent_id'] === (int) ($user['agent_id'] ?? 0));
        if ($canSee) {
            $properties[] = $row;
        }
    }
}

// Best value per row (only among the compared properties)
$bestPrice = null;
$bestSqftPrice = null;
$bestArea = null;
$bestBeds = null;
foreach ($properties as $row) {
    $price = (float) $row['price'];
    $area  = (float) $row['area_sqft'];
    $sqftPrice = $area > 0 ? $price / $area : null;

    $bestPrice = $bestPrice === null ? $price : min($bestPrice, $price);
    $bestArea  = $bestArea === null ? $area : max($bestArea, $area);
    $bestBeds  = $bestBeds === null ? (int) $row['bedrooms'] : max($bestBeds, (int) $row['bedrooms']);
    if ($sqftPrice !== null) {
        $bestSqftPrice = $bestSqftPrice === null ? $sqftPrice : min($bestSqftPrice, $sqftPrice);
    }
}

$pageTitle = 'Compare Properties';
$activeNav = 'compare';
require_once __DIR__ . '/includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Compare Properties <span class="eh-page-count">(<?= count($properties) ?>/3)</span></h1>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-secondary btn-sm" id="compareClear">Clear comparison</button>
        <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Back to Search</a>
    </div>
</div>

<?php if ($properties === []): ?>
    <div class="eh-empty-state">
        <div class="eh-empty-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
            </svg>
        </div>
        <h2 class="h6 fw-semibold mb-1">Nothing to Compare Yet</h2>
        <p class="small eh-muted mb-3">Tick Compare on up to 3 property cards, then open the compare bar.</p>
        <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Find Properties</a>
    </div>
<?php else: ?>
    <div class="eh-card eh-card-pad">
        <div class="table-responsive">
            <table class="table align-middle mb-0 eh-compare-table">
                <thead>
                    <tr>
                        <th style="min-width: 140px;">Feature</th>
                        <?php foreach ($properties as $property): ?>
                            <th style="min-width: 220px;">
                                <a href="<?= e(base_url('property.php?id=' . (int) $property['property_id'])) ?>" class="text-decoration-none">
                                    <img src="<?= e(base_url($property['cover_image'])) ?>" alt="<?= e($property['title']) ?>"
                                         style="width:100%;height:110px;object-fit:cover;border-radius:10px;margin-bottom:8px;">
                                    <span class="d-block small fw-semibold" style="color: var(--eh-text);"><?= e($property['title']) ?></span>
                                </a>
                                <button type="button" class="btn btn-outline-primary btn-sm mt-2 compare-remove"
                                        data-property="<?= (int) $property['property_id'] ?>">Remove</button>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $rows = [
                        'Price'          => static fn (array $p): string => money($p['price']) . ($p['listing_type'] === 'Rent' ? ' / month' : ''),
                        'Listing type'   => static fn (array $p): string => (string) $p['listing_type'],
                        'Price per sq.ft' => static fn (array $p): string => (float) $p['area_sqft'] > 0
                            ? money((float) $p['price'] / (float) $p['area_sqft'])
                            : '—',
                        'Area (sq.ft)'   => static fn (array $p): string => number_format((float) $p['area_sqft']),
                        'Bedrooms'       => static fn (array $p): string => (string) (int) $p['bedrooms'],
                        'Property type'  => static fn (array $p): string => (string) $p['type_name'],
                        'Locality'       => static fn (array $p): string => (string) $p['locality_name'],
                        'City'           => static fn (array $p): string => (string) $p['city_name'],
                        'Pincode'        => static fn (array $p): string => (string) $p['pincode'],
                    ];
                    $bestRows = [
                        'Price'           => $bestPrice,
                        'Price per sq.ft' => $bestSqftPrice,
                        'Area (sq.ft)'    => $bestArea,
                        'Bedrooms'        => $bestBeds,
                    ];
                    ?>
                    <?php foreach ($rows as $label => $render): ?>
                        <tr>
                            <td class="small fw-semibold"><?= e($label) ?></td>
                            <?php foreach ($properties as $property): ?>
                                <?php
                                    $isBest = false;
                                    if (array_key_exists($label, $bestRows) && $bestRows[$label] !== null) {
                                        $value = match ($label) {
                                            'Price', 'Price per sq.ft' => (float) $property['area_sqft'] > 0
                                                ? ((float) $property['price'] / ($label === 'Price' ? 1 : (float) $property['area_sqft']))
                                                : null,
                                            'Area (sq.ft)' => (float) $property['area_sqft'],
                                            'Bedrooms'     => (int) $property['bedrooms'],
                                            default        => null,
                                        };
                                        $isBest = $value !== null && abs($value - (float) $bestRows[$label]) < 0.01;
                                    }
                                ?>
                                <td class="small<?= $isBest ? ' eh-best' : '' ?>">
                                    <?= e($render($property)) ?>
                                    <?php if ($isBest): ?><span class="eh-badge eh-badge-success ms-2">Best</span><?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <p class="small eh-muted mt-2">Best value is highlighted in each row: lowest price, lowest price per sq.ft, largest area and most bedrooms.</p>

    <script>
    $(function () {
        var ids = <?= json_encode(array_map('intval', array_column($properties, 'property_id'))) ?>;
        function goTo(list) {
            if (!list.length) { window.location.href = <?= json_encode(base_url('compare.php')) ?>; return; }
            window.location.href = <?= json_encode(base_url('compare.php')) ?> + '?ids=' + list.join(',');
        }
        $('.compare-remove').on('click', function () {
            var id = $(this).data('property');
            goTo(ids.filter(function (item) { return item !== id; }));
        });
        $('#compareClear').on('click', function () {
            localStorage.removeItem('eh_compare');
            window.location.href = <?= json_encode(base_url('search.php')) ?>;
        });
    });
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
