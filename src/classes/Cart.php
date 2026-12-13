<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Cart
 * Guests keep their cart in the session. Signed-in customers keep it in the
 * cart_items table. When a guest registers and then logs in, the guest cart is
 * merged into their account, so nothing they picked is lost.
 */

declare(strict_types=1);

final class Cart
{
    public const MAX_QTY = 500;   // packs per line; protects against silly numbers

    private static function userId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    /** Raw cart as [variant_id => qty]. */
    public static function lines(): array
    {
        $uid = self::userId();
        if ($uid === null) {
            return array_map('intval', $_SESSION['cart'] ?? []);
        }
        $rows = Database::all('SELECT variant_id, qty FROM cart_items WHERE user_id = ?', [$uid]);
        return array_map('intval', array_column($rows, 'qty', 'variant_id'));
    }

    /** Total number of packs (shown on the cart badge). */
    public static function count(): int
    {
        return array_sum(self::lines());
    }

    /** Does this variant exist and is it for sale? */
    public static function variantIsForSale(int $variantId): bool
    {
        return (bool) Database::value('SELECT 1 FROM product_variants v JOIN products p ON p.id = v.product_id
            WHERE v.id = ? AND v.is_archived = 0 AND p.is_archived = 0', [$variantId]);
    }

    /** Set the quantity of a line (0 removes it). Quantity is capped at MAX_QTY. */
    public static function set(int $variantId, int $qty): void
    {
        $qty = max(0, min(self::MAX_QTY, $qty));
        $uid = self::userId();
        if ($uid === null) {
            if ($qty === 0) {
                unset($_SESSION['cart'][$variantId]);
            } else {
                $_SESSION['cart'][$variantId] = $qty;
            }
            return;
        }
        if ($qty === 0) {
            Database::run('DELETE FROM cart_items WHERE user_id = ? AND variant_id = ?', [$uid, $variantId]);
        } else {
            Database::run('INSERT INTO cart_items (user_id, variant_id, qty) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE qty = VALUES(qty)', [$uid, $variantId, $qty]);
        }
    }

    /** Add packs to whatever is already in the cart. Returns the new quantity. */
    public static function add(int $variantId, int $qty): int
    {
        $current = self::lines()[$variantId] ?? 0;
        $new = min(self::MAX_QTY, $current + $qty);
        self::set($variantId, $new);
        return $new;
    }

    public static function clear(): void
    {
        $uid = self::userId();
        if ($uid === null) {
            unset($_SESSION['cart']);
        } else {
            Database::run('DELETE FROM cart_items WHERE user_id = ?', [$uid]);
        }
    }

    /** Called right after login: move the guest cart into the account (quantities are added together). */
    public static function mergeGuestCart(int $userId): void
    {
        $guest = $_SESSION['cart'] ?? [];
        foreach ($guest as $variantId => $qty) {
            if (self::variantIsForSale((int) $variantId)) {
                Database::run('INSERT INTO cart_items (user_id, variant_id, qty) VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE qty = LEAST(qty + VALUES(qty), ' . self::MAX_QTY . ')', [$userId, (int) $variantId, (int) $qty]);
            }
        }
        unset($_SESSION['cart']);
    }

    /**
     * Cart lines with product details, live price and stock.
     * Items that were removed from sale are dropped (and reported in $removed).
     */
    public static function items(?array &$removed = null): array
    {
        $removed = [];
        $lines = self::lines();
        if ($lines === []) {
            return [];
        }
        $ids = array_keys($lines);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::all("SELECT v.id AS variant_id, v.bottle_ml, v.pack_qty, v.price, v.is_archived AS v_archived,
                p.id AS product_id, p.name AS product_name, p.image_id, p.is_archived AS p_archived, b.name AS brand_name, b.color,
                (SELECT COALESCE(SUM(bt.qty_remaining), 0) FROM stock_batches bt JOIN shops s ON s.id = bt.shop_id AND s.is_active = 1
                    WHERE bt.variant_id = v.id AND bt.expiry_date >= CURDATE()) AS stock
            FROM product_variants v JOIN products p ON p.id = v.product_id JOIN brands b ON b.id = p.brand_id
            WHERE v.id IN ($placeholders)", $ids);

        $items = [];
        foreach ($rows as $row) {
            if ($row['v_archived'] || $row['p_archived']) {
                $removed[] = $row['product_name'];
                self::set((int) $row['variant_id'], 0);
                continue;
            }
            $qty = $lines[$row['variant_id']];
            $row['qty'] = $qty;
            $row['label'] = pack_label((int) $row['bottle_ml'], (int) $row['pack_qty']);
            $row['line_total'] = round($qty * (float) $row['price'], 2);
            $items[] = $row;
        }
        // Lines whose variant no longer exists at all.
        foreach (array_diff($ids, array_column($rows, 'variant_id')) as $goneId) {
            self::set((int) $goneId, 0);
        }
        return $items;
    }

    public static function subtotal(array $items): float
    {
        return round(array_sum(array_column($items, 'line_total')), 2);
    }
}
