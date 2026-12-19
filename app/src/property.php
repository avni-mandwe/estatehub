<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/config/db.php';

$propertyId = max(0, (int) ($_GET['id'] ?? 0));
$isPrint    = isset($_GET['print']);
$user       = current_user();
$role       = $user['role'] ?? 'Guest';

$stmt = $pdo->prepare(
    'SELECT p.*, t.type_name, l.locality_name, l.pincode,
            pc.city_id, c.city_name, c.state,
            COALESCE(u.name, \'\') AS agent_name,
            ou.name AS owner_name, ou.phone AS owner_phone
       FROM properties p
       JOIN property_types t ON t.type_id = p.type_id
       JOIN localities l     ON l.locality_id = p.locality_id
       JOIN pincodes pc      ON pc.pincode = l.pincode
       JOIN cities c         ON c.city_id = pc.city_id
       LEFT JOIN agents a    ON a.agent_id = p.agent_id
       LEFT JOIN users u     ON u.user_id = a.user_id
       JOIN owners o         ON o.owner_id = p.owner_id
       JOIN users ou         ON ou.user_id = o.user_id
      WHERE p.property_id = ? LIMIT 1'
);
$stmt->execute([$propertyId]);
$property = $stmt->fetch();

$canPreview = $property !== false && (
    $property['status'] === 'Available'
    || in_array($property['status'], ['Sold', 'Rented'], true)
    || ($role === 'Owner' && (int) $property['owner_id'] === (int) ($user['owner_id'] ?? 0))
    || ($role === 'Agent' && (int) $property['agent_id'] === (int) ($user['agent_id'] ?? 0))
    || $role === 'Admin'
);

// A client keeps access to a property they saved, asked about, visited or bought.
if (!$canPreview && $property !== false && $role === 'Client') {
    $accessStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM (
            SELECT 1 FROM favorites    WHERE client_id = ? AND property_id = ?
            UNION ALL SELECT 1 FROM inquiries  WHERE client_id = ? AND property_id = ?
            UNION ALL SELECT 1 FROM site_visits WHERE client_id = ? AND property_id = ?
            UNION ALL SELECT 1 FROM deals      WHERE client_id = ? AND property_id = ?
        ) AS client_links'
    );
    $clientId  = (int) ($user['client_id'] ?? 0);
    $propertyId = (int) $property['property_id'];
    $accessStmt->execute([$clientId, $propertyId, $clientId, $propertyId, $clientId, $propertyId, $clientId, $propertyId]);
    $canPreview = (int) $accessStmt->fetchColumn() > 0;
}

