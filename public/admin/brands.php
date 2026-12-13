<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Brands (the store's categories): add, rename, recolour, delete.
 *
 * Deleting a brand that still has products: the owner must choose another
 * brand to move those products to. They are moved and the brand is deleted in
 * one transaction, so no product is ever left without a brand. The database
 * also blocks it (ON DELETE RESTRICT) as a second line of defence.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('catalog');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = $_POST['action'] ?? '';
    $id = input_id($_POST, 'brand_id');
    $brand = $id ? Database::one('SELECT * FROM brands WHERE id = ?', [$id]) : null;

    if ($action === 'create' || $action === 'update') {
        if ($action === 'update' && $brand === null) {
            flash('error', 'That brand no longer exists.');
            redirect('/admin/brands.php');
        }
        $prefix = $action === 'update' ? 'b' . $brand['id'] . '_' : '';
        $v = (new Validator([
            $prefix . 'name' => $_POST['name'] ?? '', $prefix . 'description' => $_POST['description'] ?? '', $prefix . 'color' => $_POST['color'] ?? '',
        ]))->text($prefix . 'name', 'Brand name', 2, 50)->text($prefix . 'description', 'Description', 5, 255, false)->color($prefix . 'color', 'Colour');
        $c = $v->clean();
        if (!$v->fails() && Database::value('SELECT 1 FROM brands WHERE name = ? AND id <> ?', [$c[$prefix . 'name'], $brand['id'] ?? 0])) {
            $v->addError($prefix . 'name', 'A brand with this name already exists.');
        }
        if ($v->fails()) {
            keep_form_state($v->errors(), $action === 'create' ? $_POST : []);
            flash('error', $v->summary());
            redirect('/admin/brands.php');
        }
        if ($action === 'create') {
            Database::run('INSERT INTO brands (name, description, color) VALUES (?, ?, ?)', [$c['name'], $c['description'], $c['color']]);
            flash('success', "Brand \"{$c['name']}\" added.");
        } else {
            Database::run('UPDATE brands SET name = ?, description = ?, color = ? WHERE id = ?', [$c[$prefix . 'name'], $c[$prefix . 'description'], $c[$prefix . 'color'], $brand['id']]);
            flash('success', 'Brand saved.');
        }
        redirect('/admin/brands.php');
    }

    if ($action === 'delete') {
        if ($brand === null) {
            flash('error', 'That brand no longer exists.');
            redirect('/admin/brands.php');
        }
        $count = (int) Database::value('SELECT COUNT(*) FROM products WHERE brand_id = ?', [$brand['id']]);
        $moveTo = ($_POST['move_to'] ?? '') !== '' ? input_id($_POST, 'move_to') : null;
        if ($count > 0) {
            if ($moveTo === null || $moveTo === (int) $brand['id'] || !Database::value('SELECT 1 FROM brands WHERE id = ?', [$moveTo])) {
                flash('error', "\"{$brand['name']}\" still has $count products. Choose another brand to move them to before deleting.");
                redirect('/admin/brands.php');
            }
            Database::transaction(function () use ($brand, $moveTo) {
                Database::run('UPDATE products SET brand_id = ? WHERE brand_id = ?', [$moveTo, $brand['id']]);
                Database::run('DELETE FROM brands WHERE id = ?', [$brand['id']]);
            });
            $target = Database::value('SELECT name FROM brands WHERE id = ?', [$moveTo]);
            flash('success', "Moved $count products to \"$target\" and deleted \"{$brand['name']}\".");
        } else {
            Database::run('DELETE FROM brands WHERE id = ?', [$brand['id']]);
            flash('success', "Brand \"{$brand['name']}\" deleted.");
        }
        redirect('/admin/brands.php');
    }

    flash('error', 'Unknown action.');
    redirect('/admin/brands.php');
}

$brands = Database::all('SELECT b.*, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id) AS product_count FROM brands b ORDER BY b.name');

ob_start(); ?>
<div class="page-head"><h1>Brands</h1><p class="muted">Brands are the categories customers filter by.</p></div>

<section class="card">
  <h2 class="h3">Add a brand</h2>
  <form class="row-4" method="post" action="<?= h(url('/admin/brands.php')) ?>" data-validate>
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="field"><label for="name">Name</label><input id="name" name="name" required minlength="2" maxlength="50" data-label="Brand name" value="<?= old('name') ?>"<?= invalid_attr('name') ?>><?= error_html('name') ?></div>
    <div class="field"><label for="description">Description <span class="muted">(optional)</span></label><input id="description" name="description" maxlength="255" data-label="Description" value="<?= old('description') ?>"<?= invalid_attr('description') ?>><?= error_html('description') ?></div>
    <div class="field"><label for="color">Colour</label><input id="color" name="color" type="color" required value="<?= old('color', '#0e7490') ?>"><?= error_html('color') ?></div>
    <div class="field field-end"><button class="btn" type="submit" data-loading-text="Adding…">Add brand</button></div>
  </form>
</section>

<div class="table-wrap">
  <table class="table">
    <caption class="visually-hidden">Brands</caption>
    <thead><tr><th scope="col">Brand</th><th scope="col">Products</th><th scope="col">Delete</th></tr></thead>
    <tbody>
    <?php foreach ($brands as $b): $p = 'b' . $b['id'] . '_'; ?>
      <tr>
        <td>
          <form class="inline-form brand-edit" method="post" action="<?= h(url('/admin/brands.php')) ?>" data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="brand_id" value="<?= (int) $b['id'] ?>">
            <label class="visually-hidden" for="n<?= (int) $b['id'] ?>">Name</label>
            <input id="n<?= (int) $b['id'] ?>" name="name" required minlength="2" maxlength="50" value="<?= h($b['name']) ?>" data-label="Brand name">
            <label class="visually-hidden" for="d<?= (int) $b['id'] ?>">Description</label>
            <input id="d<?= (int) $b['id'] ?>" name="description" maxlength="255" value="<?= h($b['description'] ?? '') ?>" placeholder="Description" data-label="Description">
            <label class="visually-hidden" for="c<?= (int) $b['id'] ?>">Colour</label>
            <input id="c<?= (int) $b['id'] ?>" name="color" type="color" value="<?= h($b['color']) ?>">
            <button class="btn btn-small btn-ghost" type="submit">Save</button>
            <?= error_html($p . 'name') ?><?= error_html($p . 'description') ?>
          </form>
        </td>
        <td><a href="<?= h(url('/admin/products.php', ['brand' => $b['id'], 'show' => 'all'])) ?>"><?= (int) $b['product_count'] ?></a></td>
        <td>
          <form class="inline-form" method="post" action="<?= h(url('/admin/brands.php')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="brand_id" value="<?= (int) $b['id'] ?>">
            <?php if ($b['product_count'] > 0): ?>
              <label class="small" for="m<?= (int) $b['id'] ?>">Move its products to</label>
              <select id="m<?= (int) $b['id'] ?>" name="move_to" required>
                <option value="">— Choose —</option>
                <?php foreach ($brands as $other): if ($other['id'] === $b['id']) { continue; } ?><option value="<?= (int) $other['id'] ?>"><?= h($other['name']) ?></option><?php endforeach; ?>
              </select>
            <?php endif; ?>
            <button class="link-btn danger" type="submit" data-confirm="Delete the brand &quot;<?= h($b['name']) ?>&quot;<?= $b['product_count'] ? ' and move its ' . (int) $b['product_count'] . ' products' : '' ?>?">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php render_page('admin_layout', 'Brands', (string) ob_get_clean());
