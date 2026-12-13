<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** Cart: change quantities, remove packs, and go to checkout. Works for guests too. */
require dirname(__DIR__) . '/src/bootstrap.php';

$items = Cart::items($removed);
foreach ($removed as $name) {
    flash('warning', "$name is no longer sold, so it was taken out of your cart.");
}
$subtotal = Cart::subtotal($items);
$whatsapp = Settings::get('whatsapp_number');

ob_start(); ?>
<section class="container section narrow-wide">
  <h1>Your cart</h1>
  <?php if (!$items): ?>
    <div class="empty card">
      <p>Your cart is empty.</p>
      <p><a class="btn" href="<?= h(url('/shop.php')) ?>">Browse water packs</a></p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table cart-table">
        <caption class="visually-hidden">Packs in your cart</caption>
        <thead>
          <tr><th scope="col">Pack</th><th scope="col">Price</th><th scope="col">Quantity</th><th scope="col" class="num">Total</th><th scope="col"><span class="visually-hidden">Remove</span></th></tr>
        </thead>
        <tbody>
        <?php foreach ($items as $item): $over = $item['qty'] > $item['stock']; ?>
          <tr>
            <td>
              <div class="cart-product">
                <span class="thumb"><?= Catalog::pictureHtml($item, $item['label']) ?></span>
                <span><a href="<?= h(url('/product.php', ['id' => $item['product_id']])) ?>"><?= h($item['product_name']) ?></a><br><span class="muted small"><?= h($item['label']) ?></span>
                <?php if ($over): ?><br><span class="stock stock-low">Only <?= (int) $item['stock'] ?> in stock</span><?php endif; ?></span>
              </div>
            </td>
            <td data-label="Price"><?= h(money($item['price'])) ?></td>
            <td data-label="Quantity">
              <form class="qty-form" action="<?= h(url('/cart-action.php')) ?>" method="post" data-validate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="variant_id" value="<?= (int) $item['variant_id'] ?>">
                <label class="visually-hidden" for="cq-<?= (int) $item['variant_id'] ?>">Quantity of <?= h($item['product_name'] . ' ' . $item['label']) ?></label>
                <input class="qty-input" id="cq-<?= (int) $item['variant_id'] ?>" type="number" name="qty" min="0" max="<?= min(Cart::MAX_QTY, max(0, (int) $item['stock'])) ?>" step="1" inputmode="numeric" value="<?= (int) $item['qty'] ?>" required data-label="Quantity">
                <button class="btn btn-small btn-ghost" type="submit" data-loading-text="…">Update</button>
                <p class="field-error" data-error-for="qty"></p>
              </form>
            </td>
            <td class="num" data-label="Total"><?= h(money($item['line_total'])) ?></td>
            <td>
              <form action="<?= h(url('/cart-action.php')) ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="variant_id" value="<?= (int) $item['variant_id'] ?>">
                <button class="link-btn danger" type="submit" aria-label="Remove <?= h($item['product_name'] . ' ' . $item['label']) ?>">Remove</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="cart-summary card">
      <p class="summary-line"><span>Subtotal (<?= Cart::count() ?> packs)</span><strong><?= h(money($subtotal)) ?></strong></p>
      <p class="muted small">Delivery is added at checkout. Pickup at a shop is free.</p>
      <div class="summary-actions">
        <a class="btn btn-large" href="<?= h(url('/checkout.php')) ?>">Go to checkout</a>
        <?php if ($whatsapp !== ''): ?>
          <a class="btn btn-ghost" href="<?= h(WhatsApp::link($whatsapp, WhatsApp::orderRequestMessage($items))) ?>" target="_blank" rel="noopener">Or send this order on WhatsApp</a>
        <?php endif; ?>
      </div>
      <?php if (!Auth::check()): ?>
        <p class="muted small">You'll be asked to log in or create an account. Your cart will be kept.</p>
      <?php endif; ?>
      <form action="<?= h(url('/cart-action.php')) ?>" method="post" class="clear-cart">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="clear">
        <button class="link-btn danger" type="submit" data-confirm="Remove everything from your cart?">Empty cart</button>
      </form>
    </div>
  <?php endif; ?>
</section>
<?php render_page('layout', 'Cart', (string) ob_get_clean());
