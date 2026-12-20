<?php
/** @var array $data ['firms'=>..., 'days'=>int] */
$firms = $data['firms'];
?>
<h1><?= e(t('firms.title')) ?></h1>
<?php if (!$firms): ?>
  <p class="empty"><?= e(t('firms.empty')) ?></p>
<?php else: ?>
<table>
  <thead><tr>
    <th><?= e(t('firms.company')) ?></th><th><?= e(t('firms.domain')) ?></th><th><?= e(t('firms.city')) ?></th>
    <th class="r"><?= e(t('firms.pages')) ?></th><th class="r"><?= e(t('firms.hits')) ?></th><th><?= e(t('firms.last')) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($firms as $f): ?>
    <tr>
      <td><a href="?view=firm&key=<?= e(urlencode((string)$f['entity_key'])) ?>&days=<?= (int)$data['days'] ?>"><?= e((string)$f['entity_label']) ?></a></td>
      <td class="mono"><?= e(str_starts_with((string)$f['entity_key'], 'name:') ? '–' : (string)$f['entity_key']) ?></td>
      <td><?= e((string)$f['city']) ?></td>
      <td class="r"><?= (int)$f['pages'] ?></td>
      <td class="r"><?= (int)$f['hits'] ?></td>
      <td><?= e((string)$f['last_day']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
