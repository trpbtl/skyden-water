<?php
/** Flash messages from the previous action: success / error / info / warning. */
$flashes = take_flashes();
if ($flashes): ?>
<div class="container flash-stack" role="status" aria-live="polite">
  <?php foreach ($flashes as $f): ?>
    <div class="flash flash-<?= h($f['type']) ?>"<?= $f['type'] === 'error' ? ' role="alert"' : '' ?>>
      <span><?= h($f['message']) ?></span>
      <button type="button" class="flash-close" aria-label="Dismiss message" data-dismiss>×</button>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
