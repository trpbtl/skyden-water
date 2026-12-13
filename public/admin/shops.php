<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Shops: add, edit, close/reopen, delete.
 * A shop with stock or orders cannot be deleted (it would erase history).
 * Closing it hides it from checkout and stops its stock from being sold online.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('delivery');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = $_POST['action'] ?? '';
    $id = input_id($_POST, 'shop_id');
    $shop = $id ? Database::one('SELECT * FROM shops WHERE id = ?', [$id]) : null;
    if ($action !== 'create' && $shop === null) {
        flash('error', 'That shop no longer exists.');
        redirect('/admin/shops.php');
    }

    if ($action === 'create' || $action === 'update') {
        $v = (new Validator($_POST))
            ->text('name', 'Shop name', 2, 60)
            ->text('area', 'Area', 2, 80)
            ->multiline('address', 'Address', 8, 200)
            ->phone('phone', 'Shop phone', false);
        $c = $v->clean();
        // Map position (optional): delivery prices are measured from here.
        $lat = trim((string) ($_POST['latitude'] ?? ''));
        $lng = trim((string) ($_POST['longitude'] ?? ''));
        $c['latitude'] = $c['longitude'] = null;
        if ($lat !== '' || $lng !== '') {
            $fLat = filter_var($lat, FILTER_VALIDATE_FLOAT);
            $fLng = filter_var($lng, FILTER_VALIDATE_FLOAT);
            if ($fLat === false || $fLng === false || !Delivery::inGhana($fLat, $fLng)) {
                $v->addError('latitude', 'Enter both numbers of a spot in Ghana, e.g. 5.6689 and -0.1656 (copy them from Google Maps).');
            } else {
                $c['latitude'] = round($fLat, 6);
                $c['longitude'] = round($fLng, 6);
            }
        }
        if (!$v->fails() && Database::value('SELECT 1 FROM shops WHERE name = ? AND id <> ?', [$c['name'], $shop['id'] ?? 0])) {
            $v->addError('name', 'Another shop already has this name.');
        }
        if ($v->fails()) {
            keep_form_state($v->errors(), $_POST);
            flash('error', $v->summary());
            redirect('/admin/shops.php', $shop ? ['edit' => $shop['id']] : []);
        }
        if ($action === 'create') {
            Database::run('INSERT INTO shops (name, area, address, phone, latitude, longitude) VALUES (?, ?, ?, ?, ?, ?)', [$c['name'], $c['area'], $c['address'], $c['phone'], $c['latitude'], $c['longitude']]);
            flash('success', "Shop \"{$c['name']}\" added.");
        } else {
            Database::run('UPDATE shops SET name = ?, area = ?, address = ?, phone = ?, latitude = ?, longitude = ? WHERE id = ?', [$c['name'], $c['area'], $c['address'], $c['phone'], $c['latitude'], $c['longitude'], $shop['id']]);
            flash('success', 'Shop saved.');
        }
        redirect('/admin/shops.php');
    }

    if ($action === 'toggle') {
        $open = $shop['is_active'] ? 0 : 1;
        if (!$open && (int) Database::value('SELECT COUNT(*) FROM shops WHERE is_active = 1') <= 1) {
            flash('error', 'At least one shop must stay open, or customers cannot order.');
        } else {
            Database::run('UPDATE shops SET is_active = ? WHERE id = ?', [$open, $shop['id']]);
            flash('success', $open ? "\"{$shop['name']}\" is open again." : "\"{$shop['name']}\" is closed: it is hidden at checkout and its stock is not sold online.");
        }
        redirect('/admin/shops.php');
    }

    if ($action === 'delete') {
        $orders = (int) Database::value('SELECT COUNT(*) FROM orders WHERE shop_id = ?', [$shop['id']]);
        $batches = (int) Database::value('SELECT COUNT(*) FROM stock_batches WHERE shop_id = ?', [$shop['id']]);
        if ($orders || $batches) {
            flash('error', "Can't delete \"{$shop['name']}\": it has $orders orders and $batches stock batches. Close it instead.");
        } else {
            Database::run('DELETE FROM shops WHERE id = ?', [$shop['id']]);
            flash('success', "Shop \"{$shop['name']}\" deleted.");
        }
        redirect('/admin/shops.php');
    }

    flash('error', 'Unknown action.');
    redirect('/admin/shops.php');
}

