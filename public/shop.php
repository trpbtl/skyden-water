<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Shop: search, filter and sort all water packs.
 * Every filter value from the URL is checked here. Junk values (letters in a
 * price, an unknown brand id, a 500-character search) are ignored and the
 * visitor is told why, instead of breaking the page.
 */
require dirname(__DIR__) . '/src/bootstrap.php';

$brands = Catalog::brands();
$brandIds = array_map('intval', array_column($brands, 'id'));
$brandNames = array_column($brands, 'name', 'id');
$notices = [];

// --- Search text: one clean line, max 60 characters --------------------
$q = Validator::cleanLine($_GET['q'] ?? '');
if (mb_strlen($q) > 60) {
    $q = mb_substr($q, 0, 60);
    $notices[] = 'Your search was shortened to 60 characters.';
}
if ($q !== '' && !preg_match('/[\p{L}\p{N}]/u', $q)) {
    $notices[] = 'Search needs at least one letter or number, so it was ignored.';
    $q = '';
}

// --- Brand: must be a brand that exists -------------------------------
$brand = null;
if (isset($_GET['brand']) && $_GET['brand'] !== '') {
    $brand = input_id($_GET, 'brand');
    if ($brand === null || !in_array($brand, $brandIds, true)) {
        $notices[] = 'That brand filter is not valid, so all brands are shown.';
        $brand = null;
    }
}

// --- Bottle size: one of the known sizes ------------------------------
$size = null;
if (isset($_GET['size']) && $_GET['size'] !== '') {
    $size = filter_var($_GET['size'], FILTER_VALIDATE_INT);
    if ($size === false || !array_key_exists($size, Catalog::SIZES)) {
        $notices[] = 'That bottle size is not valid, so all sizes are shown.';
        $size = null;
    }
}

// --- Price range: positive amounts; swapped if entered backwards ------
$readPrice = function (string $key, string $label) use (&$notices): ?float {
    $raw = Validator::cleanLine($_GET[$key] ?? '');
    if ($raw === '') {
        return null;
    }
    if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $raw)) {
        $notices[] = "\"$raw\" is not a valid $label, so it was ignored. Use numbers like 30 or 35.50.";
        return null;
    }
    return (float) $raw;
};
$min = $readPrice('min', 'minimum price');
$max = $readPrice('max', 'maximum price');
if ($min !== null && $max !== null && $min > $max) {
    [$min, $max] = [$max, $min];
    $notices[] = 'The minimum price was higher than the maximum, so we swapped them.';
}

// --- Sort + in-stock toggle -------------------------------------------
$sort = $_GET['sort'] ?? 'popular';
if (!is_string($sort) || !array_key_exists($sort, Catalog::SORTS)) {
    if (isset($_GET['sort'])) {
        $notices[] = 'That sort order is not valid, so the most popular packs are shown first.';
    }
    $sort = 'popular';
}
$inStock = isset($_GET['in_stock']) && $_GET['in_stock'] === '1';

$filters = compact('q', 'brand', 'size', 'min', 'max', 'sort') + ['in_stock' => $inStock];
$results = Catalog::search($filters);
$range = Catalog::priceRange();

// Active filters shown as removable chips.
$active = [];
$base = array_filter(['q' => $q, 'brand' => $brand, 'size' => $size, 'min' => $min, 'max' => $max, 'in_stock' => $inStock ? '1' : null, 'sort' => $sort !== 'popular' ? $sort : null], fn ($v) => $v !== null && $v !== '');
$chip = fn (string $key, string $text) => ['text' => $text, 'href' => url('/shop.php', array_diff_key($base, [$key => 1]))];
if ($q !== '')       { $active[] = $chip('q', '“' . $q . '”'); }
if ($brand !== null) { $active[] = $chip('brand', $brandNames[$brand]); }
if ($size !== null)  { $active[] = $chip('size', Catalog::SIZES[$size]); }
if ($min !== null)   { $active[] = $chip('min', 'From ' . money($min)); }
if ($max !== null)   { $active[] = $chip('max', 'Up to ' . money($max)); }
if ($inStock)        { $active[] = $chip('in_stock', 'In stock only'); }

