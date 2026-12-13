<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Order tracking page. Visible to:
 *  - the customer who placed it (logged in),
 *  - the owner (admin),
 *  - anyone holding the signed tracking link sent on WhatsApp (?no=...&t=...).
 */
require dirname(__DIR__) . '/src/bootstrap.php';

$no = Validator::cleanLine($_GET['no'] ?? '');
$token = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
if (!preg_match('/^SKY-\d{6}-\d{4}$/', $no)) {
    not_found('That order number is not valid.');
}
$id = Database::value('SELECT id FROM orders WHERE order_no = ?', [$no]);
$order = $id ? OrderService::find((int) $id) : null;
$user = Auth::user();
$allowed = $order !== null && (
    hash_equals(order_token($no), $token)
    || ($user && ((int) $order['user_id'] === (int) $user['id'] || Auth::can('orders')))
);
if (!$allowed) {
    if (!$user) {
        Auth::requireLogin('Log in to see your order.');
    }
    not_found('We could not find that order on your account.');
}

$steps = $order['delivery_method'] === 'pickup'
    ? ['pending', 'confirmed', 'ready_for_pickup', 'completed']
    : ['pending', 'confirmed', 'out_for_delivery', 'completed'];
$currentIndex = array_search($order['status'], $steps, true);
$isOwner = $user && (int) $order['user_id'] === (int) $user['id'];
$ownerWhatsApp = Settings::get('whatsapp_number');
$hasMap = $order['delivery_lat'] !== null && $order['shop_lat'] !== null;
if ($hasMap) {
    // Small read-only map: the shop, the delivery pin and the road between them.
    page_asset('css', 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css');
    page_asset('js', 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js');
    page_asset('js', asset('/assets/js/route-map.js'));
}

ob_start(); ?>
<section class="container section narrow-wide">
  <p><a href="<?= h(url('/account.php')) ?>">← My orders</a></p>
  <div class="page-head">
    <h1>Order <?= h($order['order_no']) ?></h1>
    <p class="muted">Placed <?= h(nice_datetime($order['created_at'])) ?> · <?= OrderService::statusBadge($order['status']) ?></p>
  </div>

  <?php if ($isOwner && $ownerWhatsApp !== '' && in_array($order['status'], ['pending', 'confirmed'], true)): ?>
    <div class="whatsapp-send">
      <div>
        <p class="eyebrow">Send it to us</p>
        <p>Tap the button: WhatsApp opens with your order already typed. Just press send.<?= $order['owner_notified'] ? ' (We have also received it automatically.)' : '' ?></p>
      </div>
      <a class="btn btn-whatsapp btn-large" href="<?= h(WhatsApp::link($ownerWhatsApp, WhatsApp::newOrderMessage($order) . "
Track: " . tracking_url($order['order_no']))) ?>" target="_blank" rel="noopener">Send my order on WhatsApp</a>
    </div>
  <?php endif; ?>

  <?php if ($order['status'] === 'cancelled'): ?>
    <p class="notice notice-warning">This order was cancelled. Contact us on WhatsApp if you have questions.</p>
  <?php else: ?>
    <ol class="progress" aria-label="Order progress">
      <?php foreach ($steps as $i => $step): ?>
        <li class="<?= $currentIndex !== false && $i <= $currentIndex ? 'done' : '' ?><?= $i === $currentIndex ? ' current' : '' ?>"<?= $i === $currentIndex ? ' aria-current="step"' : '' ?>><?= h(OrderService::STATUSES[$step]) ?></li>
      <?php endforeach; ?>
    </ol>
    <?php if ($order['status'] === 'pending'): ?>
      <p class="notice">We will confirm this order on WhatsApp by <strong><?= h(nice_datetime($order['confirm_by'])) ?></strong>.</p>
    <?php endif; ?>
    <?php if ($order['eta_text']): ?>
      <p class="notice">Expected: <strong><?= h($order['eta_text']) ?></strong></p>
    <?php endif; ?>
  <?php endif; ?>

  <div class="row-2 order-info">
    <div class="card">
      <h2 class="h3">Delivery</h2>
      <p><?= h(OrderService::DELIVERY_METHODS[$order['delivery_method']]) ?><?= $order['distance_km'] !== null ? ' · ' . h($order['distance_km']) . ' km' : '' ?></p>
      <p class="muted">From <?= h($order['shop_name']) ?>, <?= h($order['shop_area']) ?></p>
      <?php if ($order['delivery_address']): ?><p><?= nl2br(h($order['delivery_address'])) ?></p><?php endif; ?>
      <?php if ($order['rider_name']): ?>
        <p>Rider: <?= h($order['rider_name']) ?> · <a href="tel:+<?= h($order['rider_phone']) ?>"><?= h(local_phone($order['rider_phone'])) ?></a></p>
      <?php endif; ?>
      <?php if (Delivery::isRideApp($order['delivery_method'])): ?>
        <?php if ($order['driver_name']): ?>
          <div class="driver-card">
            <img src="<?= h(url(Delivery::OPTIONS[$order['delivery_method']]['logo'])) ?>" alt="<?= h(Delivery::name($order['delivery_method'])) ?>" width="72" height="47">
            <div>
              <p class="label">Your driver</p>
              <p><strong><?= h($order['driver_name']) ?></strong><?= $order['driver_plate'] ? ' · ' . h($order['driver_plate']) : '' ?></p>
              <p><a href="tel:+<?= h($order['driver_phone']) ?>"><?= h(local_phone($order['driver_phone'])) ?></a></p>
              <?php if ($order['tracking_url']): ?><p><a href="<?= h($order['tracking_url']) ?>" target="_blank" rel="noopener noreferrer">Follow the trip live ↗</a></p><?php endif; ?>
            </div>
          </div>
        <?php elseif ($order['status'] !== 'cancelled'): ?>
          <p class="muted small">We book your <?= h(Delivery::OPTIONS[$order['delivery_method']]['short']) ?> driver when the order is packed. Their name, number and trip link will appear here.</p>
        <?php endif; ?>
      <?php endif; ?>
    </div>
    <div class="card">
      <h2 class="h3">Payment</h2>
      <p><?= $order['payment_method'] === 'paystack' ? 'Online (Paystack)' : 'Cash / MoMo on ' . ($order['delivery_method'] === 'pickup' ? 'pickup' : 'delivery') ?></p>
      <p><span class="badge badge-pay-<?= h($order['payment_status']) ?>"><?= h(ucfirst($order['payment_status'])) ?></span></p>
      <?php if ($isOwner && $order['payment_method'] === 'paystack' && $order['payment_status'] !== 'paid' && $order['status'] !== 'cancelled' && Paystack::isConfigured()): ?>
        <form action="<?= h(url('/pay-retry.php')) ?>" method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
          <button class="btn" type="submit" data-loading-text="Opening Paystack…">Pay <?= h(money($order['total'])) ?> now</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($hasMap): ?>
    <div class="map-frame map-small">
      <div class="delivery-map" data-route-map role="img" aria-label="Map from <?= h($order['shop_name']) ?> to the delivery spot"
           data-from="<?= h($order['shop_lat'] . ',' . $order['shop_lng']) ?>" data-to="<?= h($order['delivery_lat'] . ',' . $order['delivery_lng']) ?>"
           data-from-label="<?= h($order['shop_name']) ?>"></div>
    </div>
  <?php endif; ?>

  <div class="table-wrap card">
    <table class="table">
      <caption class="visually-hidden">Items in this order</caption>
      <thead><tr><th scope="col">Item</th><th scope="col" class="num">Qty</th><th scope="col" class="num">Price</th><th scope="col" class="num">Total</th></tr></thead>
      <tbody>
        <?php foreach ($order['items'] as $item): ?>
          <tr><td><?= h($item['product_name']) ?> <span class="muted small">(<?= h($item['variant_label']) ?>)</span></td><td class="num"><?= (int) $item['qty'] ?></td><td class="num"><?= h(money($item['unit_price'])) ?></td><td class="num"><?= h(money($item['line_total'])) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr><th scope="row" colspan="3">Subtotal</th><td class="num"><?= h(money($order['subtotal'])) ?></td></tr>
        <tr><th scope="row" colspan="3">Delivery</th><td class="num"><?= h(money($order['delivery_fee'])) ?></td></tr>
        <tr><th scope="row" colspan="3">Total</th><td class="num"><strong><?= h(money($order['total'])) ?></strong></td></tr>
      </tfoot>
    </table>
  </div>
</section>
<?php render_page('layout', 'Order ' . $order['order_no'], (string) ob_get_clean());
