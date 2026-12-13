<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Cart changes: add, update quantity, remove, empty.
 * POST only, with CSRF check. Quantities are checked against live stock.
 * Responds with a redirect (normal form post) or JSON (when app.js sends it).
 */
require dirname(__DIR__) . '/src/bootstrap.php';
require_post();

$wantsJson = ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
$action = $_POST['action'] ?? '';

/** Finish the request with a message, as JSON or as a flash + redirect. */
$respond = function (string $type, string $message, string $fallback = '/cart.php') use ($wantsJson): never {
    if ($wantsJson) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => $type === 'success', 'type' => $type, 'message' => $message, 'count' => Cart::count()]);
        exit;
    }
    flash($type, $message);
    redirect(back_path($fallback));
};

if ($action === 'clear') {
    Cart::clear();
    $respond('success', 'Your cart is now empty.');
}

$variantId = input_id($_POST, 'variant_id');
if ($variantId === null || !Cart::variantIsForSale($variantId)) {
    $respond('error', 'That pack is no longer available.');
}

if ($action === 'remove') {
    Cart::set($variantId, 0);
    $respond('success', 'Removed from your cart.');
}

// add / update both need a valid quantity.
$v = (new Validator($_POST))->integer('qty', 'Quantity', $action === 'update' ? 0 : 1, Cart::MAX_QTY);
if ($v->fails()) {
    $respond('error', $v->errors()['qty']);
}
$qty = $v->clean()['qty'];

$item = Database::one('SELECT p.name, v.bottle_ml, v.pack_qty FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ?', [$variantId]);
$name = $item['name'] . ' (' . pack_label((int) $item['bottle_ml'], (int) $item['pack_qty']) . ')';
$available = array_sum(Catalog::stockByShop($variantId));
$inCart = Cart::lines()[$variantId] ?? 0;
$wanted = $action === 'update' ? $qty : $inCart + $qty;

if ($available === 0) {
    $respond('error', "Sorry, $name is out of stock.");
}
if ($wanted > $available) {
    Cart::set($variantId, $available);
    $respond('warning', "Only $available packs of $name are in stock, so your cart now has $available.");
}

if ($action === 'update') {
    Cart::set($variantId, $qty);
    $respond('success', $qty === 0 ? "Removed $name." : "Updated $name to $qty " . ($qty === 1 ? 'pack' : 'packs') . '.');
}
if ($action === 'add') {
    $total = Cart::add($variantId, $qty);
    $respond('success', "Added $qty × $name. You now have $total in your cart.", '/shop.php');
}

$respond('error', 'Unknown cart action.');
