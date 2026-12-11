<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

// Summary counts
$totalProperties = (int) $pdo->query('SELECT COUNT(*) FROM properties')->fetchColumn();
$totalDeals      = (int) $pdo->query('SELECT COUNT(*) FROM deals')->fetchColumn();
$totalClients    = (int) $pdo->query('SELECT COUNT(*) FROM clients')->fetchColumn();
$pendingComms    = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE paid_status = 'Pending'")->fetchColumn();
$totalRevenue    = (float) $pdo->query("SELECT COALESCE(SUM(deal_amount), 0) FROM deals WHERE status <> 'Cancelled'")->fetchColumn();

$propsByStatus = ['Pending' => 0, 'Available' => 0, 'Booked' => 0, 'Sold' => 0, 'Rented' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) AS cnt FROM properties GROUP BY status')->fetchAll() as $row) {
    $propsByStatus[$row['status']] = (int) $row['cnt'];
}

// Revenue per city
$revenueRows = $pdo->query(
    "SELECT c.city_name, COALESCE(SUM(d.deal_amount), 0) AS revenue
       FROM deals d
       JOIN properties p ON p.property_id = d.property_id
       JOIN localities l ON l.locality_id = p.locality_id
       JOIN pincodes pc  ON pc.pincode = l.pincode
       JOIN cities c     ON c.city_id = pc.city_id
      WHERE d.status <> 'Cancelled'
      GROUP BY c.city_name
      ORDER BY revenue DESC"
)->fetchAll();

// Top 5 agents by commission
$topAgents = $pdo->query(
    'SELECT u.name AS agent_name, COALESCE(SUM(cm.amount), 0) AS total
       FROM commissions cm
       JOIN agents a ON a.agent_id = cm.agent_id
       JOIN users u  ON u.user_id = a.user_id
      GROUP BY a.agent_id, u.name
      ORDER BY total DESC
      LIMIT 5'
)->fetchAll();

// Deals per month (last 12 months that have deals)
$monthRows = $pdo->query(
    "SELECT DATE_FORMAT(deal_date, '%Y-%m') AS ym, COUNT(*) AS deals
       FROM deals
      GROUP BY ym
      ORDER BY ym DESC
      LIMIT 12"
)->fetchAll();
$monthRows = array_reverse($monthRows);

$charts = [
    'revenue' => [
        'labels' => array_map(static fn ($r) => $r['city_name'], $revenueRows),
        'values' => array_map(static fn ($r) => (float) $r['revenue'], $revenueRows),
    ],
    'agents' => [
        'labels' => array_map(static fn ($r) => $r['agent_name'], $topAgents),
        'values' => array_map(static fn ($r) => (float) $r['total'], $topAgents),
    ],
    'status' => [
        'labels' => array_keys($propsByStatus),
        'values' => array_values($propsByStatus),
    ],
    'months' => [
        'labels' => array_map(static fn ($r) => date('M Y', strtotime($r['ym'] . '-01')), $monthRows),
        'values' => array_map(static fn ($r) => (int) $r['deals'], $monthRows),
    ],
];

$pageTitle = 'Admin Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Admin Dashboard</h1>
        <div class="small eh-muted">Signed in as <?= e($user['name']) ?> (<?= e($user['email']) ?>)</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(base_url('admin/reports.php')) ?>" class="btn btn-secondary btn-sm">Reports</a>
        <a href="<?= e(base_url('admin/properties.php')) ?>" class="btn btn-primary btn-sm">Manage Properties</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= $totalProperties ?></div>
                <div class="eh-stat-label">Properties</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= $totalDeals ?></div>
                <div class="eh-stat-label">Deals</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($totalRevenue)) ?></div>
                <div class="eh-stat-label">Deal volume</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="eh-stat-card">
            <div>
                <div class="eh-stat-value"><?= e(money($pendingComms)) ?></div>
                <div class="eh-stat-label">Pending commissions</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Revenue per city</h2>
            <div class="eh-chart-box"><canvas id="chartRevenue" aria-label="Revenue per city bar chart" role="img"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Top 5 agents by commission</h2>
            <div class="eh-chart-box"><canvas id="chartAgents" aria-label="Top agents bar chart" role="img"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Properties by status</h2>
            <div class="eh-chart-box"><canvas id="chartStatus" aria-label="Properties by status doughnut chart" role="img"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="eh-card eh-card-pad h-100">
            <h2 class="h6 fw-semibold mb-3">Deals per month</h2>
            <div class="eh-chart-box"><canvas id="chartMonths" aria-label="Deals per month line chart" role="img"></canvas></div>
        </div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-sm-6 col-lg-3">
        <a href="<?= e(base_url('admin/properties.php')) ?>" class="eh-panel d-block text-decoration-none h-100">
            <div class="small eh-muted">Pending approvals</div>
            <div class="h4 fw-bold mt-1 mb-1" style="color: var(--eh-text);"><?= (int) $propsByStatus['Pending'] ?></div>
            <div class="small fw-medium" style="color: var(--eh-accent);">Review &rarr;</div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="<?= e(base_url('admin/commissions.php')) ?>" class="eh-panel d-block text-decoration-none h-100">
            <div class="small eh-muted">Commissions</div>
            <div class="h4 fw-bold mt-1 mb-1" style="color: var(--eh-text);"><?= e(money($pendingComms)) ?></div>
            <div class="small fw-medium" style="color: var(--eh-accent);">Payouts &rarr;</div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="<?= e(base_url('admin/leaderboard.php')) ?>" class="eh-panel d-block text-decoration-none h-100">
            <div class="small eh-muted">Clients</div>
            <div class="h4 fw-bold mt-1 mb-1" style="color: var(--eh-text);"><?= $totalClients ?></div>
            <div class="small fw-medium" style="color: var(--eh-accent);">Agent leaderboard &rarr;</div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-3">
        <a href="<?= e(base_url('admin/audit.php')) ?>" class="eh-panel d-block text-decoration-none h-100">
            <div class="small eh-muted">Audit trail</div>
            <div class="h4 fw-bold mt-1 mb-1" style="color: var(--eh-text);"><?= (int) $pdo->query('SELECT COUNT(*) FROM audit_log')->fetchColumn() ?></div>
            <div class="small fw-medium" style="color: var(--eh-accent);">View log &rarr;</div>
        </a>
    </div>
