<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/config/db.php';

$pageTitle = 'Home';
$user      = current_user();
$activeNav = $user ? ($user['role'] === 'Owner' ? 'browse' : ($user['role'] === 'Client' ? 'properties' : 'home')) : 'home';

// Live COUNT statistics from the database
$stats = [
    'listings' => (int) $pdo->query('SELECT COUNT(*) FROM v_available_properties')->fetchColumn(),
    'agents'   => (int) $pdo->query('SELECT COUNT(*) FROM agents')->fetchColumn(),
    'cities'   => (int) $pdo->query('SELECT COUNT(*) FROM cities')->fetchColumn(),
    'deals'    => (int) $pdo->query("SELECT COUNT(*) FROM deals WHERE status IN ('Active', 'Completed')")->fetchColumn(),
];

// Dropdown data for Hero search card
$cities = $pdo->query('SELECT city_id, city_name, state FROM cities ORDER BY city_name ASC')->fetchAll();
$propertyTypes = $pdo->query('SELECT type_id, type_name FROM property_types ORDER BY type_name ASC')->fetchAll();

// Featured available properties (up to 6) with cover photo
$featuredStmt = $pdo->query(
    "SELECT v.property_id, v.title, v.area_sqft, v.bedrooms, v.price, v.listing_type,
            v.type_name, v.locality_name, v.pincode, v.city_id, v.city_name,
            COALESCE(
                (SELECT pi.file_path FROM property_images pi
                  WHERE pi.property_id = v.property_id
                  ORDER BY pi.is_cover DESC, pi.image_id ASC
                  LIMIT 1),
                'assets/img/sample-sale.svg'
            ) AS cover_image
       FROM v_available_properties v
      ORDER BY v.property_id ASC
      LIMIT 6"
);
$featuredProperties = $featuredStmt->fetchAll();

