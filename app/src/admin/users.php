<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('Admin');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$q    = trim((string) ($_GET['q'] ?? ''));
$role = trim((string) ($_GET['role'] ?? ''));
$allowedRoles = ['Admin', 'Agent', 'Owner', 'Client'];
if (!in_array($role, $allowedRoles, true)) {
    $role = '';
}

$sql = 'SELECT u.user_id, u.name, u.email, u.phone, u.role, u.created_at,
               a.license_no, a.agency_name, a.commission_rate,
               c.preferred_budget,
               (SELECT COUNT(*) FROM properties p WHERE p.owner_id = o.owner_id) AS owner_properties,
               (SELECT COUNT(*) FROM properties p WHERE p.agent_id = a.agent_id) AS agent_properties,
               (SELECT COUNT(*) FROM deals d WHERE d.client_id = c.client_id) AS client_deals
          FROM users u
          LEFT JOIN owners  o ON o.user_id = u.user_id
          LEFT JOIN agents  a ON a.user_id = u.user_id
          LEFT JOIN clients c ON c.user_id = u.user_id
         WHERE 1 = 1'
    . ($q !== '' ? ' AND (u.name LIKE ? OR u.email LIKE ?)' : '')
    . ($role !== '' ? ' AND u.role = ?' : '')
    . " ORDER BY FIELD(u.role, 'Admin', 'Agent', 'Owner', 'Client'), u.name ASC";

$params = [];
if ($q !== '') {
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($role !== '') {
    $params[] = $role;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$counts = ['Admin' => 0, 'Agent' => 0, 'Owner' => 0, 'Client' => 0];
foreach ($pdo->query('SELECT role, COUNT(*) AS total FROM users GROUP BY role')->fetchAll() as $row) {
    $counts[$row['role']] = (int) $row['total'];
}

$pageTitle = 'Users';
$activeNav = 'masters';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Users <span class="eh-page-count">(<?= count($users) ?>)</span></h1>
        <div class="small eh-muted">All accounts, their role profile and activity counts.</div>
    </div>
    <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<div class="row g-3 mb-3">
    <?php foreach ($counts as $roleName => $total): ?>
        <div class="col-6 col-lg-3">
            <div class="eh-stat-card">
                <div>
                    <div class="eh-stat-value"><?= $total ?></div>
                    <div class="eh-stat-label"><?= e($roleName) ?>s</div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<form method="GET" action="<?= e(base_url('admin/users.php')) ?>" class="eh-card eh-card-pad mb-3">
    <div class="row g-3 align-items-end">
        <div class="col-sm-6 col-lg-5">
            <label class="form-label" for="q">Name or email</label>
            <input type="text" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Search users">
        </div>
        <div class="col-sm-6 col-lg-3">
            <label class="form-label" for="role">Role</label>
            <select class="form-select" id="role" name="role">
                <option value="">All Roles</option>
                <?php foreach ($allowedRoles as $option): ?>
                    <option value="<?= e($option) ?>"<?= $role === $option ? ' selected' : '' ?>><?= e($option) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
            <a href="<?= e(base_url('admin/users.php')) ?>" class="btn btn-secondary">Clear</a>
        </div>
    </div>
</form>

<div class="eh-card eh-card-pad">
    <?php if ($users === []): ?>
        <p class="small eh-muted mb-0">No users match these filters.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr class="small eh-muted">
                        <th>#</th><th>User</th><th>Role</th><th>Phone</th><th>Profile</th><th>Activity</th><th>Joined</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $row): ?>
                        <tr>
                            <td class="small eh-muted"><?= (int) $row['user_id'] ?></td>
                            <td>
                                <div class="small fw-semibold"><?= e($row['name']) ?></div>
                                <div class="small eh-muted"><?= e($row['email']) ?></div>
                            </td>
                            <td><span class="eh-badge <?= e(status_badge_class($row['role'])) ?>"><?= e($row['role']) ?></span></td>
                            <td class="small"><?= e($row['phone'] !== null && $row['phone'] !== '' ? $row['phone'] : '—') ?></td>
                            <td class="small">
                                <?php if ($row['role'] === 'Agent'): ?>
                                    <?= e($row['agency_name'] ?? '—') ?><br>
                                    <span class="eh-muted">Licence <?= e($row['license_no'] ?? '—') ?> &middot; <?= e(rtrim(rtrim(number_format((float) $row['commission_rate'], 2, '.', ''), '0'), '.')) ?>%</span>
                                <?php elseif ($row['role'] === 'Owner'): ?>
                                    <span class="eh-muted">Owner profile</span>
                                <?php elseif ($row['role'] === 'Client'): ?>
                                    <span class="eh-muted">Budget up to <?= e(money($row['preferred_budget'])) ?></span>
                                <?php else: ?>
                                    <span class="eh-muted">Full access</span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if ($row['role'] === 'Owner'): ?>
                                    <?= (int) $row['owner_properties'] ?> properties
                                <?php elseif ($row['role'] === 'Agent'): ?>
                                    <?= (int) $row['agent_properties'] ?> properties
                                <?php elseif ($row['role'] === 'Client'): ?>
                                    <?= (int) $row['client_deals'] ?> deals
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= e(date('d M Y', strtotime((string) $row['created_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
