<?php
/**
 * Stock: levels per shop, receive new stock (with expiry date), and the batch
 * list where expired or damaged packs are written off.
 *
 * Deleting a batch is only allowed if no order has taken packs from it
 * (e.g. it was entered by mistake). Otherwise the owner adjusts the count,
 * so order history stays correct.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requireAdmin();

$variantOptions = Inventory::variantOptions();
$shops = Catalog::shops(false);
$shopIds = array_column($shops, 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = $_POST['action'] ?? '';

    if ($action === 'receive') {
        $today = date('Y-m-d');
        $v = (new Validator($_POST))
            ->oneOf('variant_id', 'pack', array_keys($variantOptions))
            ->oneOf('shop_id', 'shop', $shopIds)
            ->integer('qty', 'Number of packs', 1, 10000)
            ->money('cost_price', 'Cost per pack', 0.01, 100000, false)
            ->date('received_on', 'Date received', date('Y-m-d', strtotime('-60 days')), $today)
            ->date('expiry_date', 'Expiry date', date('Y-m-d', strtotime('+1 day')), date('Y-m-d', strtotime('+3 years')))
            ->text('note', 'Note', 2, 200, false);
        if ($v->fails()) {
            keep_form_state($v->errors(), $_POST);
            flash('error', $v->summary());
            redirect('/admin/stock.php');
        }
        $d = $v->clean();
        Inventory::receive($d);
        flash('success', "Added {$d['qty']} packs of {$variantOptions[$d['variant_id']]} to stock.");
        redirect('/admin/stock.php');
    }

    $batchId = input_id($_POST, 'batch_id');
    $batch = $batchId ? Database::one('SELECT * FROM stock_batches WHERE id = ?', [$batchId]) : null;
    if ($batch === null) {
        flash('error', 'That batch no longer exists.');
        redirect('/admin/stock.php', ['view' => 'batches']);
    }

    if ($action === 'adjust') {
        $v = (new Validator($_POST))->integer('qty_remaining', 'Packs left', 0, (int) $batch['qty_received']);
        if ($v->fails()) {
            flash('error', 'Batch #' . $batch['id'] . ': ' . $v->errors()['qty_remaining']);
        } else {
            $new = $v->clean()['qty_remaining'];
            Database::run('UPDATE stock_batches SET qty_remaining = ? WHERE id = ?', [$new, $batch['id']]);
            $diff = (int) $batch['qty_remaining'] - $new;
            flash('success', $diff > 0 ? "Wrote off $diff packs from batch #{$batch['id']}." : ($diff < 0 ? 'Added ' . -$diff . " packs back to batch #{$batch['id']}." : 'No change.'));
        }
        redirect('/admin/stock.php', ['view' => 'batches']);
    }

    if ($action === 'delete') {
        $used = (int) Database::value('SELECT COUNT(*) FROM order_stock_moves WHERE batch_id = ?', [$batch['id']]);
        if ($used > 0 || (int) $batch['qty_remaining'] !== (int) $batch['qty_received']) {
            flash('error', "Batch #{$batch['id']} has already been sold from, so it can't be deleted (that would break order history). Set its packs left to 0 instead.");
        } else {
            Database::run('DELETE FROM stock_batches WHERE id = ?', [$batch['id']]);
            flash('success', "Batch #{$batch['id']} deleted.");
        }
        redirect('/admin/stock.php', ['view' => 'batches']);
    }

    flash('error', 'Unknown stock action.');
    redirect('/admin/stock.php');
}

$view = in_array($_GET['view'] ?? '', ['levels', 'batches', 'expiring'], true) ? $_GET['view'] : 'levels';
$levels = Inventory::levels();
$warnDays = (int) Settings::get('expiry_warning_days');
$batches = $view === 'expiring'
    ? Inventory::expiring($warnDays)
    : Database::all('SELECT bt.*, s.name AS shop_name, p.name AS product_name, v.bottle_ml, v.pack_qty, DATEDIFF(bt.expiry_date, CURDATE()) AS days_left
        FROM stock_batches bt JOIN shops s ON s.id = bt.shop_id JOIN product_variants v ON v.id = bt.variant_id JOIN products p ON p.id = v.product_id
        ORDER BY bt.qty_remaining = 0, bt.expiry_date LIMIT 300');
$old = form_state()['old'];

ob_start(); ?>
<div class="page-head"><h1>Stock</h1><p class="muted">Expired packs are never sold online. Orders take packs from the batch that expires first.</p></div>

<details class="card restock"<?= $old ? ' open' : '' ?>>
  <summary><strong>+ Receive new stock</strong></summary>
  <form method="post" action="<?= h(url('/admin/stock.php')) ?>" data-validate>
    <?= csrf_field() ?><input type="hidden" name="action" value="receive">
    <div class="row-3">
      <div class="field"><label for="variant_id">Pack</label>
        <select id="variant_id" name="variant_id" required data-label="Pack"><option value="">— Choose —</option><?php foreach ($variantOptions as $id => $label): ?><option value="<?= (int) $id ?>"<?= (string) ($old['variant_id'] ?? '') === (string) $id ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select><?= error_html('variant_id') ?></div>
      <div class="field"><label for="shop_id">Shop</label>
        <select id="shop_id" name="shop_id" required data-label="Shop"><option value="">— Choose —</option><?php foreach ($shops as $s): ?><option value="<?= (int) $s['id'] ?>"<?= (string) ($old['shop_id'] ?? '') === (string) $s['id'] ? ' selected' : '' ?>><?= h($s['name']) ?><?= $s['is_active'] ? '' : ' (closed)' ?></option><?php endforeach; ?></select><?= error_html('shop_id') ?></div>
      <div class="field"><label for="qty">Number of packs</label>
        <input id="qty" name="qty" type="number" min="1" max="10000" step="1" required inputmode="numeric" data-label="Number of packs" value="<?= old('qty') ?>"<?= invalid_attr('qty') ?>><?= error_html('qty') ?></div>
      <div class="field"><label for="expiry_date">Expiry date</label>
        <input id="expiry_date" name="expiry_date" type="date" required min="<?= date('Y-m-d', strtotime('+1 day')) ?>" max="<?= date('Y-m-d', strtotime('+3 years')) ?>" data-label="Expiry date" value="<?= old('expiry_date', date('Y-m-d', strtotime('+1 year'))) ?>"<?= invalid_attr('expiry_date') ?>>
        <p class="hint">Water usually lasts 1 year. Check the date on the pack.</p><?= error_html('expiry_date') ?></div>
      <div class="field"><label for="received_on">Date received</label>
        <input id="received_on" name="received_on" type="date" required max="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d', strtotime('-60 days')) ?>" data-label="Date received" value="<?= old('received_on', date('Y-m-d')) ?>"<?= invalid_attr('received_on') ?>><?= error_html('received_on') ?></div>
      <div class="field"><label for="cost_price">Cost per pack (GH₵) <span class="muted">(optional)</span></label>
        <input id="cost_price" name="cost_price" type="number" min="0.01" max="100000" step="0.01" inputmode="decimal" data-label="Cost per pack" value="<?= old('cost_price') ?>"<?= invalid_attr('cost_price') ?>><?= error_html('cost_price') ?></div>
    </div>
    <div class="field"><label for="note">Note <span class="muted">(optional)</span></label>
      <input id="note" name="note" maxlength="200" data-label="Note" value="<?= old('note') ?>"<?= invalid_attr('note') ?>><?= error_html('note') ?></div>
    <button class="btn" type="submit" data-loading-text="Adding…">Add to stock</button>
  </form>
</details>

<nav class="tabs" aria-label="Stock views">
  <a href="<?= h(url('/admin/stock.php')) ?>"<?= $view === 'levels' ? ' aria-current="page"' : '' ?>>Levels</a>
  <a href="<?= h(url('/admin/stock.php', ['view' => 'batches'])) ?>"<?= $view === 'batches' ? ' aria-current="page"' : '' ?>>All batches</a>
  <a href="<?= h(url('/admin/stock.php', ['view' => 'expiring'])) ?>"<?= $view === 'expiring' ? ' aria-current="page"' : '' ?>>Expiring / expired</a>
</nav>

<?php if ($view === 'levels'): ?>
  <div class="table-wrap">
    <table class="table">
      <caption class="visually-hidden">Packs in stock per shop</caption>
      <thead><tr><th scope="col">Pack</th><?php foreach ($shops as $s): ?><th scope="col" class="num"><?= h($s['name']) ?></th><?php endforeach; ?><th scope="col" class="num">Total</th><th scope="col">Status</th></tr></thead>
      <tbody>
      <?php foreach ($levels as $v): ?>
        <tr>
          <td><?= h($v['product_name']) ?> <span class="muted small">(<?= h($v['label']) ?>)</span></td>
          <?php foreach ($shops as $s): ?><td class="num"><?= (int) ($v['by_shop'][$s['id']] ?? 0) ?></td><?php endforeach; ?>
          <td class="num"><strong><?= $v['total'] ?></strong></td>
          <td><?= $v['total'] === 0 ? '<span class="badge badge-cancelled">Out</span>' : ($v['total'] <= $v['low_stock_threshold'] ? '<span class="badge badge-pending">Low</span>' : '<span class="badge badge-completed">OK</span>') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php else: ?>
  <?php if (!$batches): ?><p class="empty card">No batches to show.</p><?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <caption class="visually-hidden">Stock batches</caption>
      <thead><tr><th scope="col">#</th><th scope="col">Pack</th><th scope="col">Shop</th><th scope="col">Received</th><th scope="col">Expires</th><th scope="col">Packs left</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
      <tbody>
      <?php foreach ($batches as $b): $days = (int) $b['days_left']; ?>
        <tr>
          <td><?= (int) $b['id'] ?></td>
          <td><?= h($b['product_name']) ?> <span class="muted small">(<?= h(pack_label((int) $b['bottle_ml'], (int) $b['pack_qty'])) ?>)</span><?= $b['note'] ? '<br><span class="muted small">' . h($b['note']) . '</span>' : '' ?></td>
          <td><?= h($b['shop_name']) ?></td>
          <td><?= h(nice_date($b['received_on'])) ?><br><span class="muted small"><?= (int) $b['qty_received'] ?> packs</span></td>
          <td class="<?= $days < 0 ? 'danger' : ($days <= $warnDays ? 'warning' : '') ?>"><?= h(nice_date($b['expiry_date'])) ?><br><span class="small"><?= $days < 0 ? 'Expired' : "$days days left" ?></span></td>
          <td>
            <form class="inline-form adjust-form" method="post" action="<?= h(url('/admin/stock.php')) ?>" data-validate>
              <?= csrf_field() ?><input type="hidden" name="action" value="adjust"><input type="hidden" name="batch_id" value="<?= (int) $b['id'] ?>">
              <label class="visually-hidden" for="left-<?= (int) $b['id'] ?>">Packs left in batch <?= (int) $b['id'] ?></label>
              <input id="left-<?= (int) $b['id'] ?>" class="qty-input" type="number" name="qty_remaining" min="0" max="<?= (int) $b['qty_received'] ?>" step="1" required value="<?= (int) $b['qty_remaining'] ?>" data-label="Packs left">
              <button class="btn btn-small btn-ghost" type="submit">Save</button>
            </form>
          </td>
          <td>
            <form method="post" action="<?= h(url('/admin/stock.php')) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="batch_id" value="<?= (int) $b['id'] ?>">
              <button class="link-btn danger" type="submit" data-confirm="Delete batch #<?= (int) $b['id'] ?>? Only do this if it was entered by mistake.">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
<?php endif; ?>
<?php render_page('admin_layout', 'Stock', (string) ob_get_clean());
