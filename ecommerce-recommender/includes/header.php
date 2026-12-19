<?php
/** Page header. Set $pageTitle (and optionally $skipUser = true) before including. */
$pageTitle = isset($pageTitle) ? $pageTitle : (string) config('app_name');
$navUser = empty($skipUser) ? current_user() : null;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($pageTitle) ?> | <?= h(config('app_name')) ?></title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="site-header">
  <a class="brand" href="index.php"><?= h(config('app_name')) ?></a>
  <nav>
    <a href="index.php#browse">Browse</a>
    <?php if ($navUser): ?>
      <a href="preferences.php">My interests</a>
      <span class="hello">Hi, <?= h($navUser['name']) ?></span>
      <form method="post" action="logout.php" class="inline">
        <?= csrf_field() ?>
        <button type="submit" class="link">Log out</button>
      </form>
    <?php elseif (empty($skipUser)): ?>
      <a href="login.php">Log in</a>
      <a class="btn small" href="register.php">Sign up</a>
    <?php endif; ?>
  </nav>
</header>
<?php foreach (flash_pull() as $f): ?>
  <div class="flash <?= h($f['type']) ?>" role="status"><?= h($f['msg']) ?></div>
<?php endforeach; ?>
