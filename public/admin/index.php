<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Owner dashboard: business charts (sales, brands, shops, delivery, busy hours) on top,
 * then what needs attention today.
 * Charts are drawn on the server as SVG/HTML, so they show without JavaScript; dashboard.js adds the hover details.
 *  - orders waiting for confirmation (and any past their promised time),
 *  - low stock and stock about to expire,
 *  - "I'm busy" switch that tells customers when she'll confirm orders.
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('overview');

// --- Busy mode form ------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $choice = $_POST['busy'] ?? '';
    if ($choice === 'off') {
        Settings::set('busy_until', '');
        flash('success', 'Busy mode is off. New orders show your normal confirmation time.');
    } elseif ($choice === 'custom') {
        $raw = Validator::cleanLine($_POST['busy_until'] ?? '');
        $time = DateTime::createFromFormat('Y-m-d\TH:i', $raw);
        if ($time === false || $time->format('Y-m-d\TH:i') !== $raw) {
            keep_form_state(['busy_until' => 'Choose a date and time.'], $_POST);
            flash('error', 'Choose when you will be free again.');
        } elseif ($time->getTimestamp() <= time()) {
            keep_form_state(['busy_until' => 'This time has already passed.'], $_POST);
            flash('error', 'The "busy until" time must be in the future.');
        } elseif ($time->getTimestamp() > time() + 7 * 86400) {
            keep_form_state(['busy_until' => 'Pick a time within the next 7 days.'], $_POST);
            flash('error', 'Busy mode can be set for up to 7 days.');
        } else {
            Settings::set('busy_until', $time->format('Y-m-d H:i:s'));
            flash('success', 'Busy until ' . $time->format('D j M, g:i A') . '. Customers will see when you will confirm.');
        }
    } elseif (in_array($choice, ['1', '2', '4'], true)) {
        $until = (new DateTimeImmutable())->modify('+' . $choice . ' hours');
        Settings::set('busy_until', $until->format('Y-m-d H:i:s'));
        flash('success', 'Busy until ' . $until->format('g:i A') . '.');
    } else {
        flash('error', 'Please choose a busy option.');
    }
    redirect('/admin/index.php');
}

// Which shop to show: all shops (default) or one of them.
$shopList = Database::all('SELECT id, name, area FROM shops ORDER BY id');
$shopId = (int) ($_GET['shop'] ?? 0);
$shop = null;
foreach ($shopList as $s) { if ((int) $s['id'] === $shopId) { $shop = $s; } }
if ($shop === null) { $shopId = 0; }
$where = $shopId ? ' WHERE shop_id = ' . $shopId : '';   // int, safe to put in the SQL

