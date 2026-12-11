<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$agents = $pdo->query(
    "SELECT a.agent_id, u.name AS agent_name, a.agency_name, a.commission_rate,
            COUNT(DISTINCT d.deal_id) AS deals_closed,
            COALESCE(SUM(cm.amount), 0) AS total_commission,
            COALESCE(SUM(IF(cm.paid_status = 'Paid', cm.amount, 0)), 0) AS paid_commission,
            COALESCE(SUM(IF(cm.paid_status = 'Pending', cm.amount, 0)), 0) AS pending_commission
       FROM agents a
       JOIN users u ON u.user_id = a.user_id
       LEFT JOIN commissions cm ON cm.agent_id = a.agent_id
       LEFT JOIN deals d        ON d.deal_id = cm.deal_id
      GROUP BY a.agent_id, u.name, a.agency_name, a.commission_rate
      ORDER BY total_commission DESC, deals_closed DESC, u.name ASC"
)->fetchAll();

$maxCommission = 0.0;
foreach ($agents as $agent) {
    $maxCommission = max($maxCommission, (float) $agent['total_commission']);
}

$chart = [
    'labels' => array_map(static fn ($a) => $a['agent_name'], $agents),
    'values' => array_map(static fn ($a) => (float) $a['total_commission'], $agents),
];

$pageTitle = 'Agent Leaderboard';
$activeNav = 'reports';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Agent Leaderboard <span class="eh-page-count">(<?= count($agents) ?>)</span></h1>
        <div class="small eh-muted">Ranked by total commission from closed deals.</div>
    </div>
    <a href="<?= e(base_url('admin/reports.php')) ?>" class="btn btn-secondary btn-sm">Reports</a>
</div>

<div class="eh-card eh-card-pad mb-3">
    <h2 class="h6 fw-semibold mb-3">Total commission per agent</h2>
    <div style="height: 260px;"><canvas id="chartLeaderboard" aria-label="Agent commission bar chart" role="img"></canvas></div>
</div>

<div class="eh-card eh-card-pad">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr class="small eh-muted">
                    <th>#</th><th>Agent</th><th>Deals closed</th><th>Total commission</th>
                    <th>Pending</th><th style="min-width: 180px;">Share</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($agents as $index => $agent): ?>
                    <?php
                        $total = (float) $agent['total_commission'];
                        $width = $maxCommission > 0 ? (int) round($total / $maxCommission * 100) : 0;
                    ?>
                    <tr>
                        <td class="small eh-muted"><?= $index + 1 ?></td>
                        <td>
                            <div class="small fw-semibold"><?= e($agent['agent_name']) ?></div>
                            <div class="small eh-muted">
                                <?= $agent['agency_name'] !== null && $agent['agency_name'] !== '' ? e($agent['agency_name']) : 'Independent' ?>
                            </div>
                        </td>
                        <td class="small"><?= (int) $agent['deals_closed'] ?></td>
                        <td class="small eh-price"><?= e(money($total)) ?></td>
                        <td class="small"><?= e(money($agent['pending_commission'])) ?></td>
                        <td>
                            <div class="progress" style="height: 8px;">
                                <div class="progress-bar" style="width: <?= $width ?>%;"></div>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$chartJson = json_encode($chart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$chartBase = base_url('assets/js/chart.umd.min.js');
$extraFooterHtml = <<<HTML
<script src="{$chartBase}"></script>
<script>
(function () {
    var data = {$chartJson};
    Chart.defaults.font.family = "Poppins, sans-serif";
    var chart = new Chart(document.getElementById('chartLeaderboard'), {
        type: 'bar',
        data: { labels: data.labels, datasets: [{ data: data.values, backgroundColor: '#1677FF', borderRadius: 6 }] },
        options: {
            indexAxis: 'y', responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { x: { beginAtZero: true, ticks: { callback: function (v) { return '₹' + Number(v).toLocaleString('en-IN'); } } } }
        }
    });
    function refreshColours() {
        var style = getComputedStyle(document.documentElement);
        var text = (style.getPropertyValue('--eh-muted') || '#6B7686').trim();
        var grid = (style.getPropertyValue('--eh-border') || '#E3E8F0').trim();
        chart.options.scales.x.ticks.color = text;
        chart.options.scales.x.grid.color = grid;
        chart.options.scales.y.ticks.color = text;
        chart.options.scales.y.grid.color = grid;
        chart.update();
    }
    window.addEventListener('eh:themechange', refreshColours);
})();
</script>
HTML;

require_once __DIR__ . '/../includes/footer.php';
