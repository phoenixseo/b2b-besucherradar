<?php
/** @var array $data ['csrf'=>string,'settings'=>array,'quota'=>array,'worker_token'=>string] */
$s = $data['settings'];
$q = $data['quota'];
?>
<h1><?= e(t('settings.title')) ?></h1>

<section class="box">
  <form method="post" class="form">
    <input type="hidden" name="csrf" value="<?= e($data['csrf']) ?>">
    <input type="hidden" name="action" value="settings">
    <label><?= e(t('settings.site_name')) ?>
      <input type="text" name="site_name" value="<?= e((string)($s['site_name'] ?? '')) ?>" maxlength="120">
    </label>
    <label><?= e(t('settings.lang')) ?>
      <select name="lang">
        <?php foreach (I18n::LANGS as $l): ?>
          <option value="<?= e($l) ?>" <?= ($s['lang'] ?? 'de') === $l ? 'selected' : '' ?>><?= strtoupper(e($l)) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= e(t('settings.api_key')) ?>
      <input type="password" name="api_key" value="" autocomplete="off" placeholder="<?= !empty($s['ipapi_key']) ? '••••••••' : 'ro_…' ?>">
    </label>
    <p class="muted"><?= e(t('settings.api_key_hint')) ?></p>
    <label><?= e(t('settings.collector_cap')) ?>
      <input type="number" name="collector_daily_cap" min="0" max="1000000" value="<?= e((string)($s['collector_daily_cap'] ?? '')) ?>" placeholder="<?= Collector::DEFAULT_DAILY_CAP ?>">
    </label>
    <p class="muted"><?= e(t('settings.collector_cap_hint', ['n' => Collector::DEFAULT_DAILY_CAP])) ?></p>
    <button type="submit"><?= e(t('settings.save')) ?></button>
  </form>
</section>

<section class="box">
  <h2><?= e(t('settings.quota')) ?></h2>
  <?php if ($q['remaining'] !== null): ?>
    <p><?= e(t('settings.quota_value', ['n' => (int)$q['remaining'], 't' => !empty($q['reset']) ? date('Y-m-d H:i', (int)$q['reset']) : '–'])) ?></p>
  <?php else: ?>
    <p class="muted"><?= e(t('settings.quota_none')) ?></p>
  <?php endif; ?>
</section>

<section class="box">
  <h2><?= e(t('settings.worker')) ?></h2>
  <p class="muted"><?= e(t('settings.worker_hint')) ?></p>
  <p><?= e(t('settings.worker_token')) ?>: <code><?= e((string)$data['worker_token']) ?></code></p>
  <?php if (!empty($data['worker_url'])): ?>
    <?php include __DIR__ . '/_worker.php'; ?>
    <p><?= e(t('settings.worker_webcron')) ?></p>
    <p><code><?= e((string)$data['worker_url']) ?></code></p>
    <p><?= e(t('settings.worker_cron')) ?></p>
    <pre><code><?= e((string)$data['cron_cmd']) ?></code></pre>
    <p class="muted"><?= e(t('settings.worker_cron_hint', ['php' => (string)$data['php_bin']])) ?></p>
  <?php endif; ?>
</section>

<?php if (!empty($data['collector_snippet'])): ?>
<section class="box">
  <h2><?= e(t('settings.collector')) ?></h2>
  <p class="muted"><?= e(t('settings.collector_hint')) ?></p>
  <pre><code><?= e((string)$data['collector_snippet']) ?></code></pre>
  <p class="muted"><?= e(t('settings.collector_hint2')) ?></p>
</section>
<?php endif; ?>