ob_start(); ?>
<section class="container section">
  <div class="page-head">
    <h1>Shop water packs</h1>
    <p class="muted">Prices are per pack. Stock updates as orders come in.</p>
  </div>

  <div class="shop-layout">
    <form class="card filters" action="<?= h(url('/shop.php')) ?>" method="get" role="search" aria-label="Filter packs" data-validate>
      <div class="field">
        <label for="q">Search</label>
        <input id="q" name="q" type="search" value="<?= h($q) ?>" maxlength="60" placeholder="e.g. Verna, 1.5L" data-label="Search">
        <p class="field-error" data-error-for="q"></p>
      </div>
      <details class="more-filters" open data-collapse-on-phone<?= ($brand || $size || $min !== null || $max !== null) ? ' data-has-filters' : '' ?>>
      <summary>Brand, size, price and sort</summary>
      <div class="field">
        <label for="brand">Brand</label>
        <select id="brand" name="brand">
          <option value="">All brands</option>
          <?php foreach ($brands as $b): ?>
            <option value="<?= (int) $b['id'] ?>"<?= $brand === (int) $b['id'] ? ' selected' : '' ?>><?= h($b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="size">Bottle size</label>
        <select id="size" name="size">
          <option value="">All sizes</option>
          <?php foreach (Catalog::SIZES as $ml => $text): ?>
            <option value="<?= $ml ?>"<?= $size === $ml ? ' selected' : '' ?>><?= h($text) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <fieldset class="field price-range">
        <legend>Price per pack (GH₵)</legend>
        <div class="row-2">
          <div>
            <label for="min" class="small">From</label>
            <input id="min" name="min" type="number" min="0" max="999999" step="0.01" inputmode="decimal" value="<?= $min !== null ? h($min) : '' ?>" placeholder="<?= h(floor($range['min'])) ?>" data-label="Minimum price">
            <p class="field-error" data-error-for="min"></p>
          </div>
          <div>
            <label for="max" class="small">To</label>
            <input id="max" name="max" type="number" min="0" max="999999" step="0.01" inputmode="decimal" value="<?= $max !== null ? h($max) : '' ?>" placeholder="<?= h(ceil($range['max'])) ?>" data-label="Maximum price">
            <p class="field-error" data-error-for="max"></p>
          </div>
        </div>
      </fieldset>
      <div class="field">
        <label for="sort">Sort by</label>
        <select id="sort" name="sort">
          <?php foreach (Catalog::SORTS as $key => $text): ?>
            <option value="<?= h($key) ?>"<?= $sort === $key ? ' selected' : '' ?>><?= h($text) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <label class="check"><input type="checkbox" name="in_stock" value="1"<?= $inStock ? ' checked' : '' ?>> In stock only</label>
      </details>
      <div class="filter-actions">
        <button class="btn" type="submit">Apply filters</button>
        <a class="btn btn-ghost" href="<?= h(url('/shop.php')) ?>">Clear</a>
      </div>
    </form>

    <div>
      <?php foreach ($notices as $notice): ?>
        <p class="notice" role="status"><?= h($notice) ?></p>
      <?php endforeach; ?>

      <div class="results-bar">
        <p><strong><?= count($results) ?></strong> <?= count($results) === 1 ? 'pack' : 'packs' ?> found</p>
        <?php if ($active): ?>
          <ul class="active-filters" aria-label="Active filters">
            <?php foreach ($active as $a): ?>
              <li><a class="chip chip-remove" href="<?= h($a['href']) ?>" aria-label="Remove filter <?= h($a['text']) ?>"><?= h($a['text']) ?> ×</a></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

      <?php if ($results): ?>
        <div class="product-grid">
          <?php foreach ($results as $row) { require APP_ROOT . '/templates/partials/product_card.php'; } ?>
        </div>
      <?php else: ?>
        <div class="empty card">
          <h2>No packs match<?= $q !== '' ? ' “' . h($q) . '”' : '' ?></h2>
          <p>Try a different word, remove a filter, or <a href="<?= h(url('/shop.php')) ?>">see every pack</a>.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php render_page('layout', 'Shop', (string) ob_get_clean());
