<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** All orders with filters: status, shop, date range and a search box (order no, name, phone). */
require dirname(__DIR__, 2) . '/src/bootstrap.php';
Auth::requirePermission('orders');

$shops = Catalog::shops(false);
$notices = [];
$where = [];
$params = [];

$statusOptions = ['' => 'All', 'active' => 'Not finished'] + OrderService::STATUSES;
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
if (!array_key_exists($status, $statusOptions)) {
    $notices[] = 'Unknown status filter ignored.';
    $status = '';
}
if ($status === 'active') {
    $where[] = 'o.status IN ("pending","confirmed","ready_for_pickup","out_for_delivery")';
} elseif ($status !== '') {
    $where[] = 'o.status = ?';
    $params[] = $status;
}

$shop = null;
if (($_GET['shop'] ?? '') !== '') {
    $shop = input_id($_GET, 'shop');
    if ($shop === null || !in_array($shop, array_map('intval', array_column($shops, 'id')), true)) {
        $notices[] = 'Unknown shop filter ignored.';
        $shop = null;
    } else {
        $where[] = 'o.shop_id = ?';
        $params[] = $shop;
    }
}

$q = Validator::cleanLine($_GET['q'] ?? '');
if (mb_strlen($q) > 40) {
    $q = mb_substr($q, 0, 40);
    $notices[] = 'Search shortened to 40 characters.';
}
if ($q !== '') {
    $digits = preg_replace('/\D/', '', $q);
    $where[] = '(o.order_no LIKE ? OR o.customer_name LIKE ?' . (strlen($digits) >= 4 ? ' OR o.customer_phone LIKE ?' : '') . ')';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like);
    if (strlen($digits) >= 4) {
        $params[] = '%' . ltrim($digits, '0') . '%';
    }
}

$dates = [];
foreach (['from' => 'From date', 'to' => 'To date'] as $key => $label) {
    $raw = Validator::cleanLine($_GET[$key] ?? '');
    $d = DateTime::createFromFormat('!Y-m-d', $raw);
    if ($raw !== '' && ($d === false || $d->format('Y-m-d') !== $raw)) {
        $notices[] = "$label \"$raw\" is not a valid date and was ignored.";
        $raw = '';
    }
    $dates[$key] = $raw;
}
if ($dates['from'] !== '' && $dates['to'] !== '' && $dates['from'] > $dates['to']) {
    [$dates['from'], $dates['to']] = [$dates['to'], $dates['from']];
    $notices[] = 'The dates were the wrong way round, so we swapped them.';
}
if ($dates['from'] !== '') { $where[] = 'DATE(o.created_at) >= ?'; $params[] = $dates['from']; }
if ($dates['to'] !== '')   { $where[] = 'DATE(o.created_at) <= ?'; $params[] = $dates['to']; }

$orders = Database::all('SELECT o.*, s.name AS shop_name, (SELECT SUM(qty) FROM order_items WHERE order_id = o.id) AS packs
    FROM orders o JOIN shops s ON s.id = o.shop_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . '
    ORDER BY (o.status = "pending") DESC, o.created_at DESC LIMIT 200', $params);
$sum = array_sum(array_map(fn ($o) => $o['status'] === 'cancelled' ? 0 : (float) $o['total'], $orders));

ob_start(); ?>
<div class="page-head with-action">
  <h1>Orders</h1>
  <a class="btn" href="<?= h(url('/admin/new-order.php')) ?>">+ Phone order</a>
</div>

<form class="card filter-bar" method="get" action="<?= h(url('/admin/orders.php')) ?>" role="search" data-validate>
  <div class="field"><label for="q">Search</label><input id="q" type="search" name="q" maxlength="40" value="<?= h($q) ?>" placeholder="Order no, name or phone"></div>
  <div class="field"><label for="status">Status</label>
    <select id="status" name="status"><?php foreach ($statusOptions as $k => $label): ?><option value="<?= h($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="shop">Shop</label>
    <select id="shop" name="shop"><option value="">All shops</option><?php foreach ($shops as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $shop === (int) $s['id'] ? ' selected' : '' ?>><?= h($s['name']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="from">From</label><input id="from" type="date" name="from" value="<?= h($dates['from']) ?>" max="<?= date('Y-m-d') ?>"></div>
  <div class="field"><label for="to">To</label><input id="to" type="date" name="to" value="<?= h($dates['to']) ?>" max="<?= date('Y-m-d') ?>"></div>
  <div class="filter-actions"><button class="btn" type="submit">Filter</button><a class="btn btn-ghost" href="<?= h(url('/admin/orders.php')) ?>">Clear</a></div>
</form>

<?php foreach ($notices as $n): ?><p class="notice" role="status"><?= h($n) ?></p><?php endforeach; ?>
<p class="muted"><?= count($orders) ?> orders · <?= h(money($sum)) ?> (excluding cancelled)</p>

<?php if (!$orders): ?>
  <p class="empty card">No orders match these filters.</p>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <caption class="visually-hidden">Orders</caption>
      <thead><tr><th scope="col">Order</th><th scope="col">Customer</th><th scope="col">Shop / delivery</th><th scope="col">Packs</th><th scope="col">Status</th><th scope="col">Payment</th><th scope="col" class="num">Total</th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): $late = $o['status'] === 'pending' && strtotime($o['confirm_by']) < time(); ?>
        <tr<?= $late ? ' class="row-late"' : '' ?>>
          <td><a href="<?= h(url('/admin/order.php', ['id' => $o['id']])) ?>"><strong><?= h($o['order_no']) ?></strong></a><br><span class="muted small"><?= h(nice_datetime($o['created_at'])) ?> · <?= h($o['source']) ?></span></td>
          <td><?= h($o['customer_name']) ?><br><span class="muted small"><?= h(local_phone($o['customer_phone'])) ?></span></td>
          <td><?= h($o['shop_name']) ?><br><span class="muted small"><?= h(OrderService::DELIVERY_METHODS[$o['delivery_method']]) ?></span></td>
          <td><?= (int) $o['packs'] ?></td>
          <td><?= OrderService::statusBadge($o['status']) ?><?= $late ? '<br><span class="small danger">Past confirm time</span>' : '' ?></td>
          <td><span class="badge badge-pay-<?= h($o['payment_status']) ?>"><?= h(ucfirst($o['payment_status'])) ?></span></td>
          <td class="num"><?= h(money($o['total'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php render_page('admin_layout', 'Orders', (string) ob_get_clean());
