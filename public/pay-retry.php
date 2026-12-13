<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/** Try a Paystack payment again for an unpaid order (new reference each time). */
require dirname(__DIR__) . '/src/bootstrap.php';
require_post();
$user = Auth::requireLogin();

$id = input_id($_POST, 'order_id');
$order = $id ? OrderService::find($id) : null;
if ($order === null || (int) $order['user_id'] !== (int) $user['id']) {
    flash('error', 'Order not found.');
    redirect('/account.php');
}
if ($order['payment_status'] === 'paid' || $order['status'] === 'cancelled' || $order['payment_method'] !== 'paystack') {
    flash('info', 'This order does not need an online payment.');
    redirect('/order.php', ['no' => $order['order_no']]);
}

$reference = $order['order_no'] . '-' . bin2hex(random_bytes(3));
Database::run('UPDATE orders SET paystack_ref = ?, payment_status = "unpaid" WHERE id = ?', [$reference, $order['id']]);
try {
    header('Location: ' . Paystack::initialize($user['email'], (float) $order['total'], $reference, absolute_url('/pay-callback.php'), ['order_no' => $order['order_no']]));
    exit;
} catch (RuntimeException $e) {
    error_log('[Skyden] ' . $e->getMessage());
    flash('error', 'We could not open the payment page. Please try again later or pay on delivery.');
    redirect('/order.php', ['no' => $order['order_no']]);
}
