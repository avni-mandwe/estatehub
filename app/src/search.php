<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/config/db.php';

$pageTitle = 'Search Properties';
$user      = current_user();
$activeNav = $user ? ($user['role'] === 'Owner' ? 'browse' : ($user['role'] === 'Client' ? 'properties' : 'search')) : 'search';

// Read & sanitize GET filter parameters
$q            = trim((string) ($_GET['q'] ?? ''));
$cityId       = (int) ($_GET['city_id'] ?? 0);
$typeId       = (int) ($_GET['type_id'] ?? 0);
$listingType  = trim((string) ($_GET['listing_type'] ?? ''));
if (!in_array($listingType, ['Sale', 'Rent'], true)) {
    $listingType = '';
}
$minPrice     = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? max(0, (float) $_GET['min_price']) : null;
$maxPrice     = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? max(0, (float) $_GET['max_price']) : null;
$bedrooms     = max(0, (int) ($_GET['bedrooms'] ?? 0));
$highlightId  = max(0, (int) ($_GET['property_id'] ?? 0));
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 6;

// Build prepared WHERE clauses against v_available_properties
$where  = [];
$params = [];

if ($q !== '') {
    $where[] = '(v.title LIKE ? OR v.locality_name LIKE ? OR v.city_name LIKE ? OR v.pincode LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($cityId > 0) {
    $where[] = 'v.city_id = ?';
    $params[] = $cityId;
}
if ($typeId > 0) {
    $where[] = 'v.type_id = ?';
    $params[] = $typeId;
}
if ($listingType !== '') {
    $where[] = 'v.listing_type = ?';
    $params[] = $listingType;
}
if ($minPrice !== null) {
    $where[] = 'v.price >= ?';
    $params[] = $minPrice;
}
if ($maxPrice !== null && $maxPrice > 0) {
    $where[] = 'v.price <= ?';
    $params[] = $maxPrice;
}
if ($bedrooms > 0) {
    $where[] = 'v.bedrooms >= ?';
    $params[] = $bedrooms;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Count total matches
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM v_available_properties v {$whereSql}");
$countStmt->execute($params);
$totalMatches = (int) $countStmt->fetchColumn();

$pagination = paginate($totalMatches, $page, $perPage);

// Fetch paged properties
$sql = "SELECT v.property_id, v.title, v.area_sqft, v.bedrooms, v.price, v.listing_type,
               v.type_id, v.type_name, v.locality_id, v.locality_name, v.pincode,
               v.city_id, v.city_name,
               COALESCE(
                   (SELECT pi.file_path FROM property_images pi
                     WHERE pi.property_id = v.property_id
                     ORDER BY pi.is_cover DESC, pi.image_id ASC
                     LIMIT 1),
                   'assets/img/sample-sale.svg'
               ) AS cover_image
          FROM v_available_properties v
          {$whereSql}
         ORDER BY " . ($highlightId > 0 ? "(v.property_id = {$highlightId}) DESC, " : '') . "v.property_id DESC
         LIMIT {$pagination['per_page']} OFFSET {$pagination['offset']}";

$listStmt = $pdo->prepare($sql);
$listStmt->execute($params);
$properties = $listStmt->fetchAll();

// Batch-load amenities
$amenitiesByProperty = [];
if (!empty($properties)) {
    $ids = array_map(static fn (array $r): int => (int) $r['property_id'], $properties);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $amStmt = $pdo->prepare(
        "SELECT pa.property_id, a.amenity_name
           FROM property_amenities pa
           JOIN amenities a ON a.amenity_id = pa.amenity_id
          WHERE pa.property_id IN ({$placeholders})
          ORDER BY a.amenity_id ASC"
    );
    $amStmt->execute($ids);
    foreach ($amStmt->fetchAll() as $amRow) {
        $amenitiesByProperty[(int) $amRow['property_id']][] = $amRow['amenity_name'];
    }
}

$cities        = $pdo->query('SELECT city_id, city_name FROM cities ORDER BY city_name ASC')->fetchAll();
$propertyTypes = $pdo->query('SELECT type_id, type_name FROM property_types ORDER BY type_name ASC')->fetchAll();

$activeFilterParams = array_filter([
    'q'            => $q,
    'city_id'      => $cityId ?: null,
    'type_id'      => $typeId ?: null,
    'listing_type' => $listingType,
    'min_price'    => $minPrice,
    'max_price'    => $maxPrice,
    'bedrooms'     => $bedrooms ?: null,
], static fn ($v) => $v !== null && $v !== '');

require_once __DIR__ . '/includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">
            Properties Grid <span class="eh-page-count">(<?= (int) $totalMatches ?>)</span>
        </h1>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <?php if (!empty($activeFilterParams)): ?>
            <a href="<?= e(base_url('search.php')) ?>" class="btn btn-secondary btn-sm">Clear Filters</a>
        <?php endif; ?>
        <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline-primary btn-sm">Back to Home</a>
    </div>
</div>

<form action="<?= e(base_url('search.php')) ?>" method="GET" id="searchFilterForm">
    <input type="hidden" name="listing_type" id="searchListingType" value="<?= e($listingType) ?>">
    <input type="hidden" name="bedrooms" id="searchBedrooms" value="<?= (int) $bedrooms ?>">

    <!-- Top Search & Segmented Control Toolbar -->
    <div class="eh-card eh-card-pad mb-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="eh-search-pill flex-grow-1" style="max-width: 380px;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="eh-muted" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search by title, locality, city or pincode" aria-label="Search properties">
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="eh-segmented" role="group" aria-label="Listing type filter">
                    <button type="button" class="eh-segmented-btn<?= $listingType === '' ? ' active' : '' ?>" data-search-listing="">All</button>
                    <button type="button" class="eh-segmented-btn<?= $listingType === 'Rent' ? ' active' : '' ?>" data-search-listing="Rent">Rent</button>
                    <button type="button" class="eh-segmented-btn<?= $listingType === 'Sale' ? ' active' : '' ?>" data-search-listing="Sale">Buy</button>
                </div>

                <button type="submit" class="btn btn-primary btn-sm px-3">Apply</button>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <!-- Results Grid -->
        <div class="col-lg-8 col-xl-9">
            <?php if (empty($properties)): ?>
                <div class="eh-empty-state">
                    <div class="eh-empty-icon">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                            <polyline points="9 22 9 12 15 12 15 22"></polyline>
                        </svg>
                    </div>
                    <h2 class="h6 fw-semibold mb-1">No Matching Properties Found</h2>
                    <p class="small eh-muted mb-3">Try adjusting your city, property type, budget, or bedroom filters.</p>
                    <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Reset All Filters</a>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($properties as $prop): ?>
                        <?php
                            $pid       = (int) $prop['property_id'];
                            $amenities = array_slice($amenitiesByProperty[$pid] ?? [], 0, 2);
                            $isRent    = $prop['listing_type'] === 'Rent';
                            $isFocus   = $highlightId === $pid;
                        ?>
                        <div class="col-md-6 col-xl-4">
                            <article class="eh-property-card"<?= $isFocus ? ' style="border-color: var(--eh-accent); box-shadow: var(--eh-shadow-card-hover);"' : '' ?>>
                                <div class="eh-property-media">
                                    <img src="<?= e(base_url($prop['cover_image'])) ?>"
                                         alt="<?= e($prop['title']) ?>"
                                         loading="lazy">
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
                                    <?php foreach ($amenities as $am): ?>
                                        <span class="eh-chip"><?= e($am) ?></span>
                                    <?php endforeach; ?>
                                </div>

                                <div class="eh-property-footer">
                                    <div class="eh-property-price">
                                        <?= e(money($prop['price'])) ?><?php if ($isRent): ?><small>/month</small><?php endif; ?>
                                    </div>
                                    <span class="eh-badge eh-badge-success">Available</span>
                                </div>
                            </article>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($pagination['total_pages'] > 1): ?>
                    <div class="mt-4 d-flex justify-content-center">
                        <?= render_pagination($pagination, base_url('search.php'), $activeFilterParams) ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Right Filter Panel -->
        <div class="col-lg-4 col-xl-3">
            <aside class="eh-filter-card">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h2 class="eh-filter-title m-0">Filter</h2>
                    <a href="<?= e(base_url('search.php')) ?>" class="small eh-muted">Reset</a>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="filterCity">City</label>
                    <select id="filterCity" name="city_id" class="form-select">
                        <option value="">All Cities</option>
                        <?php foreach ($cities as $c): ?>
                            <option value="<?= (int) $c['city_id'] ?>"<?= $cityId === (int) $c['city_id'] ? ' selected' : '' ?>>
                                <?= e($c['city_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="filterType">Property Type</label>
                    <select id="filterType" name="type_id" class="form-select">
                        <option value="">All Properties</option>
                        <?php foreach ($propertyTypes as $t): ?>
                            <option value="<?= (int) $t['type_id'] ?>"<?= $typeId === (int) $t['type_id'] ? ' selected' : '' ?>>
                                <?= e($t['type_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <div class="small fw-semibold mb-2">Budget Range (INR)</div>
                    <div class="row g-2">
                        <div class="col-6">
                            <input type="number" min="0" step="1000" name="min_price" class="form-control form-control-sm"
                                   placeholder="Min ₹" value="<?= $minPrice !== null ? e((string) (int) $minPrice) : '' ?>">
                        </div>
                        <div class="col-6">
                            <input type="number" min="0" step="1000" name="max_price" class="form-control form-control-sm"
                                   placeholder="Max ₹" value="<?= $maxPrice !== null ? e((string) (int) $maxPrice) : '' ?>">
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <div class="small fw-semibold mb-2">Bedrooms</div>
                    <div class="eh-bed-grid">
                        <?php foreach ([0 => 'Any', 1 => '1+', 2 => '2+', 3 => '3+', 4 => '4+', 5 => '5+'] as $bVal => $bLabel): ?>
                            <button type="button"
                                    class="eh-bed-pill<?= $bedrooms === $bVal ? ' active' : '' ?>"
                                    data-search-bed="<?= (int) $bVal ?>">
                                <?= e($bLabel) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100">Apply Filters</button>
            </aside>
        </div>
    </div>
</form>

<script>
(function () {
    var form = document.getElementById('searchFilterForm');
    if (!form) return;

    var listingInput = document.getElementById('searchListingType');
    var bedInput = document.getElementById('searchBedrooms');

    form.querySelectorAll('[data-search-listing]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            listingInput.value = btn.getAttribute('data-search-listing') || '';
            form.submit();
        });
    });

    form.querySelectorAll('[data-search-bed]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            bedInput.value = btn.getAttribute('data-search-bed') || '0';
            form.submit();
        });
    });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
