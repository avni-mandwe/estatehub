<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/db_errors.php';

$allowedRoles = ['Guest', 'Client', 'Owner', 'Agent', 'Admin'];
$requestedRole = $_GET['role'] ?? 'Admin';
$previewRole = in_array($requestedRole, $allowedRoles, true) ? $requestedRole : 'Admin';
$previewNames = [
    'Guest'  => 'Guest Visitor',
    'Client' => 'Bhavya Rathore',
    'Owner'  => 'Ramesh Verma',
    'Agent'  => 'Avni Mandwe',
    'Admin'  => 'Admin EstateHub',
];
$previewName = $previewNames[$previewRole];

$pageTitle     = 'Design System Style Guide';
$activeNav     = 'properties';
$navNotifCount = 3;

require_once __DIR__ . '/includes/header.php';

// Demo friendly_db_error() mapping cases
$dbErrorDemos = [
    'Trigger SIGNAL 45000' => friendly_db_error(
        (static function (): PDOException {
            $ex = new PDOException('SQLSTATE[45000]: <<Unknown error>>: 1644 Deal blocked: the property is not Available');
            $ex->errorInfo = ['45000', 1644, 'Deal blocked: the property is not Available'];
            return $ex;
        })()
    ),
    'Duplicate / Slot Conflict (1062)' => friendly_db_error(
        (static function (): PDOException {
            $ex = new PDOException('Integrity constraint violation: 1062 Duplicate entry');
            $ex->errorInfo = ['23000', 1062, "Duplicate entry '1-2026-12-15 11:00:00' for key 'uq_visit_agent_time'"];
            return $ex;
        })()
    ),
    'CHECK Violation (3819)' => friendly_db_error(
        (static function (): PDOException {
            $ex = new PDOException('Check constraint violated');
            $ex->errorInfo = ['HY000', 3819, "Check constraint 'chk_prop_price' is violated."];
            return $ex;
        })()
    ),
    'CHECK Violation MariaDB (4025)' => friendly_db_error(
        (static function (): PDOException {
            $ex = new PDOException('CONSTRAINT chk_prop_price failed');
            $ex->errorInfo = ['23000', 4025, 'CONSTRAINT `chk_prop_price` failed'];
            return $ex;
        })()
    ),
    'Foreign Key Restrict (1451)' => friendly_db_error(
        (static function (): PDOException {
            $ex = new PDOException('Cannot delete or update a parent row');
            $ex->errorInfo = ['23000', 1451, 'Cannot delete or update a parent row'];
            return $ex;
        })()
    ),
];

$paginationSample = paginate(189, max(1, (int) ($_GET['page'] ?? 2)), 12);
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">
            Properties Grid <span class="eh-page-count">(189)</span>
            <span class="eh-badge eh-badge-primary ms-1">Style Guide</span>
        </h1>
        <div class="small eh-muted mt-1">
            Temporary design-system verification page matching <code>docs/reference/dashboard.png</code> in light &amp; dark modes.
        </div>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-3">
        <div class="d-flex align-items-center gap-2">
            <span class="small fw-medium eh-muted">Preview Role Menu:</span>
            <div class="eh-segmented">
                <?php foreach ($allowedRoles as $r): ?>
                    <a href="?role=<?= e($r) ?>"
                       class="eh-segmented-btn<?= $previewRole === $r ? ' active' : '' ?>">
                        <?= e($r) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
            <input class="form-check-input m-0" type="checkbox" role="switch" id="sgThemeSwitch" data-theme-switch>
            <label class="form-check-label small fw-medium" for="sgThemeSwitch">Dark Mode</label>
        </div>
    </div>
</div>

