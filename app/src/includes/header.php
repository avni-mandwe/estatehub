<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/notifications.php';

$pageTitle  = $pageTitle ?? 'EstateHub';
$activeNav  = $activeNav ?? '';
$user       = current_user();
$activeRole = $previewRole ?? ($user['role'] ?? 'Guest');

/**
 * Role-based navigation links matching the EstateHub portal structure.
 */
$navMenus = [
    'Guest' => [
        ['key' => 'home',       'label' => 'Home',       'href' => base_url('index.php')],
        ['key' => 'search',     'label' => 'Search',     'href' => base_url('search.php')],
        ['key' => 'compare',    'label' => 'Compare',    'href' => base_url('compare.php')],
        ['key' => 'how',        'label' => 'How it works', 'href' => base_url('how-it-works.php')],
        ['key' => 'contact',    'label' => 'Contact',    'href' => base_url('contact.php')],
    ],
    'Client' => [
        ['key' => 'dashboard',  'label' => 'Dashboard',       'href' => base_url('client/dashboard.php')],
        ['key' => 'properties', 'label' => 'Properties',      'href' => base_url('index.php')],
        ['key' => 'favorites',  'label' => 'Favorites',       'href' => base_url('client/favorites.php')],
        ['key' => 'inquiries',  'label' => 'Inquiries',       'href' => base_url('client/inquiries.php')],
        ['key' => 'visits',     'label' => 'Visits',          'href' => base_url('client/visits.php')],
        ['key' => 'deals',      'label' => 'Deals & Payments','href' => base_url('client/deals_payments.php')],
    ],
    'Owner' => [
        ['key' => 'dashboard',  'label' => 'Dashboard',       'href' => base_url('owner/dashboard.php')],
        ['key' => 'properties', 'label' => 'My Properties',   'href' => base_url('owner/properties.php')],
        ['key' => 'browse',     'label' => 'Marketplace',     'href' => base_url('index.php')],
        ['key' => 'inquiries',  'label' => 'Inquiries',       'href' => base_url('owner/inquiries.php')],
        ['key' => 'visits',     'label' => 'Visits',          'href' => base_url('owner/visits.php')],
        ['key' => 'deals',      'label' => 'Deals & Payments','href' => base_url('owner/deals_payments.php')],
        ['key' => 'payouts',    'label' => 'Payouts',         'href' => base_url('owner/payouts.php')],
    ],
    'Agent' => [
        ['key' => 'dashboard',   'label' => 'Dashboard',   'href' => base_url('agent/dashboard.php')],
        ['key' => 'properties',  'label' => 'Properties',  'href' => base_url('agent/properties.php')],
        ['key' => 'inquiries',   'label' => 'Inquiries',   'href' => base_url('agent/inquiries.php')],
        ['key' => 'visits',      'label' => 'Visits',      'href' => base_url('agent/visits.php')],
        ['key' => 'deals',       'label' => 'Deals',       'href' => base_url('agent/deals.php')],
        ['key' => 'payments',    'label' => 'Payments',    'href' => base_url('agent/payments.php')],
        ['key' => 'commissions', 'label' => 'Commissions', 'href' => base_url('agent/commissions.php')],
    ],
    'Admin' => [
        ['key' => 'dashboard', 'label' => 'Dashboard',   'href' => base_url('admin/index.php')],
        ['key' => 'masters',   'label' => 'Master Data', 'href' => base_url('admin/cities.php')],
        ['key' => 'users',     'label' => 'Users',       'href' => base_url('admin/users.php')],
        ['key' => 'properties','label' => 'Properties',  'href' => base_url('admin/properties.php')],
        ['key' => 'visits',    'label' => 'Visits',      'href' => base_url('admin/visits.php')],
        ['key' => 'commissions','label' => 'Commissions','href' => base_url('admin/commissions.php')],
        ['key' => 'reports',   'label' => 'Reports',     'href' => base_url('admin/reports.php')],
        ['key' => 'audit',     'label' => 'Audit Log',   'href' => base_url('admin/audit.php')],
        ['key' => 'search',    'label' => 'Marketplace', 'href' => base_url('search.php')],
    ],
];

$navItems = $navMenus[$activeRole] ?? $navMenus['Guest'];

$displayName = $previewName ?? ($user['name'] ?? 'Guest Visitor');
$displayRole = $activeRole;
$initials = '';
foreach (preg_split('/\s+/', trim((string) $displayName)) ?: [] as $part) {
    if ($part !== '') {
        $initials .= strtoupper($part[0]);
    }
    if (strlen($initials) >= 2) {
        break;
    }
}
$initials = $initials !== '' ? $initials : 'EH';

$notifItems = [];
$notifCount = 0;
$notifReady  = false;
if ($user !== null) {
    try {
        $notifPdo = ($pdo ?? null) instanceof PDO ? $pdo : eh_db();
        notifications_maybe_run_daily_reminders($notifPdo);
        $notifCount = notifications_unread_count($notifPdo, (int) $user['user_id']);
        $notifItems = notifications_latest($notifPdo, (int) $user['user_id'], 6);
        $notifReady = true;
    } catch (Throwable $e) {
        $notifReady = false;
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= csrf_meta() . "\n" ?>
    <title><?= e($pageTitle) ?> — EstateHub</title>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('estatehub_theme');
                if (saved === 'dark' || saved === 'light') {
                    document.documentElement.setAttribute('data-theme', saved);
                }
            } catch (e) {}
        })();
    </script>
    <link rel="icon" type="image/svg+xml" href="<?= e(base_url('assets/img/logo.svg')) ?>">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/theme.css')) ?>">
    <?php if (!empty($extraHeadHtml)) { echo $extraHeadHtml; } ?>
    <script src="<?= e(base_url('assets/js/jquery.min.js')) ?>"></script>
    <script src="<?= e(base_url('assets/js/notifications.js')) ?>" defer></script>
