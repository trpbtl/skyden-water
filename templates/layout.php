<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Main storefront layout. Expects $content (the page HTML) and optionally $title.
 * Theme: the <html> element gets data-theme="light|dark|auto" from a cookie, so
 * dark mode works even with JavaScript turned off.
 */
$storeName = Settings::get('store_name');
$user = Auth::user();
$cartCount = Cart::count();
$theme = current_theme();
$nextTheme = $theme === 'dark' ? 'light' : 'dark';
$page = basename($_SERVER['SCRIPT_NAME'] ?? '');
$headerBrands = array_filter(Catalog::brands(), fn ($b) => (int) $b['product_count'] > 0);
$currentBrand = $page === 'shop.php' ? input_id($_GET, 'brand') : null;
$navLink = fn (string $file, string $label) => '<a href="' . h(url('/' . $file)) . '"' . ($page === $file ? ' aria-current="page"' : '') . '>' . $label . '</a>';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= h($theme) ?>">
<head>
  <meta charset="utf-8">
  <title><?= h(isset($title) ? "$title · $storeName" : $storeName) ?></title>
  <meta name="description" content="Skyden: order bottled water packs (Verna, Awake, Voltic, Bel Aqua, Sky) for your shop. Pickup, tricycle, Bolt, Yango or Uber delivery from our three shops.">
<?php require APP_ROOT . '/templates/partials/head_meta.php'; ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anton&amp;family=Inter+Tight:wght@400;500;600;700&amp;display=swap">
  <?= page_assets_html('css') ?>
  <link rel="stylesheet" href="<?= h(asset('/assets/css/style.css')) ?>">
  <script src="<?= h(asset('/assets/js/app.js')) ?>" defer></script>
  <?= page_assets_html('js') ?>
</head>
<body class="<?= $page === 'index.php' ? 'home' : '' ?>">
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
  <div class="container header-inner">
    <a class="brand" href="<?= h(url('/index.php')) ?>"><?= logo_html(34) ?></a>

    <nav class="main-nav" aria-label="Main">
      <?= $navLink('shop.php', 'Shop') ?>
      <?= $navLink('how-it-works.php', 'How it works') ?>
      <?= $navLink('contact.php', 'Shops &amp; contact') ?>
      <?php if ($user && ($teamHome = Auth::adminHome())): ?>
        <a href="<?= h(url($teamHome)) ?>">Dashboard</a>
      <?php endif; ?>
    </nav>

    <div class="header-actions">
      <a class="icon-btn theme-toggle" href="<?= h(url('/theme.php', ['set' => $nextTheme, 'return' => current_path()])) ?>"
         data-theme-toggle title="Switch to <?= h($nextTheme) ?> mode" aria-label="Switch to <?= h($nextTheme) ?> mode">
        <span class="icon-moon" aria-hidden="true">☾</span><span class="icon-sun" aria-hidden="true">☀</span>
      </a>
      <a class="cart-link" href="<?= h(url('/cart.php')) ?>"<?= $page === 'cart.php' ? ' aria-current="page"' : '' ?>>
        Cart <span class="cart-count" aria-label="<?= $cartCount ?> packs in cart"><?= $cartCount ?></span>
      </a>
      <?php if ($user): ?>
        <a href="<?= h(url('/account.php')) ?>" class="account-link"<?= $page === 'account.php' ? ' aria-current="page"' : '' ?>>My orders</a>
        <form action="<?= h(url('/logout.php')) ?>" method="post" class="inline-form">
          <?= csrf_field() ?>
          <button type="submit" class="link-btn">Log out</button>
        </form>
      <?php else: ?>
        <a class="btn btn-small" href="<?= h(url('/login.php', ['return' => current_path()])) ?>">Log in</a>
      <?php endif; ?>
    </div>
  </div>
  <nav class="brand-row" aria-label="Water brands">
    <ul class="container brand-row-list">
      <li><a href="<?= h(url('/shop.php')) ?>"<?= $page === 'shop.php' && $currentBrand === null ? ' aria-current="page"' : '' ?>>All water</a></li>
      <?php foreach ($headerBrands as $b): $bottle = brand_bottle_url($b['name']); ?>
        <li><a href="<?= h(url('/shop.php', ['brand' => $b['id']])) ?>"<?= $currentBrand === (int) $b['id'] ? ' aria-current="page"' : '' ?>>
          <?php if ($bottle): ?><img src="<?= h($bottle) ?>" alt="" width="12" height="21" loading="lazy"><?php endif; ?><?= h($b['name']) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </nav>
</header>

<?php require APP_ROOT . '/templates/partials/flash.php'; ?>

<main id="main" tabindex="-1">
  <?= $content ?>
</main>

<footer class="site-footer">
  <p class="container footer-brand" aria-hidden="true"><?= logo_html(96) ?></p>
  <div class="container footer-grid">
    <div>
      <p class="muted">Bottled water packs for shops, kiosks and events. Three shops, pickup or delivery by tricycle, Bolt, Yango or Uber.</p>
    </div>
    <div>
      <p class="footer-title">Shops</p>
      <ul class="plain-list">
        <?php foreach (Catalog::shops() as $shop): ?>
          <li><?= h($shop['name']) ?> · <?= h($shop['area']) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div>
      <p class="footer-title">Talk to us</p>
      <ul class="plain-list">
        <?php if (Settings::get('whatsapp_number') !== ''): ?>
          <li><a href="<?= h(WhatsApp::link(Settings::get('whatsapp_number'), 'Hello, I have a question about an order.')) ?>" rel="noopener" target="_blank">WhatsApp: <?= h(local_phone(Settings::get('whatsapp_number'))) ?></a></li>
        <?php endif; ?>
        <?php if (Settings::get('instagram_url') !== ''): ?>
          <li><a href="<?= h(Settings::get('instagram_url')) ?>" rel="noopener" target="_blank">Instagram</a></li>
        <?php endif; ?>
        <li><?= h(Settings::get('opening_hours')) ?></li>
      </ul>
    </div>
  </div>
  <p class="container muted small">© <?= date('Y') ?> <?= h($storeName) ?>. Prices are per pack, in Ghana cedis.</p>
</footer>
</body>
</html>
