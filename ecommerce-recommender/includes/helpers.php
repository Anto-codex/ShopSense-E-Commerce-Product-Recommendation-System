<?php
/** Small shared helpers: escaping, CSRF, flash messages, JSON, product card. */

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money($value): string
{
    return (string) config('currency', '₹') . number_format((float) $value, 0);
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): bool
{
    $sent = $_POST['csrf'] ?? '';
    return is_string($sent) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function flash_pull(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Identifies an anonymous visitor so guests also get recommendations. */
function visitor_key(): string
{
    return session_id();
}

/** Very small English stemmer: shoes -> shoe, earbuds -> earbud, batteries -> battery. */
function stem_word(string $word): string
{
    $w = strtolower(trim($word));
    $len = strlen($w);
    if ($len > 4 && substr($w, -3) === 'ies') {
        return substr($w, 0, -3) . 'y';
    }
    if ($len > 3 && substr($w, -1) === 's' && substr($w, -2) !== 'ss' && substr($w, -2) !== 'us') {
        return substr($w, 0, -1);
    }
    return $w;
}

/** HTML for one product card. $reason is the short "why recommended" text. */
function product_card(array $p, ?string $reason = null): string
{
    $hue = ((int) $p['category_id'] * 47) % 360;
    ob_start(); ?>
    <a class="card" href="product.php?id=<?= (int) $p['id'] ?>">
      <div class="tile" style="--hue:<?= (int) $hue ?>"><span><?= h($p['emoji']) ?></span></div>
      <div class="card-body">
        <p class="cat"><?= h($p['category_name']) ?></p>
        <h3><?= h($p['name']) ?></h3>
        <p class="brand"><?= h($p['brand']) ?></p>
        <p class="row"><strong><?= h(money($p['price'])) ?></strong><span class="rating">★ <?= h(number_format((float) $p['rating'], 1)) ?></span></p>
        <?php if ($reason): ?><p class="reason"><?= h($reason) ?></p><?php endif; ?>
      </div>
    </a>
    <?php
    return ob_get_clean();
}
