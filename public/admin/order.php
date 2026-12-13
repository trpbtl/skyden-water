<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * One order, for the owner:
 *  - confirm it with an expected time, then send the ready-made WhatsApp message,
 *  - assign a tricycle rider (and send them the job with Google Maps directions), or
 *    book a Bolt / Yango / Uber driver in the app and save their details for the customer,
 *  - move it along (ready / on the way / completed) or cancel it (stock goes back),
 *  - record cash payment.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('orders');

$id = input_id($_GET, 'id') ?? input_id($_POST, 'id');
$order = $id ? OrderService::find($id) : null;
if ($order === null) {
    flash('error', 'That order does not exist.');
    redirect('/admin/orders.php');
}
$riders = Database::all('SELECT * FROM riders WHERE is_active = 1 ORDER BY name');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = $_POST['action'] ?? '';
    $back = ['id' => $order['id']];

    if ($action === 'confirm') {
        $v = (new Validator($_POST))->text('eta_text', 'Expected time', 3, 100);
        if ($v->fails()) {
            keep_form_state($v->errors(), $_POST);
            flash('error', $v->summary());
            redirect('/admin/order.php', $back);
        }
        try {
            OrderService::changeStatus($order, 'confirmed');
            Database::run('UPDATE orders SET eta_text = ? WHERE id = ?', [$v->clean()['eta_text'], $order['id']]);
            $order = OrderService::find($order['id']);
            $sent = WhatsApp::send($order['customer_phone'], WhatsApp::confirmationMessage($order));
            flash('success', 'Order confirmed. ' . ($sent ? 'WhatsApp message sent automatically.' : 'Now tap "Send confirmation on WhatsApp" to message the customer.'));
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/admin/order.php', $back);
    }

    // Our tricycle: choose the rider.
    if ($action === 'rider' && $order['delivery_method'] === 'tricycle') {
        $v = (new Validator($_POST))
            ->oneOf('rider_id', 'rider', array_merge(['0'], array_map(fn ($r) => (string) $r['id'], $riders)))
            ->text('eta_text', 'Expected time', 3, 100, false);
        if ($v->fails()) {
            keep_form_state($v->errors(), $_POST);
            flash('error', $v->summary());
            redirect('/admin/order.php', $back);
        }
        $c = $v->clean();
        Database::run('UPDATE orders SET rider_id = ?, eta_text = COALESCE(?, eta_text) WHERE id = ?', [(int) $c['rider_id'] ?: null, $c['eta_text'], $order['id']]);
        flash('success', (int) $c['rider_id'] ? 'Rider assigned. Tap "Send job to rider" to give them the directions.' : 'Rider removed.');
        redirect('/admin/order.php', $back);
    }

    // Bolt / Yango / Uber: save the driver she booked in the app, so the customer can see them.
    if ($action === 'driver' && Delivery::isRideApp($order['delivery_method'])) {
        $v = (new Validator($_POST))
            ->personName('driver_name', 'Driver name')
            ->phone('driver_phone', 'Driver phone')
            ->text('driver_plate', 'Number plate', 2, 20, false)
            ->text('eta_text', 'Expected time', 3, 100, false);
        $url = trim((string) ($_POST['tracking_url'] ?? ''));
        if ($url !== '' && (strlen($url) > 255 || !preg_match('#^https://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false)) {
            $v->addError('tracking_url', 'The trip link must be a full https:// link copied from the ride app.');
        }
        if ($v->fails()) {
            keep_form_state($v->errors(), $_POST);
            flash('error', $v->summary());
            redirect('/admin/order.php', $back);
        }
        $c = $v->clean();
        Database::run('UPDATE orders SET driver_name = ?, driver_phone = ?, driver_plate = ?, tracking_url = ?, eta_text = COALESCE(?, eta_text) WHERE id = ?',
            [$c['driver_name'], $c['driver_phone'], $c['driver_plate'], $url === '' ? null : $url, $c['eta_text'], $order['id']]);
        flash('success', 'Driver ' . $c['driver_name'] . ' saved. The customer can see their details on the order page. Mark the order "Out for delivery" when the driver leaves.');
        redirect('/admin/order.php', $back);
    }

    if ($action === 'status') {
        $new = $_POST['status'] ?? '';
        try {
            if (!is_string($new) || !array_key_exists($new, OrderService::STATUSES)) {
                throw new RuntimeException('Please choose a valid status.');
            }
            if (($new === 'ready_for_pickup' && $order['delivery_method'] !== 'pickup') || ($new === 'out_for_delivery' && $order['delivery_method'] === 'pickup')) {
                throw new RuntimeException('That step does not match how this order is being delivered.');
            }
            if ($new === 'out_for_delivery' && !$order['rider_id'] && !$order['driver_name']) {
                throw new RuntimeException($order['delivery_method'] === 'tricycle'
                    ? 'Assign a rider before marking it on the way.'
                    : 'Save the ' . Delivery::OPTIONS[$order['delivery_method']]['short'] . ' driver\'s details before marking it on the way.');
            }
            OrderService::changeStatus($order, $new);
            $msg = 'Order marked "' . OrderService::STATUSES[$new] . '".';
            if ($new === 'cancelled') {
                $msg .= ' Its packs were put back into stock.' . ($order['payment_status'] === 'paid' ? ' It was paid online: refund the customer from your Paystack dashboard.' : '');
            }
            if ($new === 'completed' && $order['payment_method'] === 'cash' && $order['payment_status'] !== 'paid') {
                Database::run('UPDATE orders SET payment_status = "paid" WHERE id = ?', [$order['id']]);
                $msg .= ' Cash payment recorded.';
            }
            flash('success', $msg);
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/admin/order.php', $back);
    }

    if ($action === 'paid' && $order['payment_status'] !== 'paid' && $order['status'] !== 'cancelled') {
        Database::run('UPDATE orders SET payment_status = "paid" WHERE id = ?', [$order['id']]);
        flash('success', 'Payment recorded.');
        redirect('/admin/order.php', $back);
    }

    flash('error', 'That action is not available for this order.');
    redirect('/admin/order.php', $back);
}

// Only offer steps that fit how the order is fulfilled.
$next = array_values(array_filter(
    OrderService::NEXT_STATUSES[$order['status']],
    fn ($s) => !($s === 'ready_for_pickup' && $order['delivery_method'] !== 'pickup') && !($s === 'out_for_delivery' && $order['delivery_method'] === 'pickup')
));
$isRide = Delivery::isRideApp($order['delivery_method']);
$courier = Delivery::OPTIONS[$order['delivery_method']];
$hasMap = $order['delivery_lat'] !== null && $order['shop_lat'] !== null;
$shopMapUrl = $order['shop_lat'] !== null ? 'https://www.google.com/maps/search/?api=1&query=' . $order['shop_lat'] . ',' . $order['shop_lng'] : null;
$dropUrl = Delivery::directionsUrl($order['delivery_lat'], $order['delivery_lng'], $order['delivery_address']);
if ($hasMap) {
    page_asset('css', 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css');
    page_asset('js', 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js');
    page_asset('js', asset('/assets/js/route-map.js'));
}
$late = $order['status'] === 'pending' && strtotime($order['confirm_by']) < time();

ob_start(); ?>
<p><a href="<?= h(url('/admin/orders.php')) ?>">← All orders</a></p>
<div class="page-head">
  <h1>Order <?= h($order['order_no']) ?></h1>
  <p class="muted"><?= h(nice_datetime($order['created_at'])) ?> · via <?= h($order['source']) ?> · <?= OrderService::statusBadge($order['status']) ?>
    <span class="badge badge-pay-<?= h($order['payment_status']) ?>"><?= h(ucfirst($order['payment_status'])) ?></span></p>
</div>
<?php if ($late): ?><p class="notice notice-warning">You promised to confirm this by <?= h(nice_datetime($order['confirm_by'])) ?>.</p><?php endif; ?>

<div class="admin-grid">
  <section class="card">
    <h2 class="h3">Customer</h2>
    <p><strong><?= h($order['customer_name']) ?></strong><br><a href="tel:+<?= h($order['customer_phone']) ?>"><?= h(local_phone($order['customer_phone'])) ?></a></p>
    <p><?= h(OrderService::DELIVERY_METHODS[$order['delivery_method']]) ?> · from <?= h($order['shop_name']) ?><?= $order['distance_km'] !== null ? ' · ' . h($order['distance_km']) . ' km' : '' ?></p>
    <?php if ($order['delivery_address']): ?><p><?= nl2br(h($order['delivery_address'])) ?> · <a href="<?= h($dropUrl) ?>" target="_blank" rel="noopener">Directions ↗</a></p><?php endif; ?>
    <?php if ($order['notes']): ?><p class="notice">Note: <?= nl2br(h($order['notes'])) ?></p><?php endif; ?>
    <div class="button-row">
      <a class="btn btn-whatsapp" target="_blank" rel="noopener" href="<?= h(WhatsApp::link($order['customer_phone'], $order['status'] === 'pending' || $order['status'] === 'confirmed' ? WhatsApp::confirmationMessage($order) : WhatsApp::statusMessage($order))) ?>">
        <?= $order['status'] === 'pending' || $order['status'] === 'confirmed' ? 'Send confirmation on WhatsApp' : 'Send status update on WhatsApp' ?></a>
      <?php if ($order['rider_phone']): ?>
        <a class="btn btn-ghost" target="_blank" rel="noopener" href="<?= h(WhatsApp::link($order['rider_phone'], WhatsApp::riderMessage($order))) ?>">Send job to rider</a>
      <?php endif; ?>
    </div>
  </section>

  <section class="card">
    <h2 class="h3">Next step</h2>
    <?php if ($order['status'] === 'pending'): ?>
      <form method="post" action="<?= h(url('/admin/order.php')) ?>" data-validate>
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="confirm">
        <div class="field">
          <label for="eta_text">When will it be ready / delivered?</label>
          <input id="eta_text" name="eta_text" required minlength="3" maxlength="100" placeholder="e.g. Today, 4–5 PM" data-label="Expected time" value="<?= old('eta_text') ?>"<?= invalid_attr('eta_text') ?>>
          <?= error_html('eta_text') ?>
        </div>
        <button class="btn" type="submit" data-loading-text="Confirming…">Confirm order</button>
      </form>
    <?php endif; ?>
    <?php if ($next): ?>
      <form method="post" action="<?= h(url('/admin/order.php')) ?>" class="button-row status-buttons">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="status">
        <?php foreach ($next as $s): if ($s === 'confirmed') { continue; } ?>
          <button class="btn <?= $s === 'cancelled' ? 'btn-danger' : 'btn-ghost' ?> btn-small" name="status" value="<?= h($s) ?>"
            <?= $s === 'cancelled' ? 'data-confirm="Cancel this order? Its packs go back into stock."' : '' ?>>Mark: <?= h(OrderService::STATUSES[$s]) ?></button>
        <?php endforeach; ?>
      </form>
    <?php else: ?>
      <p class="muted">This order is <?= h(strtolower(OrderService::STATUSES[$order['status']])) ?>. No further steps.</p>
    <?php endif; ?>
    <?php if ($order['payment_status'] !== 'paid' && $order['status'] !== 'cancelled'): ?>
      <form method="post" action="<?= h(url('/admin/order.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="paid">
        <button class="link-btn" type="submit" data-confirm="Record that <?= h(money($order['total'])) ?> has been paid?">Record payment received (<?= h(money($order['total'])) ?>)</button>
      </form>
    <?php endif; ?>
  </section>

  <?php if ($order['delivery_method'] !== 'pickup' && !in_array($order['status'], ['completed', 'cancelled'], true)): ?>
  <section class="card">
    <h2 class="h3">Delivery · <?= h($courier['name']) ?></h2>
    <?php if ($order['delivery_method'] === 'tricycle'): ?>
      <form method="post" action="<?= h(url('/admin/order.php')) ?>" data-validate>
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="rider">
        <div class="field">
          <label for="rider_id">Rider</label>
          <select id="rider_id" name="rider_id" required data-label="Rider"<?= invalid_attr('rider_id') ?>>
            <option value="0">Not assigned yet</option>
            <?php foreach ($riders as $r): ?><option value="<?= (int) $r['id'] ?>"<?= (int) $order['rider_id'] === (int) $r['id'] ? ' selected' : '' ?>><?= h($r['name']) ?> (<?= h($r['vehicle']) ?>)</option><?php endforeach; ?>
          </select>
          <?= error_html('rider_id') ?>
        </div>
        <div class="field">
          <label for="eta_rider">Expected time</label>
          <input id="eta_rider" name="eta_text" maxlength="100" value="<?= h($order['eta_text'] ?? '') ?>" placeholder="e.g. 30–45 minutes" data-label="Expected time">
        </div>
        <button class="btn btn-ghost" type="submit" data-loading-text="Saving…">Save rider</button>
      </form>
    <?php else: ?>
      <div class="partner-head">
        <img src="<?= h(url($courier['logo'])) ?>" alt="" width="72" height="47">
        <ol class="small">
          <li>Open <?= h($courier['short']) ?> and book a delivery.</li>
          <li>Pickup: <?= $shopMapUrl ? '<a href="' . h($shopMapUrl) . '" target="_blank" rel="noopener">' . h($order['shop_name']) . ' ↗</a>' : h($order['shop_name']) ?>. Drop-off: <a href="<?= h($dropUrl) ?>" target="_blank" rel="noopener">the customer's pin ↗</a>.</li>
          <li>Save the driver below. The customer sees it at once.</li>
        </ol>
      </div>
      <p><a class="btn btn-ghost btn-small" href="<?= h($courier['app']) ?>" target="_blank" rel="noopener noreferrer">Open <?= h($courier['short']) ?> ↗</a></p>
      <form method="post" action="<?= h(url('/admin/order.php')) ?>" data-validate>
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="action" value="driver">
        <div class="row-2">
          <div class="field">
            <label for="driver_name">Driver name</label>
            <input id="driver_name" name="driver_name" required minlength="2" maxlength="80" data-label="Driver name" data-rule="name" value="<?= old('driver_name', $order['driver_name'] ?? '') ?>"<?= invalid_attr('driver_name') ?>>
            <?= error_html('driver_name') ?>
          </div>
          <div class="field">
            <label for="driver_phone">Driver phone</label>
            <input id="driver_phone" name="driver_phone" type="tel" required maxlength="16" data-label="Driver phone" data-rule="phone"
                   pattern="\s*(\+?233|0)[\s\-]*[2-5]\d([\s\-]*\d){7}\s*" value="<?= old('driver_phone', $order['driver_phone'] ? local_phone($order['driver_phone']) : '') ?>"<?= invalid_attr('driver_phone') ?>>
            <?= error_html('driver_phone') ?>
          </div>
          <div class="field">
            <label for="driver_plate">Number plate <span class="muted">(optional)</span></label>
            <input id="driver_plate" name="driver_plate" maxlength="20" data-label="Number plate" value="<?= old('driver_plate', $order['driver_plate'] ?? '') ?>"<?= invalid_attr('driver_plate') ?>>
            <?= error_html('driver_plate') ?>
          </div>
          <div class="field">
            <label for="eta_driver">Expected time <span class="muted">(optional)</span></label>
            <input id="eta_driver" name="eta_text" maxlength="100" value="<?= h($order['eta_text'] ?? '') ?>" placeholder="e.g. 25 minutes" data-label="Expected time">
          </div>
        </div>
        <div class="field">
          <label for="tracking_url">Trip link from the app <span class="muted">(optional, "Share trip status")</span></label>
          <input id="tracking_url" name="tracking_url" type="url" maxlength="255" placeholder="https://..." data-label="Trip link" value="<?= old('tracking_url', $order['tracking_url'] ?? '') ?>"<?= invalid_attr('tracking_url') ?>>
          <?= error_html('tracking_url') ?>
        </div>
        <button class="btn" type="submit" data-loading-text="Saving…">Save driver</button>
      </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($hasMap): ?>
  <section class="card span-2">
    <h2 class="h3">Route</h2>
    <div class="map-frame map-small">
      <div class="delivery-map" data-route-map role="img" aria-label="Map from <?= h($order['shop_name']) ?> to the delivery spot"
           data-from="<?= h($order['shop_lat'] . ',' . $order['shop_lng']) ?>" data-to="<?= h($order['delivery_lat'] . ',' . $order['delivery_lng']) ?>"
           data-from-label="<?= h($order['shop_name']) ?>"></div>
    </div>
  </section>
  <?php endif; ?>

  <section class="card span-2">
    <h2 class="h3">Items</h2>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th scope="col">Item</th><th scope="col" class="num">Qty</th><th scope="col" class="num">Price</th><th scope="col" class="num">Total</th></tr></thead>
        <tbody><?php foreach ($order['items'] as $i): ?><tr><td><?= h($i['product_name']) ?> <span class="muted small">(<?= h($i['variant_label']) ?>)</span></td><td class="num"><?= (int) $i['qty'] ?></td><td class="num"><?= h(money($i['unit_price'])) ?></td><td class="num"><?= h(money($i['line_total'])) ?></td></tr><?php endforeach; ?></tbody>
        <tfoot>
          <tr><th scope="row" colspan="3">Delivery</th><td class="num"><?= h(money($order['delivery_fee'])) ?></td></tr>
          <tr><th scope="row" colspan="3">Total</th><td class="num"><strong><?= h(money($order['total'])) ?></strong></td></tr>
        </tfoot>
      </table>
    </div>
    <p class="small muted">Customer tracking link: <a href="<?= h(tracking_url($order['order_no'])) ?>"><?= h(tracking_url($order['order_no'])) ?></a></p>
  </section>
</div>
<?php render_page('admin_layout', 'Order ' . $order['order_no'], (string) ob_get_clean());
