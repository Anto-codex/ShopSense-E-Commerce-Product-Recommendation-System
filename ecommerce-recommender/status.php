<?php
/** Health check: shows whether PHP, MySQL and the AI service are working. */
require __DIR__ . '/includes/bootstrap.php';
$skipUser = true;

if (!config('allow_status')) {
    http_response_code(403);
    exit('Status page is disabled (APP_ALLOW_STATUS=0).');
}

$checks = [];
function add_check(array &$checks, string $name, string $state, string $detail): void
{
    $checks[] = ['name' => $name, 'state' => $state, 'detail' => $detail]; // state: ok | warn | fail
}

add_check($checks, 'PHP version', PHP_VERSION_ID >= 70400 ? 'ok' : 'fail', PHP_VERSION . ' (7.4 or newer needed)');
add_check($checks, 'PDO MySQL extension', extension_loaded('pdo_mysql') ? 'ok' : 'fail', extension_loaded('pdo_mysql') ? 'Loaded' : 'Enable extension=pdo_mysql in php.ini');
add_check($checks, 'cURL extension', extension_loaded('curl') ? 'ok' : 'warn', extension_loaded('curl') ? 'Loaded' : 'Missing. AI calls fall back to a slower method.');

$dbOk = false;
try {
    $pdo = db();
    $dbOk = true;
    add_check($checks, 'Database connection', 'ok', 'Connected to "' . config('db.name') . '" on ' . config('db.host'));
    try {
        $parts = [];
        foreach (['categories', 'products', 'users', 'product_views'] as $t) {
            $parts[] = $t . ': ' . (int) $pdo->query('SELECT COUNT(*) FROM ' . $t)->fetchColumn();
        }
        $n = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
        add_check($checks, 'Tables and data', $n > 0 ? 'ok' : 'warn', $n > 0 ? implode(', ', $parts) : 'Tables are empty. Run setup.php.');
    } catch (Throwable $e) {
        add_check($checks, 'Tables and data', 'fail', 'Tables missing. Run setup.php.');
    }
} catch (Throwable $e) {
    add_check($checks, 'Database connection', 'fail', config('debug') ? $e->getMessage() : 'Cannot connect. Start MySQL and check config.php.');
}

$ai = ai_config();
$ping = ai_ping();
add_check($checks, 'AI provider', ai_enabled() ? 'ok' : 'warn', $ai['provider'] . ' / model ' . ($ai['model'] !== '' ? $ai['model'] : '(none)') . ' / ' . ($ai['base_url'] !== '' ? $ai['base_url'] : '(no URL)'));
add_check($checks, 'AI connection', $ping['ok'] ? 'ok' : 'warn', $ping['message'] . ($ping['ok'] ? '' : ' The store still works with keyword search.'));

add_check($checks, 'Production settings', (config('debug') || config('allow_setup')) ? 'warn' : 'ok',
    (config('debug') || config('allow_setup')) ? 'Debug or setup is still on. Set APP_DEBUG=0 and APP_ALLOW_SETUP=0 before going public.' : 'Debug and setup are off.');

// Optional live test of the AI search pipeline.
$test = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check() && $dbOk) {
    $t0 = microtime(true);
    try {
        $test = smart_search('running shoes under 3000', true);
        $test['seconds'] = round(microtime(true) - $t0, 1);
    } catch (Throwable $e) {
        $test = ['error' => $e->getMessage()];
    }
}

$pageTitle = 'System status';
require __DIR__ . '/includes/header.php';
?>
<main class="narrow wide">
  <h1>System status</h1>
  <table class="status">
    <?php foreach ($checks as $c): ?>
      <tr class="<?= h($c['state']) ?>">
        <td class="mark"><?= $c['state'] === 'ok' ? '✔' : ($c['state'] === 'warn' ? '!' : '✘') ?></td>
        <th><?= h($c['name']) ?></th>
        <td><?= h($c['detail']) ?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <?php if ($dbOk): ?>
    <h2>Live search test</h2>
    <p>Runs the query "running shoes under 3000" through the full search pipeline.</p>
    <form method="post"><?= csrf_field() ?><button class="btn" type="submit">Run test</button></form>
    <?php if ($test): ?>
      <?php if (isset($test['error'])): ?>
        <p class="error"><?= h($test['error']) ?></p>
      <?php else: ?>
        <p><strong>Mode:</strong> <?= h($test['mode'] === 'ai' ? 'AI search' : 'Keyword search') ?> · <strong>Time:</strong> <?= h($test['seconds']) ?>s · <strong>Results:</strong> <?= count($test['products']) ?></p>
        <p><strong>Filters:</strong> <?= h(implode(' | ', $test['summary'])) ?></p>
        <?php if ($test['ai_error']): ?><p class="error">AI problem: <?= h($test['ai_error']) ?></p><?php endif; ?>
        <ul><?php foreach (array_slice($test['products'], 0, 5) as $p): ?><li><?= h($p['name']) ?> (<?= h(money($p['price'])) ?>)</li><?php endforeach; ?></ul>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
  <p><a href="index.php">Back to the store</a></p>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
