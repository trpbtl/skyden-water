<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Products: list with search + brand filter, and the "add product" form.
 * Editing, pack sizes, photos, archiving and deleting are on product-edit.php.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('catalog');

$brands = Catalog::brands();
$brandIds = array_column($brands, 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $v = (new Validator($_POST))
        ->oneOf('brand_id', 'brand', $brandIds)
        ->text('name', 'Product name', 3, 100)
        ->multiline('description', 'Description', 10, 1000, false);
    $c = $v->clean();
    if (!$v->fails() && Database::value('SELECT 1 FROM products WHERE name = ? AND brand_id = ?', [$c['name'], $c['brand_id']])) {
        $v->addError('name', 'This brand already has a product with that name.');
    }
    [$imageId, $imageError] = $v->fails() ? [null, null] : ImageUpload::store($_FILES['photo'] ?? null);
    if ($imageError) {
        $v->addError('photo', $imageError);
    }
    if ($v->fails()) {
        keep_form_state($v->errors(), $_POST);
        flash('error', $v->summary());
        redirect('/admin/products.php');
    }
    Database::run('INSERT INTO products (brand_id, name, description, image_id) VALUES (?, ?, ?, ?)', [$c['brand_id'], $c['name'], $c['description'], $imageId]);
    $id = (int) Database::pdo()->lastInsertId();
    flash('success', "\"{$c['name']}\" created. Now add its pack sizes and prices.");
    redirect('/admin/product-edit.php', ['id' => $id]);
}

// --- Filters ---------------------------------------------------------
$q = mb_substr(Validator::cleanLine($_GET['q'] ?? ''), 0, 60);
$brand = ($_GET['brand'] ?? '') !== '' ? input_id($_GET, 'brand') : null;
$show = in_array($_GET['show'] ?? '', ['active', 'archived', 'all'], true) ? $_GET['show'] : 'active';
$where = [];
$params = [];
if ($q !== '') { $where[] = 'p.name LIKE ?'; $params[] = '%' . addcslashes($q, '%_\\') . '%'; }
if ($brand !== null) { $where[] = 'p.brand_id = ?'; $params[] = $brand; }
if ($show !== 'all') { $where[] = 'p.is_archived = ?'; $params[] = $show === 'archived' ? 1 : 0; }

$products = Database::all('SELECT p.*, b.name AS brand_name, b.color,
        (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id AND v.is_archived = 0) AS variant_count,
        (SELECT MIN(price) FROM product_variants v WHERE v.product_id = p.id AND v.is_archived = 0) AS from_price,
        (SELECT COALESCE(SUM(bt.qty_remaining),0) FROM stock_batches bt JOIN product_variants v ON v.id = bt.variant_id WHERE v.product_id = p.id AND bt.expiry_date >= CURDATE()) AS stock
    FROM products p JOIN brands b ON b.id = p.brand_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY b.name, p.name', $params);
$old = form_state()['old'];

ob_start(); ?>
<div class="page-head"><h1>Products</h1></div>

<details class="card"<?= $old ? ' open' : '' ?>>
  <summary><strong>+ Add a product</strong></summary>
  <form method="post" action="<?= h(url('/admin/products.php')) ?>" enctype="multipart/form-data" data-validate>
    <?= csrf_field() ?>
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= ImageUpload::MAX_BYTES ?>">
    <div class="row-2">
      <div class="field"><label for="brand_id">Brand</label>
        <select id="brand_id" name="brand_id" required data-label="Brand"><option value="">— Choose —</option><?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>"<?= (string) ($old['brand_id'] ?? '') === (string) $b['id'] ? ' selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select><?= error_html('brand_id') ?></div>
      <div class="field"><label for="name">Product name</label>
        <input id="name" name="name" required minlength="3" maxlength="100" data-label="Product name" value="<?= old('name') ?>"<?= invalid_attr('name') ?>><?= error_html('name') ?></div>
    </div>
    <div class="field"><label for="description">Description <span class="muted">(optional)</span></label>
      <textarea id="description" name="description" rows="3" maxlength="1000" data-label="Description"<?= invalid_attr('description') ?>><?= old('description') ?></textarea><?= error_html('description') ?></div>
    <div class="field"><label for="photo">Photo <span class="muted">(optional, JPG/PNG/WebP, max 1 MB)</span></label>
      <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" data-max-bytes="<?= ImageUpload::MAX_BYTES ?>" data-label="Photo"><?= error_html('photo') ?></div>
    <button class="btn" type="submit" data-loading-text="Saving…">Create product</button>
  </form>
</details>

<form class="card filter-bar" method="get" action="<?= h(url('/admin/products.php')) ?>" role="search">
  <div class="field"><label for="fq">Search</label><input id="fq" type="search" name="q" maxlength="60" value="<?= h($q) ?>"></div>
  <div class="field"><label for="fbrand">Brand</label><select id="fbrand" name="brand"><option value="">All</option><?php foreach ($brands as $b): ?><option value="<?= (int) $b['id'] ?>"<?= $brand === (int) $b['id'] ? ' selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="fshow">Show</label><select id="fshow" name="show"><?php foreach (['active' => 'On sale', 'archived' => 'Archived', 'all' => 'All'] as $k => $l): ?><option value="<?= $k ?>"<?= $show === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <div class="filter-actions"><button class="btn" type="submit">Filter</button><a class="btn btn-ghost" href="<?= h(url('/admin/products.php')) ?>">Clear</a></div>
</form>

<?php if (!$products): ?><p class="empty card">No products match.</p><?php else: ?>
<div class="table-wrap">
  <table class="table">
    <caption class="visually-hidden">Products</caption>
    <thead><tr><th scope="col">Product</th><th scope="col">Brand</th><th scope="col">Pack sizes</th><th scope="col">From</th><th scope="col">In stock</th><th scope="col">Status</th></tr></thead>
    <tbody>
    <?php foreach ($products as $p): ?>
      <tr>
        <td><div class="cart-product"><span class="thumb"><?= Catalog::pictureHtml($p + ['product_name' => $p['name']]) ?></span><a href="<?= h(url('/admin/product-edit.php', ['id' => $p['id']])) ?>"><?= h($p['name']) ?></a></div></td>
        <td><?= h($p['brand_name']) ?></td>
        <td><?= (int) $p['variant_count'] ?></td>
        <td><?= $p['from_price'] !== null ? h(money($p['from_price'])) : '—' ?></td>
        <td><?= (int) $p['stock'] ?> packs</td>
        <td><?= $p['is_archived'] ? '<span class="badge badge-cancelled">Archived</span>' : '<span class="badge badge-completed">On sale</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php render_page('admin_layout', 'Products', (string) ob_get_clean());
