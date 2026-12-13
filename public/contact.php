<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** Shop locations, opening hours and WhatsApp contact. */
require dirname(__DIR__) . '/src/bootstrap.php';

$whatsapp = Settings::get('whatsapp_number');

ob_start(); ?>
<section class="container section">
  <h1>Our shops</h1>
  <p class="lead"><?= h(Settings::get('opening_hours')) ?>. Ordering online works any time.</p>
  <div class="shop-cards">
    <?php foreach (Catalog::shops() as $shop): ?>
      <article class="card">
        <h2 class="h3"><?= h($shop['name']) ?></h2>
        <p class="muted"><?= h($shop['area']) ?></p>
        <p><?= h($shop['address']) ?></p>
        <?php if ($shop['phone']): ?><p>Call: <a href="tel:+<?= h($shop['phone']) ?>"><?= h(local_phone($shop['phone'])) ?></a></p><?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
  <?php if ($whatsapp !== ''): ?>
    <div class="card cta-card">
      <h2 class="h3">Questions? Chat with us</h2>
      <p>Prefer to order by message? Send us what you need on WhatsApp.</p>
      <a class="btn" href="<?= h(WhatsApp::link($whatsapp, 'Hello, I would like to order water packs.')) ?>" target="_blank" rel="noopener">Open WhatsApp</a>
    </div>
  <?php endif; ?>
</section>
<?php render_page('layout', 'Shops & contact', (string) ob_get_clean());
