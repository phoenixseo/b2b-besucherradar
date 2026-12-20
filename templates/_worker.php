<?php
/** @var array $data */
if (empty($data['worker_url'])) {
    return;
}
?>
<div class="worker-box"<?= !empty($data['autowork']) ? ' data-worker-auto' : '' ?>>
  <button type="button" data-worker-run><?= e(t('settings.worker_run')) ?></button>
  <span id="worker-status" class="muted" data-worker-url="<?= e((string)$data['worker_url']) ?>"></span>
</div>
