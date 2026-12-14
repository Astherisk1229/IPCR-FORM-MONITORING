<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$config = require APP_ROOT . '/config.php';
if (is_file(APP_ROOT . '/config.local.php')) {
    $config = array_replace_recursive($config, require APP_ROOT . '/config.local.php');
}
$GLOBALS['config'] = $config;

date_default_timezone_set($config['timezone']);

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
    ]);
    session_name('ipcr_sid');
    session_start();
}

// Show a plain message instead of a blank page when the database can't be reached.
set_exception_handler(function (Throwable $e) {
    error_log('[ipcr] ' . $e);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
    http_response_code(500);
    $msg = $e instanceof RuntimeException ? $e->getMessage() : 'Unexpected error.';
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Error</title><body style="font-family:sans-serif;max-width:640px;margin:3rem auto">'
        . '<h1>Something went wrong</h1><p>' . htmlspecialchars($msg) . '</p><p>Try again in a moment. If it keeps happening, tell the system administrator.</p></body>';
});

require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/queries.php';
require __DIR__ . '/layout.php';
