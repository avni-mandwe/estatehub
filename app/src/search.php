<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/config/db.php';

$pageTitle = 'Search Properties';
$user      = current_user();
$activeNav = $user ? ($user['role'] === 'Owner' ? 'browse' : ($user['role'] === 'Client' ? 'properties' : 'search')) : 'search';

$cityId      = max(0, (int) ($_GET['city_id'] ?? 0));
$localityId  = max(0, (int) ($_GET['locality_id'] ?? 0));
$typeId      = max(0, (int) ($_GET['type_id'] ?? 0));
$listingType = (string) ($_GET['listing_type'] ?? '');
$listingType = in_array($listingType, ['Sale', 'Rent'], true) ? $listingType : '';
$minPrice    = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? max(0, (float) $_GET['min_price']) : null;
$maxPrice    = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? max(0, (float) $_GET['max_price']) : null;
$bedrooms    = max(0, (int) ($_GET['bedrooms'] ?? 0));
$sort        = (string) ($_GET['sort'] ?? 'newest');
$sort        = in_array($sort, ['newest', 'price_asc', 'price_desc'], true) ? $sort : 'newest';

$cities        = $pdo->query('SELECT city_id, city_name, state FROM cities ORDER BY city_name ASC')->fetchAll();
$propertyTypes = $pdo->query('SELECT type_id, type_name FROM property_types ORDER BY type_name ASC')->fetchAll();

$isClient = $user !== null && $user['role'] === 'Client';
$loginUrl = base_url('auth/login.php') . '?next=' . rawurlencode('/search.php');

$extraHeadHtml = '<link rel="stylesheet" href="' . e(base_url('assets/css/leaflet.css')) . '">'
    . '<script src="' . e(base_url('assets/js/leaflet.js')) . '"></script>';

