<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * The checkout map asks here for the road distance and the delivery fees for a pin (JSON).
 * GET shop=<id>&lat=<..>&lng=<..>. Only for logged-in customers (checkout needs a login anyway),
 * and each visitor is limited in Delivery::route(), so the free route server is not abused.
 * The prices are only shown; checkout.php works them out again before the order is saved.
 */
require dirname(__DIR__) . '/src/bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$reply = function (array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data);
    exit;
};

if (!Auth::check()) {
    $reply(['ok' => false, 'error' => 'Please log in again.'], 401);
}
$shopId = input_id($_GET, 'shop');
$shop = $shopId ? Database::one('SELECT * FROM shops WHERE id = ? AND is_active = 1', [$shopId]) : null;
if ($shop === null) {
    $reply(['ok' => false, 'error' => 'Choose a shop first.'], 422);
}

$quote = Delivery::quote($shop, $_GET['lat'] ?? '', $_GET['lng'] ?? '');
$reply($quote + ['shop' => ['name' => $shop['name'], 'lat' => (float) $shop['latitude'], 'lng' => (float) $shop['longitude']]], $quote['ok'] ? 200 : 422);
