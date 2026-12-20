<?php
/** @var array $data ['ov'=>..., 'locations'=>..., 'quota'=>..., 'days'=>int] */
$ov = $data['ov'];
$locations = $data['locations'];
$quota = $data['quota'];
$cats = $ov['categories'];
$hits = static fn(string $c): int => (int)($cats[$c]['hits'] ?? 0);
?>
<h1><?= e(t('overview.title')) ?></h1>
<?php if (!empty($data['mixed_sources'])): ?>
  <div class="flash err"><?= e(t('overview.mixed_sources')) ?></div>
<?php endif; ?>

<?php if ((int)$ov['total_hits'] === 0): ?>
  <p class="empty"><?= e(t('overview.empty')) ?> <a href="?view=help&amp;days=<?= (int)$data['days'] ?>"><?= e(t('nav.help')) ?></a></p>
<?php else: ?>
<div class="cards">
  <div class="card"><div class="num"><?= number_format((int)$ov['total_hits'], 0, ',', '.') ?></div><div class="lbl"><?= e(t('overview.total_hits')) ?></div></div>
  <div class="card firm"><div class="num"><?= number_format($hits('firm'), 0, ',', '.') ?></div><div class="lbl"><?= e(t('overview.firms')) ?> · <?= e(t('overview.firms_count', ['n' => (int)($cats['firm']['entities'] ?? 0)])) ?></div></div>
  <div class="card bot"><div class="num"><?= number_format($hits('bot'), 0, ',', '.') ?></div><div class="lbl"><?= e(t('overview.bots')) ?></div></div>
  <div class="card suspect"><div class="num"><?= number_format($hits('suspect'), 0, ',', '.') ?></div><div class="lbl"><?= e(t('overview.suspects')) ?></div></div>
  <div class="card rest"><div class="num"><?= number_format($hits('rest'), 0, ',', '.') ?></div><div class="lbl"><?= e(t('overview.rest')) ?></div></div>
</div>

<div class="grid2">
  <section class="box">
    <h2><?= e(t('overview.top_firms')) ?></h2>
    <?php if (!$ov['top_firms']): ?><p class="empty"><?= e(t('firms.empty')) ?></p><?php else: ?>
    <table>
      <thead><tr><th><?= e(t('firms.company')) ?></th><th class="r"><?= e(t('common.hits')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($ov['top_firms'] as $f): ?>
        <tr>
          <td><a href="?view=firm&key=<?= e(urlencode((string)$f['entity_key'])) ?>&days=<?= (int)$data['days'] ?>"><?= e((string)$f['entity_label']) ?></a></td>
          <td class="r"><?= (int)$f['hits'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="box">
    <h2><?= e(t('overview.bot_groups')) ?></h2>
    <table>
      <thead><tr><th><?= e(t('noise.type')) ?></th><th class="r"><?= e(t('common.hits')) ?></th></tr></thead>
      <tbody>
      <?php foreach (['ai', 'seo', 'other'] as $g): ?>
        <tr><td><?= e(t('bots.group.' . $g)) ?></td><td class="r"><?= (int)($ov['bot_groups'][$g] ?? 0) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <section class="box">
    <h2><?= e(t('overview.locations')) ?></h2>
    <?php if (!$locations): ?><p class="empty">–</p><?php else: ?>
    <table>
      <thead><tr><th><?= e(t('firm.city')) ?></th><th><?= e(t('firm.country')) ?></th><th class="r"><?= e(t('common.hits')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($locations as $l): ?>
        <tr><td><?= e((string)($l['city'] ?? '–')) ?></td><td><?= e((string)($l['country'] ?? '')) ?></td><td class="r"><?= (int)$l['hits'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <section class="box">
    <h2>Status</h2>
    <?php if ((int)$ov['imports_count'] > 0): ?>
      <p><?= e(t('overview.data_status', ['n' => (int)$ov['imports_count'], 'pct' => (int)$ov['progress']['percent']])) ?></p>
      <div class="bar"><span style="width:<?= (int)$ov['progress']['percent'] ?>%"></span></div>
      <p class="muted"><?= e(t('overview.resolved', ['done' => number_format((int)$ov['progress']['done'], 0, ',', '.'), 'total' => number_format((int)$ov['progress']['total'], 0, ',', '.')])) ?></p>
      <?php if (!empty($ov['last_import'])): ?>
        <p class="muted"><?= e(t('overview.last_import', ['f' => (string)$ov['last_import']['filename'], 'd' => (string)$ov['last_import']['imported_at']])) ?></p>
        <p class="muted"><?= e(t('overview.import_progress', ['pct' => (int)$ov['last_import']['percent'], 'done' => (int)$ov['last_import']['hits_done'], 'total' => (int)$ov['last_import']['hits_total']])) ?></p>
      <?php endif; ?>
    <?php else: ?>
      <p class="muted"><?= e(t('overview.no_import')) ?></p>
    <?php endif; ?>
    <?php if ((int)$ov['queue'] > 0): ?><p><?= e(t('overview.queue', ['n' => (int)$ov['queue']])) ?></p><?php endif; ?>
    <?php if ($quota['remaining'] !== null): ?>
      <p><?= e(t('overview.quota', ['n' => (int)$quota['remaining']])) ?></p>
    <?php else: ?>
      <p class="muted"><?= e(t('overview.quota_unknown')) ?></p>
    <?php endif; ?>
    <?php if (!empty($quota['reset'])): ?><p class="muted"><?= e(t('overview.quota_reset', ['t' => date('Y-m-d H:i', (int)$quota['reset'])])) ?></p><?php endif; ?>
    <?php include __DIR__ . '/_worker.php'; ?>
  </section>
</div>
<?php endif; ?>
