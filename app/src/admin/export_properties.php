<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$columns = [
    'id'                => 'ID',
    'title'             => 'Title',
    'type'              => 'Type',
    'location'          => 'Location',
    'area'              => 'Area (sq ft)',
    'bedrooms'          => 'Bedrooms',
    'price'             => 'Price',
    'listing_type'      => 'Listing type',
    'status'            => 'Status',
    'owner_name'        => 'Owner name',
    'owner_phone'       => 'Owner phone',
    'agent'             => 'Agent',
    'amenities'         => 'Amenities',
    'images_count'      => 'Images',
    'inquiries'         => 'Inquiries',
    'visits'            => 'Visits',
    'deals'             => 'Deals',
    'last_price_change' => 'Last price change',
    'commission_rate'   => 'Commission rate',
    'listed_by'         => 'Listed by',
];

$allColumns = array_keys($columns);
$selected = $_GET['cols'] ?? $allColumns;
if (!is_array($selected)) {
    $selected = $allColumns;
}
$selected = array_values(array_intersect($allColumns, $selected));
if ($selected === []) {
    $selected = $allColumns;
}

$statuses = ['Pending', 'Available', 'Booked', 'Sold', 'Rented'];
$filter = [
    'status'       => in_array($_GET['status'] ?? '', $statuses, true) ? (string) $_GET['status'] : '',
    'city_id'      => max(0, (int) ($_GET['city_id'] ?? 0)),
    'locality_id'  => max(0, (int) ($_GET['locality_id'] ?? 0)),
    'type_id'      => max(0, (int) ($_GET['type_id'] ?? 0)),
    'listing_type' => in_array($_GET['listing_type'] ?? '', ['Sale', 'Rent'], true) ? (string) $_GET['listing_type'] : '',
    'min_price'    => isset($_GET['min_price']) && $_GET['min_price'] !== '' ? max(0, (float) $_GET['min_price']) : null,
    'max_price'    => isset($_GET['max_price']) && $_GET['max_price'] !== '' ? max(0, (float) $_GET['max_price']) : null,
    'owner_id'     => max(0, (int) ($_GET['owner_id'] ?? 0)),
    'agent_id'     => max(0, (int) ($_GET['agent_id'] ?? 0)),
    'from_date'    => trim((string) ($_GET['from_date'] ?? '')),
    'to_date'      => trim((string) ($_GET['to_date'] ?? '')),
];

$where = [];
$params = [];
if ($filter['status'] !== '') {
    $where[] = 'p.status = ?';
    $params[] = $filter['status'];
}
if ($filter['city_id'] > 0) {
    $where[] = 'pc.city_id = ?';
    $params[] = $filter['city_id'];
}
if ($filter['locality_id'] > 0) {
    $where[] = 'p.locality_id = ?';
    $params[] = $filter['locality_id'];
}
if ($filter['type_id'] > 0) {
    $where[] = 'p.type_id = ?';
    $params[] = $filter['type_id'];
}
if ($filter['listing_type'] !== '') {
    $where[] = 'p.listing_type = ?';
    $params[] = $filter['listing_type'];
}
if ($filter['min_price'] !== null) {
    $where[] = 'p.price >= ?';
    $params[] = $filter['min_price'];
}
if ($filter['max_price'] !== null) {
    $where[] = 'p.price <= ?';
    $params[] = $filter['max_price'];
}
if ($filter['owner_id'] > 0) {
    $where[] = 'p.owner_id = ?';
    $params[] = $filter['owner_id'];
}
if ($filter['agent_id'] > 0) {
    $where[] = 'p.agent_id = ?';
    $params[] = $filter['agent_id'];
}
if ($filter['from_date'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter['from_date'])) {
    $where[] = 'p.created_at >= ?';
    $params[] = $filter['from_date'] . ' 00:00:00';
}
if ($filter['to_date'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter['to_date'])) {
    $where[] = 'p.created_at <= ?';
    $params[] = $filter['to_date'] . ' 23:59:59';
}

