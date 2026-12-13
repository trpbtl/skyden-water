<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Phone / WhatsApp / walk-in order typed in by the owner.
 * Replaces "write it on paper, then type a WhatsApp message": she enters the
 * order once, stock is taken, and the confirmation message is written for her.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('orders');

const ROWS = 6;
$variantOptions = Inventory::variantOptions();
$shops = Catalog::shops();
$sources = ['phone' => 'Phone call', 'whatsapp' => 'WhatsApp', 'walk_in' => 'Walk-in'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    if (!Csrf::spendOnce('admin_order', $_POST['once'] ?? null)) {
        flash('warning', 'That order was already saved. Check the orders list.');
        redirect('/admin/orders.php');
    }
    $v = (new Validator($_POST))
        ->personName('customer_name', 'Customer name')
        ->phone('customer_phone')
        ->oneOf('source', 'order source', array_keys($sources))
        ->oneOf('shop_id', 'shop', array_column($shops, 'id'))
        ->oneOf('delivery_method', 'delivery option', array_keys(OrderService::DELIVERY_METHODS))
        ->multiline('notes', 'Notes', 2, 500, false);
    $method = $v->clean()['delivery_method'];
    $v->multiline('delivery_address', 'Delivery address', 8, 255, $method !== null && $method !== 'pickup')
      ->money('delivery_fee', 'Delivery fee', 0, 1000, $method !== null && $method !== 'pickup');

    // Item rows: skip empty rows, check the rest, add up repeated packs.
    $wanted = [];
    $variantIds = (array) ($_POST['variant_id'] ?? []);
    $qtys = (array) ($_POST['qty'] ?? []);
    for ($i = 0; $i < ROWS; $i++) {
        $vid = Validator::cleanLine($variantIds[$i] ?? '');
        $qraw = Validator::cleanLine($qtys[$i] ?? '');
        if ($vid === '' && $qraw === '') {
            continue;
        }
        if (!array_key_exists((int) $vid, $variantOptions) || !ctype_digit($vid)) {
            $v->addError("item_$i", 'Choose a pack for this row.');
            continue;
        }
        if (!preg_match('/^\d{1,3}$/', $qraw) || (int) $qraw < 1 || (int) $qraw > Cart::MAX_QTY) {
            $v->addError("item_$i", 'Quantity must be a whole number from 1 to ' . Cart::MAX_QTY . '.');
            continue;
        }
        $wanted[(int) $vid] = ($wanted[(int) $vid] ?? 0) + (int) $qraw;
    }
    if (!$wanted && !array_filter(array_keys($v->errors()), fn ($k) => str_starts_with($k, 'item_'))) {
        $v->addError('item_0', 'Add at least one pack.');
    }

    // Build cart-style lines with current prices.
    $items = [];
    foreach ($wanted as $vid => $qty) {
        $row = Database::one('SELECT v.id AS variant_id, v.bottle_ml, v.pack_qty, v.price, p.name AS product_name FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ?', [$vid]);
        $row['qty'] = min($qty, Cart::MAX_QTY);
        $row['label'] = pack_label((int) $row['bottle_ml'], (int) $row['pack_qty']);
        $row['line_total'] = round($row['qty'] * (float) $row['price'], 2);
        $items[] = $row;
    }
    $c = $v->clean();
    if (!$v->fails() && ($short = OrderService::shortages($items, (int) $c['shop_id']))) {
        $v->addError('shop_id', 'Not enough stock at this shop: ' . implode(' ', $short));
    }
    if ($v->fails()) {
        keep_form_state($v->errors(), $_POST);
        flash('error', $v->summary());
        redirect('/admin/new-order.php');
    }

    try {
        $order = OrderService::place([
            'user_id' => null, 'customer_name' => $c['customer_name'], 'customer_phone' => $c['customer_phone'],
            'shop_id' => (int) $c['shop_id'], 'delivery_method' => $c['delivery_method'],
            'delivery_address' => $c['delivery_method'] === 'pickup' ? null : $c['delivery_address'],
            'delivery_fee' => $c['delivery_method'] === 'pickup' ? 0.0 : (float) $c['delivery_fee'],
            'payment_method' => 'cash', 'source' => $c['source'], 'notes' => $c['notes'],
        ], $items);
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
        redirect('/admin/new-order.php');
    }
    flash('success', 'Order ' . $order['order_no'] . ' saved and stock updated. Confirm it below, then send the WhatsApp message.');
    redirect('/admin/order.php', ['id' => $order['id']]);
}

$old = form_state()['old'];
ob_start(); ?>
<div class="page-head">
  <h1>New phone order</h1>
  <p class="muted">For orders that come by phone call, WhatsApp or walk-in. Payment is cash / MoMo on pickup or delivery.</p>
