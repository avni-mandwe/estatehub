<?php
declare(strict_types=1);

// Never show raw errors to visitors; log them instead.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

/**
 * Start the session with hardened cookie flags.
 */
function eh_start_session(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $https,
    ]);
    session_start();
}

eh_start_session();

/**
 * HTML-escape output safely for XSS prevention.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Compute base URL path (handles Docker root "/" and subdirectory deployments).
 */
function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $knownDirs = ['/auth/', '/admin/', '/agent/', '/owner/', '/client/', '/api/', '/tools/', '/visits/'];
        $detected = '';
        $matched = false;
        foreach ($knownDirs as $dir) {
            $pos = strpos($scriptName, $dir);
            if ($pos !== false) {
                $detected = substr($scriptName, 0, $pos);
                $matched = true;
                break;
            }
        }
        if (!$matched && $scriptName !== '') {
            $dirName = rtrim(dirname($scriptName), '/');
            $detected = $dirName === '.' ? '' : $dirName;
        }
        $base = rtrim($detected, '/');
    }

    if ($path === '' || $path === '/') {
        return $base === '' ? '/' : $base . '/';
    }

    return $base . '/' . ltrim($path, '/');
}

/**
 * Redirect and terminate execution.
 */
function redirect(string $url): never
{
    if (!preg_match('#^https?://#i', $url) && !str_starts_with($url, '/')) {
        $url = base_url($url);
    }
    header('Location: ' . $url);
    exit;
}

/**
 * Set or retrieve (and clear) session flash messages.
 *
 * Usage:
 *   flash('success', 'Property saved.');   // sets a flash message
 *   $messages = flash();                   // returns all flash messages & clears them
 */
function flash(?string $type = null, ?string $message = null): array
{
    if ($type !== null && $message !== null) {
        $_SESSION['_flash'][] = [
            'type'    => $type,
            'message' => $message,
        ];
        return [];
    }

    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($messages) ? $messages : [];
}

/**
 * Format currency in Indian numbering style, e.g. ₹50,00,000 or ₹28,000.
 */
function money(float|int|string|null $amount, bool $withDecimals = false): string
{
    $num = (float) ($amount ?? 0);
    $negative = $num < 0;
    $num = abs($num);

    $decimals = $withDecimals ? 2 : 0;
    $formatted = number_format($num, $decimals, '.', '');
    [$intPart, $decPart] = array_pad(explode('.', $formatted), 2, '');

    $len = strlen($intPart);
    if ($len > 3) {
        $lastThree = substr($intPart, -3);
        $rest = substr($intPart, 0, $len - 3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;
        $grouped = $rest . ',' . $lastThree;
    } else {
        $grouped = $intPart;
    }

    $result = '₹' . $grouped;
    if ($withDecimals && $decPart !== '') {
        $result .= '.' . $decPart;
    }

    return ($negative ? '-' : '') . $result;
}

/**
 * Compute pagination metadata from total items, current page, and per-page limit.
 */
function paginate(int $totalItems, int $currentPage = 1, int $perPage = 12): array
{
    $perPage = max(1, $perPage);
    $totalItems = max(0, $totalItems);
    $totalPages = max(1, (int) ceil($totalItems / $perPage));
    $page = max(1, min($currentPage, $totalPages));
    $offset = ($page - 1) * $perPage;

    return [
        'total_items'  => $totalItems,
        'per_page'     => $perPage,
        'current_page' => $page,
        'total_pages'  => $totalPages,
        'offset'       => $offset,
        'has_prev'     => $page > 1,
        'has_next'     => $page < $totalPages,
        'from'         => $totalItems === 0 ? 0 : $offset + 1,
        'to'           => min($totalItems, $offset + $perPage),
    ];
}

/**
 * Render pill-styled pagination HTML compatible with theme.css.
 */
function render_pagination(array $pagination, string $baseUrl, array $extraParams = []): string
{
    if (($pagination['total_pages'] ?? 1) <= 1) {
        return '';
    }

    $current = (int) $pagination['current_page'];
    $total = (int) $pagination['total_pages'];

    $buildUrl = static function (int $pageNum) use ($baseUrl, $extraParams): string {
        $params = array_merge($extraParams, ['page' => $pageNum]);
        $sep = str_contains($baseUrl, '?') ? '&' : '?';
        return e($baseUrl . $sep . http_build_query($params));
    };

    $html = '<nav aria-label="Pagination"><ul class="eh-pagination">';

    // Previous
    if ($current > 1) {
        $html .= '<li><a class="eh-page-link" href="' . $buildUrl($current - 1) . '" aria-label="Previous">&lsaquo;</a></li>';
    } else {
        $html .= '<li><span class="eh-page-link disabled" aria-disabled="true">&lsaquo;</span></li>';
    }

    $start = max(1, $current - 2);
    $end = min($total, $current + 2);

    if ($start > 1) {
        $html .= '<li><a class="eh-page-link" href="' . $buildUrl(1) . '">1</a></li>';
        if ($start > 2) {
            $html .= '<li><span class="eh-page-ellipsis">&hellip;</span></li>';
        }
    }

    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $current ? ' active' : '';
        $html .= '<li><a class="eh-page-link' . $active . '" href="' . $buildUrl($i) . '">' . $i . '</a></li>';
    }

    if ($end < $total) {
        if ($end < $total - 1) {
            $html .= '<li><span class="eh-page-ellipsis">&hellip;</span></li>';
        }
        $html .= '<li><a class="eh-page-link" href="' . $buildUrl($total) . '">' . $total . '</a></li>';
    }

    // Next
    if ($current < $total) {
        $html .= '<li><a class="eh-page-link" href="' . $buildUrl($current + 1) . '" aria-label="Next">&rsaquo;</a></li>';
    } else {
        $html .= '<li><span class="eh-page-link disabled" aria-disabled="true">&rsaquo;</span></li>';
    }

    $html .= '</ul></nav>';
    return $html;
}

/**
 * Map a domain status string to its custom badge modifier class.
 */
function status_badge_class(string $status): string
{
    $key = strtolower(trim($status));
    return match ($key) {
        'available', 'completed', 'paid' => 'eh-badge-success',
        'pending', 'booked', 'scheduled' => 'eh-badge-warning',
        'sold', 'rented', 'active'       => 'eh-badge-primary',
        'replied'                        => 'eh-badge-info',
        'open'                           => 'eh-badge-accent',
        'cancelled', 'closed'            => 'eh-badge-danger',
        default                          => 'eh-badge-neutral',
    };
}

/**
 * Render the one property-status badge used across cards, tables and detail pages.
 * Pending (amber), Available (green), Sold (red), Rented (purple), each with a dot.
 */
function status_badge(string $status): string
{
    $key = strtolower(trim($status));
    $class = match ($key) {
        'pending', 'booked' => 'eh-status-pending',
        'available'         => 'eh-status-available',
        'sold'              => 'eh-status-sold',
        'rented'            => 'eh-status-rented',
        default             => 'eh-status-neutral',
    };

    return '<span class="eh-status ' . $class . '">'
        . '<span class="eh-status-dot" aria-hidden="true"></span>'
        . e($status) . '</span>';
}

/**
 * Return logged-in user array from session, or null.
 */
if (!function_exists('current_user')) {
    function current_user(): ?array
    {
        return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
    }
}

/**
 * Return true if the current HTTP request is a POST request.
 */
function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}