</head>
<body>
<div class="eh-shell">
    <nav class="eh-navbar" aria-label="Primary navigation">
        <a href="<?= e(base_url('index.php')) ?>" class="eh-brand">
            <img src="<?= e(base_url('assets/img/logo.svg')) ?>" alt="EstateHub logo">
            <span>EstateHub</span>
        </a>

        <ul class="eh-nav-links">
            <?php foreach ($navItems as $item): ?>
                <?php $isActive = ($activeNav === $item['key']); ?>
                <li>
                    <a href="<?= e($item['href']) ?>"
                       class="eh-nav-pill<?= $isActive ? ' active' : '' ?>"
                       <?= $isActive ? 'aria-current="page"' : '' ?>>
                        <span><?= e($item['label']) ?></span>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="eh-nav-count"><?= (int) $item['badge'] ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="eh-nav-actions">
            <a href="<?= e(base_url('index.php')) ?>" class="eh-icon-btn" title="Search properties" aria-label="Search properties">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
            </a>

            <button type="button" class="eh-icon-btn" data-theme-toggle title="Toggle dark mode" aria-label="Toggle dark mode">
                <span data-icon-moon style="display:inline-flex;">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
                    </svg>
                </span>
                <span data-icon-sun style="display:none;">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="5"></circle>
                        <line x1="12" y1="1" x2="12" y2="3"></line>
                        <line x1="12" y1="21" x2="12" y2="23"></line>
                        <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
                        <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
                        <line x1="1" y1="12" x2="3" y2="12"></line>
                        <line x1="21" y1="12" x2="23" y2="12"></line>
                        <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
                        <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
                    </svg>
                </span>
            </button>

            <div class="dropdown" data-notif-root data-notif-api="<?= e(base_url('api/notifications.php')) ?>">
                <button type="button" class="eh-icon-btn eh-notif-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                    <?php if ($user !== null): ?>
                        <span class="eh-notif-badge" data-notif-badge<?= $notifCount > 0 ? '' : ' hidden' ?>><?= (int) $notifCount ?></span>
                    <?php endif; ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end eh-notif-menu p-0">
                    <div class="eh-notif-head">
                        <span>Notifications</span>
                        <?php if ($user !== null): ?>
                            <button type="button" class="eh-notif-linkbtn" data-notif-read-all>Mark all read</button>
                        <?php endif; ?>
                    </div>

                    <?php if ($user === null): ?>
                        <div class="px-3 py-3 small eh-muted">
                            <a href="<?= e(base_url('auth/login.php')) ?>" class="fw-semibold">Sign in</a> to view visits, inquiries, and deal updates.
                        </div>
                    <?php elseif (!$notifReady): ?>
                        <div class="px-3 py-3 small eh-muted">Notifications are unavailable right now.</div>
                    <?php elseif ($notifItems === []): ?>
                        <div class="px-3 py-3 small eh-muted">No notifications yet.</div>
                    <?php else: ?>
                        <div class="eh-notif-list">
                            <?php foreach ($notifItems as $item): ?>
                                <?php $itemLink = (string) ($item['link'] ?? ''); ?>
                                <a class="eh-notif-item<?= (int) $item['is_read'] === 0 ? ' is-unread' : '' ?>"
                                   href="<?= e($itemLink !== '' ? base_url($itemLink) : base_url('notifications.php')) ?>"
                                   data-notif-id="<?= (int) $item['notification_id'] ?>">
                                    <span class="eh-notif-icon"><?= notification_icon((string) $item['type']) ?></span>
                                    <span class="eh-notif-text">
                                        <span class="eh-notif-item-title"><?= e($item['title']) ?></span>
                                        <span class="eh-notif-item-msg"><?= e($item['message']) ?></span>
                                        <span class="eh-notif-meta"><?= e(notification_relative_time((string) $item['created_at'])) ?></span>
                                    </span>
                                    <?php if ((int) $item['is_read'] === 0): ?>
                                        <span class="eh-notif-dot" aria-label="Unread"></span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($user !== null): ?>
                        <a class="eh-notif-all" href="<?= e(base_url('notifications.php')) ?>">View all notifications</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="dropdown">
                <button type="button" class="eh-profile-btn dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="eh-avatar"><?= e($initials) ?></span>
                    <span class="eh-profile-meta d-none d-sm-block">
                        <span class="eh-profile-name"><?= e($displayName) ?></span>
                        <span class="eh-profile-role"><?= e($displayRole) ?></span>
                    </span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <?php if ($user !== null): ?>
                        <li><a class="dropdown-item" href="<?= e(base_url('auth/profile.php')) ?>">My Profile</a></li>
                        <li><a class="dropdown-item" href="<?= e(base_url(strtolower($user['role']) . '/dashboard.php')) ?>">Role Dashboard</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="<?= e(base_url('auth/logout.php')) ?>">Sign Out</a></li>
                    <?php else: ?>
                        <li><a class="dropdown-item" href="<?= e(base_url('auth/login.php')) ?>">Sign In</a></li>
                        <li><a class="dropdown-item" href="<?= e(base_url('auth/register.php')) ?>">Create Account</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