if (!$canPreview) {
    http_response_code(404);
    $pageTitle = 'Property Not Found';
    $activeNav = 'search';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="eh-empty-state">
        <div class="eh-empty-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
        </div>
        <h1 class="h6 fw-semibold mb-1">Property Not Found</h1>
        <p class="small eh-muted mb-3">This listing is not available, or it was removed.</p>
        <a href="<?= e(base_url('search.php')) ?>" class="btn btn-primary btn-sm">Browse Properties</a>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$imgStmt = $pdo->prepare('SELECT image_id, file_path FROM property_images WHERE property_id = ? ORDER BY is_cover DESC, image_id ASC');
$imgStmt->execute([$propertyId]);
$images = $imgStmt->fetchAll();
if ($images === []) {
    $images = [['image_id' => 0, 'file_path' => 'assets/img/sample-sale.svg']];
}

$amStmt = $pdo->prepare(
    'SELECT a.amenity_name FROM property_amenities pa JOIN amenities a ON a.amenity_id = pa.amenity_id
      WHERE pa.property_id = ? ORDER BY a.amenity_name ASC'
);
$amStmt->execute([$propertyId]);
$amenities = array_map('strval', $amStmt->fetchAll(PDO::FETCH_COLUMN));

$isClient  = $role === 'Client';
$isFav     = false;
if ($isClient) {
    $favStmt = $pdo->prepare('SELECT COUNT(*) FROM favorites WHERE client_id = ? AND property_id = ?');
    $favStmt->execute([(int) $user['client_id'], $propertyId]);
    $isFav = (int) $favStmt->fetchColumn() > 0;
}

$isRent    = $property['listing_type'] === 'Rent';
$hasAgent  = $property['agent_id'] !== null;

$historyStmt = $pdo->prepare(
    "SELECT old_value, new_value, changed_at
       FROM audit_log
      WHERE table_name = 'properties' AND record_id = ? AND action = 'PRICE_CHANGE'
      ORDER BY changed_at ASC, log_id ASC"
);
$historyStmt->execute([$propertyId]);
$priceHistory = $historyStmt->fetchAll();

$statusStmt = $pdo->prepare(
    "SELECT old_value, new_value, changed_at
       FROM audit_log
      WHERE table_name = 'properties' AND record_id = ? AND action = 'STATUS_CHANGE'
      ORDER BY changed_at ASC, log_id ASC"
);
$statusStmt->execute([$propertyId]);
$statusHistory = $statusStmt->fetchAll();

$isUnavailable = in_array($property['status'], ['Sold', 'Rented'], true);
$canSeeOwnerContact = $isPrint && (
    $role === 'Admin'
    || ($role === 'Owner' && (int) $property['owner_id'] === (int) ($user['owner_id'] ?? 0))
    || ($role === 'Agent' && (int) $property['agent_id'] === (int) ($user['agent_id'] ?? 0))
);
$similar = [];
if ($isUnavailable) {
    $price = (float) $property['price'];
    $low = $price * 0.8;
    $high = $price * 1.2;
    $simStmt = $pdo->prepare(
        "SELECT p.property_id, p.title, p.price, p.listing_type, p.bedrooms, p.area_sqft, p.status,
                t.type_name, l.locality_name, c.city_name,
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
          WHERE p.status = 'Available'
            AND p.property_id <> ?
            AND (p.locality_id = ? OR p.type_id = ?)
            AND p.price BETWEEN ? AND ?
          ORDER BY (p.locality_id = ?) DESC, ABS(p.price - ?) ASC
          LIMIT 3"
    );
    $simStmt->execute([$propertyId, $property['locality_id'], $property['type_id'], $low, $high, $property['locality_id'], $price]);
    $similar = $simStmt->fetchAll();
}

$loginUrl  = base_url('auth/login.php') . '?next=' . rawurlencode('/property.php?id=' . $propertyId);

$pageTitle = $isPrint ? 'Property sheet: ' . $property['title'] : (string) $property['title'];
$activeNav = 'search';
require_once __DIR__ . '/includes/header.php';
?>

<div class="eh-page-header<?= $isPrint ? ' eh-no-print' : '' ?>">
    <div>
        <h1 class="eh-page-title"><?= e($property['title']) ?></h1>
        <div class="small eh-muted"><?= e($property['locality_name'] . ', ' . $property['city_name'] . ' — ' . $property['pincode']) ?></div>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="eh-badge <?= $property['listing_type'] === 'Sale' ? 'eh-badge-sale' : 'eh-badge-rent' ?>">
            <?= $isRent ? 'For Rent' : 'For Sale' ?>
        </span>
        <?= status_badge((string) $property['status']) ?>
        <a href="<?= e(base_url('search.php')) ?>" class="btn btn-secondary btn-sm">Back to Search</a>
    </div>
</div>

<?php if ($isUnavailable): ?>
    <div class="eh-card eh-card-pad mb-3" style="border-left: 4px solid <?= $property['status'] === 'Sold' ? 'var(--eh-danger)' : '#6D28D9' ?>;">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h2 class="h6 fw-semibold mb-0">This property is no longer available</h2>
            <?= status_badge((string) $property['status']) ?>
        </div>
        <p class="small eh-muted mb-0 mt-1">Inquiry, site visits and compare are closed for this listing. Similar Available properties are shown below.</p>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="eh-card eh-card-pad mb-3">
            <div id="propertyGallery" class="carousel slide" data-bs-ride="carousel">
                <div class="carousel-inner" style="border-radius: 12px; overflow: hidden;">
                    <?php foreach ($images as $index => $image): ?>
                        <div class="carousel-item<?= $index === 0 ? ' active' : '' ?>">
                            <img src="<?= e(base_url($image['file_path'])) ?>" class="d-block w-100"
                                 alt="<?= e($property['title']) ?> photo <?= $index + 1 ?>"
                                 style="aspect-ratio: 16/9; object-fit: cover;">
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (count($images) > 1): ?>
                    <button class="carousel-control-prev" type="button" data-bs-target="#propertyGallery" data-bs-slide="prev">
                        <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                        <span class="visually-hidden">Previous</span>
                    </button>
                    <button class="carousel-control-next" type="button" data-bs-target="#propertyGallery" data-bs-slide="next">
                        <span class="carousel-control-next-icon" aria-hidden="true"></span>
                        <span class="visually-hidden">Next</span>
                    </button>
                <?php endif; ?>
            </div>

            <?php if (count($images) > 1): ?>
                <div class="d-flex gap-2 mt-2 flex-wrap">
                    <?php foreach ($images as $index => $image): ?>
                        <img src="<?= e(base_url($image['file_path'])) ?>" alt="Thumbnail <?= $index + 1 ?>"
                             class="eh-square-btn" style="width:72px;height:52px;object-fit:cover;cursor:pointer;padding:0;"
                             data-bs-target="#propertyGallery" data-bs-slide-to="<?= $index ?>">
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="eh-card eh-card-pad mb-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div class="eh-property-price" style="font-size: 1.4rem;">
                    <?= e(money($property['price'])) ?><?php if ($isRent): ?><small>/month</small><?php endif; ?>
                </div>
                <div class="eh-chips-row m-0">
                    <span class="eh-chip"><?= e($property['type_name']) ?></span>
                    <?php if ((int) $property['bedrooms'] > 0): ?>
                        <span class="eh-chip"><?= (int) $property['bedrooms'] ?> Beds</span>
                    <?php endif; ?>
                    <span class="eh-chip"><?= number_format((float) $property['area_sqft']) ?> sq.ft</span>
                </div>
            </div>

            <h2 class="h6 fw-semibold mb-2">Description</h2>
            <p class="small eh-muted mb-3"><?= nl2br(e($property['description'] ?: 'No description was added for this property.')) ?></p>

            <h2 class="h6 fw-semibold mb-2">Amenities</h2>
            <?php if ($amenities === []): ?>
                <p class="small eh-muted mb-0">No amenities listed.</p>
            <?php else: ?>
                <div class="eh-chips-row m-0">
                    <?php foreach ($amenities as $amenity): ?>
                        <span class="eh-chip"><?= e($amenity) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!$isRent): ?>
            <div class="eh-card eh-card-pad mb-3">
                <h2 class="h6 fw-semibold mb-1">EMI Calculator</h2>
                <p class="small eh-muted mb-3">Estimate a home loan for this price. This is not a bank offer.</p>

                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label d-flex justify-content-between" for="emiLoan">
                            <span>Loan amount</span>
                            <span class="fw-semibold" id="emiLoanLabel"></span>
                        </label>
                        <input type="range" class="form-range" id="emiLoan" min="100000" max="<?= (int) max(200000, (float) $property['price']) ?>" step="50000"
                               value="<?= (int) max(100000, (float) $property['price'] * 0.8) ?>">

                        <label class="form-label d-flex justify-content-between mt-3" for="emiRate">
                            <span>Interest rate (% per year)</span>
                            <span class="fw-semibold" id="emiRateLabel"></span>
                        </label>
                        <input type="range" class="form-range" id="emiRate" min="5" max="15" step="0.1" value="8.5">

                        <label class="form-label d-flex justify-content-between mt-3" for="emiTenure">
                            <span>Tenure</span>
                            <span class="fw-semibold" id="emiTenureLabel"></span>
                        </label>
                        <input type="range" class="form-range" id="emiTenure" min="1" max="30" step="1" value="20">
                    </div>
                    <div class="col-md-5">
                        <div class="eh-panel h-100">
                            <div class="small eh-muted">Monthly EMI</div>
                            <div class="eh-stat-value" id="emiResult" style="font-size: 1.6rem;">₹0</div>
                            <div class="small d-flex justify-content-between mt-3">
                                <span class="eh-muted">Total interest</span>
                                <span class="fw-semibold" id="emiInterest">₹0</span>
                            </div>
                            <div class="small d-flex justify-content-between mt-1">
                                <span class="eh-muted">Total payable</span>
                                <span class="fw-semibold" id="emiTotal">₹0</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-1">Price history</h2>
            <?php if ($priceHistory === []): ?>
                <p class="small eh-muted mb-0">No price changes recorded for this property.</p>
            <?php else: ?>
                <div style="height: 240px;"><canvas id="priceHistoryChart" aria-label="Price history line chart" role="img"></canvas></div>
            <?php endif; ?>
        </div>

        <div class="eh-card eh-card-pad">
            <h2 class="h6 fw-semibold mb-1">Status timeline</h2>
            <?php if ($statusHistory === []): ?>
                <p class="small eh-muted mb-0">No status changes recorded yet.</p>
            <?php else: ?>
                <ul class="eh-status-timeline mt-2">
                    <?php foreach ($statusHistory as $row): ?>
                        <li>
                            <div class="small fw-semibold"><?= e((string) $row['old_value']) ?> &rarr; <?= e((string) $row['new_value']) ?></div>
                            <div class="eh-timeline-when"><?= e(date('d M Y, h:i A', strtotime((string) $row['changed_at']))) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-2">Listed by</h2>
            <div class="small mb-1"><strong>Agent:</strong> <?= $property['agent_name'] !== '' ? e($property['agent_name']) : 'Not assigned yet' ?></div>
            <?php if ($canSeeOwnerContact): ?>
                <div class="small mb-1"><strong>Owner:</strong> <?= e($property['owner_name']) ?><?= $property['owner_phone'] ? ' · ' . e($property['owner_phone']) : '' ?></div>
            <?php endif; ?>
            <div class="small eh-muted mb-3"><?= e($property['city_name'] . ', ' . $property['state']) ?></div>

            <button type="button" class="btn btn-primary w-100 mb-2 fav-btn<?= $isFav ? ' is-favorited' : '' ?>"
                    id="favButton" data-property="<?= $propertyId ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 1 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path>
                </svg>
                <span id="favLabel"><?= $isFav ? 'Saved to favorites' : 'Add to favorites' ?></span>
            </button>

            <?php if ($isUnavailable): ?>
                <button type="button" class="btn btn-secondary w-100 mb-2" disabled>Send inquiry</button>
                <button type="button" class="btn btn-secondary w-100 mb-2" disabled>Book visit</button>
                <button type="button" class="btn btn-secondary w-100" disabled>Compare</button>
                <div class="small eh-muted mt-2 text-center">This property is <?= e($property['status']) ?>.</div>
            <?php elseif ($isClient): ?>
                <button type="button" class="btn btn-secondary w-100 mb-2" data-bs-toggle="modal" data-bs-target="#inquiryModal">Send inquiry</button>
                <?php if ($hasAgent): ?>
                    <button type="button" class="btn btn-secondary w-100" data-bs-toggle="modal" data-bs-target="#visitModal">Book visit</button>
                <?php else: ?>
                    <button type="button" class="btn btn-secondary w-100" disabled>No agent assigned yet</button>
                <?php endif; ?>
                <button type="button" class="btn btn-secondary w-100 mt-2" id="compareAdd">Compare</button>
            <?php else: ?>
                <a href="<?= e($loginUrl) ?>" class="btn btn-secondary w-100 mb-2">Sign in to send an inquiry</a>
                <a href="<?= e($loginUrl) ?>" class="btn btn-secondary w-100 mb-2">Sign in to book a visit</a>
                <a href="<?= e(base_url('compare.php?ids=' . $propertyId)) ?>" class="btn btn-secondary w-100">Compare</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($isUnavailable): ?>
    <div class="mt-4">
        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
            <h2 class="h6 fw-semibold mb-0">Similar Available properties</h2>
            <a href="<?= e(base_url('search.php?locality_id=' . (int) $property['locality_id'] . '&type_id=' . (int) $property['type_id'])) ?>" class="btn btn-secondary btn-sm">See all</a>
        </div>
        <?php if ($similar === []): ?>
            <div class="eh-card eh-card-pad small eh-muted">No similar Available properties right now.</div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($similar as $prop): ?>
                    <div class="col-md-6 col-xl-4">
                        <article class="eh-property-card">
                            <div class="eh-property-media">
                                <a href="<?= e(base_url('property.php?id=' . (int) $prop['property_id'])) ?>">
                                    <img src="<?= e(base_url($prop['cover_image'])) ?>" alt="<?= e($prop['title']) ?>" loading="lazy">
                                </a>
                                <span class="eh-listing-badge"><?= $prop['listing_type'] === 'Rent' ? 'For Rent' : 'For Sale' ?></span>
                            </div>
                            <a href="<?= e(base_url('property.php?id=' . (int) $prop['property_id'])) ?>" class="text-decoration-none">
                                <h3 class="eh-property-title"><?= e($prop['title']) ?></h3>
                            </a>
                            <div class="eh-property-locality">
                                <span><?= e($prop['locality_name'] . ', ' . $prop['city_name']) ?></span>
                            </div>
                            <div class="eh-chips-row">
                                <span class="eh-chip"><?= e($prop['type_name']) ?></span>
                                <?= status_badge((string) $prop['status']) ?>
                            </div>
                            <div class="eh-property-footer">
                                <div class="eh-property-price">
                                    <?= e(money($prop['price'])) ?><?php if ($prop['listing_type'] === 'Rent'): ?><small>/month</small><?php endif; ?>
                                </div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($isClient): ?>
    <div class="modal fade" id="inquiryModal" tabindex="-1" aria-labelledby="inquiryModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" id="inquiryForm">
                <div class="modal-header">
                    <h2 class="modal-title h6" id="inquiryModalLabel">Send inquiry</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="inquiryMessage">Your message</label>
                    <textarea class="form-control" id="inquiryMessage" rows="4" maxlength="1000" required
                              placeholder="Ask about price, availability or a visit."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Send inquiry</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="visitModal" tabindex="-1" aria-labelledby="visitModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" id="visitForm">
                <div class="modal-header">
                    <h2 class="modal-title h6" id="visitModalLabel">Book a site visit</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="visitDate">Date</label>
                    <input type="date" class="form-control mb-3" id="visitDate"
                           min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>" required>

                    <div class="small fw-semibold mb-2">Time slot</div>
                    <div id="slotGrid" class="d-flex flex-wrap gap-2" aria-live="polite"></div>
                    <div class="small eh-muted mt-2" id="slotHint">Grey slots are already taken.</div>
                    <input type="hidden" id="visitDateTime" required>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary" id="visitSubmit" disabled>Book visit</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    $(function () {
        var csrf = <?= json_encode(csrf_token()) ?>;
        var propertyId = <?= $propertyId ?>;
        var favUrl = <?= json_encode(base_url('api/favorite_toggle.php')) ?>;
        var inquiryUrl = <?= json_encode(base_url('api/inquiry_submit.php')) ?>;
        var visitUrl = <?= json_encode(base_url('api/visit_book.php')) ?>;
        var compareUrl = <?= json_encode(base_url('compare.php')) ?>;

        $('#compareAdd').on('click', function () {
            var list = [];
            try { list = JSON.parse(localStorage.getItem('eh_compare') || '[]'); } catch (e) { list = []; }
            if (!Array.isArray(list)) { list = []; }
            if (!list.some(function (item) { return String(item.id) === String(propertyId); })) {
                if (list.length >= 3) {
                    ehToast('You can compare up to 3 properties. Remove one first.', 'warning');
                    return;
                }
                list.push({ id: propertyId, title: <?= json_encode($property['title']) ?> });
            }
            localStorage.setItem('eh_compare', JSON.stringify(list));
            window.location.href = compareUrl + '?ids=' + list.map(function (item) { return item.id; }).join(',');
        });

        $('#favButton').on('click', function () {
            var btn = $(this);
            $.post(favUrl, { property_id: propertyId, csrf_token: csrf })
                .done(function (data) {
                    if (!data.ok) { ehToast(data.message || 'Could not update favorites.', 'danger'); return; }
                    btn.toggleClass('is-favorited', data.favorited);
                    $('#favLabel').text(data.favorited ? 'Saved to favorites' : 'Add to favorites');
                    ehToast(data.message, data.favorited ? 'success' : 'info');
                })
                .fail(function (xhr) {
                    ehToast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not update favorites.', 'danger');
                });
        });

        $('#inquiryForm').on('submit', function (event) {
            event.preventDefault();
            $.post(inquiryUrl, { property_id: propertyId, message: $('#inquiryMessage').val(), csrf_token: csrf })
                .done(function (data) {
                    ehToast(data.message, data.ok ? 'success' : 'danger');
                    if (data.ok) {
                        $('#inquiryMessage').val('');
                        bootstrap.Modal.getInstance(document.getElementById('inquiryModal')).hide();
                    }
                })
                .fail(function (xhr) {
                    ehToast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not send the inquiry.', 'danger');
                });
        });

        var slotsUrl = <?= json_encode(base_url('api/slots.php')) ?>;

        function loadSlots() {
            var date = $('#visitDate').val();
            $('#visitDateTime').val('');
            $('#visitSubmit').prop('disabled', true);
            if (!date) { $('#slotGrid').html(''); return; }
            $('#slotGrid').html('<span class="small eh-muted">Loading slots...</span>');
            $.getJSON(slotsUrl, { property_id: propertyId, date: date })
                .done(function (data) {
                    if (!data.ok) {
                        $('#slotGrid').html('<span class="small eh-muted">' + (data.message || 'No slots available.') + '</span>');
                        return;
                    }
                    if (!data.items.length) {
                        $('#slotGrid').html('<span class="small eh-muted">No slots for this date.</span>');
                        return;
                    }
                    var html = '';
                    data.items.forEach(function (slot) {
                        var disabled = slot.taken || slot.past;
                        html += '<button type="button" class="btn btn-sm ' + (disabled ? 'btn-secondary' : 'btn-outline-primary') + ' slot-btn"'
                            + ' data-value="' + slot.value + '"' + (disabled ? ' disabled' : '') + '>'
                            + slot.label + (slot.taken ? ' (taken)' : '') + '</button>';
                    });
                    $('#slotGrid').html(html);
                })
                .fail(function () { $('#slotGrid').html('<span class="small eh-muted">Could not load slots.</span>'); });
        }

        $('#visitDate').on('change', loadSlots);
        $('#slotGrid').on('click', '.slot-btn', function () {
            $('.slot-btn').removeClass('btn-primary').addClass('btn-outline-primary');
            $(this).removeClass('btn-outline-primary').addClass('btn-primary');
            $('#visitDateTime').val($(this).data('value'));
            $('#visitSubmit').prop('disabled', false);
        });
        $('#visitModal').on('shown.bs.modal', loadSlots);

        $('#visitForm').on('submit', function (event) {
            event.preventDefault();
            $.post(visitUrl, { property_id: propertyId, visit_datetime: $('#visitDateTime').val(), csrf_token: csrf })
                .done(function (data) {
                    ehToast(data.message, data.ok ? 'success' : 'danger');
                    if (data.ok) {
                        bootstrap.Modal.getInstance(document.getElementById('visitModal')).hide();
                    }
                })
                .fail(function (xhr) {
                    ehToast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not book the visit.', 'danger');
                });
        });
    });
    </script>
