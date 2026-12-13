<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Checkout: choose the shop, how it is delivered (map + Bolt / Yango / Uber / our tricycle), and payment.
 *  - Must be logged in (the cart is kept through login / registration).
 *  - A single-use token stops double orders from double clicks or refreshes.
 *  - The delivery fee is worked out again here from the shop and the customer's pin;
 *    the price shown by the map in the browser is never trusted.
 *  - With JavaScript off there is no map: the typed address is looked up on the map instead,
 *    and the customer is shown the distance and fee before the order is placed.
 *  - Stock is checked again inside the order transaction.
 *  - Paystack orders go to Paystack's page; cash orders are done straight away.
 */
require dirname(__DIR__) . '/src/bootstrap.php';

$user = Auth::requireLogin('Log in or create an account to check out. Your cart is saved.');
$items = Cart::items($removed);
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$items && !$isPost) {
    flash('info', 'Your cart is empty. Add some packs first.');
    redirect('/shop.php');
}

$shops = Catalog::shops();
$shopsById = array_column($shops, null, 'id');
$canFill = OrderService::shopsThatCanFill($items);
$paymentMethods = ['cash' => 'Cash or MoMo on pickup / delivery'];
if (Paystack::isConfigured()) {
    $paymentMethods = ['paystack' => 'Pay now with Mobile Money or card (Paystack)'] + $paymentMethods;
}

