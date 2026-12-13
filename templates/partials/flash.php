<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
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
