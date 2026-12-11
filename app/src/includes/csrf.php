<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Return (or lazily generate) the per-session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Render a hidden CSRF input field for HTML POST forms.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Render a meta tag so JavaScript/AJAX can attach X-CSRF-TOKEN automatically.
 */
function csrf_meta(): string
{
    return '<meta name="csrf-token" content="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verify a submitted CSRF token (from POST body or X-CSRF-TOKEN header).
 */
function verify_csrf(?string $token = null): bool
{
    $sessionToken = $_SESSION['_csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }

    $candidate = $token
        ?? ($_POST['csrf_token'] ?? null)
        ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

    if (!is_string($candidate) || $candidate === '') {
        return false;
    }

    return hash_equals($sessionToken, $candidate);
}

/**
 * Enforce CSRF validation on mutating requests. Responds with JSON for AJAX or 403 error.
 */
function require_csrf(): void
{
    if (verify_csrf()) {
        return;
    }

    $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
        || str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
        || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');

    http_response_code(403);
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'      => false,
            'message' => 'Invalid or expired security token. Please refresh and try again.',
        ]);
    } else {
        echo 'Invalid or expired security token (CSRF). Please go back, refresh, and try again.';
    }
    exit;
}
