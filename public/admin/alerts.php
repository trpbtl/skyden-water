<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Low-stock alerts, grouped by shop.
 * Each shop has a "Send restock list on WhatsApp" button: it opens WhatsApp with the list
 * already typed in, addressed to the supplier's number from Settings (or no one, so she can pick).
 * Opening this page marks the alerts as seen, which clears the bell in the menu.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('stock');

Inventory::syncAlerts();
$alerts = Inventory::alerts();
$byShop = [];
foreach ($alerts as $a) {
    $byShop[$a['shop_id']]['area'] = $a['shop_area'];
    $byShop[$a['shop_id']]['name'] = $a['shop_name'];
    $byShop[$a['shop_id']]['rows'][] = $a;
}
$supplier = Settings::get('supplier_whatsapp');
$waLink = static fn(string $text): string => $supplier !== ''
    ? WhatsApp::link($supplier, $text)
    : 'https://wa.me/?text=' . rawurlencode($text);

ob_start(); ?>
<div class="page-head">
  <h1>Low-stock alerts</h1>
  <p class="muted">You get an alert when a shop's stock of a pack drops to its low-stock level. It clears by itself when you restock that shop.</p>
</div>

<?php if (!$byShop): ?>
  <div class="card"><p class="muted">No alerts. Every shop has enough of every pack. 🎉</p></div>
<?php endif; ?>

<?php foreach ($byShop as $shopId => $shop): $new = count(array_filter($shop['rows'], fn($r) => $r['seen_at'] === null)); ?>
  <section class="card alert-shop">
    <div class="section-head">
      <h2 class="h3"><?= h($shop['area']) ?> <span class="muted small"><?= h($shop['name']) ?></span><?php if ($new): ?> <span class="new-tag"><?= $new ?> new</span><?php endif; ?></h2>
      <div class="button-row">
        <a class="btn btn-small btn-whatsapp" href="<?= h($waLink(Inventory::restockMessage($shop['area'], $shop['rows']))) ?>" target="_blank" rel="noopener">Send restock list on WhatsApp</a>
        <a class="btn btn-ghost btn-small" href="<?= h(url('/admin/stock.php')) ?>">Add stock</a>
      </div>
    </div>
    <ul class="list alert-list">
      <?php foreach ($shop['rows'] as $a): $out = (int) $a['qty'] === 0; ?>
        <li class="<?= $a['seen_at'] === null ? 'is-new' : '' ?>">
          <span><strong><?= h($a['product_name']) ?></strong> <span class="muted">(<?= h($a['label']) ?>)</span></span>
          <span class="small <?= $out ? 'danger' : 'warning' ?>"><?= $out ? 'Out of stock' : (int) $a['qty'] . ' packs left' ?> · alert at <?= (int) $a['low_stock_threshold'] ?></span>
          <span class="small muted">Since <?= h(nice_datetime($a['created_at'])) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>

<?php if ($byShop && $supplier === ''): ?>
  <p class="muted small">Tip: add your supplier's WhatsApp number in <a href="<?= h(url('/admin/settings.php')) ?>">Settings</a> and the restock button goes straight to them.</p>
<?php endif; ?>
<?php
Inventory::markAlertsSeen();   // after drawing, so this visit still shows which ones are new
render_page('admin_layout', 'Alerts', (string) ob_get_clean());
