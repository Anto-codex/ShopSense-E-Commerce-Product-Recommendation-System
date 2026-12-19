<?php
/**
 * Smart product search.
 *   1. If AI is enabled, the model turns the sentence into filters.
 *   2. If AI is off or fails, a built-in parser does the same with simple rules.
 *   3. Filters are run against MySQL with prepared statements.
 */

/** Words that carry no search meaning. */
function search_stopwords(): array
{
    return ['a', 'an', 'the', 'for', 'me', 'my', 'i', 'we', 'want', 'need', 'show', 'find', 'looking', 'look', 'search',
        'some', 'good', 'with', 'and', 'or', 'of', 'in', 'on', 'to', 'buy', 'get', 'please', 'is', 'are', 'any',
        'item', 'items', 'product', 'products', 'rs', 'inr', 'rupee', 'rupees', 'under', 'below', 'above', 'over',
        'best', 'top', 'rated', 'cheap', 'cheapest', 'budget', 'affordable', 'premium', 'expensive', 'highest', 'lowest',
        'price', 'low', 'high', 'than', 'less', 'more', 'upto', 'within', 'between', 'at', 'least', 'most', 'from'];
}

/** Words that point to a category. Keys are category slugs. */
function category_synonyms(): array
{
    return [
        'mobiles'        => ['phone', 'smartphone', 'mobile', 'charger', 'powerbank', 'power bank', 'case', 'cover'],
        'laptops'        => ['laptop', 'notebook', 'chromebook', 'ultrabook', 'computer', 'pc', 'keyboard', 'mouse'],
        'audio'          => ['headphone', 'earphone', 'earbud', 'speaker', 'soundbar', 'microphone', 'mic', 'audio'],
        'mens-fashion'   => ['shirt', 'tshirt', 't-shirt', 'jeans', 'jacket', 'hoodie', 'trouser', 'pant'],
        'womens-fashion' => ['kurti', 'saree', 'dress', 'jeans', 'handbag', 'skirt', 'top', 'jacket'],
        'footwear'       => ['shoe', 'sneaker', 'sandal', 'slipper', 'flip flop', 'boot', 'loafer', 'footwear'],
        'home-kitchen'   => ['kitchen', 'cooker', 'pan', 'mixer', 'grinder', 'kettle', 'lamp', 'bedsheet', 'cookware', 'appliance'],
        'books'          => ['book', 'novel', 'paperback', 'fiction', 'guide'],
        'sports-fitness' => ['yoga', 'dumbbell', 'gym', 'fitness', 'cricket', 'football', 'sport', 'band', 'workout'],
    ];
}

/** Clean raw filters (from the AI or the parser) into a safe, predictable shape. */
function normalize_filters(array $raw, array $slugs): array
{
    $out = ['keywords' => [], 'category' => null, 'min_price' => null, 'max_price' => null, 'sort' => 'relevance'];

    $kw = $raw['keywords'] ?? [];
    if (is_string($kw)) {
        $kw = preg_split('/[\s,]+/', $kw);
    }
    if (is_array($kw)) {
        foreach ($kw as $word) {
            if (!is_string($word)) {
                continue;
            }
            $word = stem_word(preg_replace('/[^a-z0-9 \-]/', '', strtolower($word)));
            $word = trim($word);
            if (strlen($word) >= 2 && strlen($word) <= 30 && !in_array($word, $out['keywords'], true)) {
                $out['keywords'][] = $word;
            }
        }
    }
    $out['keywords'] = array_slice($out['keywords'], 0, 6);

    if (isset($raw['category']) && is_string($raw['category']) && in_array($raw['category'], $slugs, true)) {
        $out['category'] = $raw['category'];
    }
    foreach (['min_price', 'max_price'] as $key) {
        if (isset($raw[$key]) && is_numeric($raw[$key]) && (float) $raw[$key] >= 0) {
            $out[$key] = (float) $raw[$key];
        }
    }
    if ($out['min_price'] !== null && $out['max_price'] !== null && $out['min_price'] > $out['max_price']) {
        $tmp = $out['min_price'];
        $out['min_price'] = $out['max_price'];
        $out['max_price'] = $tmp;
    }
    if (isset($raw['sort']) && in_array($raw['sort'], ['relevance', 'price_asc', 'price_desc', 'rating'], true)) {
        $out['sort'] = $raw['sort'];
    }
    return $out;
}

function filters_have_signal(array $f): bool
{
    return !empty($f['keywords']) || $f['category'] !== null || $f['min_price'] !== null || $f['max_price'] !== null;
}

/** Turn "5k", "3,000" or "1 lakh" into a number. */
function parse_price_number(string $num, string $suffix): float
{
    $n = (float) str_replace(',', '', $num);
    $suffix = strtolower($suffix);
    if ($suffix === 'k' || $suffix === 'thousand') {
        $n *= 1000;
    } elseif ($suffix === 'lakh' || $suffix === 'lakhs') {
        $n *= 100000;
    }
    return $n;
}