<!-- 1. Reference-Matched Toolbar + Property Cards + Filter Panel -->
<section class="mb-4">
    <div class="eh-card eh-card-pad mb-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="eh-search-pill flex-grow-1" style="max-width: 360px;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="eh-muted">
                    <circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
                <input type="text" placeholder="Search anything (Indore, 3 BHK, Vijay Nagar...)" aria-label="Search anything">
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="eh-segmented" data-eh-group>
                    <button type="button" class="eh-segmented-btn active">All</button>
                    <button type="button" class="eh-segmented-btn">Rent</button>
                    <button type="button" class="eh-segmented-btn">Buy</button>
                </div>

                <button type="button" class="btn btn-primary" onclick="ehToast('Add New Property modal ready in Phase 3!', 'info')">
                    + Add New Property
                </button>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="row g-3">
                <div class="col-md-6">
                    <article class="eh-property-card">
                        <div class="eh-property-media">
                            <img src="<?= e(base_url('assets/img/sample-sale.svg')) ?>" alt="3 BHK Flat in Vijay Nagar">
                            <span class="eh-listing-badge">For Sale</span>
                        </div>
                        <h3 class="eh-property-title">3 BHK Flat in Vijay Nagar</h3>
                        <div class="eh-property-locality">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle>
                            </svg>
                            <span>Vijay Nagar, Indore (452010)</span>
                        </div>
                        <div class="eh-chips-row">
                            <span class="eh-chip">3 Beds</span>
                            <span class="eh-chip">2 Baths</span>
                            <span class="eh-chip">1,450 sq.ft</span>
                            <span class="eh-chip">Parking</span>
                            <span class="eh-chip">Lift</span>
                        </div>
                        <div class="eh-property-footer">
                            <div class="eh-property-price"><?= e(money(8500000)) ?></div>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="eh-square-btn is-compared" title="Added to compare" aria-label="Compare">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path><line x1="4" y1="22" x2="4" y2="15"></line></svg>
                                </button>
                                <button type="button" class="eh-square-btn is-favorited" title="Favorited" aria-label="Favorite">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                                </button>
                            </div>
                        </div>
                    </article>
                </div>

                <div class="col-md-6">
                    <article class="eh-property-card">
                        <div class="eh-property-media">
                            <img src="<?= e(base_url('assets/img/sample-rent.svg')) ?>" alt="2 BHK Flat in Palasia">
                            <span class="eh-listing-badge">For Rent</span>
                        </div>
                        <h3 class="eh-property-title">2 BHK Flat in Palasia</h3>
                        <div class="eh-property-locality">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle>
                            </svg>
                            <span>Palasia, Indore (452001)</span>
                        </div>
                        <div class="eh-chips-row">
                            <span class="eh-chip">2 Beds</span>
                            <span class="eh-chip">2 Baths</span>
                            <span class="eh-chip">980 sq.ft</span>
                            <span class="eh-chip">Security</span>
                        </div>
                        <div class="eh-property-footer">
                            <div class="eh-property-price"><?= e(money(22000)) ?><small>/month</small></div>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="eh-square-btn" title="Compare" aria-label="Compare">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path><line x1="4" y1="22" x2="4" y2="15"></line></svg>
                                </button>
                                <button type="button" class="eh-square-btn" title="Save favorite" aria-label="Favorite">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                                </button>
                            </div>
                        </div>
                    </article>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <aside class="eh-filter-card h-100">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h2 class="eh-filter-title m-0">Filter</h2>
                    <button type="button" class="btn-close btn-sm" aria-label="Close filter"></button>
                </div>

                <div class="mb-3">
                    <div class="small fw-semibold mb-2">Price Range</div>
                    <input type="range" class="form-range" min="10000" max="25000000" value="8500000" aria-label="Price range">
                    <div class="d-flex align-items-center gap-2 mt-1">
                        <input type="text" class="form-control form-control-sm text-center" value="<?= e(money(15000)) ?>" readonly>
                        <span class="small eh-muted">to</span>
                        <input type="text" class="form-control form-control-sm text-center" value="<?= e(money(15000000)) ?>" readonly>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="small fw-semibold mb-2">Property Types</div>
                    <div class="row g-2 small">
                        <div class="col-6"><label class="form-check"><input class="form-check-input" type="checkbox" checked> <span class="form-check-label">All Properties</span></label></div>
                        <div class="col-6"><label class="form-check"><input class="form-check-input" type="checkbox"> <span class="form-check-label">Flat</span></label></div>
                        <div class="col-6"><label class="form-check"><input class="form-check-input" type="checkbox"> <span class="form-check-label">Villa</span></label></div>
                        <div class="col-6"><label class="form-check"><input class="form-check-input" type="checkbox"> <span class="form-check-label">Row House</span></label></div>
                        <div class="col-6"><label class="form-check"><input class="form-check-input" type="checkbox"> <span class="form-check-label">Plot</span></label></div>
                        <div class="col-6"><label class="form-check"><input class="form-check-input" type="checkbox"> <span class="form-check-label">Office / Shop</span></label></div>
                    </div>
                </div>

                <div>
                    <div class="small fw-semibold mb-2">Bedrooms</div>
                    <div class="eh-bed-grid" data-eh-group>
                        <button type="button" class="eh-bed-pill active">1+ Bedrooms</button>
                        <button type="button" class="eh-bed-pill">2+ Bedrooms</button>
                        <button type="button" class="eh-bed-pill">3+ Bedrooms</button>
                        <button type="button" class="eh-bed-pill">4+ Bedrooms</button>
                        <button type="button" class="eh-bed-pill">5+ Bedrooms</button>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</section>

