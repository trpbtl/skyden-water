<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * One pack in the product grid. Expects $row from Catalog::search().
 * The "Add to cart" form is a normal POST, so it works without JavaScript.
 */
$label = pack_label((int) $row['bottle_ml'], (int) $row['pack_qty']);
$stock = (int) $row['stock'];
$lowStock = $stock > 0 && $stock <= (int) $row['low_stock_threshold'];
$maxQty = min($stock, Cart::MAX_QTY);
?>
<article class="card product-card">
  <a class="product-media" href="<?= h(url('/product.php', ['id' => $row['product_id']])) ?>" tabindex="-1" aria-hidden="true">
    <?= Catalog::pictureHtml($row, $label) ?>
  </a>
  <div class="product-body">
    <p class="product-brand"><?= h($row['brand_name']) ?></p>
    <h3 class="product-name"><a href="<?= h(url('/product.php', ['id' => $row['product_id']])) ?>"><?= h($row['product_name']) ?></a></h3>
    <p class="product-pack"><?= h($label) ?> bottles</p>
    <p class="product-price"><?= h(money($row['price'])) ?> <span class="muted small">/ pack</span></p>
    <?php if ($stock === 0): ?>
      <p class="stock stock-out">Out of stock</p>
    <?php elseif ($lowStock): ?>
      <p class="stock stock-low">Only <?= $stock ?> left</p>
    <?php else: ?>
      <p class="stock stock-ok">In stock (<?= $stock ?> packs)</p>
    <?php endif; ?>
  </div>
  <?php if ($stock > 0): ?>
    <form class="add-form" action="<?= h(url('/cart-action.php')) ?>" method="post" data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="variant_id" value="<?= (int) $row['variant_id'] ?>">
      <label class="visually-hidden" for="qty-<?= (int) $row['variant_id'] ?>">Number of packs</label>
      <input class="qty-input" id="qty-<?= (int) $row['variant_id'] ?>" name="qty" type="number" inputmode="numeric"
             min="1" max="<?= $maxQty ?>" step="1" value="1" required data-label="Quantity">
      <button class="btn" type="submit" data-loading-text="Adding…">Add to cart</button>
      <p class="field-error" data-error-for="qty"></p>
    </form>
  <?php else: ?>
    <p class="add-form muted small">Ask on WhatsApp when it's back.</p>
  <?php endif; ?>
</article>
