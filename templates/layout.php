<?php
/** @var string $view @var string $template @var array $data @var string $siteName @var int $days @var string $lang @var ?string $flash @var ?string $flashErr */
$nav = ['overview', 'firms', 'bots', 'suspects', 'noise', 'pages', 'imports', 'settings', 'help'];
$base = '?days=' . $days;
?>
<!doctype html>
<html lang="<?= e(I18n::lang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(t('app.title')) ?><?= !empty($data['page_title']) ? ' – ' . e((string)$data['page_title']) : '' ?></title>
<link rel="stylesheet" href="assets/app.css">
</head>
<body data-live-ping="ping.php" data-live-state="<?= e((string)($data['live_state'] ?? '')) ?>">
<header class="top">
  <div class="brand">
    <span class="logo">◎</span> <?= e(t('app.title')) ?>
    <?php if ($siteName !== ''): ?><span class="site"><?= e($siteName) ?></span><?php endif; ?>
  </div>
  <div class="top-right">
    <span class="muted"><?= e(t('common.days')) ?>:</span>
    <?php foreach ([7, 30, 90] as $d): ?>
      <a class="chip <?= $d === $days ? 'on' : '' ?>" href="?view=<?= e($view) ?>&days=<?= $d ?>"><?= $d ?></a>
    <?php endforeach; ?>
    <span class="sep">|</span>
    <?php foreach (I18n::LANGS as $l): ?>
      <a class="chip <?= $l === I18n::lang() ? 'on' : '' ?>" href="?view=<?= e($view) ?>&days=<?= $days ?>&lang=<?= e($l) ?>"><?= strtoupper(e($l)) ?></a>
    <?php endforeach; ?>
  </div>
</header>
<nav class="nav">
  <?php foreach ($nav as $n): ?>
    <a href="?view=<?= e($n) ?>&days=<?= $days ?>" class="<?= $view === $n ? 'active' : '' ?>"><?= e(t('nav.' . $n)) ?></a>
  <?php endforeach; ?>
</nav>
<div class="wrap">
  <?php if (!empty($flash)): ?><div class="flash ok"><?= e($flash) ?></div><?php endif; ?>
  <?php if (!empty($flashErr)): ?><div class="flash err"><?= e($flashErr) ?></div><?php endif; ?>
  <?php if (Db::get('key_status') === 'invalid'): ?><div class="flash err"><?= e(t('settings.key_invalid')) ?></div><?php endif; ?>
  <?php include $template; ?>
  <footer class="foot">
    <div class="foot-row">
      <span>© <a href="https://phoenixseo.de/" target="_blank" rel="noopener">PHOENIXSEO</a></span>
      <span class="sep">·</span>
      <a href="https://github.com/phoenixseo/b2b-besucherradar" target="_blank" rel="noopener"><?= e(t('foot.source')) ?></a>
      <span class="sep">·</span>
      <span><?= e(t('app.title')) ?> · ipapi.is</span>
    </div>
    <div class="foot-row muted">Stand: <?= e(date('Y-m-d H:i')) ?></div>
  </footer>
</div>
<script src="assets/worker.js"></script>
<script src="assets/live.js"></script>
</body>
</html>
