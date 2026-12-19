<?php
require __DIR__ . '/includes/bootstrap.php';
require_db();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$product = $id > 0 ? get_product($id) : null;
if (!$product) {
    http_response_code(404);
    $pageTitle = 'Product not found';
    require __DIR__ . '/includes/header.php';
    echo '<main class="narrow"><h1>Product not found</h1><p><a class="btn" href="index.php">Back to shop</a></p></main>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$user = current_user();
record_view((int) $product['id'], $user ? (int) $user['id'] : null, visitor_key());
$similar = similar_products($product, 4);
$tags = array_filter(array_map('trim', explode(',', (string) $product['tags'])));
$hue = ((int) $product['category_id'] * 47) % 360;

$pageTitle = $product['name'];
require __DIR__ . '/includes/header.php';
?>
<main>
  <p class="crumbs"><a href="index.php">Home</a> / <a href="index.php?cat=<?= h($product['category_slug']) ?>#browse"><?= h($product['category_name']) ?></a></p>
  <section class="detail">
    <div class="tile big" style="--hue:<?= (int) $hue ?>"><span><?= h($product['emoji']) ?></span></div>
    <div>
      <p class="cat"><?= h($product['category_name']) ?></p>
      <h1><?= h($product['name']) ?></h1>
      <p class="brand">by <?= h($product['brand']) ?></p>
      <p class="price"><?= h(money($product['price'])) ?> <span class="rating">★ <?= h(number_format((float) $product['rating'], 1)) ?></span></p>
      <p><?= h($product['description']) ?></p>
      <p class="chips">
        <?php foreach ($tags as $t): ?><a class="chip" href="index.php?q=<?= h(urlencode($t)) ?>"><?= h($t) ?></a><?php endforeach; ?>
      </p>
      <p class="muted"><?= (int) $product['views_count'] ?> people viewed this product.</p>
    </div>
  </section>

  <?php if ($similar): ?>
  <section class="block">
    <div class="block-head"><h2>Similar products</h2></div>
    <div class="grid">
      <?php foreach ($similar as $p) { echo product_card($p); } ?>
    </div>
  </section>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
