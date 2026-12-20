<?php
/** @var array $data ['days'=>int] */
$days = (int)$data['days'];
?>
<h1><?= e(t('help.title')) ?></h1>

<section class="box">
  <h2><?= e(t('help.what_title')) ?></h2>
  <p><?= e(t('help.what_p1')) ?></p>
  <p><?= e(t('help.what_p2')) ?></p>
  <ul>
    <li><?= e(t('help.what_cat_firm')) ?></li>
    <li><?= e(t('help.what_cat_bot')) ?></li>
    <li><?= e(t('help.what_cat_suspect')) ?></li>
    <li><?= e(t('help.what_cat_rest')) ?></li>
  </ul>
  <p class="muted"><?= e(t('help.what_p3')) ?></p>
</section>

<section class="box">
  <h2><?= e(t('help.setup_title')) ?></h2>
  <ol class="help-steps">
    <li>
      <strong><?= e(t('help.setup_1_t')) ?></strong>
      <p><?= e(t('help.setup_1')) ?> <a href="https://ipapi.is/" target="_blank" rel="noopener">ipapi.is</a></p>
    </li>
    <li>
      <strong><?= e(t('help.setup_2_t')) ?></strong>
      <p><?= e(t('help.setup_2')) ?></p>
    </li>
    <li>
      <strong><?= e(t('help.setup_3_t')) ?></strong>
      <p><?= e(t('help.setup_3')) ?> <a href="?view=settings&amp;days=<?= $days ?>">→ <?= e(t('nav.settings')) ?></a></p>
    </li>
    <li>
      <strong><?= e(t('help.setup_4_t')) ?></strong>
      <p><?= e(t('help.setup_4')) ?></p>
    </li>
    <li>
      <strong><?= e(t('help.setup_5_t')) ?></strong>
      <p><?= e(t('help.setup_5')) ?> <a href="?view=imports&amp;days=<?= $days ?>">→ <?= e(t('nav.imports')) ?></a></p>
    </li>
  </ol>
</section>

<section class="box">
  <h2><?= e(t('help.views_title')) ?></h2>
  <ul>
    <li><?= e(t('help.view_overview')) ?></li>
    <li><?= e(t('help.view_firms')) ?></li>
    <li><?= e(t('help.view_bots')) ?></li>
    <li><?= e(t('help.view_suspects')) ?></li>
    <li><?= e(t('help.view_noise')) ?></li>
    <li><?= e(t('help.view_pages')) ?></li>
    <li><?= e(t('help.view_imports')) ?></li>
    <li><?= e(t('help.view_settings')) ?></li>
  </ul>
</section>

<section class="box">
  <h2><?= e(t('help.data_title')) ?></h2>
  <p><?= e(t('help.data_import')) ?></p>
  <p><?= e(t('help.data_collector')) ?></p>
  <p><?= e(t('help.data_choice')) ?></p>
  <p><?= e(t('help.data_quota')) ?></p>
</section>

<section class="box">
  <h2><?= e(t('help.privacy_title')) ?></h2>
  <p><?= e(t('help.privacy_1')) ?></p>
  <p><?= e(t('help.privacy_2')) ?></p>
  <p><?= e(t('help.privacy_3')) ?></p>
</section>

<section class="box">
  <h2><?= e(t('help.faq_title')) ?></h2>
  <?php foreach ([1, 2, 3, 4, 5, 6] as $i): ?>
    <p class="help-q"><strong><?= e(t('help.faq_q' . $i)) ?></strong><br><?= e(t('help.faq_a' . $i)) ?></p>
  <?php endforeach; ?>
</section>
