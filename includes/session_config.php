<?php
define('SESSION_LIFETIME', 1800);
define('SESSION_UPDATE_INTERVAL', 300);

session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME,
    'path' => '/',
    'secure' => false,
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();

if (isset($_SESSION['LAST_ACTIVITY'])) {
    if (time() - $_SESSION['LAST_ACTIVITY'] > SESSION_LIFETIME) {
        session_unset();
        session_destroy();
        session_start();
    }
}

$_SESSION['LAST_ACTIVITY'] = time();

if (!isset($_SESSION['CREATED'])) {
    $_SESSION['CREATED'] = time();
} elseif (time() - $_SESSION['CREATED'] > SESSION_UPDATE_INTERVAL) {
    session_regenerate_id(true);
    $_SESSION['CREATED'] = time();
}
