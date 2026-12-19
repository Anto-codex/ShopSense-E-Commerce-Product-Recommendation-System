<?php
require __DIR__ . '/includes/bootstrap.php';
require_db();

$categories = get_categories();
$user = current_user();

$activeSlug = '';
if (isset($_GET['cat']) && is_string($_GET['cat'])) {
    foreach ($categories as $c) {
        if ($c['slug'] === $_GET['cat']) {
            $activeSlug = $c['slug'];
        }
    }
}

$rec = recommend_for($user ? (int) $user['id'] : null, visitor_key(), 8);

$sql = PRODUCT_SELECT . ($activeSlug !== '' ? ' WHERE c.slug = ?' : '') . ' ORDER BY p.rating DESC, p.views_count DESC LIMIT 24';
$st = db()->prepare($sql);
$st->execute($activeSlug !== '' ? [$activeSlug] : []);
$browse = $st->fetchAll();

$pageTitle = 'Find products faster';
$pageScript = 'app.js';
require __DIR__ . '/includes/header.php';
?>
<main>
  <section class="hero">
    <h1>Tell us what you need. We will find it.</h1>
    <p class="lead">Search in plain words, like you would ask a shop assistant.</p>
    <form id="search-form" class="search" role="search" data-ai="<?= ai_enabled() ? '1' : '0' ?>">
      <label for="q" class="sr">Search products</label>
      <input id="q" name="q" type="search" maxlength="200" autocomplete="off" required
             placeholder="Try: running shoes under 3000">
      <button type="submit" class="btn">Search</button>
    </form>
    <p class="examples" id="examples">
      <button type="button" class="chip" data-q="running shoes under 3000">running shoes under 3000</button>
      <button type="button" class="chip" data-q="budget laptop for students">budget laptop for students</button>
      <button type="button" class="chip" data-q="wireless earbuds under 3000">wireless earbuds under 3000</button>
      <button type="button" class="chip" data-q="women kurti">women kurti</button>
    </p>
  </section>

  <section id="results" class="block" hidden aria-live="polite">
    <div class="block-head">
      <h2 id="results-title">Search results</h2>
      <span id="mode-badge" class="badge" hidden></span>
    </div>
    <p id="results-filters" class="filters"></p>
    <p id="results-note" class="note" hidden></p>
    <div id="results-grid" class="grid"></div>
  </section>

  <section class="block">
    <div class="block-head">
      <h2><?= $rec['personalised'] ? 'Recommended for you' : 'Popular right now' ?></h2>
    </div>
    <?php if (!$rec['personalised']): ?>
      <p class="note">Browse a few products or <a href="register.php">choose your interests</a> to get picks made for you.</p>
    <?php endif; ?>
    <div class="grid">
      <?php foreach ($rec['items'] as $p) { echo product_card($p, $p['reason']); } ?>
    </div>
  </section>

  <section class="block" id="browse">
    <div class="block-head"><h2>Browse by category</h2></div>
    <p class="chips">
      <a class="chip <?= $activeSlug === '' ? 'on' : '' ?>" href="index.php#browse">All</a>
      <?php foreach ($categories as $c): ?>
        <a class="chip <?= $activeSlug === $c['slug'] ? 'on' : '' ?>" href="index.php?cat=<?= h($c['slug']) ?>#browse"><?= h($c['icon']) ?> <?= h($c['name']) ?></a>
      <?php endforeach; ?>
    </p>
    <div class="grid">
      <?php foreach ($browse as $p) { echo product_card($p); } ?>
    </div>
  </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
