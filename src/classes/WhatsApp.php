<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * WhatsApp
 * Today the owner confirms phone orders by typing a WhatsApp message by hand.
 * This class writes those messages for her:
 *
 *  - link(): a wa.me "click to chat" link with the message already typed.
 *    One tap on her phone opens WhatsApp with the confirmation ready to send.
 *    Free, and works without any WhatsApp Business API account.
 *  - send(): if WHATSAPP_TOKEN and WHATSAPP_PHONE_ID are set (Meta's WhatsApp
 *    Cloud API), the same text is sent automatically. Optional.
 */

declare(strict_types=1);

final class WhatsApp
{
    /** wa.me link to a Ghana number (233XXXXXXXXX) with a pre-filled message. */
    public static function link(string $phone, string $message = ''): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        return 'https://wa.me/' . $digits . ($message !== '' ? '?text=' . rawurlencode($message) : '');
    }

    /** Message the owner sends to confirm an order (with items, total, delivery and timing). */
    public static function confirmationMessage(array $order): string
    {
        $lines = [];
        foreach ($order['items'] as $item) {
            $lines[] = '• ' . $item['qty'] . ' × ' . $item['product_name'] . ' (' . $item['variant_label'] . ')';
        }
        $delivery = self::deliveryLine($order);
        $paid = $order['payment_status'] === 'paid' ? 'Paid online ✅' : 'Pay on ' . ($order['delivery_method'] === 'pickup' ? 'pickup' : 'delivery');

        return 'Hello ' . $order['customer_name'] . ", this is " . Settings::get('store_name') . ".\n"
            . 'Your order ' . $order['order_no'] . " is confirmed:\n"
            . implode("\n", $lines) . "\n"
            . 'Total: ' . money($order['total']) . ' (' . $paid . ")\n"
            . $delivery . "\n"
            . ($order['eta_text'] ? 'Expected: ' . $order['eta_text'] . "\n" : '')
            . 'Track it here: ' . tracking_url($order['order_no']) . "\n"
            . 'Thank you!';
    }

    /** Short status update (out for delivery, ready for pickup ...). */
    public static function statusMessage(array $order): string
    {
        $text = match ($order['status']) {
            'out_for_delivery' => 'is on its way' . ($order['rider_name'] ? ' with ' . $order['rider_name'] . ' (' . local_phone($order['rider_phone']) . ')' : '')
                . ($order['driver_name'] ? ' with your ' . Delivery::name($order['delivery_method']) . ' driver ' . $order['driver_name']
                    . ' (' . local_phone($order['driver_phone']) . ($order['driver_plate'] ? ', ' . $order['driver_plate'] : '') . ')'
                    . ($order['tracking_url'] ? '. Follow the trip: ' . $order['tracking_url'] : '') : ''),
            'ready_for_pickup' => 'is packed and ready for pickup at ' . $order['shop_name'],
            'completed'        => 'is complete. Thank you for buying from us',
            'cancelled'        => 'has been cancelled. Call or reply here if you have questions',
            default            => 'is ' . strtolower(OrderService::STATUSES[$order['status']]),
        };
        return 'Hello ' . $order['customer_name'] . ', your order ' . $order['order_no'] . ' ' . $text . '.'
            . ($order['eta_text'] && $order['status'] === 'out_for_delivery' ? ' Expected: ' . $order['eta_text'] . '.' : '');
    }

    /** One line saying how the order gets to the customer. */
    public static function deliveryLine(array $order): string
    {
        if ($order['delivery_method'] === 'pickup') {
            return 'Pick up at ' . $order['shop_name'] . ' (' . $order['shop_area'] . ')';
        }
        return Delivery::name($order['delivery_method']) . ' delivery to: ' . $order['delivery_address']
            . ($order['distance_km'] !== null ? ' (' . $order['distance_km'] . ' km)' : '');
    }

    /**
     * A new order, as the customer sends it to the owner (one tap on the order page) or as the
     * Cloud API sends it automatically. Includes the map pin so she can see where it goes.
     */
    public static function newOrderMessage(array $order): string
    {
        $lines = array_map(fn ($i) => '• ' . $i['qty'] . ' × ' . $i['product_name'] . ' (' . $i['variant_label'] . ')', $order['items']);
        $pin = $order['delivery_lat'] !== null ? "
Map: https://www.google.com/maps/search/?api=1&query=" . $order['delivery_lat'] . ',' . $order['delivery_lng'] : '';
        return 'New order ' . $order['order_no'] . "
"
            . 'From: ' . $order['customer_name'] . ' (' . local_phone($order['customer_phone']) . ")
"
            . implode("
", $lines) . "
"
            . 'Packs: ' . money($order['subtotal']) . ' · Delivery: ' . money($order['delivery_fee']) . ' · Total: ' . money($order['total']) . "
"
            . 'Payment: ' . ($order['payment_method'] === 'paystack' ? 'Paystack (' . $order['payment_status'] . ')' : 'Cash / MoMo on ' . ($order['delivery_method'] === 'pickup' ? 'pickup' : 'delivery')) . "
"
            . 'Shop: ' . $order['shop_name'] . "
"
            . self::deliveryLine($order) . $pin
            . ($order['notes'] ? "
Note: " . $order['notes'] : '');
    }

    /** Job message for one of the owner's tricycle riders: what to take, where, and directions. */
    public static function riderMessage(array $order): string
    {
        $lines = array_map(fn ($i) => '• ' . $i['qty'] . ' × ' . $i['product_name'] . ' (' . $i['variant_label'] . ')', $order['items']);
        $toCollect = $order['payment_status'] === 'paid' ? 'Already paid, collect nothing.' : 'Collect ' . money($order['total']) . ' (cash or MoMo).';
        return 'Delivery ' . $order['order_no'] . ' from ' . $order['shop_name'] . "
"
            . implode("
", $lines) . "
"
            . 'To: ' . $order['customer_name'] . ' (' . local_phone($order['customer_phone']) . ")
"
            . $order['delivery_address'] . "
"
            . 'Directions: ' . Delivery::directionsUrl($order['delivery_lat'], $order['delivery_lng'], $order['delivery_address']) . "
"
            . $toCollect;
    }

    /** Message a customer sends to the owner to order through WhatsApp instead of checkout. */
    public static function orderRequestMessage(array $items): string
    {
        $lines = array_map(fn ($i) => '• ' . $i['qty'] . ' × ' . $i['product_name'] . ' (' . $i['label'] . ')', $items);
        return "Hello, I'd like to order:\n" . implode("\n", $lines) . "\nTotal: " . money(Cart::subtotal($items));
    }

    public static function canAutoSend(): bool
    {
        return env('WHATSAPP_TOKEN') !== null && env('WHATSAPP_PHONE_ID') !== null;
    }

    /** Send a text through the WhatsApp Cloud API. Returns true on success. Never throws: a failed alert must not break an order. */
    public static function send(string $phone, string $message): bool
    {
        if (!self::canAutoSend()) {
            return false;
        }
        $ch = curl_init('https://graph.facebook.com/v21.0/' . env('WHATSAPP_PHONE_ID') . '/messages');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . env('WHATSAPP_TOKEN'), 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode([
                'messaging_product' => 'whatsapp',
                'to'                => preg_replace('/\D/', '', $phone),
                'type'              => 'text',
                'text'              => ['body' => $message],
            ]),
        ]);
        $ok = curl_exec($ch) !== false && curl_getinfo($ch, CURLINFO_HTTP_CODE) < 300;
        if (!$ok) {
            error_log('[Skyden] WhatsApp send failed to ' . $phone);
        }
        return $ok;
    }
}
