<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

eh_start_session();

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

session_destroy();

// Start a fresh clean session solely to carry the sign-out toast
eh_start_session();
session_regenerate_id(true);
flash('info', 'You have been signed out.');

redirect(base_url('auth/login.php'));
