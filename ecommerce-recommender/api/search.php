<?php
/** GET /api/search.php?q=... returns JSON search results. */
require __DIR__ . '/../includes/bootstrap.php';

$q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
if ($q === '') {
    json_out(['ok' => false, 'error' => 'Type what you are looking for.'], 400);
}

try {
    db()->query('SELECT 1 FROM products LIMIT 1');
} catch (Throwable $e) {
    json_out(['ok' => false, 'error' => 'The database is not ready. Open setup.php first.'], 503);
}

// Protect a paid API key: limit AI calls per visitor.
$limit = (int) config('ai.rate_limit', 30);
$now = time();
$calls = array_filter($_SESSION['ai_calls'] ?? [], function ($t) use ($now) {
    return $t > $now - 600;
});
$allowAi = count($calls) < $limit;
session_write_close(); // do not lock the session while waiting for the AI

try {
    $result = smart_search($q, $allowAi);
} catch (Throwable $e) {
    json_out(['ok' => false, 'error' => config('debug') ? $e->getMessage() : 'Search failed. Please try again.'], 500);
}

if ($allowAi && ai_enabled()) {
    $calls[] = $now;
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION['ai_calls'] = array_values($calls);
    session_write_close();
}

$products = [];
foreach ($result['products'] as $p) {
    $products[] = [
        'id'            => (int) $p['id'],
        'name'          => $p['name'],
        'brand'         => $p['brand'],
        'price_text'    => money($p['price']),
        'rating'        => number_format((float) $p['rating'], 1),
        'category_id'   => (int) $p['category_id'],
        'category_name' => $p['category_name'],
        'emoji'         => $p['emoji'],
        'url'           => 'product.php?id=' . (int) $p['id'],
    ];
}

$out = [
    'ok'       => true,
    'mode'     => $result['mode'],
    'summary'  => $result['summary'],
    'note'     => $result['note'],
    'count'    => count($products),
    'products' => $products,
];
if ($result['ai_error'] !== null) {
    $out['ai_notice'] = 'AI search is not available right now, so keyword search was used.';
    if (config('debug')) {
        $out['ai_error'] = $result['ai_error'];
    }
}
json_out($out);
