<?php
/** Loaded by every page: config, session, shared helpers. */
if (PHP_VERSION_ID < 70400) {
    http_response_code(500);
    exit('PHP 7.4 or newer is required. Your version: ' . PHP_VERSION);
}

define('APP_ROOT', dirname(__DIR__));
$GLOBALS['APP_CONFIG'] = require APP_ROOT . '/config.php';

/** Read a setting using dot notation, e.g. config('db.host'). */
function config(string $path, $default = null)
{
    $node = $GLOBALS['APP_CONFIG'];
    foreach (explode('.', $path) as $key) {
        if (!is_array($node) || !array_key_exists($key, $node)) {
            return $default;
        }
        $node = $node[$key];
    }
    return $node;
}

error_reporting(E_ALL);
ini_set('display_errors', config('debug') ? '1' : '0');
date_default_timezone_set((string) config('timezone', 'Asia/Kolkata'));

if (session_status() === PHP_SESSION_NONE) {
    session_name('SHOPSENSESID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/recommender.php';
require_once __DIR__ . '/ai.php';
require_once __DIR__ . '/search.php';
