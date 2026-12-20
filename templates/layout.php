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
    <div class="foot-row">
      <a class="kofi" href="https://ko-fi.com/phoenixseo" target="_blank" rel="noopener" aria-label="Unterstütz mich auf Ko-fi">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M23.881 8.948c-.773-4.085-4.859-4.593-4.859-4.593H.723c-.604 0-.679.798-.679.798s-.082 7.324-.022 11.822c.164 2.424 2.586 2.672 2.586 2.672s8.267-.023 11.966-.049c2.438-.426 2.683-2.566 2.658-3.734 4.352.24 7.422-2.831 6.649-6.916zm-11.062 3.511c-1.246 1.453-4.011 3.976-4.011 3.976s-.121.119-.31.023c-.076-.057-.108-.09-.108-.09-.443-.441-3.368-3.049-4.051-3.954-1.09-1.422-1.046-3.833.056-4.902 1.074-1.041 2.893-1.002 3.996.11l.092.091.092-.091c1.103-1.112 2.922-1.151 3.996-.11 1.095 1.059 1.146 3.48-.052 4.947zm7.026-3.232c-.596 2.677-3.275 3.123-3.275 3.123s-.027-4.48-.009-6.311c2.14-.047 3.876.51 3.284 3.188z"/></svg>
        <?= e(t('foot.kofi')) ?>
      </a>
    </div>
    <div class="foot-row muted">Stand: <?= e(date('Y-m-d H:i')) ?></div>
  </footer>
</div>
<script src="assets/worker.js"></script>
<script src="assets/live.js"></script>
</body>
</html>
