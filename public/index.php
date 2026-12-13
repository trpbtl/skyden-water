<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Home page: big title with 3D water packs flying past (Three.js, public/assets/js/hero3d.js),
 * fanned brand cards, delivery options, popular packs and how ordering works.
 * Without JavaScript or WebGL, the hero shows product photos instead of the 3D packs.
 */
require dirname(__DIR__) . '/src/bootstrap.php';

$popular = array_slice(Catalog::search(['q' => '', 'brand' => null, 'size' => null, 'min' => null, 'max' => null, 'in_stock' => true, 'sort' => 'popular']), 0, 4);
// Brand cards fanned out under the hero. Each shows the brand's bottle (public/assets/img/bottles/<brand>.webp),
// or its product photo if there is no bottle picture. Sky, the owner's own brand, sits in the middle.
$fan = Database::all('SELECT b.id, b.name, b.color,
        (SELECT p.image_id FROM products p WHERE p.brand_id = b.id AND p.is_archived = 0 AND p.image_id IS NOT NULL ORDER BY p.id LIMIT 1) AS image_id
        FROM brands b ORDER BY b.id LIMIT 7');
$skyAt = array_search('Sky', array_column($fan, 'name'), true);
if ($skyAt !== false) {
    $sky = array_splice($fan, $skyAt, 1);
    array_splice($fan, intdiv(count($fan) + 1, 2), 0, $sky);
}
foreach ($fan as &$card) {
    $card['picture'] = brand_bottle_url($card['name'])
        ?? ($card['image_id'] ? image_url((int) $card['image_id']) : null);
}
unset($card);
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

<?php if ($fan): ?>
<section class="fan-section" aria-labelledby="fan-title">
  <div class="container fan-head">
    <p class="eyebrow">The brands we stock</p>
    <h2 id="fan-title">Pick your water</h2>
  </div>
  <div class="fan" id="brand-fan">
    <?php foreach ($fan as $i => $card): $pos = $i - intdiv(count($fan), 2); ?>
      <a class="fan-card fan-<?= $pos < 0 ? 'n' . -$pos : 'p' . $pos ?>" href="<?= h(url('/shop.php', ['brand' => $card['id']])) ?>" data-color="<?= h($card['color']) ?>">
        <span class="fan-num">0<?= $i + 1 ?></span>
        <?php if ($card['picture']): ?>
          <img src="<?= h($card['picture']) ?>" alt="" loading="lazy">
        <?php else: ?>
          <?= pack_svg($card['name'], $card['color'], '') ?>
        <?php endif; ?>
        <span class="fan-name"><?= h($card['name']) ?></span>
        <span class="fan-shop">Shop <?= h($card['name']) ?> →</span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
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
