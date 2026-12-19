<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/**
 * Shared PDO handle for shared includes (header, notification helpers).
 * Pages keep using their own `$pdo`; this only opens one extra connection
 * when a page did not pass one.
 */
function eh_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = require dirname(__DIR__) . '/config/db.php';
    }
    return $pdo;
}

function notifications_unread_count(PDO $pdo, int $userId): int
{
    if ($userId <= 0) {
        return 0;
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

/**
 * @return array<int, array<string, mixed>>
 */
function notifications_latest(PDO $pdo, int $userId, int $limit = 6): array
{
    if ($userId <= 0) {
        return [];
    }
    $limit = max(1, min(50, $limit));
    $stmt = $pdo->prepare(
        'SELECT notification_id, type, title, message, link, is_read, created_at
           FROM notifications
          WHERE user_id = ?
          ORDER BY created_at DESC, notification_id DESC
          LIMIT ' . $limit
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function notification_create(PDO $pdo, int $userId, string $type, string $title, string $message, ?string $link = null): int
{
    if ($userId <= 0) {
        return 0;
    }
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, type, title, message, link)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $userId,
        mb_substr($type, 0, 30),
        mb_substr($title, 0, 120),
        mb_substr($message, 0, 255),
        $link !== null ? mb_substr($link, 0, 255) : null,
    ]);
    return (int) $pdo->lastInsertId();
}

function notification_mark_read(PDO $pdo, int $notificationId, int $userId): bool
{
    $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?');
    $stmt->execute([$notificationId, $userId]);
    return $stmt->rowCount() > 0;
}

function notification_mark_all_read(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return $stmt->rowCount();
}

function notification_delete(PDO $pdo, int $notificationId, int $userId): bool
{
    $stmt = $pdo->prepare('DELETE FROM notifications WHERE notification_id = ? AND user_id = ?');
    $stmt->execute([$notificationId, $userId]);
    return $stmt->rowCount() > 0;
}

function notification_relative_time(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '';
    }
    $time = strtotime($datetime);
    if ($time === false) {
        return '';
    }
    $diff = time() - $time;
    if ($diff < 0) {
        $diff = 0;
    }
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        $mins = (int) floor($diff / 60);
        return $mins . ' min ago';
    }
    if ($diff < 86400) {
        $hours = (int) floor($diff / 3600);
        return $hours . ' hour' . ($hours === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 604800) {
        $days = (int) floor($diff / 86400);
        return $days . ' day' . ($days === 1 ? '' : 's') . ' ago';
    }
    return date('d M Y', $time);
}

function notification_type_label(string $type): string
{
    return match (strtolower($type)) {
        'status'     => 'Listing status',
        'price'      => 'Price change',
        'deal'       => 'Deal',
        'payment'    => 'Payment',
        'commission' => 'Commission',
        'visit'      => 'Site visit',
        'reminder'   => 'Visit reminder',
        'inquiry'    => 'Inquiry',
        default      => 'Update',
    };
}

/**
 * Small line icon for a notification type (inline SVG, no emoji).
 */
function notification_icon(string $type): string
{
    $paths = match (strtolower($type)) {
        'price' => '<line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>',
        'deal' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="9" y1="15" x2="15" y2="15"></line>',
        'payment' => '<rect x="1" y="4" width="22" height="16" rx="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line>',
        'commission' => '<circle cx="12" cy="12" r="10"></circle><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"></path><line x1="12" y1="6" x2="12" y2="18"></line>',
        'visit' => '<rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line>',
        'reminder' => '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
        'inquiry' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>',
        default => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline>',
    };

    return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
}

/**
 * Send "Visit tomorrow" reminders for visits in the next 24 hours.
 * Duplicates are skipped by (user, type, link) so a rerun is safe.
 */
function notifications_send_visit_reminders(PDO $pdo): int
{
    $sql = "SELECT v.visit_id, v.visit_datetime,
                   cl.user_id AS client_user, a.user_id AS agent_user,
                   o.user_id AS owner_user, p.title
              FROM site_visits v
              JOIN properties p ON p.property_id = v.property_id
              JOIN clients cl   ON cl.client_id = v.client_id
              JOIN agents a     ON a.agent_id = v.agent_id
              JOIN owners o     ON o.owner_id = p.owner_id
             WHERE v.status = 'Scheduled'
               AND v.visit_datetime BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 24 HOUR)";
    $visits = $pdo->query($sql)->fetchAll();

    $check = $pdo->prepare(
        "SELECT COUNT(*) FROM notifications
          WHERE user_id = ? AND type = 'reminder' AND link = ?"
    );
    $created = 0;
    $when = static fn (string $dt): string => date('d M Y, h:i A', strtotime($dt));

    foreach ($visits as $visit) {
        $label = 'Visit tomorrow: ' . $visit['title'] . ' on ' . $when((string) $visit['visit_datetime']);
        $targets = [
            [(int) $visit['client_user'], 'client/visits.php?visit=' . (int) $visit['visit_id']],
            [(int) $visit['agent_user'], 'agent/visits.php?visit=' . (int) $visit['visit_id']],
            [(int) $visit['owner_user'], 'owner/properties.php?visit=' . (int) $visit['visit_id']],
        ];
        foreach ($targets as [$userId, $link]) {
            if ($userId <= 0) {
                continue;
            }
            $check->execute([$userId, $link]);
            if ((int) $check->fetchColumn() > 0) {
                continue;
            }
            notification_create($pdo, $userId, 'reminder', 'Visit tomorrow', $label, $link);
            $created++;
        }
    }
    return $created;
}

/**
 * No cron on shared hosting: run the reminder job once per calendar day
 * on the first page load. The marker file keeps it cheap on later loads.
 */
function notifications_maybe_run_daily_reminders(PDO $pdo): void
{
    $marker = sys_get_temp_dir() . '/estatehub_visit_reminders_' . date('Y-m-d');
    if (is_file($marker)) {
        return;
    }
    try {
        notifications_send_visit_reminders($pdo);
        @touch($marker);
    } catch (Throwable $e) {
        // Never break a page because a reminder failed.
    }
}
