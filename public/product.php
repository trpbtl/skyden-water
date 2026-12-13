<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** One product: every pack size, price, and stock in each shop. */
require dirname(__DIR__) . '/src/bootstrap.php';

$id = input_id($_GET, 'id');
$product = $id ? Catalog::product($id) : null;
if ($product === null) {
    not_found('That product does not exist or is no longer sold.');
}
$shops = Catalog::shops();

ob_start(); ?>
<section class="container section">
  <nav class="breadcrumb" aria-label="Breadcrumb">
    <a href="<?= h(url('/shop.php')) ?>">Shop</a> ›
    <a href="<?= h(url('/shop.php', ['brand' => $product['brand_id']])) ?>"><?= h($product['brand_name']) ?></a> ›
    <span aria-current="page"><?= h($product['name']) ?></span>
  </nav>

  <div class="product-detail">
    <div class="product-detail-media card">
      <?= Catalog::pictureHtml($product + ['product_name' => $product['name']]) ?>
    </div>
    <div>
      <p class="product-brand"><?= h($product['brand_name']) ?></p>
      <h1><?= h($product['name']) ?></h1>
      <?php if ($product['description']): ?>
        <p class="lead"><?= nl2br(h($product['description'])) ?></p>
      <?php endif; ?>

      <?php if (!$product['variants']): ?>
        <p class="empty">No pack sizes are on sale right now.</p>
      <?php endif; ?>

      <?php foreach ($product['variants'] as $v):
          $label = pack_label((int) $v['bottle_ml'], (int) $v['pack_qty']);
          $byShop = Catalog::stockByShop((int) $v['id']);
          $stock = (int) $v['stock']; ?>
        <div class="card variant-row">
          <div class="variant-info">
            <h2 class="h3"><?= h($label) ?> bottles</h2>
            <p class="product-price"><?= h(money($v['price'])) ?> <span class="muted small">/ pack</span></p>
            <ul class="shop-stock" aria-label="Stock per shop">
              <?php foreach ($shops as $shop): $n = (int) ($byShop[$shop['id']] ?? 0); ?>
                <li class="<?= $n === 0 ? 'muted' : '' ?>"><?= h($shop['name']) ?> (<?= h($shop['area']) ?>): <strong><?= $n ?></strong></li>
              <?php endforeach; ?>
            </ul>
          </div>
          <?php if ($stock > 0): ?>
            <form class="add-form" action="<?= h(url('/cart-action.php')) ?>" method="post" data-validate>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="add">
              <input type="hidden" name="variant_id" value="<?= (int) $v['id'] ?>">
              <label for="qty-<?= (int) $v['id'] ?>">Packs</label>
              <input class="qty-input" id="qty-<?= (int) $v['id'] ?>" name="qty" type="number" inputmode="numeric" min="1" max="<?= min($stock, Cart::MAX_QTY) ?>" step="1" value="1" required data-label="Quantity">
              <button class="btn" type="submit" data-loading-text="Adding…">Add to cart</button>
              <p class="field-error" data-error-for="qty"></p>
            </form>
          <?php else: ?>
            <p class="stock stock-out">Out of stock</p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php render_page('layout', $product['name'], (string) ob_get_clean());
