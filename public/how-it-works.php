<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** Plain-language guide to ordering, delivery and payment. */
require dirname(__DIR__) . '/src/bootstrap.php';

$buffer = (int) Settings::get('confirm_buffer_minutes');
$s = Settings::all();

ob_start(); ?>
<section class="container section narrow">
  <p class="eyebrow">How it works</p>
  <h1>Ordering water packs for your shop</h1>
  <p class="lead">From choosing packs to getting them at your door, with the price clear before you order.</p>

  <ol class="steps">
    <li>
      <h2 class="h3">Choose your packs</h2>
      <p>Search or filter by brand, bottle size and price. Every pack shows how many are left, so you only order what is really on the shelf.</p>
    </li>
    <li>
      <h2 class="h3">Pick a shop and how you want it</h2>
      <p>Choose the shop closest to you. Pick up yourself for free, or drop a pin on the map for delivery. Our tricycle riders cost <?= h(money($s['tricycle_base_fee'])) ?> + <?= h(money($s['tricycle_per_km'])) ?> per km (up to <?= (int) $s['tricycle_max_km'] ?> km, loading done for you). Further away, we book a Bolt, Yango or Uber driver for you and send you their name, number and trip link.</p>
    </li>
    <li>
      <h2 class="h3">Pay the way you like</h2>
      <p>Pay now with Mobile Money or card through Paystack, or pay cash / MoMo when you collect or when it arrives.</p>
    </li>
    <li>
      <h2 class="h3">Get a confirmation on WhatsApp</h2>
      <p>After you order, one tap sends your order to us on WhatsApp. We confirm every order on WhatsApp with the items, total and delivery time, usually within <?= $buffer ?> minutes. If we are busy, checkout shows the time we will confirm by.</p>
    </li>
    <li>
      <h2 class="h3">Track it</h2>
      <p>Your order page shows each step: confirmed, packed or on the way, and completed, with your rider's or driver's name and number, and a map of the trip.</p>
    </li>
  </ol>

  <p><a class="btn btn-large" href="<?= h(url('/shop.php')) ?>">Start shopping</a></p>
</section>
<?php render_page('layout', 'How it works', (string) ob_get_clean());
