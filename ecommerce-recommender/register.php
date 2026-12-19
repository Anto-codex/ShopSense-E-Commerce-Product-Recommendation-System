<?php
require __DIR__ . '/includes/bootstrap.php';
require_db();

if (current_user()) {
    redirect('index.php');
}
$categories = get_categories();
$errors = [];
$name = '';
$email = '';
$picked = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');
        $valid = array_map('intval', array_column($categories, 'id'));
        foreach ((array) ($_POST['interests'] ?? []) as $v) {
            if (in_array((int) $v, $valid, true)) {
                $picked[] = (int) $v;
            }
        }

        if (strlen($name) < 2 || strlen($name) > 60) {
            $errors[] = 'Enter your name (2 to 60 characters).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors[] = 'Enter a valid email address.';
        }
        if (strlen($password) < 6) {
            $errors[] = 'Password must be at least 6 characters.';
        }
        if ($password !== $confirm) {
            $errors[] = 'The two passwords do not match.';
        }
        if (!$errors) {
            $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
            $st->execute([$email]);
            if ($st->fetchColumn()) {
                $errors[] = 'An account with this email already exists. Try logging in.';
            }
        }
        if (!$errors) {
            $pdo = db();
            $pdo->beginTransaction();
            $ins = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
            $ins->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $uid = (int) $pdo->lastInsertId();
            $pref = $pdo->prepare('INSERT INTO user_preferences (user_id, category_id) VALUES (?, ?)');
            foreach (array_unique($picked) as $cid) {
                $pref->execute([$uid, $cid]);
            }
            $pdo->commit();
            login_user($uid);
            flash('ok', 'Welcome, ' . $name . '! Your picks are ready.');
            redirect('index.php');
        }
    }
}

$pageTitle = 'Create account';
require __DIR__ . '/includes/header.php';
?>
<main class="narrow">
  <h1>Create your account</h1>
  <?php foreach ($errors as $e): ?><p class="error"><?= h($e) ?></p><?php endforeach; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Name <input name="name" value="<?= h($name) ?>" required maxlength="60"></label>
    <label>Email <input type="email" name="email" value="<?= h($email) ?>" required maxlength="150"></label>
    <label>Password <input type="password" name="password" required minlength="6"></label>
    <label>Confirm password <input type="password" name="confirm" required minlength="6"></label>
    <fieldset>
      <legend>What are you interested in? (optional)</legend>
      <div class="checks">
        <?php foreach ($categories as $c): ?>
          <label class="check"><input type="checkbox" name="interests[]" value="<?= (int) $c['id'] ?>" <?= in_array((int) $c['id'], $picked, true) ? 'checked' : '' ?>> <?= h($c['icon']) ?> <?= h($c['name']) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <button class="btn" type="submit">Create account</button>
  </form>
  <p class="muted">Already registered? <a href="login.php">Log in</a></p>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
