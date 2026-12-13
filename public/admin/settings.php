<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** Store settings the owner can change without a developer. */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('settings');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $v = (new Validator($_POST))
        ->text('store_name', 'Store name', 2, 60)
        ->phone('whatsapp_number', 'WhatsApp number')
        ->phone('supplier_whatsapp', 'Supplier WhatsApp', false)
        ->integer('confirm_buffer_minutes', 'Confirmation time', 5, 1440)
        ->money('tricycle_base_fee', 'Tricycle base fee', 0, 1000)
        ->money('tricycle_per_km', 'Tricycle price per km', 0, 100)
        ->integer('tricycle_max_km', 'Tricycle range', 1, 100)
        ->money('ride_base_fee', 'Ride app base fare', 0, 1000)
        ->money('ride_per_km', 'Ride app price per km', 0, 100)
        ->money('ride_booking_fee', 'Booking fee', 0, 1000)
        ->integer('ride_max_km', 'Ride app range', 1, 300)
        ->integer('expiry_warning_days', 'Expiry warning', 7, 180)
        ->text('opening_hours', 'Opening hours', 3, 100)
        ->text('busy_message', 'Busy message', 5, 200);
    $insta = Validator::cleanLine($_POST['instagram_url'] ?? '');
    if ($insta !== '' && !preg_match('#^https://(www\.)?instagram\.com/[A-Za-z0-9_.]{1,30}/?$#', $insta)) {
        $v->addError('instagram_url', 'Use your Instagram page link, like https://instagram.com/yourshop');
    }
    if ($v->fails()) {
        keep_form_state($v->errors(), $_POST);
        flash('error', $v->summary());
        redirect('/admin/settings.php');
    }
    foreach ($v->clean() as $key => $value) {
        Settings::set($key, (string) $value);
    }
    Settings::set('instagram_url', $insta);
    flash('success', 'Settings saved.');
    redirect('/admin/settings.php');
}

