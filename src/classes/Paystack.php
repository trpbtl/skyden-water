<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Paystack
 * Mobile Money and card payments in GHS.
 *  - initialize(): asks Paystack for a checkout page and returns its URL.
 *  - verify(): asks Paystack whether a payment really succeeded. The site
 *    never trusts the browser's word that a payment worked.
 *  - settle(): checks an order's payment with Paystack and marks it paid.
 *    Used by the page the customer returns to (pay-callback.php) and by
 *    Paystack's own message to the store (paystack-webhook.php), so an order
 *    is marked paid even if the customer closes the tab after paying.
 * Keys come from PAYSTACK_SECRET_KEY (use the sk_test_... key while testing).
 */

declare(strict_types=1);

final class Paystack
{
    private const API = 'https://api.paystack.co';

    public static function isConfigured(): bool
    {
        return env('PAYSTACK_SECRET_KEY') !== null;
    }

    public static function isTestMode(): bool
    {
        return str_starts_with((string) env('PAYSTACK_SECRET_KEY'), 'sk_test_');
    }

    /** Start a payment. Returns Paystack's checkout URL. */
    public static function initialize(string $email, float $amountGhs, string $reference, string $callbackUrl, array $metadata = []): string
    {
        $response = self::request('POST', '/transaction/initialize', [
            'email'        => $email,
            'amount'       => (int) round($amountGhs * 100),  // Paystack counts in pesewas
            'currency'     => 'GHS',
            'reference'    => $reference,
            'callback_url' => $callbackUrl,
            'channels'     => ['mobile_money', 'card'],
            'metadata'     => $metadata,
        ]);
        if (empty($response['status']) || empty($response['data']['authorization_url'])) {
            throw new RuntimeException('Paystack could not start the payment: ' . ($response['message'] ?? 'unknown error'));
        }
        return $response['data']['authorization_url'];
    }

    /** Ask Paystack for the result. Returns ['paid' => bool, 'amount' => GHS, 'message' => string]. */
    public static function verify(string $reference): array
    {
        $response = self::request('GET', '/transaction/verify/' . rawurlencode($reference));
        $data = $response['data'] ?? [];
        return [
            'paid'     => ($data['status'] ?? '') === 'success',
            'amount'   => isset($data['amount']) ? $data['amount'] / 100 : 0.0,
            'currency' => $data['currency'] ?? '',
            'message'  => $data['gateway_response'] ?? ($response['message'] ?? 'No response'),
        ];
    }

    /**
     * Ask Paystack about the order's payment and mark the order paid when it succeeded
     * for the full amount in GHS. Returns the verify() result plus 'ok' (paid and amount right).
     */
    public static function settle(array $order): array
    {
        $result = self::verify((string) $order['paystack_ref']);
        $result['ok'] = $result['paid'] && $result['currency'] === 'GHS'
            && abs($result['amount'] - (float) $order['total']) < 0.01;
        if ($result['ok']) {
            Database::run('UPDATE orders SET payment_status = "paid" WHERE id = ? AND payment_status <> "paid"', [$order['id']]);
        }
        return $result;
    }

    /** True when a webhook body really comes from Paystack (signed with our secret key). */
    public static function validSignature(string $body, string $signature): bool
    {
        return self::isConfigured() && $signature !== ''
            && hash_equals(hash_hmac('sha512', $body, (string) env('PAYSTACK_SECRET_KEY')), $signature);
    }

    private static function request(string $method, string $path, ?array $body = null): array
    {
        if (!self::isConfigured()) {
            throw new RuntimeException('Online payment is not set up yet.');
        }
        $ch = curl_init(self::API . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . env('PAYSTACK_SECRET_KEY'),
                'Content-Type: application/json',
            ],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $raw = curl_exec($ch);
        $error = curl_error($ch);
        if ($raw === false) {
            throw new RuntimeException('Could not reach Paystack: ' . $error);
        }
        return json_decode((string) $raw, true) ?? [];
    }
}