<!-- 2. Tokens, Buttons, Tabs & All Status Badges -->
<section class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Design Tokens, Indian Money &amp; Pill Controls</h2>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <span class="eh-chip"><span style="width:12px;height:12px;border-radius:50%;background:var(--eh-bg);border:1px solid var(--eh-border);display:inline-block;"></span> Page BG</span>
                <span class="eh-chip"><span style="width:12px;height:12px;border-radius:50%;background:var(--eh-card);border:1px solid var(--eh-border);display:inline-block;"></span> Card</span>
                <span class="eh-chip"><span style="width:12px;height:12px;border-radius:50%;background:var(--eh-accent);display:inline-block;"></span> Accent #1677FF</span>
                <span class="eh-chip"><span style="width:12px;height:12px;border-radius:50%;background:var(--eh-success);display:inline-block;"></span> Success</span>
                <span class="eh-chip"><span style="width:12px;height:12px;border-radius:50%;background:var(--eh-danger);display:inline-block;"></span> Danger</span>
            </div>

            <div class="eh-panel mb-3">
                <div class="small eh-muted mb-1">Indian Currency Formatter (<code>money()</code>)</div>
                <div class="d-flex flex-wrap gap-3 fw-semibold">
                    <span class="eh-price"><?= e(money(5000000)) ?></span>
                    <span class="eh-price"><?= e(money(15000000)) ?></span>
                    <span class="eh-price"><?= e(money(28000)) ?></span>
                    <span class="eh-price"><?= e(money(123456.75, true)) ?></span>
                </div>
            </div>

            <div class="mb-3">
                <div class="small eh-muted mb-2">Pill Nav Tabs</div>
                <ul class="nav nav-pills eh-pill-tabs" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" type="button">Overview</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" type="button">Inquiries</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" type="button">Payments</button></li>
                </ul>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary">Primary Pill</button>
                <button type="button" class="btn btn-secondary">Secondary Pill</button>
                <button type="button" class="btn btn-outline-primary">Outline Pill</button>
                <button type="button" class="btn btn-success">Approve</button>
                <button type="button" class="btn btn-danger">Cancel</button>
                <button type="button" class="btn btn-primary" disabled>
                    <span class="eh-spinner eh-spinner-sm" aria-hidden="true"></span> Saving...
                </button>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Listing &amp; Every Domain Status Badge</h2>

            <div class="mb-3">
                <div class="small eh-muted mb-2">Listing Types</div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="eh-badge eh-badge-sale">For Sale</span>
                    <span class="eh-badge eh-badge-rent">For Rent</span>
                </div>
            </div>

            <div class="mb-3">
                <div class="small eh-muted mb-2">Property Statuses</div>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach (['Pending', 'Available', 'Booked', 'Sold', 'Rented'] as $st): ?>
                        <span class="eh-badge <?= e(status_badge_class($st)) ?>"><?= e($st) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="mb-3">
                <div class="small eh-muted mb-2">Inquiries &amp; Site Visits</div>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach (['Open', 'Replied', 'Closed', 'Scheduled', 'Completed', 'Cancelled'] as $st): ?>
                        <span class="eh-badge <?= e(status_badge_class($st)) ?>"><?= e($st) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <div>
                <div class="small eh-muted mb-2">Deals &amp; Commissions</div>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach (['Active', 'Completed', 'Cancelled', 'Pending', 'Paid'] as $st): ?>
                        <span class="eh-badge <?= e(status_badge_class($st)) ?>"><?= e($st) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 3. Forms, Modals, Toasts, Empty State & Spinners -->