$warnDays = (int) Settings::get('expiry_warning_days');
$stats = Database::one('SELECT
        SUM(status = "pending") AS pending,
        SUM(status = "pending" AND confirm_by < NOW()) AS overdue,
        SUM(DATE(created_at) = CURDATE()) AS today,
        SUM(CASE WHEN status <> "cancelled" AND created_at >= DATE_FORMAT(CURDATE(), "%Y-%m-01") THEN total ELSE 0 END) AS month_sales,
        SUM(status IN ("confirmed","out_for_delivery","ready_for_pickup")) AS in_progress
    FROM orders' . $where);
$packs = (int) Database::value('SELECT COALESCE(SUM(qty_remaining), 0) FROM stock_batches WHERE expiry_date >= CURDATE()' . ($shopId ? ' AND shop_id = ' . $shopId : ''));
Inventory::syncAlerts();
$low = Inventory::alerts($shopId ?: null);   // open low-stock alerts (per shop)
$expiring = Inventory::expiring($warnDays);
if ($shop) { $expiring = array_values(array_filter($expiring, fn($b) => (int) $b['shop_id'] === $shopId)); }
$toConfirm = Database::all('SELECT o.id, o.order_no, o.customer_name, o.total, o.confirm_by, o.delivery_method, o.created_at, s.name AS shop_name
    FROM orders o JOIN shops s ON s.id = o.shop_id WHERE o.status = "pending"' . ($shopId ? ' AND o.shop_id = ' . $shopId : '') . ' ORDER BY o.confirm_by LIMIT 8');
$busy = Settings::isBusy();

$range = (int) ($_GET['range'] ?? 30);
$r = Analytics::report($range, $shopId ?: null);
/** Dashboard link that keeps the chosen range and shop. */
$dashUrl = static fn(array $change) => url('/admin/index.php', array_filter($change + ['range' => $r['days'], 'shop' => $shopId]));
$brandNames = array_keys($r['brands']);
page_asset('js', asset('/assets/js/dashboard.js'));

/** Short money for chart axes: GH₵ 1.2k */
$short = static fn(float $v): string => 'GH₵ ' . ($v >= 1000 ? rtrim(rtrim(number_format($v / 1000, 1), '0'), '.') . 'k' : number_format($v));
/** "+12%" / "-4%" change badge. */
$delta = static function (float $now, float $before) use ($r): string {
    $c = Analytics::change($now, $before);
    if ($c === null) { return '<span class="delta">new</span>'; }
    $up = $c >= 0;
    return '<span class="delta ' . ($up ? 'up' : 'down') . '"><span aria-hidden="true">' . ($up ? '▲' : '▼') . '</span> '
        . ($up ? '+' : '−') . number_format(abs($c), 0) . '%<span class="visually-hidden"> compared with the ' . (int) $r['days'] . ' days before</span></span>';
};
/** Tiny trend line for a KPI tile. */
$spark = static function (array $values): string {
    $n = count($values); $max = max($values ?: [1]) ?: 1; $pts = [];
    foreach ($values as $i => $v) { $pts[] = round($i / max(1, $n - 1) * 120, 1) . ',' . round(30 - $v / $max * 26, 1); }
    return '<svg class="spark" viewBox="0 0 120 32" preserveAspectRatio="none" aria-hidden="true"><polyline points="' . implode(' ', $pts) . '"/></svg>';
};

// --- Revenue line chart geometry (SVG drawn here, so it shows without JavaScript) ---
$W = 720; $H = 260; $padL = 56; $padR = 12; $padT = 14; $padB = 30;
$rev = array_column($r['daily'], 'revenue');
$top = max($rev ?: [0]);
$step = $top > 0 ? 10 ** floor(log10($top / 4)) : 100;
foreach ([1, 2, 2.5, 5, 10] as $m) { if ($top / ($step * $m) <= 4) { $step *= $m; break; } }
$yMax = max($step * 4, $step * ceil($top / $step));
$xOf = static fn(int $i) => $padL + ($W - $padL - $padR) * ($i / max(1, count($rev) - 1));
$yOf = static fn(float $v) => $padT + ($H - $padT - $padB) * (1 - $v / $yMax);
$line = [];
foreach ($rev as $i => $v) { $line[] = round($xOf($i), 1) . ',' . round($yOf($v), 1); }
$area = 'M' . round($xOf(0), 1) . ',' . ($H - $padB) . ' L' . implode(' L', $line) . ' L' . round($xOf(count($rev) - 1), 1) . ',' . ($H - $padB) . ' Z';
$xEvery = max(1, (int) ceil(count($rev) / 7));
$points = array_map(fn($d) => ['d' => date('D j M', strtotime($d['date'])), 'r' => round($d['revenue'], 2), 'o' => $d['orders']], $r['daily']);

// --- Donut: revenue by brand ---
$brandTotal = array_sum($r['brands']) ?: 1;
$arcs = []; $angle = -M_PI / 2;
foreach ($r['brands'] as $name => $v) {
    $sweep = $v / $brandTotal * 2 * M_PI;
    if ($sweep <= 0) { $angle += $sweep; continue; }
    $a2 = $angle + $sweep; $large = $sweep > M_PI ? 1 : 0;
    $p = static fn($rad, $a) => round(110 + $rad * cos($a), 2) . ',' . round(110 + $rad * sin($a), 2);
    $arcs[] = ['name' => $name, 'value' => $v, 'pct' => $v / $brandTotal * 100,
        'd' => 'M' . $p(100, $angle) . ' A100,100 0 ' . $large . ' 1 ' . $p(100, $a2) . ' L' . $p(62, $a2) . ' A62,62 0 ' . $large . ' 0 ' . $p(62, $angle) . ' Z'];
    $angle = $a2;
}
$slot = array_flip($brandNames);   // colour follows the brand, never its rank

$heatMax = max(array_map('max', $r['heat'])) ?: 1;
$dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
$shopMax = max(array_column($r['shops'], 'revenue') ?: [1]) ?: 1;
$methodMax = max($r['methods'] ?: [1]) ?: 1;
$methodTotal = array_sum($r['methods']) ?: 1;
$payTotal = array_sum($r['pay']) ?: 1;

ob_start(); ?>
<div class="page-head dash-head">
  <div>
    <p class="eyebrow">Good <?= (int) date('G') < 12 ? 'morning' : ((int) date('G') < 17 ? 'afternoon' : 'evening') ?> · <?= date('l j F Y') ?></p>
    <h1><?= $shop ? h($shop['area']) . ' shop' : 'Business overview' ?></h1>
    <?php if ($r['demo']): ?><p class="demo-badge" title="DEMO_MODE is on. Set DEMO_MODE=0 to use real orders.">Demo data: sample sales for showing the dashboard</p><?php endif; ?>
  </div>
  <nav class="range-tabs" aria-label="Date range">
    <?php foreach (Analytics::RANGES as $d => $label): ?>
      <a href="<?= h($dashUrl(['range' => $d])) ?>"<?= $r['days'] === $d ? ' aria-current="true"' : '' ?>><?= $d ?> days<span class="visually-hidden"> (<?= h($label) ?>)</span></a>
    <?php endforeach; ?>
  </nav>
</div>

<nav class="shop-tabs" aria-label="Shop">
  <a href="<?= h($dashUrl(['shop' => 0])) ?>"<?= $shopId ? '' : ' aria-current="true"' ?>>All shops</a>
  <?php foreach ($shopList as $s): ?>
    <a href="<?= h($dashUrl(['shop' => (int) $s['id']])) ?>"<?= $shopId === (int) $s['id'] ? ' aria-current="true"' : '' ?>><?= h($s['area']) ?><span class="muted small"> <?= h($s['name']) ?></span></a>
  <?php endforeach; ?>
</nav>

<div class="attention">
  <a href="<?= h(url('/admin/orders.php', ['status' => 'pending'])) ?>"><strong><?= (int) $stats['pending'] ?></strong> to confirm<?php if ($stats['overdue']): ?> <span class="danger">(<?= (int) $stats['overdue'] ?> late)</span><?php endif; ?></a>
  <a href="<?= h(url('/admin/orders.php', ['status' => 'active'])) ?>"><strong><?= (int) $stats['in_progress'] ?></strong> in progress</a>
  <a href="<?= h(url('/admin/alerts.php')) ?>"><strong><?= count($low) ?></strong> low on stock</a>
  <a href="<?= h(url('/admin/stock.php', ['view' => 'expiring'])) ?>"><strong><?= count($expiring) ?></strong> batches expiring</a>
  <span><strong><?= $packs ?></strong> packs on the shelves</span>
</div>

<div class="kpi-grid">
  <?php foreach ([
      ['Revenue', money($r['now']['revenue']), $delta($r['now']['revenue'], $r['before']['revenue']), array_column($r['daily'], 'revenue')],
      ['Orders', number_format($r['now']['orders']), $delta($r['now']['orders'], $r['before']['orders']), array_column($r['daily'], 'orders')],
      ['Average order', money($r['now']['avg']), $delta($r['now']['avg'], $r['before']['avg']), null],
      ['Packs sold', number_format($r['now']['packs']), $delta($r['now']['packs'], $r['before']['packs']), array_column($r['daily'], 'packs')],
  ] as [$label, $value, $change, $trend]): ?>
    <div class="card kpi">
      <span class="stat-label"><?= h($label) ?></span>
      <span class="stat-value"><?= h($value) ?></span>
      <span class="kpi-foot"><?= $change ?> <span class="muted small">vs previous <?= $r['days'] ?> days</span></span>
      <?= $trend ? $spark($trend) : '' ?>
    </div>
  <?php endforeach; ?>
</div>

<div class="dash-grid">
  <section class="card chart-card span-2">
    <div class="section-head"><h2 class="h3">Revenue per day</h2><span class="muted small"><?= h($r['from']->format('j M')) ?> – <?= h($r['to']->format('j M Y')) ?></span></div>
    <div class="line-chart" data-line-chart data-points="<?= h(json_encode($points)) ?>">
      <svg viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="Revenue per day, <?= h(Analytics::RANGES[$r['days']]) ?>. Highest day <?= h(money($top)) ?>.">
        <?php for ($v = 0; $v <= $yMax + 0.01; $v += $step): ?>
          <line class="grid" x1="<?= $padL ?>" x2="<?= $W - $padR ?>" y1="<?= round($yOf($v), 1) ?>" y2="<?= round($yOf($v), 1) ?>"/>
          <text class="axis" x="<?= $padL - 8 ?>" y="<?= round($yOf($v), 1) + 4 ?>" text-anchor="end"><?= h($short($v)) ?></text>
        <?php endfor; ?>
        <?php foreach ($r['daily'] as $i => $d): if ($i % $xEvery !== 0 && $i !== count($rev) - 1) { continue; } ?>
          <text class="axis" x="<?= round($xOf($i), 1) ?>" y="<?= $H - 8 ?>" text-anchor="<?= $i === 0 ? 'start' : ($i === count($rev) - 1 ? 'end' : 'middle') ?>"><?= h(date('j M', strtotime($d['date']))) ?></text>
        <?php endforeach; ?>
        <path class="area" d="<?= $area ?>"/>
        <polyline class="line" points="<?= implode(' ', $line) ?>"/>
        <line class="cross" data-cross x1="0" x2="0" y1="<?= $padT ?>" y2="<?= $H - $padB ?>" visibility="hidden"/>
        <circle class="dot" data-dot r="5" cx="0" cy="0" visibility="hidden"/>
        <rect class="hit" data-hit x="<?= $padL ?>" y="<?= $padT ?>" width="<?= $W - $padL - $padR ?>" height="<?= $H - $padT - $padB ?>" data-pad-l="<?= $padL ?>" data-pad-r="<?= $padR ?>" data-w="<?= $W ?>" data-ymax="<?= $yMax ?>" data-pad-t="<?= $padT ?>" data-pad-b="<?= $padB ?>" data-h="<?= $H ?>"/>
      </svg>
    </div>
    <details class="table-view">
      <summary>Show as a table</summary>
      <div class="table-wrap"><table class="table"><thead><tr><th>Day</th><th class="num">Orders</th><th class="num">Packs</th><th class="num">Revenue</th></tr></thead><tbody>
        <?php foreach (array_reverse($r['daily']) as $d): ?><tr><td><?= h(date('D j M', strtotime($d['date']))) ?></td><td class="num"><?= $d['orders'] ?></td><td class="num"><?= $d['packs'] ?></td><td class="num"><?= h(money($d['revenue'])) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </details>
  </section>

  <section class="card chart-card">
    <div class="section-head"><h2 class="h3">Sales by brand</h2></div>
    <div class="donut-wrap" data-donut>
      <svg class="donut" viewBox="0 0 220 220" role="img" aria-label="Share of sales by brand">
        <?php foreach ($arcs as $a): ?>
          <path class="slice c<?= $slot[$a['name']] % 8 + 1 ?>" d="<?= $a['d'] ?>" tabindex="0" data-name="<?= h($a['name']) ?>" data-tip="<?= h($a['name'] . ': ' . money($a['value']) . ' (' . number_format($a['pct'], 1) . '%)') ?>" data-pct="<?= number_format($a['pct'], 0) ?>%"><title><?= h($a['name'] . ' ' . number_format($a['pct'], 1) . '%') ?></title></path>
        <?php endforeach; ?>
        <text class="donut-big" x="110" y="108" text-anchor="middle" data-donut-big><?= h($short($brandTotal)) ?></text>
        <text class="donut-small" x="110" y="130" text-anchor="middle" data-donut-small>all brands</text>
      </svg>
      <ul class="legend">
        <?php foreach ($r['brands'] as $name => $v): ?>
          <li data-legend="<?= h($name) ?>"><span class="swatch c<?= $slot[$name] % 8 + 1 ?>"></span><span><?= h($name) ?></span><span class="muted"><?= number_format($v / $brandTotal * 100, 0) ?>%</span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>

  <section class="card chart-card">
    <div class="section-head"><h2 class="h3">Revenue by shop</h2><?php if ($shop): ?><span class="muted small">all shops, for comparison</span><?php endif; ?></div>
    <ul class="hbars">
      <?php foreach ($r['shops'] as $s): ?>
        <li data-tip="<?= h($s['label'] . ': ' . money($s['revenue']) . ' from ' . $s['orders'] . ' orders') ?>" tabindex="0"<?= $s['id'] === $shopId ? ' class="is-picked"' : '' ?>>
          <span class="hbar-label"><?= h($s['label']) ?></span>
          <svg class="hbar-track" viewBox="0 0 100 14" preserveAspectRatio="none" aria-hidden="true"><rect class="hbar" width="<?= max(0.5, round($s['revenue'] / $shopMax * 100, 1)) ?>" height="14"/></svg>
          <span class="hbar-value"><?= h($short($s['revenue'])) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
    <h3 class="h4">How customers pay</h3>
    <?php $online = round($r['pay']['paystack'] / $payTotal * 100, 1); ?>
    <svg class="split-bar" viewBox="0 0 100 14" preserveAspectRatio="none" role="img" aria-label="Paid online <?= round($online) ?>%, cash <?= round(100 - $online) ?>%">
      <rect class="c1" width="<?= max(0, $online - 0.4) ?>" height="14" data-tip="MoMo / card (Paystack): <?= h(money($r['pay']['paystack'])) ?>"/>
      <rect class="c2" x="<?= $online + 0.4 ?>" width="<?= max(0, 99.6 - $online) ?>" height="14" data-tip="Cash on delivery: <?= h(money($r['pay']['cash'])) ?>"/>
    </svg>
    <ul class="legend legend-row">
      <li><span class="swatch c1"></span>MoMo / card <span class="muted"><?= round($r['pay']['paystack'] / $payTotal * 100) ?>%</span></li>
      <li><span class="swatch c2"></span>Cash <span class="muted"><?= round($r['pay']['cash'] / $payTotal * 100) ?>%</span></li>
    </ul>
  </section>

  <section class="card chart-card">
    <div class="section-head"><h2 class="h3">How orders are delivered</h2></div>
    <ul class="hbars">
      <?php foreach ($r['methods'] as $key => $count): $opt = Delivery::OPTIONS[$key]; ?>
        <li data-tip="<?= h($opt['name'] . ': ' . $count . ' orders (' . round($count / $methodTotal * 100) . '%)') ?>" tabindex="0">
          <span class="hbar-label"><?php if ($opt['logo']): ?><img src="<?= h(url($opt['logo'])) ?>" alt="" width="28" height="18"><?php else: ?><span class="logo-blank" aria-hidden="true">🏪</span><?php endif; ?> <?= h($opt['short'] ?? $opt['name']) ?></span>
          <svg class="hbar-track" viewBox="0 0 100 14" preserveAspectRatio="none" aria-hidden="true"><rect class="hbar" width="<?= max(0.5, round($count / $methodMax * 100, 1)) ?>" height="14"/></svg>
          <span class="hbar-value"><?= $count ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="card chart-card">
    <div class="section-head"><h2 class="h3">Busiest times</h2><span class="muted small">orders per hour</span></div>
    <div class="heatmap" role="table" aria-label="Orders by day and hour">
      <div class="heat-row heat-hours" role="row"><span role="columnheader"></span><?php for ($hr = 7; $hr <= 19; $hr++): ?><span role="columnheader"><?= $hr % 2 ? ($hr > 12 ? $hr - 12 : $hr) . ($hr < 12 ? 'a' : 'p') : '' ?></span><?php endfor; ?></div>
      <?php foreach ($r['heat'] as $di => $hours): ?>
        <div class="heat-row" role="row"><span role="rowheader"><?= $dayNames[$di] ?></span>
          <?php foreach ($hours as $hr => $n): $lvl = $n ? 1 + (int) floor($n / $heatMax * 4.999) : 0; ?>
            <span role="cell" class="heat l<?= $lvl ?>" tabindex="0" data-tip="<?= h($dayNames[$di] . ' ' . date('g A', mktime($hr, 0)) . ': ' . $n . ' orders') ?>"><span class="visually-hidden"><?= $n ?></span></span>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      <div class="heat-scale" aria-hidden="true"><span>Fewer</span><i class="heat l1"></i><i class="heat l2"></i><i class="heat l3"></i><i class="heat l4"></i><i class="heat l5"></i><span>More</span></div>
    </div>
  </section>

  <section class="card chart-card span-2">
    <div class="section-head"><h2 class="h3">Best-selling packs</h2><a href="<?= h(url('/admin/products.php')) ?>">Products →</a></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Pack</th><th>Brand</th><th class="num">Packs sold</th><th class="num">Revenue</th></tr></thead>
      <tbody>
        <?php $pMax = $r['products'][0]['revenue'] ?? 1; foreach ($r['products'] as $p): ?>
          <tr><td><?= h($p['name']) ?> <span class="muted">(<?= h($p['label']) ?>)</span></td>
            <td class="nowrap"><span class="swatch c<?= ($slot[$p['brand']] ?? 0) % 8 + 1 ?>"></span> <?= h($p['brand']) ?></td>
            <td class="num"><?= number_format($p['packs']) ?></td>
            <td class="num"><svg class="cell-bar" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true"><rect width="<?= max(1, round($p['revenue'] / $pMax * 100)) ?>" height="6"/></svg><?= h(money($p['revenue'])) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$r['products']): ?><tr><td colspan="4" class="muted">No sales in this period yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
</div>

<p class="chart-tip" id="chart-tip" role="status" hidden></p>

<h2 class="dash-sub">Today's jobs<?= $shop ? ' · ' . h($shop['area']) : '' ?></h2>
<div class="admin-grid">
  <section class="card">
    <div class="section-head"><h2 class="h3">Waiting for you to confirm</h2><a href="<?= h(url('/admin/orders.php', ['status' => 'pending'])) ?>">All →</a></div>
    <?php if (!$toConfirm): ?>
      <p class="muted">Nothing waiting. 🎉</p>
    <?php else: ?>
      <ul class="list">
        <?php foreach ($toConfirm as $o): $late = strtotime($o['confirm_by']) < time(); ?>
          <li>
            <a href="<?= h(url('/admin/order.php', ['id' => $o['id']])) ?>"><strong><?= h($o['order_no']) ?></strong> · <?= h($o['customer_name']) ?></a>
            <span class="muted small"><?= h(money($o['total'])) ?> · <?= h($o['shop_name']) ?> · <?= h(OrderService::DELIVERY_METHODS[$o['delivery_method']]) ?></span>
            <span class="small <?= $late ? 'danger' : 'muted' ?>"><?= $late ? 'Late: promised by ' : 'Confirm by ' ?><?= h(nice_datetime($o['confirm_by'])) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2 class="h3">Are you busy?</h2>
    <?php if ($busy): ?>
      <p class="notice notice-warning">Busy until <strong><?= h(nice_datetime(Settings::get('busy_until'))) ?></strong>. Customers see that you'll confirm after this.</p>
    <?php else: ?>
      <p class="muted">You're available. New orders promise confirmation within <?= (int) Settings::get('confirm_buffer_minutes') ?> minutes.</p>
    <?php endif; ?>
    <form action="<?= h(url('/admin/index.php')) ?>" method="post" class="busy-form" data-validate>
      <?= csrf_field() ?>
      <div class="button-row">
        <button class="btn btn-ghost btn-small" name="busy" value="1">Busy 1 hour</button>
        <button class="btn btn-ghost btn-small" name="busy" value="2">2 hours</button>
        <button class="btn btn-ghost btn-small" name="busy" value="4">4 hours</button>
        <?php if ($busy): ?><button class="btn btn-small" name="busy" value="off">I'm free now</button><?php endif; ?>
      </div>
      <div class="field inline-field">
        <label for="busy_until">Or busy until</label>
        <input id="busy_until" type="datetime-local" name="busy_until" min="<?= date('Y-m-d\TH:i') ?>" max="<?= date('Y-m-d\TH:i', time() + 7 * 86400) ?>" value="<?= old('busy_until') ?>" data-label="Busy until"<?= invalid_attr('busy_until') ?>>
        <button class="btn btn-small" name="busy" value="custom">Set</button>
      </div>
      <?= error_html('busy_until') ?>
    </form>
  </section>

  <section class="card">
    <div class="section-head"><h2 class="h3">Low-stock alerts</h2><a href="<?= h(url('/admin/alerts.php')) ?>">All alerts →</a></div>
    <?php if (!$low): ?>
      <p class="muted">All packs are above their low-stock level.</p>
    <?php else: ?>
      <ul class="list">
        <?php foreach (array_slice($low, 0, 8) as $v): ?>
          <li<?= $v['seen_at'] === null ? ' class="is-new"' : '' ?>><span><?= h($v['product_name']) ?> <span class="muted">(<?= h($v['label']) ?>) · <?= h($v['shop_area']) ?></span></span>
            <span class="small <?= (int) $v['qty'] === 0 ? 'danger' : 'warning' ?>"><?= (int) $v['qty'] === 0 ? 'Out of stock' : (int) $v['qty'] . ' packs left (alert at ' . (int) $v['low_stock_threshold'] . ')' ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="section-head"><h2 class="h3">Expiring within <?= $warnDays ?> days</h2><a href="<?= h(url('/admin/stock.php', ['view' => 'expiring'])) ?>">Batches →</a></div>
    <?php if (!$expiring): ?>
      <p class="muted">No stock expires in the next <?= $warnDays ?> days.</p>
    <?php else: ?>
      <ul class="list">
        <?php foreach ($expiring as $b): $days = (int) $b['days_left']; ?>
          <li><span><?= h($b['product_name']) ?> <span class="muted">(<?= h(pack_label((int) $b['bottle_ml'], (int) $b['pack_qty'])) ?>) · <?= h($b['shop_name']) ?> · <?= (int) $b['qty_remaining'] ?> packs</span></span>
            <span class="small <?= $days < 0 ? 'danger' : ($days <= 30 ? 'warning' : 'muted') ?>"><?= $days < 0 ? 'Expired ' . nice_date($b['expiry_date']) . ' (not for sale)' : 'Expires ' . nice_date($b['expiry_date']) . " ($days days)" ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
<?php render_page('admin_layout', 'Overview', (string) ob_get_clean());
