<?php
/** @var array $data ['suspects'=>['rows'=>[], 'orgs'=>[]]] */
$s = $data['suspects'];
?>
<h1><?= e(t('suspects.title')) ?></h1>
<p class="muted"><?= e(t('suspects.hint')) ?></p>
<?php if (!$s['rows']): ?>
  <p class="empty"><?= e(t('suspects.empty')) ?></p>
<?php else: ?>
<div class="grid2">
  <section class="box">
    <h2><?= e(t('suspects.reason')) ?></h2>
    <table>
      <thead><tr><th><?= e(t('suspects.reason')) ?></th><th class="r"><?= e(t('common.hits')) ?></th><th><?= e(t('common.last')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($s['rows'] as $r): ?>
        <tr><td><?= e(t('suspect.' . (string)$r['entity_key'])) ?></td><td class="r"><?= (int)$r['hits'] ?></td><td><?= e((string)$r['last_day']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
  <section class="box">
    <h2><?= e(t('suspects.orgs')) ?></h2>
    <?php if (!$s['orgs']): ?><p class="empty">–</p><?php else: ?>
    <table>
      <thead><tr><th><?= e(t('firm.org')) ?></th><th class="r"><?= e(t('common.hits')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($s['orgs'] as $o): ?>
        <tr><td><?= e((string)($o['asn_org'] ?? '–')) ?></td><td class="r"><?= (int)$o['hits'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>