// Batch-load amenities for the featured properties (no N+1)
$amenitiesByProperty = [];
if (!empty($featuredProperties)) {
    $ids = array_map(static fn (array $row): int => (int) $row['property_id'], $featuredProperties);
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

// Pick hero showcase property (prefer a high-value Villa or first available listing)
$heroShowcase = $featuredProperties[2] ?? ($featuredProperties[0] ?? null);

// City listing counts for map teaser quick pills
$cityCounts = $pdo->query(
    "SELECT c.city_id, c.city_name, COUNT(v.property_id) AS listing_count
       FROM cities c
       LEFT JOIN v_available_properties v ON v.city_id = c.city_id
      GROUP BY c.city_id, c.city_name
      ORDER BY listing_count DESC, c.city_name ASC"
)->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- 1. Hero Section -->
<section class="eh-hero-card mb-4">
    <div class="row g-4 align-items-stretch">
        <div class="col-lg-7 d-flex flex-column justify-content-center">
            <div>
                <span class="eh-hero-eyebrow">Verified Real Estate Platform</span>
                <h1 class="eh-hero-title">Find, visit and close your next property in one place.</h1>
                <p class="eh-hero-subtitle">
                    Browse verified homes, villas, plots and commercial spaces across Indore, Bhopal, Pune and Jaipur with transparent pricing and conflict-free site visits.
                </p>
            </div>

            <form action="<?= e(base_url('search.php')) ?>" method="GET" class="eh-hero-search-card" id="heroSearchForm">
                <input type="hidden" name="listing_type" id="heroListingType" value="">

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="eh-segmented" role="group" aria-label="Listing type">
                        <button type="button" class="eh-segmented-btn active" data-listing-value="">All</button>
                        <button type="button" class="eh-segmented-btn" data-listing-value="Sale">Buy</button>
                        <button type="button" class="eh-segmented-btn" data-listing-value="Rent">Rent</button>
                    </div>
                    <span class="small eh-muted">Live search across <?= (int) $stats['listings'] ?> available listings</span>
                </div>

                <div class="row g-2 align-items-end">
                    <div class="col-sm-6 col-md-4">
                        <label class="form-label" for="heroCity">City</label>
                        <select class="form-select" id="heroCity" name="city_id">
                            <option value="">All Cities</option>
                            <?php foreach ($cities as $c): ?>
                                <option value="<?= (int) $c['city_id'] ?>">
                                    <?= e($c['city_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-sm-6 col-md-4">
                        <label class="form-label" for="heroType">Property Type</label>
                        <select class="form-select" id="heroType" name="type_id">
                            <option value="">All Types</option>
                            <?php foreach ($propertyTypes as $t): ?>
                                <option value="<?= (int) $t['type_id'] ?>">
                                    <?= e($t['type_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-sm-6 col-md-4">
                        <label class="form-label" for="heroBudget">Max Budget</label>
                        <select class="form-select" id="heroBudget" name="max_price">
                            <option value="">Any Budget</option>
                            <option value="30000">Up to <?= e(money(30000)) ?></option>
                            <option value="100000">Up to <?= e(money(100000)) ?></option>
                            <option value="5000000">Up to <?= e(money(5000000)) ?></option>
                            <option value="10000000">Up to <?= e(money(10000000)) ?></option>
                            <option value="20000000">Up to <?= e(money(20000000)) ?></option>
                        </select>
                    </div>

                    <div class="col-12 pt-1 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="small eh-muted">
                            Need more filters? Use bedrooms and keyword search on the next screen.
                        </div>
                        <button type="submit" class="btn btn-primary px-4">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                            <span>Search Properties</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div class="col-lg-5">
            <div class="eh-hero-media">
                <img src="<?= e(base_url($heroShowcase ? $heroShowcase['cover_image'] : 'assets/img/seed/p03.jpg')) ?>"
                     alt="<?= e($heroShowcase ? $heroShowcase['title'] : 'Featured villa on EstateHub') ?>">

                <?php if ($heroShowcase): ?>
                    <a href="<?= e(base_url('search.php?city_id=' . (int) $heroShowcase['city_id'] . '&property_id=' . (int) $heroShowcase['property_id'])) ?>"
                       class="eh-hero-float-card text-decoration-none">
                        <div class="min-w-0">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="eh-badge <?= $heroShowcase['listing_type'] === 'Sale' ? 'eh-badge-sale' : 'eh-badge-rent' ?>">
                                    <?= $heroShowcase['listing_type'] === 'Sale' ? 'For Sale' : 'For Rent' ?>
                                </span>
                                <span class="small eh-muted text-truncate"><?= e($heroShowcase['locality_name'] . ', ' . $heroShowcase['city_name']) ?></span>
                            </div>
                            <div class="fw-semibold text-truncate" style="color: var(--eh-text);">
                                <?= e($heroShowcase['title']) ?>
                            </div>
                        </div>
                        <div class="eh-price text-nowrap">
                            <?= e(money($heroShowcase['price'])) ?><?= $heroShowcase['listing_type'] === 'Rent' ? '<small class="eh-muted fw-normal">/mo</small>' : '' ?>
                        </div>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- 2. Live Database Stats Strip -->
<section class="row g-3 mb-4" aria-label="Platform statistics">
    <div class="col-6 col-lg-3">
        <div class="eh-stat-card">
            <div class="eh-stat-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                    <polyline points="9 22 9 12 15 12 15 22"></polyline>
                </svg>
            </div>
            <div>
                <div class="eh-stat-value"><?= (int) $stats['listings'] ?></div>
                <div class="eh-stat-label">Active Listings</div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-3">
        <div class="eh-stat-card">
            <div class="eh-stat-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                </svg>
            </div>
            <div>
                <div class="eh-stat-value"><?= (int) $stats['agents'] ?></div>
                <div class="eh-stat-label">Licensed Agents</div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-3">
        <div class="eh-stat-card">
            <div class="eh-stat-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                    <circle cx="12" cy="10" r="3"></circle>
                </svg>
            </div>
            <div>
                <div class="eh-stat-value"><?= (int) $stats['cities'] ?></div>
                <div class="eh-stat-label">Cities Covered</div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-3">
        <div class="eh-stat-card">
            <div class="eh-stat-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                    <polyline points="22 4 12 14.01 9 11.01"></polyline>
                </svg>
            </div>
            <div>
                <div class="eh-stat-value"><?= (int) $stats['deals'] ?></div>
                <div class="eh-stat-label">Closed Deals</div>
            </div>
        </div>
    </div>
</section>

<!-- 3. Featured Properties Row (from v_available_properties) -->
<section class="mb-4">
    <div class="eh-section-header">
        <div>
            <h2 class="eh-section-title">Featured Properties</h2>
            <p class="small eh-muted m-0">Approved listings currently available for sale and rent</p>
        </div>
        <a href="<?= e(base_url('search.php')) ?>" class="btn btn-outline-primary btn-sm">View All Listings</a>
    </div>

    <?php if (empty($featuredProperties)): ?>
        <div class="eh-empty-state">
            <h3 class="h6 fw-semibold mb-1">No Available Properties Yet</h3>
            <p class="small eh-muted mb-0">Approved listings from the database will appear here automatically.</p>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($featuredProperties as $prop): ?>
                <?php
                    $pid       = (int) $prop['property_id'];
                    $amenities = array_slice($amenitiesByProperty[$pid] ?? [], 0, 2);
                    $isRent    = $prop['listing_type'] === 'Rent';
                    $detailUrl = base_url('search.php?city_id=' . (int) $prop['city_id'] . '&property_id=' . $pid);
                ?>
                <div class="col-md-6 col-lg-4">
                    <article class="eh-property-card">
                        <a href="<?= e($detailUrl) ?>" class="eh-property-media d-block">
                            <img src="<?= e(base_url($prop['cover_image'])) ?>"
                                 alt="<?= e($prop['title']) ?>"
                                 loading="lazy">
                            <span class="eh-listing-badge"><?= $isRent ? 'For Rent' : 'For Sale' ?></span>
                        </a>

                        <h3 class="eh-property-title">
                            <a href="<?= e($detailUrl) ?>" class="text-reset"><?= e($prop['title']) ?></a>
                        </h3>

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
                            <a href="<?= e($detailUrl) ?>" class="btn btn-secondary btn-sm">View Listing</a>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- 4. How It Works (Four Roles) -->
<section class="mb-4">
    <div class="eh-section-header">
        <div>
            <h2 class="eh-section-title">How EstateHub Works</h2>
            <p class="small eh-muted m-0">One connected workflow across all four portals, enforced by the database</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-sm-6 col-lg-3">
            <div class="eh-step-card">
                <span class="eh-step-num">01</span>
                <h3 class="h6 fw-semibold mb-2">Owner Lists</h3>
                <p class="small eh-muted mb-0">
                    Property owners submit specifications, pricing, locality details, amenities and photos into the pending review queue.
                </p>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="eh-step-card">
                <span class="eh-step-num">02</span>
                <h3 class="h6 fw-semibold mb-2">Admin Approves</h3>
                <p class="small eh-muted mb-0">
                    Administrators verify listing details, assign a licensed real-estate agent, and publish the property as Available.
                </p>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="eh-step-card">
                <span class="eh-step-num">03</span>
                <h3 class="h6 fw-semibold mb-2">Client Searches &amp; Books</h3>
                <p class="small eh-muted mb-0">
                    Clients filter listings by city, budget and bedrooms, save favorites, send inquiries and book conflict-free site visits.
                </p>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="eh-step-card">
                <span class="eh-step-num">04</span>
                <h3 class="h6 fw-semibold mb-2">Agent Closes the Deal</h3>
                <p class="small eh-muted mb-0">
                    Agents close the deal in a single transaction that records the booking payment, updates status and computes commission.
                </p>
            </div>
        </div>
    </div>
</section>

<!-- 5. Map Teaser Section -->
<section class="eh-card eh-card-pad mb-4">
    <div class="row g-4 align-items-center">
        <div class="col-lg-5">
            <span class="eh-badge eh-badge-primary mb-2">Neighbourhood View</span>
            <h2 class="eh-section-title mb-2">Explore properties across four growing cities</h2>
            <p class="small eh-muted mb-3">
                Jump straight into filtered listings across popular residential and commercial pockets with pin-level pricing and instant availability.
            </p>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <?php foreach ($cityCounts as $cc): ?>
                    <a href="<?= e(base_url('search.php?city_id=' . (int) $cc['city_id'])) ?>" class="eh-chip text-decoration-none">
                        <span><?= e($cc['city_name']) ?></span>
                        <strong style="color: var(--eh-accent);"><?= (int) $cc['listing_count'] ?></strong>
                    </a>
                <?php endforeach; ?>
            </div>

            <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary">
                Open Full Search Grid
            </a>
        </div>

        <div class="col-lg-7">
            <div class="eh-map-teaser-canvas" aria-label="City listings map preview">
                <svg viewBox="0 0 640 340" class="w-100 h-100 d-block" style="min-height:330px;object-fit:cover;" aria-hidden="true">
                    <rect width="640" height="340" fill="none"/>
                    <path d="M0 90 C130 65, 220 135, 360 105 C490 80, 560 120, 640 95 L640 140 C550 165, 480 125, 355 150 C215 178, 125 112, 0 136 Z" fill="#B8D4F6" fill-opacity="0.55"/>
                    <g stroke="#FFFFFF" stroke-opacity="0.72" stroke-width="5" fill="none">
                        <path d="M0 48 L640 62"/>
                        <path d="M0 218 L640 198"/>
                        <path d="M0 282 L640 296"/>
                        <path d="M115 0 L142 340"/>
                        <path d="M295 0 L272 340"/>
                        <path d="M475 0 L505 340"/>
                    </g>
                    <g stroke="#1677FF" stroke-opacity="0.22" stroke-width="2" fill="none">
                        <path d="M40 175 L610 160"/>
                        <path d="M395 15 L385 325"/>
                    </g>
                </svg>

                <?php
                    $pinPositions = [
                        ['left' => '24%', 'top' => '34%'],
                        ['left' => '52%', 'top' => '28%'],
                        ['left' => '76%', 'top' => '42%'],
                        ['left' => '68%', 'top' => '72%'],
                    ];
                    foreach (array_slice($featuredProperties, 0, 4) as $idx => $pinProp):
                        $pos = $pinPositions[$idx];
                        $pinActive = $idx === 0;
                        $pinUrl = base_url('search.php?city_id=' . (int) $pinProp['city_id'] . '&property_id=' . (int) $pinProp['property_id']);
                ?>
                    <a href="<?= e($pinUrl) ?>"
                       class="eh-map-pin-tag"
                       style="left: <?= e($pos['left']) ?>; top: <?= e($pos['top']) ?>;">
                        <span class="eh-map-pill">
                            <?= $pinProp['listing_type'] === 'Sale' ? 'For Sale' : 'For Rent' ?>
                            &middot; <?= e(money($pinProp['price'])) ?>
                        </span>
                        <span class="eh-map-dot<?= $pinActive ? ' is-active' : '' ?>"></span>
                    </a>
                <?php endforeach; ?>

                <?php if (!empty($featuredProperties[0])): $firstProp = $featuredProperties[0]; ?>
                    <a href="<?= e(base_url('search.php?city_id=' . (int) $firstProp['city_id'] . '&property_id=' . (int) $firstProp['property_id'])) ?>"
                       class="eh-map-preview-box text-decoration-none">
                        <img src="<?= e(base_url($firstProp['cover_image'])) ?>" alt="<?= e($firstProp['title']) ?>">
                        <div class="min-w-0">
                            <div class="fw-semibold small text-truncate" style="color: var(--eh-text);"><?= e($firstProp['title']) ?></div>
                            <div class="eh-muted text-truncate" style="font-size:0.74rem;"><?= e($firstProp['locality_name'] . ', ' . $firstProp['city_name']) ?></div>
                            <div class="eh-price small mt-1"><?= e(money($firstProp['price'])) ?></div>
                        </div>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- 6. Call-to-Action Band -->
<section class="eh-cta-band mb-4">
    <div>
        <h2 class="h5 fw-semibold mb-1">Ready to find a home or manage your listings?</h2>
        <p class="small eh-muted mb-0">Sign in to your portal or explore available properties across all cities.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(base_url('search.php')) ?>" class="btn btn-secondary">Browse Listings</a>
        <?php if ($user !== null): ?>
            <a href="<?= e(base_url(strtolower($user['role']) . '/dashboard.php')) ?>" class="btn btn-primary">Open <?= e($user['role']) ?> Portal</a>
        <?php else: ?>
            <a href="<?= e(base_url('auth/register.php')) ?>" class="btn btn-primary">Get Started</a>
        <?php endif; ?>
    </div>
</section>

<!-- 7. Footer -->
<footer class="eh-footer">
    <div>
        <div class="fw-semibold" style="color: var(--eh-text);">EstateHub &mdash; Real Estate Management System</div>
        <div class="small eh-muted">DBMS Mini Project &middot; Department of CSE, Acropolis Institute of Technology &amp; Research, Indore</div>
    </div>
    <div class="small eh-muted text-md-end">
        <div>Built by <strong style="color: var(--eh-text);">Avni Mandwe</strong> &amp; <strong style="color: var(--eh-text);">Bhavya Rathore</strong></div>
        <div>Supervised by Prof. Kavita Namdeo</div>
    </div>
</footer>

<script>
(function () {
    var form = document.getElementById('heroSearchForm');
    if (!form) return;
    var hiddenInput = document.getElementById('heroListingType');
    var buttons = form.querySelectorAll('[data-listing-value]');
    buttons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            buttons.forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            hiddenInput.value = btn.getAttribute('data-listing-value') || '';
        });
    });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