if ($isPost) {
    Csrf::check();
    if (!Csrf::spendOnce('checkout', $_POST['once'] ?? null)) {
        flash('warning', 'This order was already submitted. Check "My orders" before trying again.');
        redirect('/account.php');
    }
    if (!$items) {
        flash('info', 'Your cart is empty. Add some packs first.');
        redirect('/shop.php');
    }

    $v = (new Validator($_POST))
        ->personName('customer_name', 'Name')
        ->phone('customer_phone')
        ->oneOf('shop_id', 'shop', array_map('strval', array_keys($shopsById)))
        ->oneOf('delivery_method', 'delivery option', array_keys(Delivery::OPTIONS))
        ->oneOf('payment_method', 'payment method', array_keys($paymentMethods))
        ->multiline('notes', 'Notes', 2, 500, false);
    $method = $v->clean()['delivery_method'];
    $delivers = $method !== null && Delivery::needsAddress($method);
    $v->multiline('delivery_address', 'Delivery address', 8, 255, $delivers);

    $data = $v->clean();
    $shop = $shopsById[(int) ($data['shop_id'] ?? 0)] ?? null;
    if (!$v->fails()) {
        $problems = OrderService::shortages($items, (int) $shop['id']);
        if ($problems) {
            $v->addError('shop_id', 'This shop is short: ' . implode(' ', $problems));
        }
    }

    // Where to deliver, and the fee (worked out here, never taken from the browser).
    $quote = null;
    $fee = 0.0;
    $lat = $_POST['delivery_lat'] ?? '';
    $lng = $_POST['delivery_lng'] ?? '';
    if (!$v->fails() && $delivers) {
        if (trim((string) $lat) === '' || trim((string) $lng) === '') {
            // No pin (JavaScript off, or the map didn't load): find the typed address on the map.
            $found = Delivery::geocode($data['delivery_address']);
            if ($found === null) {
                $v->addError('delivery_location', 'We could not find that address on the map. Add a nearby landmark, area and town, or drop a pin on the map.');
            } else {
                [$lat, $lng, $label] = $found;
                $quote = Delivery::quote($shop, $lat, $lng);
                $input = ['delivery_lat' => sprintf('%.6f', $lat), 'delivery_lng' => sprintf('%.6f', $lng)] + $_POST;
                keep_form_state([], $input);
                if ($quote['ok'] && Delivery::fee($method, $quote['km']) !== null) {
                    flash('info', sprintf('We found your address (%s): %.1f km from %s. %s delivery costs %s. Check the details and press "Place order" again.',
                        mb_strimwidth($label, 0, 80, '…'), $quote['km'], $shop['name'], Delivery::name($method), money(Delivery::fee($method, $quote['km']))));
                } else {
                    flash('warning', $quote['error'] ?? 'Delivery by ' . Delivery::name($method) . ' does not go that far. Choose another option.');
                }
                redirect('/checkout.php');
            }
        } else {
            $quote = Delivery::quote($shop, $lat, $lng);
            if (!$quote['ok']) {
                $v->addError('delivery_location', $quote['error']);
            } elseif (($fee = Delivery::fee($method, $quote['km'])) === null) {
                $v->addError('delivery_method', sprintf('Our tricycles go up to %s km and this spot is %.1f km away. Choose Bolt, Yango or Uber, or a closer shop.', Settings::get('tricycle_max_km'), $quote['km']));
            }
        }
    }

    if ($v->fails()) {
        keep_form_state($v->errors(), $_POST);
        flash('error', $v->summary());
        redirect('/checkout.php');
    }

    try {
        $order = OrderService::place([
            'user_id'          => (int) $user['id'],
            'customer_name'    => $data['customer_name'],
            'customer_phone'   => $data['customer_phone'],
            'shop_id'          => (int) $shop['id'],
            'delivery_method'  => $method,
            'delivery_address' => $delivers ? $data['delivery_address'] : null,
            'delivery_lat'     => $delivers ? round((float) $lat, 6) : null,
            'delivery_lng'     => $delivers ? round((float) $lng, 6) : null,
            'distance_km'      => $delivers ? $quote['km'] : null,
            'delivery_fee'     => (float) $fee,
            'payment_method'   => $data['payment_method'],
            'source'           => 'web',
            'notes'            => $data['notes'],
        ], $items);
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
        redirect('/cart.php');
    }

    Cart::clear();

    // Send the order to the owner's WhatsApp automatically when the WhatsApp Cloud API is set up.
    // Either way, the order page shows the customer a one-tap "Send my order on WhatsApp" button.
    if (Settings::get('whatsapp_number') !== '') {
        $sent = WhatsApp::send(Settings::get('whatsapp_number'), WhatsApp::newOrderMessage($order) . "\nOpen: " . absolute_url('/admin/order.php', ['id' => $order['id']]));
        if ($sent) {
            Database::run('UPDATE orders SET owner_notified = 1 WHERE id = ?', [$order['id']]);
        }
    }
    // If this order took a shop down to its low-stock level, that makes a new alert on the dashboard,
    // and a WhatsApp message to the owner too when the Cloud API is set up.
    $newAlerts = Inventory::syncAlerts();
    if ($newAlerts && Settings::get('whatsapp_number') !== '') {
        $text = "Low stock alert:";
        foreach ($newAlerts as $a) {
            $text .= "
- " . $a['shop_area'] . ': ' . $a['product_name'] . ' (' . $a['label'] . '), ' . ((int) $a['qty'] === 0 ? 'out of stock' : $a['qty'] . ' packs left');
        }
        WhatsApp::send(Settings::get('whatsapp_number'), $text . "
See: " . absolute_url('/admin/alerts.php'));
    }

    if ($data['payment_method'] === 'paystack') {
        $reference = $order['order_no'] . '-' . bin2hex(random_bytes(3));
        Database::run('UPDATE orders SET paystack_ref = ? WHERE id = ?', [$reference, $order['id']]);
        try {
            $payUrl = Paystack::initialize($user['email'], (float) $order['total'], $reference, absolute_url('/pay-callback.php'), ['order_no' => $order['order_no']]);
            header('Location: ' . $payUrl);
            exit;
        } catch (RuntimeException $e) {
            error_log('[Skyden] ' . $e->getMessage());
            flash('warning', 'Your order ' . $order['order_no'] . ' is saved, but we could not open the payment page. You can try paying again from the order page, or pay on delivery.');
            redirect('/order.php', ['no' => $order['order_no']]);
        }
    }

    flash('success', 'Order ' . $order['order_no'] . ' placed! Tap "Send my order on WhatsApp" so it reaches us straight away. We will confirm by ' . date('g:i A', strtotime($order['confirm_by'])) . '.');
    redirect('/order.php', ['no' => $order['order_no']]);
}

$subtotal = Cart::subtotal($items);
$confirmBy = Settings::confirmByTime();
$defaultShop = old('shop_id', (string) (array_key_first($canFill) ?? ($shops[0]['id'] ?? '')));
$selectedDelivery = old('delivery_method', 'pickup');
$selectedPayment = old('payment_method', array_key_first($paymentMethods));
$s = Settings::all();
$priceRule = [
    'pickup'   => 'Free',
    'tricycle' => money($s['tricycle_base_fee']) . ' + ' . money($s['tricycle_per_km']) . '/km · up to ' . (int) $s['tricycle_max_km'] . ' km',
    'ride'     => money((float) $s['ride_base_fee'] + (float) $s['ride_booking_fee']) . ' + ' . money($s['ride_per_km']) . '/km',
];

// The map: Leaflet + OpenStreetMap (free, no key), and our script that talks to delivery-quote.php.
page_asset('css', 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css');
page_asset('js', 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js');
page_asset('js', asset('/assets/js/delivery-map.js'));

ob_start(); ?>
<section class="container section">
  <p class="eyebrow">Step 2 of 2</p>
  <h1 class="display">Checkout</h1>

  <?php if (Settings::isBusy()): ?>
    <p class="notice"><?= h(Settings::get('busy_message')) ?> Orders placed now will be confirmed by <strong><?= h($confirmBy->format('D j M, g:i A')) ?></strong>.</p>
  <?php endif; ?>
  <?php if (!$canFill): ?>
    <p class="notice notice-warning">No single shop has everything in your cart right now. Lower some quantities in your <a href="<?= h(url('/cart.php')) ?>">cart</a> or choose the shop with the most and we'll tell you what's short.</p>
  <?php endif; ?>

  <div class="checkout-layout">
    <form class="checkout-form" action="<?= h(url('/checkout.php')) ?>" method="post" data-validate id="checkout-form">
      <?= csrf_field() ?>
      <input type="hidden" name="once" value="<?= h(Csrf::onceToken('checkout')) ?>">

      <section class="step">
        <h2 class="step-title"><span class="step-no">01</span> Your details</h2>
        <div class="row-2">
          <div class="field">
            <label for="customer_name">Name</label>
            <input id="customer_name" name="customer_name" type="text" required minlength="2" maxlength="80" autocomplete="name" data-label="Name" data-rule="name"
                   value="<?= old('customer_name', $user['full_name']) ?>"<?= invalid_attr('customer_name') ?>>
            <?= error_html('customer_name') ?>
          </div>
          <div class="field">
            <label for="customer_phone">WhatsApp number</label>
            <input id="customer_phone" name="customer_phone" type="tel" required maxlength="16" autocomplete="tel" data-label="Phone number" data-rule="phone"
                   pattern="\s*(\+?233|0)[\s\-]*[2-5]\d([\s\-]*\d){7}\s*"
                   value="<?= old('customer_phone', local_phone($user['phone'])) ?>"<?= invalid_attr('customer_phone') ?>>
            <?= error_html('customer_phone') ?>
          </div>
        </div>
      </section>

      <section class="step">
        <h2 class="step-title"><span class="step-no">02</span> Which shop?</h2>
        <fieldset class="field options options-grid">
          <legend class="visually-hidden">Which shop should prepare your order?</legend>
          <?php foreach ($shops as $shop): $full = isset($canFill[(int) $shop['id']]); ?>
            <label class="option">
              <input type="radio" name="shop_id" value="<?= (int) $shop['id'] ?>" required data-label="Shop" data-shop
                     data-lat="<?= h((string) $shop['latitude']) ?>" data-lng="<?= h((string) $shop['longitude']) ?>" data-name="<?= h($shop['name']) ?>"
                     <?= $defaultShop === (string) $shop['id'] ? ' checked' : '' ?>>
              <span><strong><?= h($shop['name']) ?> · <?= h($shop['area']) ?></strong><br>
              <span class="muted small"><?= h($shop['address']) ?></span><br>
              <span class="small <?= $full ? 'stock-ok' : 'stock-low' ?>"><?= $full ? 'Has everything in your cart' : 'Missing some items' ?></span></span>
            </label>
          <?php endforeach; ?>
          <?= error_html('shop_id') ?>
        </fieldset>
      </section>

      <section class="step">
        <h2 class="step-title"><span class="step-no">03</span> How do you want it?</h2>
        <fieldset class="field courier-grid" data-ride-fee="<?= h($s['ride_booking_fee']) ?>">
          <legend class="visually-hidden">Pickup or delivery</legend>
          <?php foreach (Delivery::OPTIONS as $key => $opt): ?>
            <label class="courier-card">
              <input type="radio" name="delivery_method" value="<?= h($key) ?>" required data-label="Delivery option" data-delivery
                     class="visually-hidden"<?= $selectedDelivery === $key ? ' checked' : '' ?>>
              <?php if ($opt['logo']): ?>
                <img class="courier-logo" src="<?= h(url($opt['logo'])) ?>" alt="" width="142" height="93">
              <?php else: ?>
                <span class="courier-logo courier-logo-text" aria-hidden="true">SHOP</span>
              <?php endif; ?>
              <strong><?= h($opt['short']) ?></strong>
              <span class="courier-price" data-price-for="<?= h($key) ?>"><?= h($key === 'pickup' ? 'Free' : ($key === 'tricycle' ? $priceRule['tricycle'] : $priceRule['ride'])) ?></span>
            </label>
          <?php endforeach; ?>
          <?= error_html('delivery_method') ?>
        </fieldset>
        <p class="hint">Bolt, Yango and Uber: we book the driver in the app and send you their name, number and trip link. The price includes a <?= h(money($s['ride_booking_fee'])) ?> booking fee.</p>
        <p class="hint">Tricycle photo: <a href="https://commons.wikimedia.org/wiki/File:Motor_King.jpg" rel="noopener" target="_blank">Agyemangy, Wikimedia Commons</a>, <a href="https://creativecommons.org/licenses/by-sa/4.0/" rel="noopener" target="_blank">CC BY-SA 4.0</a> (cropped).</p>

        <div class="map-block" data-address-field>
          <div class="place-search" id="place-search">
            <label for="place-q" class="visually-hidden">Search for your area or a landmark</label>
            <input id="place-q" type="search" placeholder="Search your area or a landmark (e.g. Madina Zongo Junction)" autocomplete="off" maxlength="120" data-skip-validate>
            <button type="button" class="btn btn-ghost" id="place-go">Search</button>
            <button type="button" class="btn btn-ghost" id="locate-me">Use my location</button>
            <ul id="place-results" class="place-results" role="listbox" hidden></ul>
          </div>
          <div class="map-frame">
            <div id="delivery-map" class="delivery-map" role="application" aria-label="Map: tap to set your delivery spot"
                 data-quote-url="<?= h(url('/delivery-quote.php')) ?>">
              <p class="map-fallback">No map without JavaScript. Type your address below: we'll find it and show the price before you order.</p>
            </div>
            <p class="distance-pill" id="distance-pill" aria-live="polite"><span id="distance-text">Search, use your location, or tap the map</span></p>
          </div>
          <?= error_html('delivery_location') ?>
          <input type="hidden" name="delivery_lat" id="delivery_lat" value="<?= old('delivery_lat') ?>">
          <input type="hidden" name="delivery_lng" id="delivery_lng" value="<?= old('delivery_lng') ?>">

          <div class="field">
            <label for="delivery_address">Delivery address</label>
            <textarea id="delivery_address" name="delivery_address" rows="2" maxlength="255" data-label="Delivery address" data-required-unless-pickup
                      placeholder="Shop name, street, landmark, area, town"<?= invalid_attr('delivery_address') ?>><?= old('delivery_address') ?></textarea>
            <?= error_html('delivery_address') ?>
          </div>
        </div>
      </section>

      <section class="step">
        <h2 class="step-title"><span class="step-no">04</span> Payment</h2>
        <fieldset class="field options">
          <legend class="visually-hidden">How will you pay?</legend>
          <?php foreach ($paymentMethods as $key => $label): ?>
            <label class="option">
              <input type="radio" name="payment_method" value="<?= h($key) ?>" required data-label="Payment method"<?= $selectedPayment === $key ? ' checked' : '' ?>>
              <span><strong><?= h($label) ?></strong><?php if ($key === 'paystack' && Paystack::isTestMode()): ?><br><span class="small muted">Test mode: no real money is taken.</span><?php endif; ?></span>
            </label>
          <?php endforeach; ?>
          <?= error_html('payment_method') ?>
        </fieldset>

        <div class="field">
          <label for="notes">Notes for us <span class="muted">(optional)</span></label>
          <textarea id="notes" name="notes" rows="2" maxlength="500" data-label="Notes" placeholder="e.g. Call when you arrive"<?= invalid_attr('notes') ?>><?= old('notes') ?></textarea>
          <?= error_html('notes') ?>
        </div>
      </section>

      <button class="btn btn-block btn-large" type="submit" data-loading-text="Placing your order…">Place order</button>
      <p class="muted small center">We will confirm on WhatsApp by about <?= h($confirmBy->format('g:i A')) ?><?= $confirmBy->format('Y-m-d') !== date('Y-m-d') ? ' on ' . h($confirmBy->format('D j M')) : '' ?>.</p>
    </form>

    <aside class="card order-summary" aria-label="Order summary">
      <h2 class="h3">Your order</h2>
      <ul class="summary-list">
        <?php foreach ($items as $item): ?>
          <li><span><?= (int) $item['qty'] ?> × <?= h($item['product_name']) ?> <span class="muted small">(<?= h($item['label']) ?>)</span></span><span><?= h(money($item['line_total'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <p class="summary-line"><span>Subtotal</span><strong id="subtotal" data-value="<?= h((string) $subtotal) ?>"><?= h(money($subtotal)) ?></strong></p>
      <p class="summary-line"><span>Delivery <span id="delivery-km" class="muted small"></span></span><span id="delivery-fee" class="muted">Pickup: free</span></p>
      <p class="summary-line summary-total"><span>Total</span><strong id="grand-total"><?= h(money($subtotal)) ?></strong></p>
      <p class="muted small">Delivery is priced by road distance from the shop. The final price is checked again when you place the order.</p>
      <p><a href="<?= h(url('/cart.php')) ?>">Edit cart</a></p>
    </aside>
  </div>
</section>
<?php render_page('layout', 'Checkout', (string) ob_get_clean());