$s = Settings::all();
ob_start(); ?>
<div class="page-head"><h1>Settings</h1></div>
<form class="card" method="post" action="<?= h(url('/admin/settings.php')) ?>" data-validate>
  <?= csrf_field() ?>
  <div class="row-2">
    <div class="field"><label for="store_name">Store name</label><input id="store_name" name="store_name" required minlength="2" maxlength="60" data-label="Store name" value="<?= old('store_name', $s['store_name']) ?>"<?= invalid_attr('store_name') ?>><?= error_html('store_name') ?></div>
    <div class="field"><label for="whatsapp_number">WhatsApp number (customers message this)</label><input id="whatsapp_number" name="whatsapp_number" type="tel" required maxlength="16" data-label="WhatsApp number" data-rule="phone" value="<?= old('whatsapp_number', local_phone($s['whatsapp_number'])) ?>"<?= invalid_attr('whatsapp_number') ?>><?= error_html('whatsapp_number') ?></div>
    <div class="field"><label for="supplier_whatsapp">Supplier's WhatsApp (optional)</label><input id="supplier_whatsapp" name="supplier_whatsapp" type="tel" maxlength="16" data-label="Supplier WhatsApp" data-rule="phone" value="<?= old('supplier_whatsapp', $s['supplier_whatsapp'] !== '' ? local_phone($s['supplier_whatsapp']) : '') ?>"<?= invalid_attr('supplier_whatsapp') ?>><p class="hint">Low-stock alerts get a button that opens WhatsApp to this number with the restock list typed in. Leave empty to pick the contact each time.</p><?= error_html('supplier_whatsapp') ?></div>
    <div class="field"><label for="confirm_buffer_minutes">Time you need to confirm an order (minutes)</label><input id="confirm_buffer_minutes" name="confirm_buffer_minutes" type="number" min="5" max="1440" step="1" required data-label="Confirmation time" value="<?= old('confirm_buffer_minutes', $s['confirm_buffer_minutes']) ?>"<?= invalid_attr('confirm_buffer_minutes') ?>><p class="hint">Customers see "we'll confirm by …" using this.</p><?= error_html('confirm_buffer_minutes') ?></div>
    <div class="field"><label for="expiry_warning_days">Warn me this many days before stock expires</label><input id="expiry_warning_days" name="expiry_warning_days" type="number" min="7" max="180" step="1" required data-label="Expiry warning" value="<?= old('expiry_warning_days', $s['expiry_warning_days']) ?>"<?= invalid_attr('expiry_warning_days') ?>><?= error_html('expiry_warning_days') ?></div>
    <div class="field"><label for="opening_hours">Opening hours</label><input id="opening_hours" name="opening_hours" required minlength="3" maxlength="100" data-label="Opening hours" value="<?= old('opening_hours', $s['opening_hours']) ?>"<?= invalid_attr('opening_hours') ?>><?= error_html('opening_hours') ?></div>
    <div class="field"><label for="instagram_url">Instagram page <span class="muted">(optional)</span></label><input id="instagram_url" name="instagram_url" type="url" maxlength="100" placeholder="https://instagram.com/yourshop" data-label="Instagram link" value="<?= old('instagram_url', $s['instagram_url']) ?>"<?= invalid_attr('instagram_url') ?>><?= error_html('instagram_url') ?></div>
    <div class="field"><label for="busy_message">Message customers see when you're busy</label><input id="busy_message" name="busy_message" required minlength="5" maxlength="200" data-label="Busy message" value="<?= old('busy_message', $s['busy_message']) ?>"<?= invalid_attr('busy_message') ?>><?= error_html('busy_message') ?></div>
  </div>
  <h2 class="h3">Delivery prices <span class="muted small">(by road distance from the shop)</span></h2>
  <div class="row-3">
    <div class="field"><label for="tricycle_base_fee">Tricycle: base fee (GH₵)</label><input id="tricycle_base_fee" name="tricycle_base_fee" type="number" min="0" max="1000" step="0.01" required data-label="Tricycle base fee" value="<?= old('tricycle_base_fee', $s['tricycle_base_fee']) ?>"<?= invalid_attr('tricycle_base_fee') ?>><?= error_html('tricycle_base_fee') ?></div>
    <div class="field"><label for="tricycle_per_km">Tricycle: price per km (GH₵)</label><input id="tricycle_per_km" name="tricycle_per_km" type="number" min="0" max="100" step="0.01" required data-label="Tricycle price per km" value="<?= old('tricycle_per_km', $s['tricycle_per_km']) ?>"<?= invalid_attr('tricycle_per_km') ?>><?= error_html('tricycle_per_km') ?></div>
    <div class="field"><label for="tricycle_max_km">Tricycle: furthest distance (km)</label><input id="tricycle_max_km" name="tricycle_max_km" type="number" min="1" max="100" step="1" required data-label="Tricycle range" value="<?= old('tricycle_max_km', $s['tricycle_max_km']) ?>"<?= invalid_attr('tricycle_max_km') ?>><p class="hint">Further spots must use Bolt, Yango or Uber.</p><?= error_html('tricycle_max_km') ?></div>
    <div class="field"><label for="ride_base_fee">Bolt / Yango / Uber: base fare estimate (GH₵)</label><input id="ride_base_fee" name="ride_base_fee" type="number" min="0" max="1000" step="0.01" required data-label="Ride app base fare" value="<?= old('ride_base_fee', $s['ride_base_fee']) ?>"<?= invalid_attr('ride_base_fee') ?>><?= error_html('ride_base_fee') ?></div>
    <div class="field"><label for="ride_per_km">Bolt / Yango / Uber: price per km (GH₵)</label><input id="ride_per_km" name="ride_per_km" type="number" min="0" max="100" step="0.01" required data-label="Ride app price per km" value="<?= old('ride_per_km', $s['ride_per_km']) ?>"<?= invalid_attr('ride_per_km') ?>><p class="hint">Check the apps now and then and keep this close to their fares.</p><?= error_html('ride_per_km') ?></div>
    <div class="field"><label for="ride_booking_fee">Booking fee for Bolt / Yango / Uber (GH₵)</label><input id="ride_booking_fee" name="ride_booking_fee" type="number" min="0" max="1000" step="0.01" required data-label="Booking fee" value="<?= old('ride_booking_fee', $s['ride_booking_fee']) ?>"<?= invalid_attr('ride_booking_fee') ?>><p class="hint">Your charge for booking the ride for the customer.</p><?= error_html('ride_booking_fee') ?></div>
    <div class="field"><label for="ride_max_km">Bolt / Yango / Uber: furthest distance (km)</label><input id="ride_max_km" name="ride_max_km" type="number" min="1" max="300" step="1" required data-label="Ride app range" value="<?= old('ride_max_km', $s['ride_max_km']) ?>"<?= invalid_attr('ride_max_km') ?>><?= error_html('ride_max_km') ?></div>
  </div>
  <button class="btn" type="submit" data-loading-text="Saving…">Save settings</button>
</form>
<?php render_page('admin_layout', 'Settings', (string) ob_get_clean());