/** Rule-based parser used when AI is off or unavailable. */
function heuristic_parse(string $query, array $categories): array
{
    $slugs = array_column($categories, 'slug');
    $q = strtolower(trim($query));
    $raw = ['keywords' => [], 'category' => null, 'min_price' => null, 'max_price' => null, 'sort' => 'relevance'];

    $num = '(?:rs\.?|inr|₹)?\s*([0-9][0-9,]*(?:\.[0-9]+)?)(?:\s*(k|thousand|lakhs?)\b)?';

    if (preg_match('/\bbetween\s*' . $num . '\s*(?:and|to|-)\s*' . $num . '/u', $q, $m)) {
        $raw['min_price'] = parse_price_number($m[1], $m[2] ?? '');
        $raw['max_price'] = parse_price_number($m[3], $m[4] ?? '');
        $q = preg_replace('/\bbetween\s*' . $num . '\s*(?:and|to|-)\s*' . $num . '/u', ' ', $q, 1);
    }
    if (preg_match('/\b(?:under|below|less than|upto|up to|within|maximum|max|not more than)\s*' . $num . '/u', $q, $m)) {
        $raw['max_price'] = parse_price_number($m[1], $m[2] ?? '');
        $q = preg_replace('/\b(?:under|below|less than|upto|up to|within|maximum|max|not more than)\s*' . $num . '/u', ' ', $q, 1);
    }
    if (preg_match('/\b(?:above|over|more than|at least|minimum|min|starting from)\s*' . $num . '/u', $q, $m)) {
        $raw['min_price'] = parse_price_number($m[1], $m[2] ?? '');
        $q = preg_replace('/\b(?:above|over|more than|at least|minimum|min|starting from)\s*' . $num . '/u', ' ', $q, 1);
    }

    if (preg_match('/\b(cheap|cheapest|budget|affordable|lowest price|low price)\b/', $q)) {
        $raw['sort'] = 'price_asc';
    } elseif (preg_match('/\b(best|top rated|highest rated|top)\b/', $q)) {
        $raw['sort'] = 'rating';
    } elseif (preg_match('/\b(expensive|premium|costliest|high end)\b/', $q)) {
        $raw['sort'] = 'price_desc';
    }

    $q = preg_replace('/[^a-z0-9\s\-]/', ' ', $q);
    $tokens = [];
    foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $t) {
        if (strlen($t) < 2 || in_array($t, search_stopwords(), true)) {
            continue;
        }
        $tokens[] = stem_word($t);
    }
    $raw['keywords'] = array_values(array_unique($tokens));

    // Category: first word that clearly names one (ambiguous words need a gender hint).
    $synonyms = [];
    foreach (category_synonyms() as $slug => $words) {
        foreach ($words as $w) {
            $synonyms[stem_word($w)][] = $slug;
        }
    }
    $gender = null;
    foreach ($raw['keywords'] as $t) {
        if (in_array($t, ['women', 'woman', 'lady', 'ladie', 'girl', 'female'], true)) {
            $gender = 'womens-fashion';
        } elseif (in_array($t, ['men', 'man', 'boy', 'male', 'gent'], true) && $gender === null) {
            $gender = 'mens-fashion';
        }
    }
    foreach ($raw['keywords'] as $t) {
        if (!isset($synonyms[$t])) {
            continue;
        }
        $cands = $synonyms[$t];
        if (count($cands) === 1) {
            $raw['category'] = $cands[0];
        } elseif ($gender !== null && in_array($gender, $cands, true)) {
            $raw['category'] = $gender;
        }
        break;
    }
    return normalize_filters($raw, $slugs);
}

/** Weighted keyword match. Returns [coverage (distinct keywords matched), score]. */
function keyword_match(array $p, array $keywords): array
{
    $fields = [['name', 3], ['tags', 2], ['brand', 2], ['category_name', 1], ['description', 1]];
    $coverage = 0;
    $score = 0;
    foreach ($keywords as $kw) {
        $re = '/\b' . preg_quote($kw, '/') . '/iu';
        $hit = false;
        foreach ($fields as $f) {
            if (preg_match($re, (string) $p[$f[0]])) {
                $score += $f[1];
                $hit = true;
            }
        }
        if ($hit) {
            $coverage++;
        }
    }
    return [$coverage, $score];
}