$sql = "SELECT p.property_id, p.title, t.type_name,
               CONCAT(l.locality_name, ', ', c.city_name, ' - ', l.pincode) AS location,
               p.area_sqft, p.bedrooms, p.price, p.listing_type, p.status,
               ou.name AS owner_name, ou.phone AS owner_phone,
               au.name AS agent_name,
               GROUP_CONCAT(DISTINCT a.amenity_name ORDER BY a.amenity_name SEPARATOR ', ') AS amenities,
               COUNT(DISTINCT pi.image_id) AS images_count,
               (SELECT COUNT(*) FROM inquiries i WHERE i.property_id = p.property_id) AS inquiry_count,
               (SELECT COUNT(*) FROM site_visits v WHERE v.property_id = p.property_id) AS visit_count,
               (SELECT COUNT(*) FROM deals d WHERE d.property_id = p.property_id) AS deal_count,
               (SELECT CONCAT(COALESCE(al.old_value, ''), ' -> ', COALESCE(al.new_value, ''))
                  FROM audit_log al
                 WHERE al.table_name = 'properties' AND al.record_id = p.property_id
                   AND al.action = 'PRICE_CHANGE'
                 ORDER BY al.log_id DESC LIMIT 1) AS last_price_change,
               COALESCE(p.agreed_commission_rate, ag.commission_rate) AS commission_rate,
               lu.name AS listed_by_name
          FROM properties p
          JOIN property_types t ON t.type_id = p.type_id
          JOIN localities l     ON l.locality_id = p.locality_id
          JOIN pincodes pc      ON pc.pincode = l.pincode
          JOIN cities c         ON c.city_id = pc.city_id
          JOIN owners o         ON o.owner_id = p.owner_id
          JOIN users ou         ON ou.user_id = o.user_id
          LEFT JOIN agents ag   ON ag.agent_id = p.agent_id
          LEFT JOIN users au    ON au.user_id = ag.user_id
          LEFT JOIN property_amenities pa ON pa.property_id = p.property_id
          LEFT JOIN amenities a ON a.amenity_id = pa.amenity_id
          LEFT JOIN property_images pi ON pi.property_id = p.property_id
          LEFT JOIN users lu    ON lu.user_id = p.listed_by_user_id"
    . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' GROUP BY p.property_id, p.title, t.type_name, l.locality_name, c.city_name, l.pincode,
                p.area_sqft, p.bedrooms, p.price, p.listing_type, p.status,
                ou.name, ou.phone, au.name, p.agreed_commission_rate, ag.commission_rate, lu.name
        ORDER BY p.property_id DESC';

$countSql = 'SELECT COUNT(*) FROM (' . $sql . ') AS export_rows';

// Live count preview (no page render).
if (isset($_GET['preview'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $stmt = $pdo->prepare($countSql);
        $stmt->execute($params);
        echo json_encode(['ok' => true, 'count' => (int) $stmt->fetchColumn()]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'count' => 0]);
    }
    exit;
}

$filterParts = [];
if ($filter['status'] !== '') { $filterParts[] = 'status=' . $filter['status']; }
if ($filter['city_id'] > 0) { $filterParts[] = 'city=' . $filter['city_id']; }
if ($filter['locality_id'] > 0) { $filterParts[] = 'locality=' . $filter['locality_id']; }
if ($filter['type_id'] > 0) { $filterParts[] = 'type=' . $filter['type_id']; }
if ($filter['listing_type'] !== '') { $filterParts[] = 'listing=' . $filter['listing_type']; }
if ($filter['min_price'] !== null) { $filterParts[] = 'min=' . $filter['min_price']; }
if ($filter['max_price'] !== null) { $filterParts[] = 'max=' . $filter['max_price']; }
if ($filter['owner_id'] > 0) { $filterParts[] = 'owner=' . $filter['owner_id']; }
if ($filter['agent_id'] > 0) { $filterParts[] = 'agent=' . $filter['agent_id']; }
if ($filter['from_date'] !== '') { $filterParts[] = 'from=' . $filter['from_date']; }
if ($filter['to_date'] !== '') { $filterParts[] = 'to=' . $filter['to_date']; }
$filterSummary = $filterParts === [] ? 'All properties' : implode(', ', $filterParts);

$mode = (string) ($_GET['download'] ?? ($_GET['print'] ?? ''));
$isPrint = (string) ($_GET['print'] ?? '') === '1';

