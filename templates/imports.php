<?php
/** @var array $data ['imports'=>[], 'csrf'=>string] */
$imports = $data['imports'];
?>
<h1><?= e(t('imports.title')) ?></h1>
<section class="box">
  <h2><?= e(t('imports.upload')) ?></h2>
  <p class="muted"><?= e(t('imports.hint')) ?></p>
  <p class="muted"><?= e(t('imports.limit', ['mb' => round(ini_bytes((string)ini_get('upload_max_filesize')) / 1048576, 1)])) ?></p>
  <form method="post" enctype="multipart/form-data" class="form">
    <input type="hidden" name="csrf" value="<?= e($data['csrf']) ?>">
    <input type="hidden" name="action" value="import">
    <input type="file" name="logfile" accept=".log,.txt,.csv,text/plain" required>
    <button type="submit"><?= e(t('imports.button')) ?></button>
  </form>
</section>

<?php if (!$imports): ?>
  <p class="empty"><?= e(t('imports.empty')) ?></p>
<?php else: ?>
<table>
  <thead><tr>
    <th>#</th><th><?= e(t('imports.file')) ?></th><th><?= e(t('imports.format')) ?></th><th><?= e(t('imports.date')) ?></th>
    <th class="r"><?= e(t('imports.lines')) ?></th><th class="r"><?= e(t('imports.ok')) ?></th>
    <th class="r"><?= e(t('imports.skipped')) ?></th><th class="r"><?= e(t('imports.unique')) ?></th>
    <th><?= e(t('imports.progress')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($imports as $im): ?>
    <tr>
      <td><?= (int)$im['id'] ?></td><td><?= e((string)$im['filename']) ?></td><td class="mono"><?= e((string)$im['format']) ?></td>
      <td><?= e((string)$im['imported_at']) ?></td><td class="r"><?= (int)$im['lines_total'] ?></td>
      <td class="r"><?= (int)$im['lines_ok'] ?></td><td class="r"><?= (int)$im['lines_skipped'] ?></td><td class="r"><?= (int)$im['unique_ips'] ?></td>
      <td class="prog">
        <div class="bar"><span style="width:<?= (int)$im['percent'] ?>%"></span></div>
        <span class="muted"><?= e(t('imports.progress_value', ['done' => (int)$im['hits_done'], 'total' => (int)$im['hits_total'], 'pct' => (int)$im['percent'], 'pending' => (int)$im['hits_pending']])) ?></span>
        <a href="?view=pages&amp;import=<?= (int)$im['id'] ?>"><?= e(t('imports.show_pages')) ?></a>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php include __DIR__ . '/_worker.php'; ?>
