<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** Customer's account: their orders (newest first) with status, and their details. */
require dirname(__DIR__) . '/src/bootstrap.php';

$user = Auth::requireLogin();
$orders = Database::all('SELECT o.*, s.name AS shop_name, (SELECT SUM(qty) FROM order_items WHERE order_id = o.id) AS packs
    FROM orders o JOIN shops s ON s.id = o.shop_id WHERE o.user_id = ? ORDER BY o.created_at DESC', [$user['id']]);

ob_start(); ?>
<section class="container section narrow-wide">
  <div class="page-head">
    <h1>My orders</h1>
    <p class="muted"><?= h($user['full_name']) ?><?= $user['business_name'] ? ' · ' . h($user['business_name']) : '' ?> · <?= h($user['email']) ?> · <?= h(local_phone($user['phone'])) ?></p>
    <form action="<?= h(url('/logout.php')) ?>" method="post" class="inline-form account-logout">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-ghost btn-small">Log out</button>
    </form>
  </div>
  <?php if (!$orders): ?>
    <div class="empty card">
      <p>You haven't placed an order yet.</p>
      <p><a class="btn" href="<?= h(url('/shop.php')) ?>">Start shopping</a></p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <caption class="visually-hidden">Your orders</caption>
        <thead><tr><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Packs</th><th scope="col">Status</th><th scope="col">Payment</th><th scope="col" class="num">Total</th></tr></thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
            <tr>
              <td><a href="<?= h(url('/order.php', ['no' => $o['order_no']])) ?>"><?= h($o['order_no']) ?></a></td>
              <td><?= h(nice_datetime($o['created_at'])) ?></td>
              <td><?= (int) $o['packs'] ?></td>
              <td><?= OrderService::statusBadge($o['status']) ?></td>
              <td><span class="badge badge-pay-<?= h($o['payment_status']) ?>"><?= h(ucfirst($o['payment_status'])) ?></span></td>
              <td class="num"><?= h(money($o['total'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php render_page('layout', 'My orders', (string) ob_get_clean());
