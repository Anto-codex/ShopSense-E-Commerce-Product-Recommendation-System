<?php
/** Database connection (PDO + MySQL/MariaDB). */

function db_options(): array
{
    return [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
}

/** Connection to the application database (created on first use). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = config('db');
    $dsn = 'mysql:host=' . $c['host'] . ';port=' . $c['port'] . ';dbname=' . $c['name'] . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $c['user'], $c['pass'], db_options());
    return $pdo;
}

/** Connection to the MySQL server without choosing a database (used by setup.php). */
function db_server(): PDO
{
    $c = config('db');
    $dsn = 'mysql:host=' . $c['host'] . ';port=' . $c['port'] . ';charset=utf8mb4';
    return new PDO($dsn, $c['user'], $c['pass'], db_options());
}

/** Stop with a friendly page when the database is missing or not installed yet. */
function require_db(): void
{
    try {
        db()->query('SELECT 1 FROM products LIMIT 1');
    } catch (Throwable $e) {
        http_response_code(503);
        $detail = config('debug') ? '<p class="muted">' . h($e->getMessage()) . '</p>' : '';
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Database not ready</title><link rel="stylesheet" href="assets/style.css"></head><body>'
            . '<main class="narrow"><h1>Database is not ready</h1>'
            . '<p>The store could not find its database. Make sure MySQL is running (XAMPP Control Panel), then run the one-click installer.</p>'
            . '<p><a class="btn" href="setup.php">Run setup</a> <a class="btn ghost" href="status.php">Check status</a></p>'
            . $detail . '</main></body></html>';
        exit;
    }
}
