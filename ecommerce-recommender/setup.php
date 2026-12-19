<?php
/** One-click installer: creates the database, tables and sample data. */
require __DIR__ . '/includes/bootstrap.php';
$skipUser = true;

if (!config('allow_setup')) {
    http_response_code(403);
    exit('Setup is disabled (APP_ALLOW_SETUP=0).');
}

/** Run every statement in a .sql file. */
function run_sql_file(PDO $pdo, string $file): int
{
    $sql = file_get_contents($file);
    if ($sql === false) {
        throw new RuntimeException('Cannot read ' . basename($file));
    }
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $count = 0;
    foreach (preg_split('/;\s*[\r\n]+/', $sql) as $statement) {
        $statement = trim($statement);
        if ($statement === '') {
            continue;
        }
        $pdo->exec($statement);
        $count++;
    }
    return $count;
}

$log = [];
$error = '';
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = 'Your session expired. Reload the page and try again.';
    } else {
        try {
            $dbName = (string) config('db.name');
            if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
                throw new RuntimeException('DB_NAME may only contain letters, numbers and underscores.');
            }
            try {
                db_server()->exec('CREATE DATABASE IF NOT EXISTS `' . $dbName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $log[] = 'Database "' . $dbName . '" is ready.';
            } catch (Throwable $e) {
                // Shared hosts often do not allow this. Continue: the database may already exist.
                $log[] = 'Could not create the database automatically. Continuing in case it already exists.';
            }

            $pdo = db();
            run_sql_file($pdo, APP_ROOT . '/database/schema.sql');
            $log[] = 'Tables created.';

            $products = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
            if ($products === 0) {
                run_sql_file($pdo, APP_ROOT . '/database/seed.sql');
                $products = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
                $log[] = 'Sample data loaded: ' . $products . ' products and a demo account.';
            } else {
                $log[] = 'Products already exist (' . $products . '), sample data was skipped.';
            }
            $done = true;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$pageTitle = 'Setup';
require __DIR__ . '/includes/header.php';
?>
<main class="narrow">
  <h1>Setup</h1>
  <?php if ($done): ?>
    <p class="ok-box"><strong>Installation complete.</strong></p>
    <ul><?php foreach ($log as $line): ?><li><?= h($line) ?></li><?php endforeach; ?></ul>
    <p><a class="btn" href="index.php">Open the store</a> <a class="btn ghost" href="status.php">Check status</a></p>
    <p class="muted">Demo login: demo@shopsense.test / demo123. For a public site set APP_ALLOW_SETUP=0 afterwards.</p>
  <?php else: ?>
    <p>This creates the database <code><?= h(config('db.name')) ?></code> on <code><?= h(config('db.host')) ?></code>, adds the tables and loads sample products. It is safe to run more than once.</p>
    <?php if ($error): ?>
      <p class="error"><strong>Setup failed:</strong> <?= h($error) ?></p>
      <p class="muted">Check that MySQL is running and that the values in <code>config.php</code> (DB_HOST, DB_USER, DB_PASS) are correct.</p>
    <?php endif; ?>
    <form method="post"><?= csrf_field() ?><button class="btn" type="submit">Install now</button></form>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
