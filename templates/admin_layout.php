<?php
/** Layout for the owner's dashboard. Expects $title and $content. */
$storeName = Settings::get('store_name');
$theme = current_theme();
$admin = Auth::user();
$initials = implode('', array_map(fn($w) => mb_strtoupper(mb_substr($w, 0, 1)), array_slice(preg_split('/\s+/', trim($admin['full_name'] ?? 'Owner')), 0, 2)));
$page = basename($_SERVER['SCRIPT_NAME'] ?? '');
$pending = (int) Database::value('SELECT COUNT(*) FROM orders WHERE status = "pending"');
Inventory::syncAlerts();                 // keeps low-stock alerts in step with the shelves
$unseenAlerts = Inventory::unseenAlerts();
$links = [
    'index.php'     => 'Overview',
    'orders.php'    => 'Orders' . ($pending ? ' <span class="pill">' . $pending . '</span>' : ''),
    'alerts.php'    => 'Alerts' . ($unseenAlerts ? ' <span class="pill pill-bell"><span aria-hidden="true">🔔</span> ' . $unseenAlerts . '<span class="visually-hidden"> new</span></span>' : ''),
    'new-order.php' => 'Phone order',
    'stock.php'     => 'Stock',
    'products.php'  => 'Products',
    'brands.php'    => 'Brands',
    'shops.php'     => 'Shops',
    'riders.php'    => 'Riders',
    'settings.php'  => 'Settings',
];
// Pages that belong under a menu item.
$parent = ['order.php' => 'orders.php', 'product-edit.php' => 'products.php'][$page] ?? $page;
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= h($theme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="robots" content="noindex">
  <title><?= h($title) ?> · Admin · <?= h($storeName) ?></title>
<?php require APP_ROOT . '/templates/partials/head_meta.php'; ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anton&amp;family=Inter+Tight:wght@400;500;600;700&amp;display=swap">
  <?= page_assets_html('css') ?>
  <link rel="stylesheet" href="<?= h(asset('/assets/css/style.css')) ?>">
  <script src="<?= h(asset('/assets/js/app.js')) ?>" defer></script>
  <?= page_assets_html('js') ?>
</head>
<body class="admin">
<a class="skip-link" href="#main">Skip to content</a>
<div class="admin-shell">
  <header class="admin-top">
    <a class="brand admin-top-brand" href="<?= h(url('/admin/index.php')) ?>">
      <img src="<?= h(url('/assets/img/favicon.svg')) ?>" alt="" width="26" height="26"><span><?= h($storeName) ?></span>
    </a>
    <div class="admin-top-actions">
      <a class="icon-btn bell-btn" href="<?= h(url('/admin/alerts.php')) ?>" aria-label="Low-stock alerts<?= $unseenAlerts ? ', ' . $unseenAlerts . ' new' : '' ?>" title="Low-stock alerts">
        <span aria-hidden="true">🔔</span><?php if ($unseenAlerts): ?><span class="bell-count" aria-hidden="true"><?= $unseenAlerts ?></span><?php endif; ?>
      </a>
      <div class="theme-switch" role="group" aria-label="Colour theme">
        <?php foreach (['light' => ['☀', 'Light'], 'dark' => ['☾', 'Dark'], 'auto' => ['◐', 'Auto']] as $mode => [$icon, $label]): ?>
          <a href="<?= h(url('/theme.php', ['set' => $mode, 'return' => current_path()])) ?>" data-theme-set="<?= $mode ?>"<?= $theme === $mode ? ' aria-current="true"' : '' ?> title="<?= $mode === 'auto' ? 'Follow my phone or computer setting' : $label . ' mode' ?>">
            <span aria-hidden="true"><?= $icon ?></span><span class="theme-label"><?= $label ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <details class="profile-menu">
        <summary aria-label="Account menu">
          <span class="avatar" aria-hidden="true"><?= h($initials) ?></span>
          <span class="profile-name"><?= h($admin['full_name'] ?? 'Owner') ?><small>Owner</small></span>
        </summary>
        <div class="profile-pop">
          <p class="profile-head"><strong><?= h($admin['full_name'] ?? 'Owner') ?></strong><span class="muted small"><?= h($admin['email'] ?? '') ?></span></p>
          <a href="<?= h(url('/admin/settings.php')) ?>">Store settings</a>
          <a href="<?= h(url('/admin/alerts.php')) ?>">Low-stock alerts</a>
          <a href="<?= h(url('/index.php')) ?>">View shop ↗</a>
          <form action="<?= h(url('/logout.php')) ?>" method="post">
            <?= csrf_field() ?>
            <button type="submit" class="link-btn">Log out</button>
          </form>
        </div>
      </details>
    </div>
  </header>

  <aside class="admin-side">
    <a class="brand admin-side-brand" href="<?= h(url('/admin/index.php')) ?>">
      <img src="<?= h(url('/assets/img/favicon.svg')) ?>" alt="" width="26" height="26"><span><?= h($storeName) ?></span>
    </a>
    <nav class="admin-nav" aria-label="Admin">
      <?php foreach ($links as $file => $label): ?>
        <a href="<?= h(url('/admin/' . $file)) ?>"<?= $parent === $file ? ' aria-current="page"' : '' ?>><?= $label ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-side-foot">
      <a href="<?= h(url('/index.php')) ?>">View shop ↗</a>
    </div>
  </aside>

  <div class="admin-main">
    <?php require APP_ROOT . '/templates/partials/flash.php'; ?>
    <?php if ($unseenAlerts && $page !== 'alerts.php'): ?>
      <div class="alert-bar" role="status">
        <span class="alert-bell" aria-hidden="true">🔔</span>
        <span><strong><?= $unseenAlerts ?> new low-stock alert<?= $unseenAlerts === 1 ? '' : 's' ?>.</strong> Some packs are running out at your shops.</span>
        <a class="btn btn-small" href="<?= h(url('/admin/alerts.php')) ?>">See alerts</a>
      </div>
    <?php endif; ?>
    <main id="main" tabindex="-1" class="admin-content">
      <?= $content ?>
    </main>
  </div>
</div>
</body>
</html>
