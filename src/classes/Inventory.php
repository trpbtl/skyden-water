<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Inventory
 * Stock reports for the owner: levels per shop, low stock, batches expiring
 * soon, and expired stock that is still on the shelf.
 */

declare(strict_types=1);

final class Inventory
{
    /** Every active variant with stock in each shop: rows of variant + [shop_id => qty]. */
    public static function levels(): array
    {
        $variants = Database::all('SELECT v.id, v.bottle_ml, v.pack_qty, v.price, v.low_stock_threshold, p.name AS product_name, b.id AS brand_id, b.name AS brand_name, b.color AS brand_color
            FROM product_variants v JOIN products p ON p.id = v.product_id JOIN brands b ON b.id = p.brand_id
            WHERE v.is_archived = 0 AND p.is_archived = 0 ORDER BY b.name, p.name, v.bottle_ml');
        $stock = Database::all('SELECT variant_id, shop_id, SUM(qty_remaining) AS qty FROM stock_batches
            WHERE expiry_date >= CURDATE() GROUP BY variant_id, shop_id');
        $map = [];
        foreach ($stock as $s) {
            $map[$s['variant_id']][$s['shop_id']] = (int) $s['qty'];
        }
        foreach ($variants as &$v) {
            $v['by_shop'] = $map[$v['id']] ?? [];
            $v['total'] = array_sum($v['by_shop']);
            $v['label'] = pack_label((int) $v['bottle_ml'], (int) $v['pack_qty']);
        }
        return $variants;
    }

    /** Variants whose total stock is at or below their low-stock level. */
    public static function lowStock(): array
    {
        return array_values(array_filter(self::levels(), fn ($v) => $v['total'] <= $v['low_stock_threshold']));
    }

    // ------------------------------------------------------------------ low-stock alerts

    /**
     * Bring the alerts up to date with the stock on the shelves and return the alerts that are new.
     * An alert is made when a shop's stock of a pack size it has carried drops to the low-stock level,
     * and closed when that shop is restocked above it. Runs on every admin page and after every order.
     */
    public static function syncAlerts(): array
    {
        $carried = [];   // pack sizes each shop has ever stocked (a shop that never sells a size gets no alert)
        foreach (Database::all('SELECT DISTINCT bt.variant_id, bt.shop_id FROM stock_batches bt JOIN shops s ON s.id = bt.shop_id AND s.is_active = 1') as $c) {
            $carried[$c['variant_id'] . '-' . $c['shop_id']] = true;
        }
        $open = [];
        foreach (Database::all('SELECT id, variant_id, shop_id, qty FROM stock_alerts WHERE resolved_at IS NULL') as $a) {
            $open[$a['variant_id'] . '-' . $a['shop_id']] = $a;
        }
        $new = [];
        $low = [];
        foreach (self::levels() as $v) {
            foreach ($carried as $key => $_) {
                [$variantId, $shopId] = array_map('intval', explode('-', $key));
                if ($variantId !== (int) $v['id']) { continue; }
                $qty = $v['by_shop'][$shopId] ?? 0;
                if ($qty > (int) $v['low_stock_threshold']) { continue; }
                $low[$key] = true;
                if (!isset($open[$key])) {
                    Database::run('INSERT INTO stock_alerts (variant_id, shop_id, qty) VALUES (?, ?, ?)', [$variantId, $shopId, $qty]);
                    $new[] = (int) Database::pdo()->lastInsertId();
                } elseif ((int) $open[$key]['qty'] !== $qty) {
                    Database::run('UPDATE stock_alerts SET qty = ? WHERE id = ?', [$qty, $open[$key]['id']]);
                }
            }
        }
        foreach ($open as $key => $a) {
            if (!isset($low[$key])) {   // restocked, or the pack size was archived
                Database::run('UPDATE stock_alerts SET resolved_at = NOW() WHERE id = ?', [$a['id']]);
            }
        }
        return $new ? self::alerts(null, $new) : [];
    }

    /** Open alerts, newest unseen first; for one shop, or only the given alert ids. */
    public static function alerts(?int $shopId = null, ?array $ids = null): array
    {
        $sql = 'SELECT a.*, s.name AS shop_name, s.area AS shop_area, s.phone AS shop_phone, p.name AS product_name, b.name AS brand_name,
                v.bottle_ml, v.pack_qty, v.low_stock_threshold
            FROM stock_alerts a JOIN shops s ON s.id = a.shop_id JOIN product_variants v ON v.id = a.variant_id
            JOIN products p ON p.id = v.product_id JOIN brands b ON b.id = p.brand_id
            WHERE a.resolved_at IS NULL';
        $params = [];
        if ($shopId) { $sql .= ' AND a.shop_id = ?'; $params[] = $shopId; }
        if ($ids) { $sql .= ' AND a.id IN (' . implode(',', array_map('intval', $ids)) . ')'; }
        $rows = Database::all($sql . ' ORDER BY a.seen_at IS NOT NULL, a.qty, a.created_at DESC', $params);
        foreach ($rows as &$r) { $r['label'] = pack_label((int) $r['bottle_ml'], (int) $r['pack_qty']); }
        return $rows;
    }

    /** How many open alerts the owner has not looked at yet (the number on the bell). */
    public static function unseenAlerts(): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM stock_alerts WHERE resolved_at IS NULL AND seen_at IS NULL');
    }

    public static function markAlertsSeen(): void
    {
        Database::run('UPDATE stock_alerts SET seen_at = NOW() WHERE resolved_at IS NULL AND seen_at IS NULL');
    }

    /** The WhatsApp text for asking a supplier (or shop attendant) to restock one shop. */
    public static function restockMessage(string $shopArea, array $alerts): string
    {
        $lines = ["Hello, this is " . Settings::get('store_name') . ". Please we need a restock for our $shopArea shop:"];
        foreach ($alerts as $a) {
            $lines[] = '- ' . $a['product_name'] . ' (' . $a['label'] . '): ' . ((int) $a['qty'] === 0 ? 'out of stock' : $a['qty'] . ' packs left');
        }
        $lines[] = 'When can you deliver? Thank you.';
        return implode("
", $lines);
    }

    /** Batches that still have packs, soonest to expire first, grouped by variant: [variant_id => rows]. */
    public static function openBatchesByVariant(): array
    {
        $rows = Database::all('SELECT bt.id, bt.variant_id, bt.shop_id, bt.qty_remaining, bt.expiry_date, s.name AS shop_name,
                DATEDIFF(bt.expiry_date, CURDATE()) AS days_left
            FROM stock_batches bt JOIN shops s ON s.id = bt.shop_id
            WHERE bt.qty_remaining > 0 ORDER BY bt.expiry_date, bt.id');
        $out = [];
        foreach ($rows as $r) { $out[(int) $r['variant_id']][] = $r; }
        return $out;
    }

    /** Batches with packs left that expire within $days (or already expired). */
    public static function expiring(int $days): array
    {
        return Database::all('SELECT bt.*, s.name AS shop_name, p.name AS product_name, v.bottle_ml, v.pack_qty,
                DATEDIFF(bt.expiry_date, CURDATE()) AS days_left
            FROM stock_batches bt JOIN shops s ON s.id = bt.shop_id JOIN product_variants v ON v.id = bt.variant_id JOIN products p ON p.id = v.product_id
            WHERE bt.qty_remaining > 0 AND bt.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
            ORDER BY bt.expiry_date', [$days]);
    }

    /** Add a delivery of new stock to a shop. */
    public static function receive(array $d): void
    {
        Database::run('INSERT INTO stock_batches (variant_id, shop_id, qty_received, qty_remaining, cost_price, expiry_date, received_on, note)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$d['variant_id'], $d['shop_id'], $d['qty'], $d['qty'], $d['cost_price'], $d['expiry_date'], $d['received_on'], $d['note']]);
    }

    /** Variant choices for select boxes: [id => "Brand product (500ml × 24)"]. */
    public static function variantOptions(): array
    {
        $rows = Database::all('SELECT v.id, v.bottle_ml, v.pack_qty, v.price, p.name FROM product_variants v JOIN products p ON p.id = v.product_id
            WHERE v.is_archived = 0 AND p.is_archived = 0 ORDER BY p.name, v.bottle_ml');
        $options = [];
        foreach ($rows as $r) {
            $options[$r['id']] = $r['name'] . ' (' . pack_label((int) $r['bottle_ml'], (int) $r['pack_qty']) . ') · ' . money($r['price']);
        }
        return $options;
    }
}
