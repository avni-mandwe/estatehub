<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/notifications.php';

$user = require_login();
$userId = (int) $user['user_id'];

/** @var PDO $pdo */
$pdo = require __DIR__ . '/config/db.php';

$filter = ($_GET['filter'] ?? 'all') === 'unread' ? 'unread' : 'all';
$page = max(1, (int) ($_GET['page'] ?? 1));

if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $id = max(0, (int) ($_POST['notification_id'] ?? 0));

    if ($action === 'mark_read' && $id > 0) {
        notification_mark_read($pdo, $id, $userId);
        flash('success', 'Notification marked as read.');
    } elseif ($action === 'read_all') {
        $count = notification_mark_all_read($pdo, $userId);
        flash('success', $count > 0 ? $count . ' notifications marked as read.' : 'No unread notifications.');
    } elseif ($action === 'delete' && $id > 0) {
        notification_delete($pdo, $id, $userId);
        flash('success', 'Notification deleted.');
    } elseif ($action === 'open' && $id > 0) {
        $stmt = $pdo->prepare('SELECT link FROM notifications WHERE notification_id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        $link = $stmt->fetchColumn();
        notification_mark_read($pdo, $id, $userId);
        redirect(is_string($link) && $link !== '' ? $link : 'notifications.php');
    }

    redirect('notifications.php?filter=' . $filter . '&page=' . $page);
}

$where = $filter === 'unread' ? ' AND is_read = 0' : '';
$countStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ?' . $where);
$countStmt->execute([$userId]);
$total = (int) $countStmt->fetchColumn();

$pagination = paginate($total, $page, 12);

$listStmt = $pdo->prepare(
    'SELECT notification_id, type, title, message, link, is_read, created_at
       FROM notifications
      WHERE user_id = ?' . $where . '
      ORDER BY created_at DESC, notification_id DESC
      LIMIT ' . (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset']
);
$listStmt->execute([$userId]);
$rows = $listStmt->fetchAll();

$unread = notifications_unread_count($pdo, $userId);

$pageTitle = 'Notifications';
$activeNav = 'notifications';
require_once __DIR__ . '/includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Notifications <span class="eh-page-count">(<?= $unread ?> unread)</span></h1>
        <div class="small eh-muted">Listing, deal, payment, visit and commission updates.</div>
    </div>
    <form method="POST" action="<?= e(base_url('notifications.php')) ?>" class="m-0">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="read_all">
        <button type="submit" class="btn btn-secondary btn-sm" <?= $unread === 0 ? 'disabled' : '' ?>>Mark all read</button>
    </form>
</div>

<div class="eh-card eh-card-pad">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="d-flex gap-2">
            <a href="<?= e(base_url('notifications.php?filter=all')) ?>"
               class="btn btn-sm <?= $filter === 'all' ? 'btn-primary' : 'btn-secondary' ?>">All</a>
            <a href="<?= e(base_url('notifications.php?filter=unread')) ?>"
               class="btn btn-sm <?= $filter === 'unread' ? 'btn-primary' : 'btn-secondary' ?>">Unread</a>
        </div>
        <div class="small eh-muted"><?= (int) $pagination['from'] ?>&ndash;<?= (int) $pagination['to'] ?> of <?= $total ?></div>
    </div>

    <?php if ($rows === []): ?>
        <div class="eh-empty py-5 text-center">
            <div class="eh-empty-icon mb-3" style="background-color: var(--eh-accent-soft); color: var(--eh-accent); margin: 0 auto;">
                <?= notification_icon('default') ?>
            </div>
            <p class="small eh-muted mb-0">
                <?= $filter === 'unread' ? 'No unread notifications.' : 'No notifications yet.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="eh-notif-rows">
            <?php foreach ($rows as $row): ?>
                <?php $target = (string) ($row['link'] ?? ''); ?>
                <div class="eh-notif-row<?= (int) $row['is_read'] === 0 ? ' is-unread' : '' ?>">
                    <span class="eh-notif-icon"><?= notification_icon((string) $row['type']) ?></span>
                    <div class="eh-notif-body">
                        <?php if ($target !== ''): ?>
                            <a href="<?= e(base_url($target)) ?>"
                               class="eh-notif-title"
                               data-notif-id="<?= (int) $row['notification_id'] ?>"><?= e($row['title']) ?></a>
                        <?php else: ?>
                            <span class="eh-notif-title"><?= e($row['title']) ?></span>
                        <?php endif; ?>
                        <div class="small eh-muted"><?= e($row['message']) ?></div>
                        <div class="eh-notif-meta">
                            <?= e(notification_type_label((string) $row['type'])) ?>
                            <span aria-hidden="true">&middot;</span>
                            <?= e(notification_relative_time((string) $row['created_at'])) ?>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <?php if ((int) $row['is_read'] === 0): ?>
                            <form method="POST" action="<?= e(base_url('notifications.php')) ?>" class="m-0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="notification_id" value="<?= (int) $row['notification_id'] ?>">
                                <button type="submit" class="btn btn-secondary btn-sm">Mark read</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" action="<?= e(base_url('notifications.php')) ?>" class="m-0"
                              onsubmit="return confirm('Delete this notification?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="notification_id" value="<?= (int) $row['notification_id'] ?>">
                            <button type="submit" class="btn btn-outline-primary btn-sm">Delete</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="mt-3">
            <?= render_pagination($pagination, base_url('notifications.php'), ['filter' => $filter]) ?>
        </div>
    <?php endif; ?>

    <p class="small eh-muted mb-0 mt-4 pt-3" style="border-top: 1px solid var(--eh-border);">
        Delivery is in-app only. E-mail and SMS alerts are out of scope for this project.
    </p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
