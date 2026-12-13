<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Paystack calls this address itself when a payment succeeds (set it in Paystack:
 * Settings → API Keys & Webhooks → Webhook URL = https://<your site>/paystack-webhook.php).
 * It marks the order paid even if the customer closed the tab before coming back.
 *  - The message must carry Paystack's signature (HMAC-SHA512 of the body with our secret key).
 *  - We still ask Paystack's API for the result instead of trusting the message's numbers.
 */
require dirname(__DIR__) . '/src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
$body = (string) file_get_contents('php://input');
if (!Paystack::validSignature($body, (string) ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? ''))) {
    http_response_code(401);
    exit;
}

$event = json_decode($body, true);
$reference = (string) ($event['data']['reference'] ?? '');
if (($event['event'] ?? '') === 'charge.success' && preg_match('/^[A-Za-z0-9\-]{5,60}$/', $reference)) {
    $order = OrderService::findByReference($reference);
    if ($order !== null && $order['payment_status'] !== 'paid') {
        try {
            Paystack::settle($order);
        } catch (RuntimeException $e) {
            error_log('[Skyden] webhook: ' . $e->getMessage());
            http_response_code(500);   // Paystack tries again later
            exit;
        }
    }
}
http_response_code(200);   // tell Paystack we got it, so it stops retrying
