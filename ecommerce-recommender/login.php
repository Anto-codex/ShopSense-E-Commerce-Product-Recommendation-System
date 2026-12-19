<?php
require __DIR__ . '/includes/bootstrap.php';
require_db();

if (current_user()) {
    redirect('index.php');
}
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = 'Your session expired. Please try again.';
    } else {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $st = db()->prepare('SELECT id, name, password_hash FROM users WHERE email = ?');
        $st->execute([$email]);
        $row = $st->fetch();
        if ($row && password_verify($password, $row['password_hash'])) {
            login_user((int) $row['id']);
            flash('ok', 'Welcome back, ' . $row['name'] . '.');
            redirect('index.php');
        }
        $error = 'Email or password is incorrect.';
    }
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>
<main class="narrow">
  <h1>Log in</h1>
  <?php if ($error): ?><p class="error"><?= h($error) ?></p><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Email <input type="email" name="email" value="<?= h($email) ?>" required></label>
    <label>Password <input type="password" name="password" required></label>
    <button class="btn" type="submit">Log in</button>
  </form>
  <p class="muted">New here? <a href="register.php">Create an account</a></p>
  <p class="muted">Demo account (after setup): demo@shopsense.test / demo123</p>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
