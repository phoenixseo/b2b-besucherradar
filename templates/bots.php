<?php
/** @var array $data ['bots'=>['ai'=>[], 'seo'=>[], 'other'=>[]]] */
$bots = $data['bots'];
?>
<h1><?= e(t('bots.title')) ?></h1>
<?php $any = false; foreach ($bots as $list) { if ($list) { $any = true; } } ?>
<?php if (!$any): ?>
  <p class="empty"><?= e(t('bots.empty')) ?></p>
<?php else: ?>
  <?php foreach (['ai', 'seo', 'other'] as $g): ?>
    <section class="box">
      <h2><?= e(t('bots.group.' . $g)) ?></h2>
      <?php if (!$bots[$g]): ?><p class="empty">–</p><?php else: ?>
      <table>
        <thead><tr><th><?= e(t('bots.name')) ?></th><th class="r"><?= e(t('bots.hits')) ?></th><th><?= e(t('bots.last')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($bots[$g] as $b): ?>
          <tr><td class="mono"><?= e((string)$b['entity_key']) ?></td><td class="r"><?= (int)$b['hits'] ?></td><td><?= e((string)$b['last_day']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
<?php endif; ?>