<?php endif; ?>

<?php
$emiPrice = (float) $property['price'];
$historyJson = json_encode(array_map(static function (array $row): array {
    return [
        'label' => date('d M Y', strtotime((string) $row['changed_at'])),
        'value' => (float) $row['new_value'],
    ];
}, $priceHistory), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$chartBase = base_url('assets/js/chart.umd.min.js');
$extraFooterHtml = <<<HTML
<script src="{$chartBase}"></script>
<script>
(function () {
    function inr(value) {
        return '₹' + Math.round(value).toLocaleString('en-IN');
    }

    var loan = document.getElementById('emiLoan');
    if (loan) {
        var rate = document.getElementById('emiRate');
        var tenure = document.getElementById('emiTenure');
        function calc() {
            var principal = Number(loan.value);
            var annual = Number(rate.value);
            var years = Number(tenure.value);
            var monthlyRate = annual / 12 / 100;
            var months = years * 12;
            var emi = monthlyRate > 0
                ? principal * monthlyRate * Math.pow(1 + monthlyRate, months) / (Math.pow(1 + monthlyRate, months) - 1)
                : principal / months;
            var total = emi * months;
            document.getElementById('emiLoanLabel').textContent = inr(principal);
            document.getElementById('emiRateLabel').textContent = annual.toFixed(1) + '%';
            document.getElementById('emiTenureLabel').textContent = years + (years === 1 ? ' year' : ' years');
            document.getElementById('emiResult').textContent = inr(emi);
            document.getElementById('emiInterest').textContent = inr(total - principal);
            document.getElementById('emiTotal').textContent = inr(total);
        }
        [loan, rate, tenure].forEach(function (el) { el.addEventListener('input', calc); });
        calc();
    }

    var canvas = document.getElementById('priceHistoryChart');
    if (!canvas || typeof Chart === 'undefined') return;
    var history = {$historyJson};
    function mutedColor() {
        return getComputedStyle(document.documentElement).getPropertyValue('--eh-muted').trim() || '#6B7686';
    }
    function gridColor() {
        return getComputedStyle(document.documentElement).getPropertyValue('--eh-border').trim() || '#E3E8F0';
    }
    Chart.defaults.font.family = 'Poppins, sans-serif';
    var chart = new Chart(canvas, {
        type: 'line',
        data: {
            labels: history.map(function (row) { return row.label; }),
            datasets: [{
                label: 'Price',
                data: history.map(function (row) { return row.value; }),
                borderColor: '#1677FF',
                backgroundColor: 'rgba(22, 119, 255, 0.18)',
                fill: true,
                tension: 0.3,
                pointRadius: 3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { ticks: { color: mutedColor() }, grid: { color: gridColor() } },
                y: { beginAtZero: false, ticks: { color: mutedColor(), callback: function (v) { return inr(v); } }, grid: { color: gridColor() } }
            }
        }
    });
    window.addEventListener('eh:themechange', function () {
        chart.options.scales.x.ticks.color = mutedColor();
        chart.options.scales.y.ticks.color = mutedColor();
        chart.options.scales.x.grid.color = gridColor();
        chart.options.scales.y.grid.color = gridColor();
        chart.update();
    });
})();
</script>
HTML;

if ($isPrint) {
    $extraFooterHtml .= "\n<script>window.addEventListener('load', function () { window.print(); });</script>";
}

require_once __DIR__ . '/includes/footer.php'; ?>