$rowValue = static function (array $row, string $col): string {
    return (string) match ($col) {
        'id'                => $row['property_id'],
        'title'             => $row['title'],
        'type'              => $row['type_name'],
        'location'          => $row['location'],
        'area'              => rtrim(rtrim(number_format((float) $row['area_sqft'], 2, '.', ''), '0'), '.'),
        'bedrooms'          => (string) $row['bedrooms'],
        'price'             => number_format((float) $row['price'], 2, '.', ''),
        'listing_type'      => $row['listing_type'],
        'status'            => $row['status'],
        'owner_name'        => $row['owner_name'],
        'owner_phone'       => (string) ($row['owner_phone'] ?? ''),
        'agent'             => (string) ($row['agent_name'] ?? ''),
        'amenities'         => (string) ($row['amenities'] ?? ''),
        'images_count'      => (string) $row['images_count'],
        'inquiries'         => (string) $row['inquiry_count'],
        'visits'            => (string) $row['visit_count'],
        'deals'             => (string) $row['deal_count'],
        'last_price_change' => (string) ($row['last_price_change'] ?? ''),
        'commission_rate'   => $row['commission_rate'] !== null
            ? rtrim(rtrim(number_format((float) $row['commission_rate'], 2, '.', ''), '0'), '.') . '%'
            : '',
        'listed_by'         => (string) ($row['listed_by_name'] ?? ''),
        default             => '',
    };
};

$safeCsvCell = static function (string $value): string {
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
        return "'" . $value;
    }
    return $value;
};

$runExport = static function () use ($pdo, $sql, $params): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
};

$logExport = static function (PDO $pdo, string $modeLabel, string $summary) use ($user): void {
    $stmt = $pdo->prepare(
        "INSERT INTO audit_log (table_name, record_id, action, old_value, new_value)
         VALUES ('properties', 0, 'EXPORT', ?, ?)"
    );
    $stmt->execute([$modeLabel, mb_substr('By ' . $user['name'] . ': ' . $summary, 0, 255)]);
};

if ($mode === 'csv') {
    $rows = $runExport();
    $filename = 'estatehub-properties-' . date('Ymd-Hi') . '.csv';

    $logExport($pdo, 'CSV', $filterSummary . ' | columns=' . implode(',', $selected));

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');

    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_map(static fn (string $col): string => $columns[$col], $selected));
    foreach ($rows as $row) {
        $line = [];
        foreach ($selected as $col) {
            $line[] = $safeCsvCell($rowValue($row, $col));
        }
        fputcsv($out, $line);
    }
    fclose($out);
    exit;
}

$cities = $pdo->query('SELECT city_id, city_name FROM cities ORDER BY city_name')->fetchAll();
$localities = $pdo->query(
    'SELECT l.locality_id, l.locality_name, pc.city_id FROM localities l JOIN pincodes pc ON pc.pincode = l.pincode ORDER BY l.locality_name'
)->fetchAll();
$types = $pdo->query('SELECT type_id, type_name FROM property_types ORDER BY type_name')->fetchAll();
$owners = $pdo->query('SELECT o.owner_id, u.name FROM owners o JOIN users u ON u.user_id = o.user_id ORDER BY u.name')->fetchAll();
$agents = $pdo->query('SELECT a.agent_id, u.name FROM agents a JOIN users u ON u.user_id = a.user_id ORDER BY u.name')->fetchAll();

