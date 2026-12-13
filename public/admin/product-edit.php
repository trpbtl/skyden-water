<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Edit one product and its pack sizes.
 *
 * Deletion rules (so order history and stock records never break):
 *  - A product or pack size that was ever ordered, or has stock batches, is
 *    ARCHIVED instead: hidden from the shop and from carts, kept in old orders.
 *  - Only a product/pack with no orders and no stock can be deleted for good.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('catalog');

$id = input_id($_GET, 'id') ?? input_id($_POST, 'id');
$product = $id ? Database::one('SELECT p.*, b.name AS brand_name, b.color FROM products p JOIN brands b ON b.id = p.brand_id WHERE p.id = ?', [$id]) : null;
if ($product === null) {
    flash('error', 'That product does not exist.');
    redirect('/admin/products.php');
}
$brands = Catalog::brands();
$back = ['id' => $product['id']];

/** How many orders / stock batches use this product's pack sizes. */
$usage = fn (string $column, int $value): array => [
    'orders'  => (int) Database::value("SELECT COUNT(*) FROM order_items oi JOIN product_variants v ON v.id = oi.variant_id WHERE v.$column = ?", [$value]),
    'batches' => (int) Database::value("SELECT COUNT(*) FROM stock_batches bt JOIN product_variants v ON v.id = bt.variant_id WHERE v.$column = ?", [$value]),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'update':
            $v = (new Validator($_POST))
                ->oneOf('brand_id', 'brand', array_column($brands, 'id'))
                ->text('name', 'Product name', 3, 100)
                ->multiline('description', 'Description', 10, 1000, false);
            $c = $v->clean();
            if (!$v->fails() && Database::value('SELECT 1 FROM products WHERE name = ? AND brand_id = ? AND id <> ?', [$c['name'], $c['brand_id'], $product['id']])) {
                $v->addError('name', 'This brand already has another product with that name.');
            }
            [$imageId, $imageError] = $v->fails() ? [null, null] : ImageUpload::store($_FILES['photo'] ?? null);
            if ($imageError) {
                $v->addError('photo', $imageError);
            }
            if ($v->fails()) {
                keep_form_state($v->errors(), $_POST);
                flash('error', $v->summary());
                break;
            }
            $newImage = $imageId ?? (!empty($_POST['remove_photo']) ? null : $product['image_id']);
            Database::run('UPDATE products SET brand_id = ?, name = ?, description = ?, image_id = ? WHERE id = ?', [$c['brand_id'], $c['name'], $c['description'], $newImage, $product['id']]);
            if ($product['image_id'] && $newImage !== $product['image_id']) {
                ImageUpload::deleteIfUnused((int) $product['image_id']);
            }
            flash('success', 'Product saved.');
            break;

        case 'archive':
        case 'restore':
            Database::run('UPDATE products SET is_archived = ? WHERE id = ?', [$action === 'archive' ? 1 : 0, $product['id']]);
            flash('success', $action === 'archive' ? 'Product archived: hidden from the shop and removed from carts. Old orders still show it.' : 'Product is back on sale.');
            break;

        case 'delete':
            $u = $usage('product_id', (int) $product['id']);
            if ($u['orders'] || $u['batches']) {
                flash('error', "Can't delete: this product is in {$u['orders']} order lines and {$u['batches']} stock batches. Archive it instead so records stay correct.");
                break;
            }
            Database::transaction(function () use ($product) {
                Database::run('DELETE FROM products WHERE id = ?', [$product['id']]);   // pack sizes and cart lines go with it (ON DELETE CASCADE)
                ImageUpload::deleteIfUnused($product['image_id'] ? (int) $product['image_id'] : null);
            });
            flash('success', "\"{$product['name']}\" and its pack sizes were deleted.");
            redirect('/admin/products.php');

        case 'add_variant':
        case 'update_variant':
            $v = new Validator($_POST);
            if ($action === 'add_variant') {
                $v->integer('bottle_ml', 'Bottle size (ml)', 100, 20000)->integer('pack_qty', 'Bottles per pack', 1, 100);
            }
            $v->money('price', 'Price', 0.5, 10000)->integer('low_stock_threshold', 'Low-stock alert', 0, 1000);
            $c = $v->clean();
            $variantId = $action === 'update_variant' ? input_id($_POST, 'variant_id') : null;
            if ($action === 'update_variant' && ($variantId === null || !Database::value('SELECT 1 FROM product_variants WHERE id = ? AND product_id = ?', [$variantId, $product['id']]))) {
                flash('error', 'That pack size no longer exists.');
                break;
            }
            if ($action === 'add_variant' && !$v->fails() && Database::value('SELECT 1 FROM product_variants WHERE product_id = ? AND bottle_ml = ? AND pack_qty = ?', [$product['id'], $c['bottle_ml'], $c['pack_qty']])) {
                $v->addError('bottle_ml', 'This pack size already exists for this product.');
            }
            if ($v->fails()) {
                if ($action === 'add_variant') {
                    keep_form_state($v->errors(), $_POST);
                }
                flash('error', $action === 'add_variant' ? $v->summary() : implode(' ', $v->errors()));
                break;
            }
            if ($action === 'add_variant') {
                Database::run('INSERT INTO product_variants (product_id, bottle_ml, pack_qty, price, low_stock_threshold) VALUES (?, ?, ?, ?, ?)', [$product['id'], $c['bottle_ml'], $c['pack_qty'], $c['price'], $c['low_stock_threshold']]);
                flash('success', 'Pack size ' . pack_label($c['bottle_ml'], $c['pack_qty']) . ' added. Receive stock for it on the Stock page.');
            } else {
                Database::run('UPDATE product_variants SET price = ?, low_stock_threshold = ? WHERE id = ?', [$c['price'], $c['low_stock_threshold'], $variantId]);
                flash('success', 'Price and alert level saved. Existing orders keep the price they were placed at.');
            }
            break;

        case 'archive_variant':
        case 'restore_variant':
        case 'delete_variant':
            $variantId = input_id($_POST, 'variant_id');
            if ($variantId === null || !Database::value('SELECT 1 FROM product_variants WHERE id = ? AND product_id = ?', [$variantId, $product['id']])) {
                flash('error', 'That pack size no longer exists.');
                break;
            }
            if ($action === 'delete_variant') {
                $u = $usage('id', $variantId);
                if ($u['orders'] || $u['batches']) {
                    flash('error', "Can't delete this pack size: it is in {$u['orders']} order lines and {$u['batches']} stock batches. Archive it instead.");
                    break;
                }
                Database::run('DELETE FROM product_variants WHERE id = ?', [$variantId]);
                flash('success', 'Pack size deleted.');
            } else {
                Database::run('UPDATE product_variants SET is_archived = ? WHERE id = ?', [$action === 'archive_variant' ? 1 : 0, $variantId]);
                flash('success', $action === 'archive_variant' ? 'Pack size archived (hidden from the shop).' : 'Pack size is back on sale.');
            }
            break;

        default:
            flash('error', 'Unknown action.');
    }
    redirect('/admin/product-edit.php', $back);
}

