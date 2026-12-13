<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Paystack sends the customer back here after paying.
 * We ask Paystack directly whether the payment succeeded and whether the
 * amount matches the order; the browser's word is never trusted.
 */
require dirname(__DIR__) . '/src/bootstrap.php';

$reference = Validator::cleanLine($_GET['reference'] ?? $_GET['trxref'] ?? '');
if ($reference === '' || !preg_match('/^[A-Za-z0-9\-]{5,60}$/', $reference)) {
    flash('error', 'That payment link is not valid.');
    redirect('/account.php');
}
$order = OrderService::findByReference($reference);
if ($order === null) {
    flash('error', 'We could not find the order for that payment.');
    redirect('/account.php');
}

if ($order['payment_status'] !== 'paid') {
    try {
        $result = Paystack::settle($order);
        if ($result['ok']) {
            flash('success', 'Payment received for order ' . $order['order_no'] . '. Thank you! We will confirm delivery on WhatsApp.');
        } else {
            Database::run('UPDATE orders SET payment_status = "failed" WHERE id = ? AND payment_status <> "paid"', [$order['id']]);
            flash('error', 'The payment did not go through (' . $result['message'] . '). Your order is saved: you can try again or pay on delivery.');
        }
    } catch (RuntimeException $e) {
        error_log('[Skyden] ' . $e->getMessage());
        flash('warning', 'We could not check the payment just now. Refresh this page in a minute; if money left your account it will show as paid.');
    }
}

redirect('/order.php', ['no' => $order['order_no'], 't' => order_token($order['order_no'])]);
