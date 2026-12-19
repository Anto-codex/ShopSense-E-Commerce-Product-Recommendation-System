<?php
require __DIR__ . '/includes/bootstrap.php';
require_db();
$user = require_login();
$categories = get_categories();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash('error', 'Your session expired. Please try again.');
    } else {
        $valid = array_map('intval', array_column($categories, 'id'));
        $picked = [];
        foreach ((array) ($_POST['interests'] ?? []) as $v) {
            if (in_array((int) $v, $valid, true)) {
                $picked[] = (int) $v;
            }
        }
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM user_preferences WHERE user_id = ?')->execute([(int) $user['id']]);
        $ins = $pdo->prepare('INSERT INTO user_preferences (user_id, category_id) VALUES (?, ?)');
        foreach (array_unique($picked) as $cid) {
            $ins->execute([(int) $user['id'], $cid]);
        }
        $pdo->commit();
        flash('ok', 'Your interests were saved.');
        redirect('index.php');
    }
}

$current = get_preference_ids((int) $user['id']);
$pageTitle = 'My interests';
require __DIR__ . '/includes/header.php';
?>
<main class="narrow">
  <h1>My interests</h1>
  <p>Pick the categories you like. We use them, along with what you view, to recommend products.</p>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <div class="checks">
      <?php foreach ($categories as $c): ?>
        <label class="check"><input type="checkbox" name="interests[]" value="<?= (int) $c['id'] ?>" <?= in_array((int) $c['id'], $current, true) ? 'checked' : '' ?>> <?= h($c['icon']) ?> <?= h($c['name']) ?></label>
      <?php endforeach; ?>
    </div>
    <button class="btn" type="submit">Save interests</button>
  </form>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
