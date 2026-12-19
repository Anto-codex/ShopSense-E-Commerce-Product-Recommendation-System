<?php
/**
 * Recommendation engine (no AI needed, fully explainable).
 *
 * Score for each product the shopper has not seen yet:
 *   +3.0  category chosen in the shopper's preferences
 *   +2.0  category the shopper has viewed (scaled by how often)
 *   +1.0  price close to what the shopper usually views in that category
 *   +1.5  product rating (rating / 5)
 *   +1.0  popularity (views relative to the most viewed product)
 */

const PRODUCT_SELECT = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon
                        FROM products p JOIN categories c ON c.id = p.category_id';

function get_categories(): array
{
    return db()->query('SELECT id, name, slug, icon FROM categories ORDER BY id')->fetchAll();
}

function get_product(int $id): ?array
{
    $st = db()->prepare(PRODUCT_SELECT . ' WHERE p.id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ? $row : null;
}

function get_preference_ids(?int $userId): array
{
    if (!$userId) {
        return [];
    }
    $st = db()->prepare('SELECT category_id FROM user_preferences WHERE user_id = ?');
    $st->execute([$userId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Store a product view (ignores repeat views of the same product within 10 minutes). */
function record_view(int $productId, ?int $userId, string $sessionKey): void
{
    $pdo = db();
    if ($userId) {
        $st = $pdo->prepare('SELECT 1 FROM product_views WHERE product_id = ? AND user_id = ? AND viewed_at > (NOW() - INTERVAL 10 MINUTE) LIMIT 1');
        $st->execute([$productId, $userId]);
    } else {
        $st = $pdo->prepare('SELECT 1 FROM product_views WHERE product_id = ? AND user_id IS NULL AND session_key = ? AND viewed_at > (NOW() - INTERVAL 10 MINUTE) LIMIT 1');
        $st->execute([$productId, $sessionKey]);
    }
    if ($st->fetchColumn()) {
        return;
    }
    $ins = $pdo->prepare('INSERT INTO product_views (user_id, session_key, product_id) VALUES (?, ?, ?)');
    $ins->execute([$userId ? $userId : null, $sessionKey, $productId]);
    $pdo->prepare('UPDATE products SET views_count = views_count + 1 WHERE id = ?')->execute([$productId]);
}

function get_view_history(?int $userId, string $sessionKey, int $limit = 30): array
{
    $where = $userId ? 'v.user_id = ?' : 'v.user_id IS NULL AND v.session_key = ?';
    $sql = 'SELECT v.product_id, p.category_id, p.price
            FROM product_views v JOIN products p ON p.id = v.product_id
            WHERE ' . $where . '
            ORDER BY v.viewed_at DESC, v.id DESC LIMIT ' . (int) $limit;
    $st = db()->prepare($sql);
    $st->execute([$userId ? $userId : $sessionKey]);
    return $st->fetchAll();
}

/**
 * Personalised picks.
 * Returns ['items' => [product + 'reason'], 'personalised' => bool].
 */
function recommend_for(?int $userId, string $sessionKey, int $limit = 8): array
{
    $prefIds = array_flip(get_preference_ids($userId));
    $history = get_view_history($userId, $sessionKey);

    $catCount = [];
    $priceSum = [];
    $viewed = [];
    foreach ($history as $row) {
        $cid = (int) $row['category_id'];
        $catCount[$cid] = ($catCount[$cid] ?? 0) + 1;
        $priceSum[$cid] = ($priceSum[$cid] ?? 0) + (float) $row['price'];
        $viewed[(int) $row['product_id']] = true;
    }
    $maxCat = $catCount ? max($catCount) : 1;

    $products = db()->query(PRODUCT_SELECT)->fetchAll();
    $maxViews = 1;
    foreach ($products as $p) {
        $maxViews = max($maxViews, (int) $p['views_count']);
    }

    $scored = [];
    foreach ($products as $p) {
        $pid = (int) $p['id'];
        $cid = (int) $p['category_id'];
        if (isset($viewed[$pid])) {
            continue;
        }
        $score = 0.0;
        $reason = null;

        if (isset($prefIds[$cid])) {
            $score += 3.0;
            $reason = 'Matches your interest in ' . $p['category_name'];
        }
        if (isset($catCount[$cid])) {
            $score += 2.0 * ($catCount[$cid] / $maxCat);
            $avg = $priceSum[$cid] / $catCount[$cid];
            if ($avg > 0) {
                $ratio = (float) $p['price'] / $avg;
                if ($ratio >= 0.5 && $ratio <= 1.5) {
                    $score += 1.0;
                }
            }
            $reason = 'Because you viewed ' . $p['category_name'] . ' items';
        }
        $score += ((float) $p['rating'] / 5.0) * 1.5;
        $score += ((int) $p['views_count'] / $maxViews) * 1.0;

        if ($reason === null) {
            $reason = ((float) $p['rating'] >= 4.5) ? 'Top rated' : 'Popular pick';
        }
        $p['reason'] = $reason;
        $p['score'] = $score;
        $scored[] = $p;
    }

    usort($scored, function ($a, $b) {
        if ($a['score'] != $b['score']) {
            return $a['score'] < $b['score'] ? 1 : -1;
        }
        if ($a['rating'] != $b['rating']) {
            return $a['rating'] < $b['rating'] ? 1 : -1;
        }
        return (int) $a['id'] - (int) $b['id'];
    });

    return [
        'items'        => array_slice($scored, 0, $limit),
        'personalised' => !empty($prefIds) || !empty($history),
    ];
}

/** Products similar to $product: same category first, then shared tags and close price. */
function similar_products(array $product, int $limit = 4): array
{
    $st = db()->prepare(PRODUCT_SELECT . ' WHERE p.id <> ?');
    $st->execute([(int) $product['id']]);
    $baseTags = array_filter(array_map('trim', explode(',', strtolower((string) $product['tags']))));
    $basePrice = max(1.0, (float) $product['price']);

    $scored = [];
    foreach ($st->fetchAll() as $p) {
        $score = 0.0;
        if ((int) $p['category_id'] === (int) $product['category_id']) {
            $score += 3.0;
        }
        $tags = array_filter(array_map('trim', explode(',', strtolower((string) $p['tags']))));
        $score += 1.0 * count(array_intersect($baseTags, $tags));
        $score += max(0.0, 1.0 - abs((float) $p['price'] - $basePrice) / $basePrice);
        if ($score >= 1.5) {
            $p['score'] = $score;
            $scored[] = $p;
        }
    }
    usort($scored, function ($a, $b) {
        return $a['score'] < $b['score'] ? 1 : ($a['score'] > $b['score'] ? -1 : 0);
    });
    return array_slice($scored, 0, $limit);
}
