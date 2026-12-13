<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * OrderService
 * Places, updates and cancels orders while keeping stock correct.
 *
 * Placing an order happens inside one database transaction:
 *   1. lock the shop's stock batches for each item (SELECT ... FOR UPDATE),
 *   2. take packs from the batch that expires first,
 *   3. save the order, its lines and which batches were used.
 * If any item is short, nothing is saved and the customer is told exactly what's short.
 * Cancelling an order puts the packs back into the same batches.
 */

declare(strict_types=1);

final class OrderService
{
    public const STATUSES = [
        'pending'          => 'Waiting for confirmation',
        'confirmed'        => 'Confirmed',
        'ready_for_pickup' => 'Ready for pickup',
        'out_for_delivery' => 'Out for delivery',
        'completed'        => 'Completed',
        'cancelled'        => 'Cancelled',
    ];

    /** Delivery options and their labels (details live in Delivery::OPTIONS). */
    public const DELIVERY_METHODS = [
        'pickup'   => 'Pick up at the shop',
        'tricycle' => 'Our tricycle',
        'bolt'     => 'Bolt delivery',
        'yango'    => 'Yango delivery',
        'uber'     => 'Uber delivery',
    ];

    /** Which statuses an order may move to from its current status. */
    public const NEXT_STATUSES = [
        'pending'          => ['confirmed', 'cancelled'],
        'confirmed'        => ['ready_for_pickup', 'out_for_delivery', 'completed', 'cancelled'],
        'ready_for_pickup' => ['completed', 'cancelled'],
        'out_for_delivery' => ['completed', 'cancelled'],
        'completed'        => [],
        'cancelled'        => [],
    ];

    /**
     * Check every cart line against one shop's stock.
     * Returns a list of human-readable problems (empty list = all good).
     */
    public static function shortages(array $items, int $shopId): array
    {
        $problems = [];
        foreach ($items as $item) {
            $available = (int) (Catalog::stockByShop((int) $item['variant_id'])[$shopId] ?? 0);
            if ($available < $item['qty']) {
                $problems[] = sprintf('%s (%s): you asked for %d, this shop has %d.', $item['product_name'], $item['label'], $item['qty'], $available);
            }
        }
        return $problems;
    }

    /** Shops that can supply the whole cart: [shop_id => true]. */
    public static function shopsThatCanFill(array $items): array
    {
        $ok = [];
        foreach (Catalog::shops() as $shop) {
            if (self::shortages($items, (int) $shop['id']) === []) {
                $ok[(int) $shop['id']] = true;
            }
        }
        return $ok;
    }