<section class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Form Controls &amp; CSRF Protection</h2>
            <form onsubmit="event.preventDefault(); ehToast('Form submitted with CSRF token!', 'success');">
                <?= csrf_field() . "\n" ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="sgTitle">Property Title</label>
                        <input id="sgTitle" type="text" class="form-control" value="3 BHK Flat in Vijay Nagar">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="sgCity">City</label>
                        <select id="sgCity" class="form-select">
                            <option selected>Indore (Madhya Pradesh)</option>
                            <option>Bhopal (Madhya Pradesh)</option>
                            <option>Pune (Maharashtra)</option>
                            <option>Jaipur (Rajasthan)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="sgPrice">Asking Price (INR)</label>
                        <input id="sgPrice" type="number" class="form-control is-valid" value="8500000">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="sgInvalid">Invalid Sample Input</label>
                        <input id="sgInvalid" type="text" class="form-control is-invalid" value="-500">
                        <div class="invalid-feedback">A value is outside the allowed range</div>
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-2 pt-1">
                        <button type="submit" class="btn btn-primary">Submit Valid Form</button>
                        <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#sgModal">Open Modal</button>
                        <button type="button" class="btn btn-outline-primary" onclick="ehToast('Visit booked for 11:00 AM!', 'success')">Toast Success</button>
                        <button type="button" class="btn btn-outline-primary" onclick="ehToast('This entry already exists or the time slot is already booked', 'danger')">Toast Error</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="d-flex flex-column gap-3 h-100">
            <div class="eh-empty-state">
                <div class="eh-empty-icon">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                        <polyline points="9 22 9 12 15 12 15 22"></polyline>
                    </svg>
                </div>
                <h3 class="h6 fw-semibold mb-1">No Matching Properties Found</h3>
                <p class="small eh-muted mb-3">Try widening your price range or clearing bedroom filters to see more listings.</p>
                <button type="button" class="btn btn-primary btn-sm" onclick="ehToast('Filters reset!', 'info')">Reset Filters</button>
            </div>

            <div class="eh-card eh-card-pad d-flex align-items-center justify-content-between">
                <div>
                    <div class="fw-semibold small">Loading Indicators</div>
                    <div class="small eh-muted">Used during AJAX map &amp; search refreshes</div>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="eh-spinner" role="status" aria-label="Loading"></div>
                    <div class="eh-spinner eh-spinner-sm" role="status" aria-label="Loading small"></div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 4. Styled Table + Pagination + friendly_db_error() Showcase -->
<section class="row g-3">
    <div class="col-lg-7">
        <div class="eh-table-card">
            <div class="px-4 py-3 d-flex align-items-center justify-content-between border-bottom" style="border-color: var(--eh-border) !important;">
                <h2 class="h6 fw-semibold m-0">Deals &amp; Commissions Table</h2>
                <span class="small eh-muted">Showing <?= (int) $paginationSample['from'] ?>–<?= (int) $paginationSample['to'] ?> of <?= (int) $paginationSample['total_items'] ?></span>
            </div>
            <div class="table-responsive">
                <table class="eh-table">
                    <thead>
                        <tr>
                            <th>Deal</th>
                            <th>Property</th>
                            <th>Amount</th>
                            <th>Commission</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>#D-101</td>
                            <td>3 BHK Flat in Arera Colony</td>
                            <td class="fw-semibold"><?= e(money(5000000)) ?></td>
                            <td><?= e(money(100000)) ?></td>
                            <td><span class="eh-badge eh-badge-primary">Active</span></td>
                        </tr>
                        <tr>
                            <td>#D-102</td>
                            <td>2 BHK Flat in Kothrud</td>
                            <td class="fw-semibold"><?= e(money(28000)) ?></td>
                            <td><?= e(money(700)) ?></td>
                            <td><span class="eh-badge eh-badge-success">Paid</span></td>
                        </tr>
                        <tr>
                            <td>#D-103</td>
                            <td>5 BHK Villa in MP Nagar</td>
                            <td class="fw-semibold"><?= e(money(24000000)) ?></td>
                            <td><?= e(money(480000)) ?></td>
                            <td><span class="eh-badge eh-badge-warning">Booked</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 d-flex justify-content-end border-top" style="border-color: var(--eh-border) !important;">
                <?= render_pagination($paginationSample, base_url('styleguide.php'), ['role' => $previewRole]) ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="eh-table-card h-100">
            <div class="px-4 py-3 border-bottom" style="border-color: var(--eh-border) !important;">
                <h2 class="h6 fw-semibold m-0"><code>friendly_db_error()</code> Mapping</h2>
            </div>
            <div class="table-responsive">
                <table class="eh-table">
                    <thead>
                        <tr>
                            <th>DB Condition</th>
                            <th>Friendly Output</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dbErrorDemos as $label => $msg): ?>
                            <tr>
                                <td class="fw-medium"><?= e($label) ?></td>
                                <td class="eh-muted"><?= e($msg) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<!-- Modal Preview -->
<div class="modal fade" id="sgModal" tabindex="-1" aria-labelledby="sgModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="sgModalLabel">Schedule Site Visit</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small eh-muted mb-3">Modals inherit the active light/dark theme tokens, 18px corners, and pill action buttons.</p>
                <label class="form-label" for="sgVisitDate">Preferred Date &amp; Time</label>
                <input id="sgVisitDate" type="datetime-local" class="form-control">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal" onclick="ehToast('Site visit slot verified!', 'success')">Confirm Visit</button>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
