<?php
/** @var array $data ['key'=>string,'label'=>string,'detail'=>..., 'days'=>int] */
$d = $data['detail'];
?>
<p><a href="?view=firms&days=<?= (int)$data['days'] ?>">← <?= e(t('common.back')) ?></a></p>
<h1><?= e($data['label'] !== '' ? $data['label'] : $data['key']) ?></h1>
<p class="muted mono"><?= e($data['key']) ?></p>

<div class="grid2">
  <section class="box">
    <h2><?= e(t('firms.pages_seen')) ?></h2>
    <?php if (!$d['pages']): ?><p class="empty">–</p><?php else: ?>
    <table>
      <thead><tr><th><?= e(t('firm.page')) ?></th><th class="r"><?= e(t('common.hits')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($d['pages'] as $p): ?>
        <tr><td class="mono"><?= e((string)$p['path']) ?></td><td class="r"><?= (int)$p['hits'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="box">
    <h2><?= e(t('firms.by_day')) ?></h2>
    <?php if (!$d['days']): ?><p class="empty">–</p><?php else: ?>
    <table>
      <thead><tr><th><?= e(t('firm.day')) ?></th><th class="r"><?= e(t('common.hits')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($d['days'] as $r): ?>
        <tr><td><?= e((string)$r['day']) ?></td><td class="r"><?= (int)$r['hits'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="box">
    <h2><?= e(t('firms.cities')) ?></h2>
    <?php if (!$d['cities']): ?><p class="empty">–</p><?php else: ?>
    <table>
      <thead><tr><th><?= e(t('firm.city')) ?></th><th><?= e(t('firm.country')) ?></th><th class="r"><?= e(t('common.hits')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($d['cities'] as $c): ?>
        <tr><td><?= e((string)($c['city'] ?? '–')) ?></td><td><?= e((string)($c['country'] ?? '')) ?></td><td class="r"><?= (int)$c['hits'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="box">
    <h2><?= e(t('firms.networks')) ?></h2>
    <?php if (!$d['networks']): ?><p class="empty">–</p><?php else: ?>
    <table>
      <thead><tr><th><?= e(t('firm.asn')) ?></th><th><?= e(t('firm.org')) ?></th><th><?= e(t('firm.hostname')) ?></th><th class="r"><?= e(t('common.hits')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($d['networks'] as $n): ?>
        <tr><td class="mono">AS<?= e((string)($n['asn'] ?? '')) ?></td><td><?= e((string)($n['asn_org'] ?? '')) ?></td><td class="mono"><?= e((string)($n['hostname'] ?? '')) ?></td><td class="r"><?= (int)$n['hits'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>
</div>
