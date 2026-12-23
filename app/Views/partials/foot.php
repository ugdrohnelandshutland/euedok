<?php
$nav = $nav ?? null;
$user = \Euedok\Auth::user();
if ($user && empty($noBottomNav)): ?>
<nav class="bn" aria-label="Navigation">
  <a href="<?= e(base_url('')) ?>" class="<?= $nav === 'home' ? 'on' : '' ?>"><?= icon('home') ?>Start</a>
  <a href="<?= e(base_url('reports')) ?>" class="<?= $nav === 'reports' ? 'on' : '' ?>"><?= icon('list') ?>Berichte</a>
  <?php if (\Euedok\Auth::canViewAnalysis()): ?>
  <a href="<?= e(base_url('analysis')) ?>" class="<?= $nav === 'analysis' ? 'on' : '' ?>"><?= icon('chart') ?>Auswertungen</a>
  <?php endif; ?>
  <?php if (!empty($user['can_manage_settings'])): ?>
  <a href="<?= e(base_url('settings')) ?>" class="<?= $nav === 'settings' ? 'on' : '' ?>"><?= icon('sliders') ?>Einstellungen</a>
  <?php endif; ?>
  <a href="<?= e(base_url('account')) ?>" class="<?= $nav === 'account' ? 'on' : '' ?>"><?= icon('user') ?>Zugang</a>
</nav>
<?php endif; ?>
</body>
</html>