$variants = Database::all('SELECT v.*, (SELECT COALESCE(SUM(qty_remaining),0) FROM stock_batches WHERE variant_id = v.id AND expiry_date >= CURDATE()) AS stock
    FROM product_variants v WHERE v.product_id = ? ORDER BY v.is_archived, v.bottle_ml, v.pack_qty', [$product['id']]);
$u = $usage('product_id', (int) $product['id']);

ob_start(); ?>
<p><a href="<?= h(url('/admin/products.php')) ?>">← All products</a></p>
<div class="page-head">
  <h1><?= h($product['name']) ?></h1>
  <p><?= $product['is_archived'] ? '<span class="badge badge-cancelled">Archived</span>' : '<span class="badge badge-completed">On sale</span>' ?>
    <?php if (!$product['is_archived']): ?> <a href="<?= h(url('/product.php', ['id' => $product['id']])) ?>">View in shop ↗</a><?php endif; ?></p>
</div>

<div class="admin-grid">
  <section class="card">
    <h2 class="h3">Details</h2>
    <form method="post" action="<?= h(url('/admin/product-edit.php')) ?>" enctype="multipart/form-data" data-validate>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="action" value="update">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= ImageUpload::MAX_BYTES ?>">
      <div class="field"><label for="brand_id">Brand</label>
        <select id="brand_id" name="brand_id" required><?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>"<?= (int) old('brand_id', $product['brand_id']) === (int) $b['id'] ? ' selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select><?= error_html('brand_id') ?></div>
      <div class="field"><label for="name">Name</label>
        <input id="name" name="name" required minlength="3" maxlength="100" data-label="Product name" value="<?= old('name', $product['name']) ?>"<?= invalid_attr('name') ?>><?= error_html('name') ?></div>
      <div class="field"><label for="description">Description</label>
        <textarea id="description" name="description" rows="4" maxlength="1000" data-label="Description"<?= invalid_attr('description') ?>><?= old('description', $product['description'] ?? '') ?></textarea><?= error_html('description') ?></div>
      <div class="field photo-field">
        <span class="thumb thumb-large"><?= Catalog::pictureHtml($product + ['product_name' => $product['name']]) ?></span>
        <div>
          <label for="photo">Replace photo <span class="muted">(JPG/PNG/WebP, max 1 MB)</span></label>
          <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" data-max-bytes="<?= ImageUpload::MAX_BYTES ?>" data-label="Photo">
          <?php if ($product['image_id']): ?><label class="check small"><input type="checkbox" name="remove_photo" value="1"> Remove photo (use the brand drawing)</label><?php endif; ?>
          <?= error_html('photo') ?>
        </div>
      </div>
      <button class="btn" type="submit" data-loading-text="Saving…">Save product</button>
    </form>
  </section>

  <section class="card">
    <h2 class="h3">Add a pack size</h2>
    <form method="post" action="<?= h(url('/admin/product-edit.php')) ?>" data-validate>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="action" value="add_variant">
      <div class="row-2">
        <div class="field"><label for="bottle_ml">Bottle size (ml)</label>
          <input id="bottle_ml" name="bottle_ml" type="number" min="100" max="20000" step="1" required list="sizes" data-label="Bottle size" value="<?= old('bottle_ml') ?>"<?= invalid_attr('bottle_ml') ?>>
          <datalist id="sizes"><option value="330"><option value="500"><option value="750"><option value="1500"><option value="5000"></datalist><?= error_html('bottle_ml') ?></div>
        <div class="field"><label for="pack_qty">Bottles per pack</label>
          <input id="pack_qty" name="pack_qty" type="number" min="1" max="100" step="1" required data-label="Bottles per pack" value="<?= old('pack_qty') ?>"<?= invalid_attr('pack_qty') ?>><?= error_html('pack_qty') ?></div>
        <div class="field"><label for="price">Price per pack (GH₵)</label>
          <input id="price" name="price" type="number" min="0.5" max="10000" step="0.01" required inputmode="decimal" data-label="Price" value="<?= old('price') ?>"<?= invalid_attr('price') ?>><?= error_html('price') ?></div>
        <div class="field"><label for="low_stock_threshold">Alert me when stock is at or below</label>
          <input id="low_stock_threshold" name="low_stock_threshold" type="number" min="0" max="1000" step="1" required data-label="Low-stock alert" value="<?= old('low_stock_threshold', '10') ?>"<?= invalid_attr('low_stock_threshold') ?>><?= error_html('low_stock_threshold') ?></div>
      </div>
      <button class="btn" type="submit" data-loading-text="Adding…">Add pack size</button>
    </form>
  </section>

  <section class="card span-2">
    <h2 class="h3">Pack sizes</h2>
    <?php if (!$variants): ?><p class="muted">No pack sizes yet: customers can't buy this product until you add one.</p><?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th scope="col">Pack</th><th scope="col">Price & alert level</th><th scope="col">In stock</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($variants as $var): ?>
          <tr>
            <td><?= h(pack_label((int) $var['bottle_ml'], (int) $var['pack_qty'])) ?></td>
            <td>
              <form class="inline-form" method="post" action="<?= h(url('/admin/product-edit.php')) ?>" data-validate>
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="action" value="update_variant"><input type="hidden" name="variant_id" value="<?= (int) $var['id'] ?>">
                <label class="small" for="price-<?= (int) $var['id'] ?>">GH₵</label>
                <input id="price-<?= (int) $var['id'] ?>" class="qty-input" name="price" type="number" min="0.5" max="10000" step="0.01" required value="<?= h($var['price']) ?>" data-label="Price">
                <label class="small" for="low-<?= (int) $var['id'] ?>">Alert ≤</label>
                <input id="low-<?= (int) $var['id'] ?>" class="qty-input" name="low_stock_threshold" type="number" min="0" max="1000" step="1" required value="<?= (int) $var['low_stock_threshold'] ?>" data-label="Low-stock alert">
                <button class="btn btn-small btn-ghost" type="submit">Save</button>
              </form>
            </td>
            <td><?= (int) $var['stock'] ?></td>
            <td><?= $var['is_archived'] ? '<span class="badge badge-cancelled">Archived</span>' : '<span class="badge badge-completed">On sale</span>' ?></td>
            <td class="actions">
              <form class="inline-form" method="post" action="<?= h(url('/admin/product-edit.php')) ?>">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><input type="hidden" name="variant_id" value="<?= (int) $var['id'] ?>">
                <?php if ($var['is_archived']): ?>
                  <button class="link-btn" name="action" value="restore_variant">Put back on sale</button>
                <?php else: ?>
                  <button class="link-btn" name="action" value="archive_variant">Archive</button>
                <?php endif; ?>
                <button class="link-btn danger" name="action" value="delete_variant" data-confirm="Delete this pack size for good? (Only possible if it was never ordered and has no stock.)">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>

  <section class="card span-2 danger-zone">
    <h2 class="h3">Archive or delete</h2>
    <p class="muted">Used in <?= $u['orders'] ?> order lines and <?= $u['batches'] ?> stock batches.
      <?= $u['orders'] || $u['batches'] ? 'Because it has history, it can only be archived (hidden from the shop, kept in old orders).' : 'It has no history, so it can be deleted for good.' ?></p>
    <form class="button-row" method="post" action="<?= h(url('/admin/product-edit.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
      <?php if ($product['is_archived']): ?>
        <button class="btn btn-ghost" name="action" value="restore">Put back on sale</button>
      <?php else: ?>
        <button class="btn btn-ghost" name="action" value="archive" data-confirm="Archive this product? It will be hidden from the shop and removed from customers' carts.">Archive product</button>
      <?php endif; ?>
      <?php if (!$u['orders'] && !$u['batches']): ?>
        <button class="btn btn-danger" name="action" value="delete" data-confirm="Delete this product and all its pack sizes for good? This cannot be undone.">Delete for good</button>
      <?php endif; ?>
    </form>
  </section>
</div>
<?php render_page('admin_layout', $product['name'], (string) ob_get_clean());