/** Run one search pass against the database. */
function run_search(array $f, bool $requireKeywords, bool $useCategory, int $limit = 24): array
{
    $sql = PRODUCT_SELECT . ' WHERE 1 = 1';
    $params = [];
    if ($useCategory && $f['category'] !== null) {
        $sql .= ' AND c.slug = ?';
        $params[] = $f['category'];
    }
    if ($f['min_price'] !== null) {
        $sql .= ' AND p.price >= ?';
        $params[] = $f['min_price'];
    }
    if ($f['max_price'] !== null) {
        $sql .= ' AND p.price <= ?';
        $params[] = $f['max_price'];
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    $useKeywords = $requireKeywords && !empty($f['keywords']);
    $maxCoverage = 0;
    foreach ($rows as $i => $p) {
        list($cov, $score) = keyword_match($p, $f['keywords']);
        $rows[$i]['coverage'] = $cov;
        $rows[$i]['kscore'] = $score;
        $maxCoverage = max($maxCoverage, $cov);
    }
    if ($useKeywords) {
        if ($maxCoverage === 0) {
            return [];
        }
        // Keep the best matches only, so "wireless earbuds" does not return a wireless mouse.
        $minCoverage = $maxCoverage >= 3 ? $maxCoverage - 1 : $maxCoverage;
        $rows = array_values(array_filter($rows, function ($p) use ($minCoverage) {
            return $p['coverage'] >= $minCoverage;
        }));
    }

    $sort = $f['sort'];
    usort($rows, function ($a, $b) use ($sort) {
        if ($sort === 'price_asc' && $a['price'] != $b['price']) {
            return $a['price'] < $b['price'] ? -1 : 1;
        }
        if ($sort === 'price_desc' && $a['price'] != $b['price']) {
            return $a['price'] < $b['price'] ? 1 : -1;
        }
        if ($sort === 'rating' && $a['rating'] != $b['rating']) {
            return $a['rating'] < $b['rating'] ? 1 : -1;
        }
        if ($a['coverage'] != $b['coverage']) {
            return $a['coverage'] < $b['coverage'] ? 1 : -1;
        }
        if ($a['kscore'] != $b['kscore']) {
            return $a['kscore'] < $b['kscore'] ? 1 : -1;
        }
        if ($a['rating'] != $b['rating']) {
            return $a['rating'] < $b['rating'] ? 1 : -1;
        }
        return (int) $a['id'] - (int) $b['id'];
    });
    return array_slice($rows, 0, $limit);
}

/** Strict search first, then progressively looser passes. Returns [products, note]. */
function search_with_fallback(array $f): array
{
    $res = run_search($f, true, true);
    if ($res) {
        return [$res, ''];
    }
    if ($f['category'] !== null && !empty($f['keywords'])) {
        $res = run_search($f, false, true);
        if ($res) {
            return [$res, 'No exact match, so these are the closest items in the category.'];
        }
        $res = run_search($f, true, false);
        if ($res) {
            return [$res, 'Showing matches from other categories.'];
        }
    }
    if ($f['min_price'] !== null || $f['max_price'] !== null) {
        return [[], 'Nothing found in that price range. Try a different budget.'];
    }
    return [[], 'Nothing matched. Try different words.'];
}

/** Short labels describing the filters that were applied. */
function filters_summary(array $f, array $categories): array
{
    $parts = [];
    if ($f['category'] !== null) {
        foreach ($categories as $c) {
            if ($c['slug'] === $f['category']) {
                $parts[] = 'Category: ' . $c['name'];
            }
        }
    }
    if ($f['keywords']) {
        $parts[] = 'Keywords: ' . implode(', ', $f['keywords']);
    }
    if ($f['min_price'] !== null && $f['max_price'] !== null) {
        $parts[] = money($f['min_price']) . ' to ' . money($f['max_price']);
    } elseif ($f['max_price'] !== null) {
        $parts[] = 'Under ' . money($f['max_price']);
    } elseif ($f['min_price'] !== null) {
        $parts[] = 'Above ' . money($f['min_price']);
    }
    $labels = ['price_asc' => 'Lowest price first', 'price_desc' => 'Highest price first', 'rating' => 'Best rated first'];
    if (isset($labels[$f['sort']])) {
        $parts[] = $labels[$f['sort']];
    }
    return $parts;
}

/**
 * Main entry point.
 * Returns ['mode' => 'ai'|'keyword', 'filters', 'summary', 'products', 'note', 'ai_error', 'ai_raw'].
 */
function smart_search(string $query, bool $allowAi = true): array
{
    $query = trim(substr($query, 0, 200));
    $categories = get_categories();
    $mode = 'keyword';
    $filters = null;
    $aiError = null;
    $aiRaw = '';

    if ($allowAi && ai_enabled()) {
        $r = ai_parse_query($query, $categories);
        $aiRaw = $r['raw'];
        if ($r['filters'] !== null && filters_have_signal($r['filters'])) {
            $filters = $r['filters'];
            $mode = 'ai';
        } else {
            $aiError = $r['error'] !== null ? $r['error'] : 'The AI did not return usable filters.';
        }
    } elseif ($allowAi === false && ai_enabled()) {
        $aiError = 'AI search limit reached for now. Showing keyword results.';
    }
    if ($filters === null) {
        $filters = heuristic_parse($query, $categories);
    }

    list($products, $note) = search_with_fallback($filters);
    return [
        'mode'     => $mode,
        'filters'  => $filters,
        'summary'  => filters_summary($filters, $categories),
        'products' => $products,
        'note'     => $note,
        'ai_error' => $aiError,
        'ai_raw'   => $aiRaw,
    ];
}
