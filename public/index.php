<?php
/**
 * Home page: big title with 3D water packs flying past (Three.js, public/assets/js/hero3d.js),
 * brands, delivery options, popular packs and how ordering works.
 * Without JavaScript or WebGL, the hero shows product photos instead of the 3D packs.
 */
require dirname(__DIR__) . '/src/bootstrap.php';

$popular = array_slice(Catalog::search(['q' => '', 'brand' => null, 'size' => null, 'min' => null, 'max' => null, 'in_stock' => true, 'sort' => 'popular']), 0, 4);
$brands = Catalog::brands();
$storeName = Settings::get('store_name');

// One pack per brand for the 3D scene, the one closest to a 12-bottle pack (it reads best in 3D).
$packs = [];
foreach (Database::all('SELECT b.id, b.name, b.color, v.bottle_ml, v.pack_qty
        FROM brands b JOIN products p ON p.brand_id = b.id AND p.is_archived = 0
        JOIN product_variants v ON v.product_id = p.id AND v.is_archived = 0
        ORDER BY b.id, ABS(CAST(v.pack_qty AS SIGNED) - 12), v.bottle_ml') as $row) {
    $packs[$row['id']] ??= [
        'id'    => (int) $row['id'],
        'name'  => $row['name'],
        'color' => $row['color'],
        'ml'    => (int) $row['bottle_ml'],
        'qty'   => (int) $row['pack_qty'],
        'url'   => url('/shop.php', ['brand' => $row['id']]),
    ];
}

page_asset('js', asset('/assets/js/hero3d.js'), true);

ob_start(); ?>
<section class="hero" id="hero">
  <canvas class="hero-gl" id="hero-gl" aria-hidden="true" data-packs="<?= h(json_encode(array_values($packs))) ?>"></canvas>
  <p class="hero-tip" id="hero-tip" hidden></p>
  <div class="hero-fallback" aria-hidden="true">
    <?php foreach (array_slice($popular, 0, 3) as $row): ?>
      <?= Catalog::pictureHtml($row, pack_label((int) $row['bottle_ml'], (int) $row['pack_qty'])) ?>
    <?php endforeach; ?>
  </div>

  <div class="container hero-inner">
    <p class="eyebrow">Wholesale water · Madina · Adenta · Dome</p>
    <h1 class="hero-title"><?= h($storeName) ?></h1>
    <p class="lead">Water packs for your shop. Verna, Voltic, Awake and more, delivered by tricycle, Bolt or Yango.</p>
    <div class="hero-actions">
      <a class="btn btn-large" href="<?= h(url('/shop.php')) ?>">Shop water packs</a>
      <a class="btn btn-ghost btn-large" href="<?= h(url('/how-it-works.php')) ?>">How it works</a>
    </div>
    <p class="hero-sub">Live stock · pay with MoMo or cash · confirmed on WhatsApp</p>
  </div>
  <p class="hero-hint" id="hero-hint" hidden>Tap a pack to shop that brand</p>
</section>

<?php if ($brands): ?>
<div class="marquee" aria-label="Brands we stock">
  <div class="marquee-track">
    <?php for ($copy = 0; $copy < 2; $copy++): ?>
      <?php foreach ($brands as $brand): ?>
        <a href="<?= h(url('/shop.php', ['brand' => $brand['id']])) ?>"<?= $copy ? ' tabindex="-1" aria-hidden="true"' : '' ?>><?= h($brand['name']) ?></a><span aria-hidden="true">✦</span>
      <?php endforeach; ?>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>

<section class="container section">
  <div class="section-head">
    <h2>Popular packs</h2>
    <a href="<?= h(url('/shop.php')) ?>">See all packs →</a>
  </div>
  <?php if ($popular): ?>
    <div class="product-grid">
      <?php foreach ($popular as $row) { require APP_ROOT . '/templates/partials/product_card.php'; } ?>
    </div>
  <?php else: ?>
    <p class="empty">New stock is on the way. Check back soon.</p>
  <?php endif; ?>
</section>

<section class="container section">
  <div class="section-head">
    <h2>Delivered your way</h2>
    <p class="muted">Drop a pin at checkout. The price is worked out from the road distance.</p>
  </div>
  <div class="courier-strip">
    <?php foreach (Delivery::OPTIONS as $key => $opt): if ($key === 'pickup') { continue; } ?>
      <figure>
        <img src="<?= h(url($opt['logo'])) ?>" alt="" width="285" height="187" loading="lazy">
        <figcaption><?= h($opt['name']) ?><br><span class="muted small"><?= h($opt['blurb']) ?></span></figcaption>
      </figure>
    <?php endforeach; ?>
  </div>
</section>

<section class="container section">
  <h2>How it works</h2>
  <ol class="big-steps">
    <li><span class="num">01</span><h3>Pick your packs</h3><p class="muted">Live stock from all three shops. Filter by brand, size and price.</p></li>
    <li><span class="num">02</span><h3>Drop a pin</h3><p class="muted">Pick up for free, or choose our tricycle, Bolt, Yango or Uber and see the price straight away.</p></li>
    <li><span class="num">03</span><h3>Pay your way</h3><p class="muted">Mobile Money or card with Paystack, or cash when it arrives.</p></li>
    <li><span class="num">04</span><h3>One tap on WhatsApp</h3><p class="muted">Your order goes to us on WhatsApp. We confirm and send your driver's details.</p></li>
  </ol>
</section>

<section class="container section">
  <div class="cta-band split">
    <div>
      <h2>Never run out of water again</h2>
      <p>Restock in a few taps. Track every order, see your rider on the map, and reorder in seconds.</p>
    </div>
    <p><a class="btn btn-large" href="<?= h(url('/shop.php')) ?>">Start an order</a></p>
  </div>
</section>
<?php render_page('layout', 'Water packs for retailers', (string) ob_get_clean());