</div>
<form class="card" method="post" action="<?= h(url('/admin/new-order.php')) ?>" data-validate>
  <?= csrf_field() ?>
  <input type="hidden" name="once" value="<?= h(Csrf::onceToken('admin_order')) ?>">
  <div class="row-3">
    <div class="field"><label for="customer_name">Customer name</label>
      <input id="customer_name" name="customer_name" required minlength="2" maxlength="80" data-label="Customer name" data-rule="name" value="<?= old('customer_name') ?>"<?= invalid_attr('customer_name') ?>><?= error_html('customer_name') ?></div>
    <div class="field"><label for="customer_phone">Phone (WhatsApp)</label>
      <input id="customer_phone" name="customer_phone" type="tel" required maxlength="16" data-label="Phone number" data-rule="phone" placeholder="024 123 4567" value="<?= old('customer_phone') ?>"<?= invalid_attr('customer_phone') ?>><?= error_html('customer_phone') ?></div>
    <div class="field"><label for="source">Came in by</label>
      <select id="source" name="source" required><?php foreach ($sources as $k => $label): ?><option value="<?= h($k) ?>"<?= ($old['source'] ?? 'phone') === $k ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select><?= error_html('source') ?></div>
  </div>

  <fieldset class="field">
    <legend>Packs</legend>
    <?php for ($i = 0; $i < ROWS; $i++): ?>
      <div class="item-row">
        <label class="visually-hidden" for="variant_<?= $i ?>">Pack <?= $i + 1 ?></label>
        <select id="variant_<?= $i ?>" name="variant_id[]"<?= $i === 0 ? ' required data-label="Pack"' : '' ?>>
          <option value="">— Choose a pack —</option>
          <?php foreach ($variantOptions as $vid => $label): ?><option value="<?= (int) $vid ?>"<?= (string) ($old['variant_id'][$i] ?? '') === (string) $vid ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
        </select>
        <label class="visually-hidden" for="qty_<?= $i ?>">Quantity <?= $i + 1 ?></label>
        <input id="qty_<?= $i ?>" class="qty-input" name="qty[]" type="number" min="1" max="<?= Cart::MAX_QTY ?>" step="1" inputmode="numeric" placeholder="Qty"<?= $i === 0 ? ' required data-label="Quantity"' : ' data-label="Quantity"' ?>
               value="<?= h(is_scalar($old['qty'][$i] ?? null) ? $old['qty'][$i] : '') ?>">
        <?= error_html("item_$i") ?>
      </div>
    <?php endfor; ?>
  </fieldset>

  <div class="row-3">
    <div class="field"><label for="shop_id">Shop</label>
      <select id="shop_id" name="shop_id" required data-label="Shop"><?php foreach ($shops as $s): ?><option value="<?= (int) $s['id'] ?>"<?= (string) ($old['shop_id'] ?? '') === (string) $s['id'] ? ' selected' : '' ?>><?= h($s['name'] . ' · ' . $s['area']) ?></option><?php endforeach; ?></select><?= error_html('shop_id') ?></div>
    <div class="field"><label for="delivery_method">Delivery</label>
      <select id="delivery_method" name="delivery_method" required data-delivery-select><?php foreach (OrderService::DELIVERY_METHODS as $k => $label): ?><option value="<?= h($k) ?>"<?= ($old['delivery_method'] ?? 'pickup') === $k ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select><?= error_html('delivery_method') ?></div>
    <div class="field" data-address-field><label for="delivery_address">Delivery address</label>
      <textarea id="delivery_address" name="delivery_address" rows="2" maxlength="255" data-label="Delivery address" data-required-unless-pickup<?= invalid_attr('delivery_address') ?>><?= old('delivery_address') ?></textarea><?= error_html('delivery_address') ?></div>
    <div class="field" data-address-field><label for="delivery_fee">Delivery fee (GH₵)</label>
      <input id="delivery_fee" name="delivery_fee" type="number" min="0" max="1000" step="0.01" inputmode="decimal" data-label="Delivery fee" data-required-unless-pickup value="<?= old('delivery_fee') ?>"<?= invalid_attr('delivery_fee') ?>>
      <p class="hint">What you agreed on the phone (tricycle: <?= h(money(Settings::get('tricycle_base_fee'))) ?> + <?= h(money(Settings::get('tricycle_per_km'))) ?>/km).</p><?= error_html('delivery_fee') ?></div>
  </div>
  <div class="field"><label for="notes">Notes <span class="muted">(optional)</span></label>
    <textarea id="notes" name="notes" rows="2" maxlength="500" data-label="Notes"<?= invalid_attr('notes') ?>><?= old('notes') ?></textarea><?= error_html('notes') ?></div>
  <button class="btn btn-large" type="submit" data-loading-text="Saving order…">Save order</button>
</form>
<?php render_page('admin_layout', 'Phone order', (string) ob_get_clean());