require_once __DIR__ . '/includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">
            Properties Grid <span class="eh-page-count" id="resultCount">(0)</span>
        </h1>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <button type="button" class="btn btn-secondary btn-sm d-lg-none" id="mapToggle" aria-expanded="false">Show map</button>
        <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline-primary btn-sm">Back to Home</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-4" id="mapColumn">
        <div class="eh-card eh-card-pad mb-3">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <h2 class="h6 fw-semibold m-0">Map</h2>
                <span class="small eh-muted" id="mapCount">0 pins</span>
            </div>
            <div class="eh-map-wrap">
                <div id="mapCanvas" class="eh-map-canvas"></div>
                <div id="mapNotice" class="eh-map-notice d-none">Map tiles unavailable</div>
            </div>
            <div class="small eh-muted mt-2">Click a pin to preview the property.</div>
        </div>

        <aside class="eh-filter-card">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h2 class="eh-filter-title m-0">Filter</h2>
                <button type="button" class="btn btn-link p-0 small eh-muted" id="resetFilters">Reset</button>
            </div>

            <div class="mb-3">
                <label class="form-label" for="filterCity">City</label>
                <select id="filterCity" class="form-select">
                    <option value="">All Cities</option>
                    <?php foreach ($cities as $c): ?>
                        <option value="<?= (int) $c['city_id'] ?>"<?= $cityId === (int) $c['city_id'] ? ' selected' : '' ?>>
                            <?= e($c['city_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label" for="filterLocality">Locality</label>
                <select id="filterLocality" class="form-select" data-selected="<?= (int) $localityId ?>">
                    <option value="">All Localities</option>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label" for="filterType">Property Type</label>
                <select id="filterType" class="form-select">
                    <option value="">All Properties</option>
                    <?php foreach ($propertyTypes as $t): ?>
                        <option value="<?= (int) $t['type_id'] ?>"<?= $typeId === (int) $t['type_id'] ? ' selected' : '' ?>>
                            <?= e($t['type_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <div class="small fw-semibold mb-2">Price Range (INR)</div>
                <div class="row g-2">
                    <div class="col-6">
                        <input type="number" min="0" step="1000" class="form-control form-control-sm" id="minPrice"
                               placeholder="Min" value="<?= $minPrice !== null ? e((string) (int) $minPrice) : '' ?>">
                    </div>
                    <div class="col-6">
                        <input type="number" min="0" step="1000" class="form-control form-control-sm" id="maxPrice"
                               placeholder="Max" value="<?= $maxPrice !== null ? e((string) (int) $maxPrice) : '' ?>">
                    </div>
                </div>
            </div>

            <div class="mb-4">
                <div class="small fw-semibold mb-2">Bedrooms</div>
                <div class="eh-bed-grid">
                    <?php foreach ([0 => 'Any', 1 => '1+', 2 => '2+', 3 => '3+', 4 => '4+', 5 => '5+'] as $bVal => $bLabel): ?>
                        <button type="button" class="eh-bed-pill<?= $bedrooms === $bVal ? ' active' : '' ?>"
                                data-bed="<?= (int) $bVal ?>"><?= e($bLabel) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <button type="button" class="btn btn-primary w-100" id="applyFilters">Apply Filters</button>
        </aside>
    </div>

    <div class="col-12 col-xl-8">
        <div class="eh-card eh-card-pad mb-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="eh-segmented" role="group" aria-label="Listing type">
                    <button type="button" class="eh-segmented-btn<?= $listingType === '' ? ' active' : '' ?>" data-listing="">All</button>
                    <button type="button" class="eh-segmented-btn<?= $listingType === 'Rent' ? ' active' : '' ?>" data-listing="Rent">Rent</button>
                    <button type="button" class="eh-segmented-btn<?= $listingType === 'Sale' ? ' active' : '' ?>" data-listing="Sale">Buy</button>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <label class="small eh-muted mb-0" for="sortSelect">Sort</label>
                    <select class="form-select form-select-sm" id="sortSelect" style="width: auto;">
                        <option value="newest"<?= $sort === 'newest' ? ' selected' : '' ?>>Newest</option>
                        <option value="price_asc"<?= $sort === 'price_asc' ? ' selected' : '' ?>>Price: low to high</option>
                        <option value="price_desc"<?= $sort === 'price_desc' ? ' selected' : '' ?>>Price: high to low</option>
                    </select>
                </div>
            </div>
        </div>

        <div id="resultsGrid" class="eh-results-grid" aria-live="polite"></div>
        <div id="resultsEmpty" class="eh-empty-state d-none">
            <div class="eh-empty-icon">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                    <polyline points="9 22 9 12 15 12 15 22"></polyline>
                </svg>
            </div>
            <h2 class="h6 fw-semibold mb-1">No Matching Properties</h2>
            <p class="small eh-muted mb-3">Try a wider budget, another city or fewer filters.</p>
            <button type="button" class="btn btn-primary btn-sm" id="resetEmpty">Reset All Filters</button>
        </div>
        <div class="text-center mt-4">
            <button type="button" class="btn btn-secondary d-none" id="loadMore">Load more properties</button>
        </div>
    </div>
</div>

<!-- Floating compare bar -->
<div id="compareBar" class="eh-compare-bar d-none" role="status">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="small fw-semibold">Compare</span>
        <span class="small eh-muted" id="compareNames"></span>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-primary btn-sm" id="compareClear">Clear</button>
        <a href="<?= e(base_url('compare.php')) ?>" class="btn btn-primary btn-sm" id="compareGo">Compare</a>
    </div>
</div>

<?php
$extraFooterHtml = <<<'HTML'
<script>
$(function () {
    var apiUrl = SEARCH_API;
    var favUrl = FAV_API;
    var localUrl = LOCAL_API;
    var csrf = CSRF_TOKEN;
    var isClient = IS_CLIENT;
    var loginUrl = LOGIN_URL;
    var compareUrl = COMPARE_URL;
    var state = { page: 1, pages: 1, total: 0, listing: LISTING, bedrooms: BEDROOMS, sort: SORT, loading: false };
    var map = null;
    var markersById = {};
    var currentItems = [];
    var mapItems = [];
    var mapSignature = '';
    var pendingPin = null;

    function initMap() {
        if (typeof L === 'undefined') return;
        map = L.map('mapCanvas', { scrollWheelZoom: false }).setView([22.9734, 78.6569], 5);
        var tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        var tilesLoaded = false;
        tiles.on('tileload', function () {
            tilesLoaded = true;
            $('#mapNotice').addClass('d-none');
        });
        tiles.on('tileerror', function () {
            if (!tilesLoaded) { $('#mapNotice').removeClass('d-none'); }
        });
    }

    function pinIcon(active) {
        var size = active ? 24 : 18;
        var color = active ? '#0B5CD5' : '#1677FF';
        var ring = active ? '0 0 0 6px rgba(22,119,255,0.25)' : '0 3px 10px rgba(28,34,48,0.35)';
        return L.divIcon({
            className: '',
            html: '<span style="display:block;width:' + size + 'px;height:' + size + 'px;border-radius:50%;'
                + 'background:' + color + ';border:3px solid #FFFFFF;box-shadow:' + ring + ';transition:all .15s ease;"></span>',
            iconSize: [size, size],
            iconAnchor: [size / 2, size / 2]
        });
    }

    function escapeHtml(text) {
        return $('<div>').text(text == null ? '' : String(text)).html();
    }

    function popupHtml(item) {
        return '<div style="width:190px;">'
            + '<img src="' + item.cover_image + '" alt="" style="width:100%;height:95px;object-fit:cover;border-radius:8px;margin-bottom:6px;">'
            + '<div style="font-weight:600;font-size:13px;color:#1B2430;">' + escapeHtml(item.title) + '</div>'
            + '<div style="font-size:12px;color:#6B7686;">' + escapeHtml(item.locality + ', ' + item.city) + '</div>'
            + '<div style="font-weight:700;color:#1677FF;margin:4px 0;">' + item.price_text + '</div>'
            + '<a href="' + item.url + '" style="font-size:12px;font-weight:600;">View Listing</a>'
            + '</div>';
    }

    function highlightCard(id) {
        var cardEl = $('.eh-property-card[data-property="' + id + '"]');
        if (!cardEl.length) {
            // The card is on another page of results: load that page, then retry.
            var index = -1;
            mapItems.forEach(function (item, i) {
                if (String(item.property_id) === String(id)) { index = i; }
            });
            if (index >= 0) {
                var targetPage = Math.floor(index / 9) + 1;
                if (targetPage !== state.page) {
                    pendingPin = id;
                    load(targetPage, false);
                }
            }
            return;
        }
        cardEl.addClass('is-pin-target');
        cardEl[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        window.setTimeout(function () { cardEl.removeClass('is-pin-target'); }, 2000);
    }

    function renderMap(items) {
        if (!map) return;
        Object.keys(markersById).forEach(function (key) { map.removeLayer(markersById[key]); });
        markersById = {};
        var bounds = [];

        items.forEach(function (item) {
            if (item.latitude == null || item.longitude == null) return;
            var marker = L.marker([item.latitude, item.longitude], {
                icon: pinIcon(false),
                riseOnHover: true,
                title: item.title
            }).addTo(map);
            marker.bindPopup(popupHtml(item), { minWidth: 200, maxWidth: 240 });
            marker.on('click', function () { highlightCard(item.property_id); });
            markersById[String(item.property_id)] = marker;
            bounds.push([item.latitude, item.longitude]);
        });

        var count = bounds.length;
        $('#mapCount').text(count + (count === 1 ? ' pin' : ' pins'));
        if (count === 1) {
            map.setView(bounds[0], 13);
        } else if (count > 1) {
            map.fitBounds(bounds, { padding: [24, 24], maxZoom: 13 });
        }
    }

    function skeleton() {
        var html = '';
        for (var i = 0; i < 6; i++) {
            html += '<div class="eh-property-card">'
                + '<div class="eh-property-media eh-skeleton"></div>'
                + '<div class="eh-skeleton mb-2" style="height:16px;width:80%;"></div>'
                + '<div class="eh-skeleton mb-2" style="height:12px;width:55%;"></div>'
                + '<div class="eh-skeleton" style="height:20px;width:40%;"></div>'
                + '</div>';
        }
        $('#resultsGrid').html(html);
    }

    function compareList() {
        try {
            var raw = JSON.parse(localStorage.getItem('eh_compare') || '[]');
            return Array.isArray(raw) ? raw : [];
        } catch (e) { return []; }
    }

    function saveCompare(list) {
        localStorage.setItem('eh_compare', JSON.stringify(list.slice(0, 3)));
        renderCompareBar();
        syncCompareBoxes();
    }

    function renderCompareBar() {
        var list = compareList();
        if (!list.length) {
            $('#compareBar').addClass('d-none');
            return;
        }
        $('#compareBar').removeClass('d-none');
        $('#compareNames').text(list.map(function (item) { return item.title; }).join(' | '));
        $('#compareGo').attr('href', compareUrl + '?ids=' + list.map(function (item) { return item.id; }).join(','));
    }

    function syncCompareBoxes() {
        var ids = compareList().map(function (item) { return String(item.id); });
        $('.compare-box').each(function () {
            $(this).prop('checked', ids.indexOf(String($(this).data('property'))) !== -1);
        });
    }

    function card(item) {
        var favClass = item.is_favorite ? ' is-favorited' : '';
        var aria = item.is_favorite ? 'Remove from favorites' : 'Add to favorites';
        return '<article class="eh-property-card" data-property="' + item.property_id + '">'
            + '<div class="eh-property-media">'
            + '<a href="' + item.url + '"><img src="' + item.cover_image + '" alt="' + escapeHtml(item.title) + '" loading="lazy"></a>'
            + '<span class="eh-listing-badge">' + (item.listing_type === 'Rent' ? 'For Rent' : 'For Sale') + '</span>'
            + '</div>'
            + '<a href="' + item.url + '" class="text-decoration-none"><h3 class="eh-property-title">' + escapeHtml(item.title) + '</h3></a>'
            + '<div class="eh-property-locality">'
            + '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>'
            + '<span>' + escapeHtml(item.locality + ', ' + item.city) + '</span>'
            + '</div>'
            + '<div class="eh-chips-row">'
            + '<span class="eh-chip">' + escapeHtml(item.type_name) + '</span>'
            + (item.bedrooms > 0 ? '<span class="eh-chip">' + item.bedrooms + ' Beds</span>' : '')
            + '</div>'
            + '<div class="eh-property-footer">'
            + '<div class="eh-property-price">' + item.price_text + (item.listing_type === 'Rent' ? '<small>/month</small>' : '') + '</div>'
            + '<div class="d-flex align-items-center gap-2">'
            + '<label class="small eh-muted d-flex align-items-center gap-1 mb-0" title="Compare">'
            + '<input class="form-check-input compare-box m-0" type="checkbox" data-property="' + item.property_id + '" data-title="' + escapeHtml(item.title) + '"> Compare'
            + '</label>'
            + '<button type="button" class="eh-square-btn fav-btn' + favClass + '" data-property="' + item.property_id + '" aria-label="' + aria + '">'
            + '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 1 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path></svg>'
            + '</button>'
            + '</div>'
            + '</div></article>';
    }

    function params(page) {
        return {
            city_id: $('#filterCity').val(),
            locality_id: $('#filterLocality').val(),
            type_id: $('#filterType').val(),
            listing_type: state.listing,
            min_price: $('#minPrice').val(),
            max_price: $('#maxPrice').val(),
            bedrooms: state.bedrooms,
            sort: state.sort,
            page: page
        };
    }

    function load(page, append) {
        if (state.loading) return;
        state.loading = true;
        if (!append) { skeleton(); $('#resultsEmpty').addClass('d-none'); }

        $.getJSON(apiUrl, params(page))
            .done(function (data) {
                if (!data.ok) { ehToast(data.message || 'Search failed.', 'danger'); return; }
                state.page = data.page;
                state.pages = data.pages;
                state.total = data.total;
                $('#resultCount').text('(' + data.total + ')');

                var list = data.items.map(card).join('');
                if (append) {
                    $('#resultsGrid').append(list);
                    currentItems = currentItems.concat(data.items);
                } else {
                    $('#resultsGrid').html(list);
                    currentItems = data.items;
                }
                mapItems = data.map_items || [];
                // Only redraw the pins when the map set changes, so a pin popup
                // stays open while its card is loaded.
                var signature = mapItems.map(function (item) { return item.property_id; }).join(',');
                if (signature !== mapSignature) {
                    mapSignature = signature;
                    renderMap(mapItems);
                }
                syncCompareBoxes();

                if (pendingPin) {
                    var pinId = pendingPin;
                    pendingPin = null;
                    highlightCard(pinId);
                }

                $('#resultsEmpty').toggleClass('d-none', data.total !== 0);
                $('#resultsGrid').toggleClass('d-none', data.total === 0);
                $('#loadMore').toggleClass('d-none', data.page >= data.pages);
            })
            .fail(function () { ehToast('Search is not available right now.', 'danger'); })
            .always(function () { state.loading = false; });
    }

    function loadLocalities(selected) {
        var city = $('#filterCity').val();
        var sel = $('#filterLocality');
        sel.html('<option value="">All Localities</option>');
        if (!city) return $.Deferred().resolve().promise();
        return $.getJSON(localUrl, { action: 'localities', city_id: city })
            .done(function (data) {
                (data.items || []).forEach(function (item) {
                    sel.append($('<option>').val(item.value).text(item.label));
                });
                if (selected) { sel.val(String(selected)); }
            });
    }

    $('#filterCity').on('change', function () { loadLocalities(null); });
    $('#applyFilters').on('click', function () { load(1, false); });
    $('#loadMore').on('click', function () { load(state.page + 1, true); });
    $('#sortSelect').on('change', function () { state.sort = $(this).val(); load(1, false); });

    $('.eh-segmented-btn[data-listing]').on('click', function () {
        $('.eh-segmented-btn[data-listing]').removeClass('active');
        $(this).addClass('active');
        state.listing = $(this).data('listing') || '';
        load(1, false);
    });

    $('[data-bed]').on('click', function () {
        $('[data-bed]').removeClass('active');
        $(this).addClass('active');
        state.bedrooms = parseInt($(this).data('bed'), 10) || 0;
        load(1, false);
    });

    function resetFilters() {
        $('#filterCity').val('');
        $('#filterType').val('');
        $('#minPrice').val('');
        $('#maxPrice').val('');
        $('#filterLocality').html('<option value="">All Localities</option>');
        state.listing = '';
        state.bedrooms = 0;
        state.sort = 'newest';
        $('#sortSelect').val('newest');
        $('.eh-segmented-btn[data-listing]').removeClass('active').filter('[data-listing=""]').addClass('active');
        $('[data-bed]').removeClass('active').filter('[data-bed="0"]').addClass('active');
        load(1, false);
    }

    $('#resetFilters, #resetEmpty').on('click', resetFilters);

    $('#resultsGrid')
        .on('mouseenter', '.eh-property-card', function () {
            var marker = markersById[String($(this).data('property'))];
            if (marker) { marker.setIcon(pinIcon(true)); }
        })
        .on('mouseleave', '.eh-property-card', function () {
            var marker = markersById[String($(this).data('property'))];
            if (marker) { marker.setIcon(pinIcon(false)); }
        })
        .on('click', '.fav-btn', function () {
            var btn = $(this);
            if (!isClient) {
                ehToast('Sign in as a Client to save favorites.', 'warning');
                window.location.href = loginUrl;
                return;
            }
            $.post(favUrl, { property_id: btn.data('property'), csrf_token: csrf })
                .done(function (data) {
                    if (!data.ok) { ehToast(data.message || 'Could not update favorites.', 'danger'); return; }
                    btn.toggleClass('is-favorited', data.favorited);
                    ehToast(data.message, data.favorited ? 'success' : 'info');
                })
                .fail(function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not update favorites.';
                    if (xhr.status === 401) { window.location.href = loginUrl; return; }
                    ehToast(msg, 'danger');
                });
        })
        .on('change', '.compare-box', function () {
            var box = $(this);
            var id = box.data('property');
            var list = compareList();
            if (box.is(':checked')) {
                if (list.length >= 3) {
                    box.prop('checked', false);
                    ehToast('You can compare up to 3 properties. Remove one first.', 'warning');
                    return;
                }
                if (!list.some(function (item) { return String(item.id) === String(id); })) {
                    list.push({ id: id, title: box.data('title') });
                }
            } else {
                list = list.filter(function (item) { return String(item.id) !== String(id); });
            }
            saveCompare(list);
        });

    $('#compareClear').on('click', function () { saveCompare([]); });

    $('#mapToggle').on('click', function () {
        var column = $('#mapColumn');
        column.toggleClass('d-none d-xl-block');
        var shown = !column.hasClass('d-none');
        $(this).attr('aria-expanded', shown ? 'true' : 'false').text(shown ? 'Hide map' : 'Show map');
        if (shown && map) { setTimeout(function () { map.invalidateSize(); }, 50); }
    });

    initMap();
    renderCompareBar();
    if ($('#filterCity').val()) {
        loadLocalities($('#filterLocality').data('selected')).always(function () { load(1, false); });
    } else {
        load(1, false);
    }
});
</script>
HTML;

$jsVars = 'var SEARCH_API=' . json_encode(base_url('api/search.php'))
    . ',FAV_API=' . json_encode(base_url('api/favorite_toggle.php'))
    . ',LOCAL_API=' . json_encode(base_url('api/locations.php'))
    . ',COMPARE_URL=' . json_encode(base_url('compare.php'))
    . ',CSRF_TOKEN=' . json_encode(csrf_token())
    . ',IS_CLIENT=' . ($isClient ? 'true' : 'false')
    . ',LOGIN_URL=' . json_encode($loginUrl)
    . ',LISTING=' . json_encode($listingType)
    . ',BEDROOMS=' . (int) $bedrooms
    . ',SORT=' . json_encode($sort) . ";\n";

$extraFooterHtml = '<script>' . $jsVars . '</script>' . "\n" . $extraFooterHtml;

require_once __DIR__ . '/includes/footer.php';
