<footer class="site-footer">
  <p><?= h(config('app_name')) ?> · E-Commerce Product Recommendation System</p>
  <?php if (config('allow_status')): ?><p><a href="status.php">System status</a></p><?php endif; ?>
</footer>
<?php if (!empty($pageScript)): ?><script src="assets/<?= h($pageScript) ?>"></script><?php endif; ?>
</body>
</html>