$rows = [];
$total = 0;
try {
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    if ($isPrint) {
        $rows = $runExport();
        $logExport($pdo, 'PRINT', $filterSummary . ' | columns=' . implode(',', $selected));
    } else {
        $previewSql = $sql . ' LIMIT 20';
        $stmt = $pdo->prepare($previewSql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    }
} catch (Throwable $e) {
    $rows = [];
}

if ($isPrint) {
    $pageTitle = 'Property Export';
    $activeNav = '';
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <div class="eh-page-header eh-no-print">
        <div>
            <h1 class="eh-page-title">Property Export</h1>
            <div class="small eh-muted">Print preview. <?= $total ?> rows.</div>
        </div>
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <div class="eh-card eh-card-pad">
        <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
                <h2 class="h6 fw-semibold mb-1">EstateHub property statement</h2>
                <div class="small eh-muted">Filters: <?= e($filterSummary) ?></div>
            </div>
            <div class="small eh-muted"><?= e(date('d M Y, H:i')) ?></div>
        </div>

        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <?php foreach ($selected as $col): ?><th><?= e($columns[$col]) ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($selected as $col): ?><td class="small"><?= e($rowValue($row, $col)) ?></td><?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>window.addEventListener('load', function () { window.print(); });</script>
    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$pageTitle = 'Export Properties';
$activeNav = 'properties';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Export Properties</h1>
        <div class="small eh-muted">Filter, choose columns, then download CSV or print.</div>
    </div>
    <a href="<?= e(base_url('admin/properties.php')) ?>" class="btn btn-secondary btn-sm">Back to Properties</a>
</div>

<form method="GET" action="<?= e(base_url('admin/export_properties.php')) ?>" id="exportForm" class="row g-3">
    <div class="col-lg-8">
        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-3">Filters</h2>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        <?php foreach ($statuses as $status): ?>
                            <option value="<?= e($status) ?>"<?= $filter['status'] === $status ? ' selected' : '' ?>><?= e($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="city_id">City</label>
                    <select class="form-select" id="city_id" name="city_id">
                        <option value="">All cities</option>
                        <?php foreach ($cities as $city): ?>
                            <option value="<?= (int) $city['city_id'] ?>"<?= $filter['city_id'] === (int) $city['city_id'] ? ' selected' : '' ?>><?= e($city['city_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="locality_id">Locality</label>
                    <select class="form-select" id="locality_id" name="locality_id" data-selected="<?= (int) $filter['locality_id'] ?>">
                        <option value="">All localities</option>
                        <?php foreach ($localities as $locality): ?>
                            <option value="<?= (int) $locality['locality_id'] ?>" data-city="<?= (int) $locality['city_id'] ?>"<?= $filter['locality_id'] === (int) $locality['locality_id'] ? ' selected' : '' ?>>
                                <?= e($locality['locality_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="type_id">Property type</label>
                    <select class="form-select" id="type_id" name="type_id">
                        <option value="">All types</option>
                        <?php foreach ($types as $type): ?>
                            <option value="<?= (int) $type['type_id'] ?>"<?= $filter['type_id'] === (int) $type['type_id'] ? ' selected' : '' ?>><?= e($type['type_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="listing_type">Listing type</label>
                    <select class="form-select" id="listing_type" name="listing_type">
                        <option value="">Sale and Rent</option>
                        <option value="Sale"<?= $filter['listing_type'] === 'Sale' ? ' selected' : '' ?>>Sale</option>
                        <option value="Rent"<?= $filter['listing_type'] === 'Rent' ? ' selected' : '' ?>>Rent</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Price range</label>
                    <div class="d-flex gap-2">
                        <input type="number" class="form-control" name="min_price" min="0" step="1000" placeholder="Min"
                               value="<?= $filter['min_price'] !== null ? e((string) $filter['min_price']) : '' ?>">
                        <input type="number" class="form-control" name="max_price" min="0" step="1000" placeholder="Max"
                               value="<?= $filter['max_price'] !== null ? e((string) $filter['max_price']) : '' ?>">
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="owner_id">Owner</label>
                    <select class="form-select" id="owner_id" name="owner_id">
                        <option value="">All owners</option>
                        <?php foreach ($owners as $owner): ?>
                            <option value="<?= (int) $owner['owner_id'] ?>"<?= $filter['owner_id'] === (int) $owner['owner_id'] ? ' selected' : '' ?>><?= e($owner['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="agent_id">Agent</label>
                    <select class="form-select" id="agent_id" name="agent_id">
                        <option value="">All agents</option>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?= (int) $agent['agent_id'] ?>"<?= $filter['agent_id'] === (int) $agent['agent_id'] ? ' selected' : '' ?>><?= e($agent['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="from_date">Created from</label>
                    <input type="date" class="form-control" id="from_date" name="from_date" value="<?= e($filter['from_date']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="to_date">Created to</label>
                    <input type="date" class="form-control" id="to_date" name="to_date" value="<?= e($filter['to_date']) ?>">
                </div>
            </div>
        </div>

        <div class="eh-card eh-card-pad">
            <h2 class="h6 fw-semibold mb-1">Columns</h2>
            <p class="small eh-muted mb-3">Choose the columns for CSV and print.</p>
            <div class="row g-2">
                <?php foreach ($columns as $key => $label): ?>
                    <div class="col-sm-6 col-lg-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="cols[]" id="col-<?= e($key) ?>"
                                   value="<?= e($key) ?>"<?= in_array($key, $selected, true) ? ' checked' : '' ?>>
                            <label class="form-check-label small" for="col-<?= e($key) ?>"><?= e($label) ?></label>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="eh-card eh-card-pad mb-3">
            <div class="small eh-muted">Rows that match</div>
            <div class="eh-stat-value" id="rowCount"><?= $total ?></div>
            <div class="small eh-muted mb-3">The count updates when filters change.</div>

            <div class="d-grid gap-2">
                <button type="submit" name="download" value="csv" class="btn btn-primary">Download CSV</button>
                <button type="submit" name="print" value="1" class="btn btn-secondary">Print / PDF view</button>
            </div>
            <div class="small eh-muted mt-2">CSV is UTF-8 with a BOM, so ₹ and Hindi names open correctly in Excel.</div>
        </div>

        <div class="eh-card eh-card-pad">
            <h2 class="h6 fw-semibold mb-1">Property sheet</h2>
            <p class="small eh-muted mb-2">Open one property as a printable sheet.</p>
            <div class="d-flex gap-2">
                <input type="number" class="form-control form-control-sm" id="sheetId" min="1" placeholder="Property ID">
                <a class="btn btn-secondary btn-sm" id="sheetLink" href="<?= e(base_url('property.php?print=1&id=0')) ?>">Open</a>
            </div>
        </div>
    </div>
</form>

<details class="eh-card eh-card-pad mt-3">
    <summary class="fw-semibold small" style="cursor: pointer;">View SQL</summary>
    <pre class="small mt-2 mb-1" style="white-space: pre-wrap; word-break: break-word;"><?= e($sql) ?></pre>
    <div class="small eh-muted">Parameters: <?= e(json_encode($params, JSON_UNESCAPED_SLASHES) ?: '[]') ?></div>
</details>

<div class="eh-card eh-card-pad mt-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h6 fw-semibold mb-0">Preview <span class="eh-page-count">(<?= $total ?>)</span></h2>
        <span class="small eh-muted">Showing up to 20 rows.</span>
    </div>

    <?php if ($rows === []): ?>
        <p class="small eh-muted mb-0">No properties match these filters.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <?php foreach ($selected as $col): ?><th><?= e($columns[$col]) ?></th><?php endforeach; ?>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($selected as $col): ?><td class="small"><?= e($rowValue($row, $col)) ?></td><?php endforeach; ?>
                            <td class="text-end">
                                <a class="btn btn-secondary btn-sm" href="<?= e(base_url('property.php?id=' . (int) $row['property_id'] . '&print=1')) ?>">Property sheet</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="alert alert-warning small mt-3">
    Formula-like cells (starting with =, +, - or @) are prefixed with an apostrophe in CSV to stop spreadsheet formula injection.
</div>

<script>
(function () {
    var form = document.getElementById('exportForm');
    var countEl = document.getElementById('rowCount');
    var timer = null;

    function refreshCount() {
        var params = new URLSearchParams(new FormData(form));
        params.delete('download');
        params.delete('print');
        params.set('preview', '1');
        fetch(<?= json_encode(base_url('admin/export_properties.php')) ?> + '?' + params.toString(), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (data && data.ok) { countEl.textContent = data.count; }
        }).catch(function () {});
    }

    function debounce() { clearTimeout(timer); timer = setTimeout(refreshCount, 350); }
    form.querySelectorAll('input, select').forEach(function (el) {
        el.addEventListener('change', debounce);
        el.addEventListener('input', debounce);
    });

    function filterLocalities() {
        var city = document.getElementById('city_id').value;
        var select = document.getElementById('locality_id');
        Array.prototype.forEach.call(select.options, function (opt) {
            if (!opt.value) { return; }
            opt.hidden = city !== '' && opt.getAttribute('data-city') !== city;
        });
    }
    document.getElementById('city_id').addEventListener('change', filterLocalities);
    filterLocalities();

    var sheetId = document.getElementById('sheetId');
    var sheetLink = document.getElementById('sheetLink');
    sheetId.addEventListener('input', function () {
        var id = parseInt(sheetId.value, 10);
        sheetLink.href = <?= json_encode(base_url('property.php?print=1&id=')) ?> + (id > 0 ? id : 0);
    });
    sheetLink.addEventListener('click', function (ev) {
        if (!(parseInt(sheetId.value, 10) > 0)) {
            ev.preventDefault();
            if (window.ehToast) { ehToast('Enter a property ID first.', 'warning'); }
        }
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
