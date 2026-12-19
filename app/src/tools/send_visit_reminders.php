<?php
declare(strict_types=1);

/**
 * Create "Visit tomorrow" notifications for visits in the next 24 hours.
 * Run from the command line:
 *   docker compose exec -T web php tools/send_visit_reminders.php
 * The web app also runs this once per day on the first page load when no
 * cron job exists. Duplicate reminders are skipped.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "This tool runs from the command line only.\n";
    exit;
}

require_once __DIR__ . '/../includes/notifications.php';

try {
    /** @var PDO $pdo */
    $pdo = require __DIR__ . '/../config/db.php';
    $created = notifications_send_visit_reminders($pdo);
    echo "Visit reminders created: {$created}\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "Reminder job failed: " . $e->getMessage() . "\n");
    exit(1);
}
