<?php
/** @var array $data ['pages'=>[], 'imports'=>[], 'hosts'=>[], 'filter_import'=>int, 'filter_host'=>string] */
$pages = $data['pages'];
$imports = $data['imports'] ?? [];
$hosts = $data['hosts'] ?? [];
$filterImport = (int)($data['filter_import'] ?? 0);
$filterHost = (string)($data['filter_host'] ?? '');
?>
<h1><?= e(t('pages.title')) ?></h1>

<form method="get" class="filters">
  <input type="hidden" name="view" value="pages">
  <input type="hidden" name="days" value="<?= (int)$data['days'] ?>">
  <label><?= e(t('pages.filter_import')) ?>
    <select name="import">
      <option value="0"><?= e(t('pages.all_imports')) ?></option>
      <?php foreach ($imports as $im): ?>
        <option value="<?= (int)$im['id'] ?>" <?= $filterImport === (int)$im['id'] ? 'selected' : '' ?>>#<?= (int)$im['id'] ?> <?= e((string)$im['filename']) ?> (<?= (int)$im['lines_ok'] ?>)</option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php if ($hosts): ?>
  <label><?= e(t('pages.filter_host')) ?>
    <select name="host">
      <option value=""><?= e(t('pages.all_hosts')) ?></option>
      <?php foreach ($hosts as $h): ?>
        <option value="<?= e($h['host']) ?>" <?= $filterHost === $h['host'] ? 'selected' : '' ?>><?= e($h['host']) ?> (<?= (int)$h['hits'] ?>)</option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php endif; ?>
  <button type="submit"><?= e(t('pages.show')) ?></button>
</form>

<?php if (!$pages): ?>
  <p class="empty"><?= e(t('pages.empty')) ?></p>
<?php else: ?>
<table>
  <thead><tr>
    <th><?= e(t('pages.host')) ?></th>
    <th><?= e(t('pages.path')) ?></th>
    <th class="r"><?= e(t('pages.total')) ?></th>
    <th class="r"><?= e(t('pages.firm')) ?></th>
    <th class="r"><?= e(t('pages.bot')) ?></th>
    <th class="r"><?= e(t('pages.suspect')) ?></th>
    <th class="r"><?= e(t('pages.rest')) ?></th>
    <th class="r"><?= e(t('pages.pending')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($pages as $p): ?>
    <tr>
      <td class="mono"><?= e((string)($p['host'] ?? '') !== '' ? (string)$p['host'] : '—') ?></td>
      <td class="mono"><?= e((string)$p['path']) ?></td>
      <td class="r"><strong><?= (int)$p['total'] ?></strong></td>
      <td class="r"><?= (int)$p['firm'] ?></td>
      <td class="r"><?= (int)$p['bot'] ?></td>
      <td class="r"><?= (int)$p['suspect'] ?></td>
      <td class="r"><?= (int)$p['rest'] ?></td>
      <td class="r"><?= (int)$p['pending'] ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="muted"><?= e(t('pages.hint')) ?></p>
<?php endif; ?>
