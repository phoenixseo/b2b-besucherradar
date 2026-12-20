<?php
/** @var array $data ['noise'=>['rows'=>[], 'total'=>int]] */
$n = $data['noise'];
?>
<h1><?= e(t('noise.title')) ?></h1>
<p class="muted"><?= e(t('noise.hint')) ?></p>
<?php if (!$n['rows']): ?>
  <p class="empty"><?= e(t('noise.empty')) ?></p>
<?php else: ?>
<table>
  <thead><tr><th><?= e(t('noise.type')) ?></th><th class="r"><?= e(t('common.hits')) ?></th><th class="r"><?= e(t('common.share')) ?></th></tr></thead>
  <tbody>
  <?php foreach ($n['rows'] as $r): ?>
    <tr><td><?= e(t('rest.' . (string)$r['entity_key'])) ?></td><td class="r"><?= (int)$r['hits'] ?></td><td class="r"><?= e((string)$r['share']) ?> %</td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