$shops = Database::all('SELECT s.*, (SELECT COUNT(*) FROM orders WHERE shop_id = s.id) AS orders,
    (SELECT COALESCE(SUM(qty_remaining),0) FROM stock_batches WHERE shop_id = s.id AND expiry_date >= CURDATE()) AS packs FROM shops s ORDER BY s.id');
$editId = input_id($_GET, 'edit');
$editing = $editId ? Database::one('SELECT * FROM shops WHERE id = ?', [$editId]) : null;
$f = $editing ?? ['id' => null, 'name' => '', 'area' => '', 'address' => '', 'phone' => '', 'latitude' => '', 'longitude' => ''];

ob_start(); ?>
<div class="page-head"><h1>Shops</h1></div>

<div class="shop-cards">
  <?php foreach ($shops as $s): ?>
    <article class="card">
      <h2 class="h3"><?= h($s['name']) ?> <?= $s['is_active'] ? '' : '<span class="badge badge-cancelled">Closed</span>' ?></h2>
      <p class="muted"><?= h($s['area']) ?> · <?= h($s['address']) ?></p>
      <p><?= $s['phone'] ? h(local_phone($s['phone'])) . ' · ' : '' ?><?= (int) $s['packs'] ?> packs · <?= (int) $s['orders'] ?> orders</p>
      <p class="small"><?= $s['latitude'] !== null ? '<a href="' . h('https://www.google.com/maps/search/?api=1&query=' . $s['latitude'] . ',' . $s['longitude']) . '" target="_blank" rel="noopener">On the map ↗</a>' : '<span class="warning">No map position: customers cannot get delivery from this shop.</span>' ?></p>
      <form class="button-row" method="post" action="<?= h(url('/admin/shops.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="shop_id" value="<?= (int) $s['id'] ?>">
        <a class="btn btn-small btn-ghost" href="<?= h(url('/admin/shops.php', ['edit' => $s['id']])) ?>#shop-form">Edit</a>
        <button class="btn btn-small btn-ghost" name="action" value="toggle"><?= $s['is_active'] ? 'Close shop' : 'Reopen' ?></button>
        <button class="link-btn danger" name="action" value="delete" data-confirm="Delete <?= h($s['name']) ?>? Only possible if it has no orders or stock.">Delete</button>
      </form>
    </article>
  <?php endforeach; ?>
</div>

<section class="card" id="shop-form">
  <h2 class="h3"><?= $editing ? 'Edit ' . h($editing['name']) : 'Add a shop' ?></h2>
  <form method="post" action="<?= h(url('/admin/shops.php')) ?>" data-validate>
    <?= csrf_field() ?><input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
    <?php if ($editing): ?><input type="hidden" name="shop_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
    <div class="row-2">
      <div class="field"><label for="name">Shop name</label><input id="name" name="name" required minlength="2" maxlength="60" data-label="Shop name" value="<?= old('name', $f['name']) ?>"<?= invalid_attr('name') ?>><?= error_html('name') ?></div>
      <div class="field"><label for="area">Area</label><input id="area" name="area" required minlength="2" maxlength="80" data-label="Area" value="<?= old('area', $f['area']) ?>"<?= invalid_attr('area') ?>><?= error_html('area') ?></div>
      <div class="field"><label for="address">Address / directions</label><textarea id="address" name="address" rows="2" required minlength="8" maxlength="200" data-label="Address"<?= invalid_attr('address') ?>><?= old('address', $f['address']) ?></textarea><?= error_html('address') ?></div>
      <div class="field"><label for="phone">Phone <span class="muted">(optional)</span></label><input id="phone" name="phone" type="tel" maxlength="16" data-label="Shop phone" data-rule="phone-optional" value="<?= old('phone', $f['phone'] ? local_phone($f['phone']) : '') ?>"<?= invalid_attr('phone') ?>><?= error_html('phone') ?></div>
      <div class="field"><label for="latitude">Latitude <span class="muted">(map position)</span></label><input id="latitude" name="latitude" inputmode="decimal" maxlength="12" placeholder="5.6689" data-label="Latitude" value="<?= old('latitude', (string) $f['latitude']) ?>"<?= invalid_attr('latitude') ?>><?= error_html('latitude') ?></div>
      <div class="field"><label for="longitude">Longitude</label><input id="longitude" name="longitude" inputmode="decimal" maxlength="12" placeholder="-0.1656" data-label="Longitude" value="<?= old('longitude', (string) $f['longitude']) ?>"<?= invalid_attr('longitude') ?>><p class="hint">In Google Maps, long-press the shop and copy the two numbers.</p></div>
    </div>
    <button class="btn" type="submit" data-loading-text="Saving…"><?= $editing ? 'Save shop' : 'Add shop' ?></button>
    <?php if ($editing): ?><a class="btn btn-ghost" href="<?= h(url('/admin/shops.php')) ?>">Cancel</a><?php endif; ?>
  </form>
</section>
<?php render_page('admin_layout', 'Shops', (string) ob_get_clean());