</div>

<?php
$chartData = json_encode($charts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$chartBase = base_url('assets/js/chart.umd.min.js');
$extraFooterHtml = <<<HTML
<script src="{$chartBase}"></script>
<script>
(function () {
    var data = {$chartData};

    function showNote(message) {
        document.querySelectorAll('.eh-chart-box').forEach(function (box) {
            box.innerHTML = '<div class="eh-chart-empty">' + message + '</div>';
        });
    }

    if (typeof Chart === 'undefined') {
        showNote('Charts could not load. Please refresh the page.');
        return;
    }

    function showEmpty(canvasId, values) {
        var canvas = document.getElementById(canvasId);
        if (!canvas) { return true; }
        var hasData = Array.isArray(values) && values.some(function (value) {
            return Number(value) > 0;
        });
        if (hasData) { return false; }
        canvas.parentElement.innerHTML = '<div class="eh-chart-empty">No data yet</div>';
        return true;
    }

    var accent = '#1677FF';
    var accentSoft = 'rgba(22, 119, 255, 0.18)';
    var palette = ['#1677FF', '#22A06B', '#F59E0B', '#E5484D', '#8B5CF6'];

    Chart.defaults.font.family = "Poppins, sans-serif";
    Chart.defaults.color = getComputedStyle(document.documentElement).getPropertyValue('--eh-muted') || '#6B7686';

    var chartRevenue = showEmpty('chartRevenue', data.revenue.values) ? null : new Chart(document.getElementById('chartRevenue'), {
        type: 'bar',
        data: { labels: data.revenue.labels, datasets: [{ label: 'Revenue (INR)', data: data.revenue.values, backgroundColor: accent, borderRadius: 6 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
                   scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return '₹' + Number(v).toLocaleString('en-IN'); } } } } }
    });

    var chartAgents = showEmpty('chartAgents', data.agents.values) ? null : new Chart(document.getElementById('chartAgents'), {
        type: 'bar',
        data: { labels: data.agents.labels, datasets: [{ label: 'Commission (INR)', data: data.agents.values, backgroundColor: accent, borderRadius: 6 }] },
        options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
                   scales: { x: { beginAtZero: true, ticks: { callback: function (v) { return '₹' + Number(v).toLocaleString('en-IN'); } } } } }
    });

    var chartStatus = showEmpty('chartStatus', data.status.values) ? null : new Chart(document.getElementById('chartStatus'), {
        type: 'doughnut',
        data: { labels: data.status.labels, datasets: [{ data: data.status.values, backgroundColor: palette, borderWidth: 0 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });

    var chartMonths = showEmpty('chartMonths', data.months.values) ? null : new Chart(document.getElementById('chartMonths'), {
        type: 'line',
        data: { labels: data.months.labels, datasets: [{ label: 'Deals', data: data.months.values, borderColor: accent, backgroundColor: accentSoft, fill: true, tension: 0.3, pointRadius: 3 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
                   scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });

    var charts = [chartRevenue, chartAgents, chartStatus, chartMonths].filter(Boolean);
    function themeColours() {
        var style = getComputedStyle(document.documentElement);
        return {
            text: (style.getPropertyValue('--eh-muted') || '#6B7686').trim(),
            grid: (style.getPropertyValue('--eh-border') || '#E3E8F0').trim()
        };
    }
    function applyThemeColours() {
        var colours = themeColours();
        Chart.defaults.color = colours.text;
        charts.forEach(function (chart) {
            Object.keys(chart.options.scales || {}).forEach(function (axis) {
                if (chart.options.scales[axis].ticks) { chart.options.scales[axis].ticks.color = colours.text; }
                if (chart.options.scales[axis].grid) { chart.options.scales[axis].grid.color = colours.grid; }
            });
            if (chart.options.plugins && chart.options.plugins.legend) { chart.options.plugins.legend.labels = { color: colours.text }; }
            chart.update();
        });
    }
    window.addEventListener('eh:themechange', applyThemeColours);
})();
</script>
HTML;

require_once __DIR__ . '/../includes/footer.php';