    /**
     * Create an order and take the stock. $order holds the validated checkout data.
     * Returns the new order row. Throws RuntimeException when stock ran out meanwhile.
     */
    public static function place(array $order, array $items): array
    {
        return Database::transaction(function (PDO $pdo) use ($order, $items): array {
            $subtotal = Cart::subtotal($items);
            $total = round($subtotal + $order['delivery_fee'], 2);
            $orderNo = self::newOrderNumber();

            $pdo->prepare('INSERT INTO orders (order_no, user_id, customer_name, customer_phone, shop_id, delivery_method,
                    delivery_address, delivery_lat, delivery_lng, distance_km, delivery_fee, subtotal, total, payment_method, confirm_by, source, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    $orderNo, $order['user_id'], $order['customer_name'], $order['customer_phone'], $order['shop_id'],
                    $order['delivery_method'], $order['delivery_address'], $order['delivery_lat'] ?? null, $order['delivery_lng'] ?? null,
                    $order['distance_km'] ?? null, $order['delivery_fee'], $subtotal, $total,
                    $order['payment_method'], Settings::confirmByTime()->format('Y-m-d H:i:s'), $order['source'], $order['notes'],
                ]);
            $orderId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare('INSERT INTO order_items (order_id, variant_id, product_name, variant_label, unit_price, qty, line_total)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($items as $item) {
                self::takeStock($pdo, $orderId, (int) $item['variant_id'], (int) $order['shop_id'], (int) $item['qty'], $item['product_name'] . ' (' . $item['label'] . ')');
                $insertItem->execute([$orderId, $item['variant_id'], $item['product_name'], $item['label'], $item['price'], $item['qty'], $item['line_total']]);
            }
            return self::find($orderId);
        });
    }

    /** Take $qty packs from the shop's batches, earliest expiry first. */
    private static function takeStock(PDO $pdo, int $orderId, int $variantId, int $shopId, int $qty, string $name): void
    {
        $stmt = $pdo->prepare('SELECT id, qty_remaining FROM stock_batches
            WHERE variant_id = ? AND shop_id = ? AND qty_remaining > 0 AND expiry_date >= CURDATE()
            ORDER BY expiry_date ASC, id ASC FOR UPDATE');
        $stmt->execute([$variantId, $shopId]);
        $batches = $stmt->fetchAll();

        if (array_sum(array_column($batches, 'qty_remaining')) < $qty) {
            throw new RuntimeException("Sorry, $name just sold out at this shop. Please lower the quantity or choose another shop.");
        }

        $update = $pdo->prepare('UPDATE stock_batches SET qty_remaining = qty_remaining - ? WHERE id = ?');
        $move = $pdo->prepare('INSERT INTO order_stock_moves (order_id, batch_id, qty) VALUES (?, ?, ?)');
        foreach ($batches as $batch) {
            if ($qty === 0) {
                break;
            }
            $take = min($qty, (int) $batch['qty_remaining']);
            $update->execute([$take, $batch['id']]);
            $move->execute([$orderId, $batch['id'], $take]);
            $qty -= $take;
        }
    }

    /** Unique, readable order number like SKY-261207-4821. */
    private static function newOrderNumber(): string
    {
        do {
            $no = 'SKY-' . date('ymd') . '-' . random_int(1000, 9999);
        } while (Database::value('SELECT 1 FROM orders WHERE order_no = ?', [$no]));
        return $no;
    }

    public static function find(int $id): ?array
    {
        $order = Database::one('SELECT o.*, s.name AS shop_name, s.area AS shop_area, s.address AS shop_address,
                s.latitude AS shop_lat, s.longitude AS shop_lng, r.name AS rider_name, r.phone AS rider_phone
            FROM orders o JOIN shops s ON s.id = o.shop_id LEFT JOIN riders r ON r.id = o.rider_id WHERE o.id = ?', [$id]);
        if ($order !== null) {
            $order['items'] = Database::all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id]);
        }
        return $order;
    }

    public static function findByReference(string $ref): ?array
    {
        $id = Database::value('SELECT id FROM orders WHERE paystack_ref = ?', [$ref]);
        return $id ? self::find((int) $id) : null;
    }

    /** Move an order to a new status. Cancelling returns the stock. */
    public static function changeStatus(array $order, string $newStatus): void
    {
        if (!in_array($newStatus, self::NEXT_STATUSES[$order['status']] ?? [], true)) {
            throw new RuntimeException('An order that is "' . self::STATUSES[$order['status']] . '" cannot be changed to "' . (self::STATUSES[$newStatus] ?? $newStatus) . '".');
        }
        Database::transaction(function (PDO $pdo) use ($order, $newStatus): void {
            if ($newStatus === 'cancelled') {
                self::returnStock($pdo, (int) $order['id']);
            }
            $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$newStatus, $order['id']]);
        });
    }

    /** Put back the exact packs an order took. */
    private static function returnStock(PDO $pdo, int $orderId): void
    {
        $pdo->prepare('UPDATE stock_batches b JOIN order_stock_moves m ON m.batch_id = b.id
            SET b.qty_remaining = b.qty_remaining + m.qty WHERE m.order_id = ?')->execute([$orderId]);
        $pdo->prepare('DELETE FROM order_stock_moves WHERE order_id = ?')->execute([$orderId]);
    }

    public static function statusBadge(string $status): string
    {
        return '<span class="badge badge-' . h($status) . '">' . h(self::STATUSES[$status] ?? $status) . '</span>';
    }
}
