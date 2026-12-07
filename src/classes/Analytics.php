<?php
/**
 * Numbers for the owner's dashboard charts.
 *
 * In demo mode (DEMO_MODE=1, the default) the charts use made-up sales for the last 180 days,
 * so the dashboard looks like a store that has been trading for months. The made-up orders are
 * built from the real brands, shops and pack prices, and the same "seed" gives the same numbers
 * on every visit. With DEMO_MODE=0 the same charts read the real orders instead.
 *
 * Both sources produce a list of orders with the same shape; one set of code adds them up.
 */
final class Analytics
{
    public const RANGES = [7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'];

    public static function isDemo(): bool
    {
        return env('DEMO_MODE', '1') === '1';
    }

    /**
     * Everything the dashboard draws, for the last $days days and the $days before them.
     * With $shopId, every number is for that one shop, except the shop comparison, which always shows all shops.
     */
    public static function report(int $days, ?int $shopId = null): array
    {
        $days = array_key_exists($days, self::RANGES) ? $days : 30;
        $today = new DateTimeImmutable('today');
        $start = $today->modify('-' . ($days - 1) . ' days');
        $prevStart = $start->modify('-' . $days . ' days');

        $orders = self::isDemo() ? self::demoOrders(180) : self::realOrders($prevStart);
        $brands = array_column(Database::all('SELECT name FROM brands ORDER BY id'), 'name');
        $shops = Database::all('SELECT id, name, area FROM shops ORDER BY id');
        $shopName = null;
        foreach ($shops as $s) { if ((int) $s['id'] === $shopId) { $shopName = $s['name']; } }

        $now = $cur = $prev = [];
        foreach ($orders as $o) {
            if ($o['t'] >= $start->getTimestamp()) {
                $cur[] = $o;
            } elseif ($o['t'] >= $prevStart->getTimestamp()) {
                $prev[] = $o;
            }
        }

        // The shop comparison uses every shop; the rest only the chosen one.
        $byShop = [];
        foreach ($shops as $s) {
            $byShop[$s['name']] = ['id' => (int) $s['id'], 'label' => $s['area'], 'revenue' => 0.0, 'orders' => 0];
        }
        foreach ($cur as $o) {
            if (isset($byShop[$o['shop']])) {
                $byShop[$o['shop']]['revenue'] += $o['total'];
                $byShop[$o['shop']]['orders']++;
            }
        }
        if ($shopName !== null) {
            $only = static fn(array $list) => array_values(array_filter($list, fn($o) => $o['shop'] === $shopName));
            $cur = $only($cur);
            $prev = $only($prev);
        }

        // Day-by-day revenue and orders for the chart and the small trend lines.
        $daily = [];
        for ($d = $start; $d <= $today; $d = $d->modify('+1 day')) {
            $daily[$d->format('Y-m-d')] = ['date' => $d->format('Y-m-d'), 'revenue' => 0.0, 'orders' => 0, 'packs' => 0];
        }
        $byBrand = array_fill_keys($brands, 0.0);
        $byMethod = array_fill_keys(array_keys(Delivery::OPTIONS), 0);
        $byPay = ['paystack' => 0.0, 'cash' => 0.0];
        $heat = array_fill(0, 7, array_fill(7, 13, 0));     // [Mon..Sun][7am..7pm]
        $products = [];

        foreach ($cur as $o) {
            $key = date('Y-m-d', $o['t']);
            if (!isset($daily[$key])) { continue; }
            $daily[$key]['revenue'] += $o['total'];
            $daily[$key]['orders']++;
            $byMethod[$o['method']] = ($byMethod[$o['method']] ?? 0) + 1;
            $byPay[$o['pay']] += $o['total'];
            $hour = (int) date('G', $o['t']);
            if ($hour >= 7 && $hour <= 19) {
                $heat[(int) date('N', $o['t']) - 1][$hour]++;
            }
            foreach ($o['items'] as $it) {
                $daily[$key]['packs'] += $it['qty'];
                $byBrand[$it['brand']] = ($byBrand[$it['brand']] ?? 0) + $it['line'];
                $p = $it['product'] . ' · ' . $it['label'];
                $products[$p] ??= ['name' => $it['product'], 'label' => $it['label'], 'brand' => $it['brand'], 'packs' => 0, 'revenue' => 0.0];
                $products[$p]['packs'] += $it['qty'];
                $products[$p]['revenue'] += $it['line'];
            }
        }
        usort($products, fn($a, $b) => $b['revenue'] <=> $a['revenue']);

        $sum = static function (array $list): array {
            $r = ['revenue' => 0.0, 'orders' => count($list), 'packs' => 0];
            foreach ($list as $o) {
                $r['revenue'] += $o['total'];
                foreach ($o['items'] as $it) { $r['packs'] += $it['qty']; }
            }
            $r['avg'] = $r['orders'] ? $r['revenue'] / $r['orders'] : 0.0;
            return $r;
        };

        return [
            'days'     => $days,
            'demo'     => self::isDemo(),
            'shop'     => $shopName === null ? null : $shopId,
            'from'     => $start,
            'to'       => $today,
            'now'      => $sum($cur),
            'before'   => $sum($prev),
            'daily'    => array_values($daily),
            'brands'   => $byBrand,
            'shops'    => array_values($byShop),
            'methods'  => $byMethod,
            'pay'      => $byPay,
            'heat'     => $heat,
            'products' => array_slice($products, 0, 6),
        ];
    }

    /** Percentage change from $before to $now, or null when there is nothing to compare with. */
    public static function change(float $now, float $before): ?float
    {
        return $before > 0 ? ($now - $before) / $before * 100 : null;
    }

    // ------------------------------------------------------------------ sources

    /** Real orders since $from (cancelled ones left out). */
    private static function realOrders(DateTimeImmutable $from): array
    {
        $rows = Database::all('SELECT o.id, UNIX_TIMESTAMP(o.created_at) AS t, o.total, s.name AS shop, o.delivery_method, o.payment_method
            FROM orders o JOIN shops s ON s.id = o.shop_id
            WHERE o.status <> "cancelled" AND o.created_at >= ?', [$from->format('Y-m-d H:i:s')]);
        $orders = [];
        foreach ($rows as $r) {
            $orders[(int) $r['id']] = ['t' => (int) $r['t'], 'total' => (float) $r['total'], 'shop' => $r['shop'],
                'method' => $r['delivery_method'], 'pay' => $r['payment_method'], 'items' => []];
        }
        if ($orders) {
            $items = Database::all('SELECT oi.order_id, oi.product_name, oi.variant_label, oi.qty, oi.line_total, b.name AS brand
                FROM order_items oi JOIN orders o ON o.id = oi.order_id
                JOIN product_variants v ON v.id = oi.variant_id JOIN products p ON p.id = v.product_id JOIN brands b ON b.id = p.brand_id
                WHERE o.status <> "cancelled" AND o.created_at >= ?', [$from->format('Y-m-d H:i:s')]);
            foreach ($items as $i) {
                $orders[(int) $i['order_id']]['items'][] = ['brand' => $i['brand'], 'product' => $i['product_name'],
                    'label' => $i['variant_label'], 'qty' => (int) $i['qty'], 'line' => (float) $i['line_total']];
            }
        }
        return array_values($orders);
    }

    /**
     * Made-up orders for the last $days days: busier on Fridays and Saturdays, quiet on Sundays,
     * busy mornings and late afternoons, slowly growing, and more Verna and Voltic than the rest.
     */
    private static function demoOrders(int $days): array
    {
        $variants = Database::all('SELECT b.name AS brand, p.name AS product, v.bottle_ml, v.pack_qty, v.price
            FROM product_variants v JOIN products p ON p.id = v.product_id JOIN brands b ON b.id = p.brand_id
            WHERE v.is_archived = 0 AND p.is_archived = 0');
        $shops = array_column(Database::all('SELECT name FROM shops WHERE is_active = 1 ORDER BY id'), 'name');
        if (!$variants || !$shops) {
            return [];
        }
        $brandPull = ['Verna' => 30, 'Voltic' => 26, 'Awake' => 18, 'Bel Aqua' => 13, 'Sky' => 13];
        $byBrand = [];
        foreach ($variants as $v) { $byBrand[$v['brand']][] = $v; }
        $brandWeights = [];
        foreach ($byBrand as $b => $_) { $brandWeights[$b] = $brandPull[$b] ?? 10; }
        $shopWeights = array_combine($shops, array_slice([45, 32, 23, 15, 10], 0, count($shops)) + array_fill(0, count($shops), 10));
        $methodWeights = ['pickup' => 30, 'tricycle' => 36, 'bolt' => 16, 'yango' => 13, 'uber' => 5];
        $hourWeights = [7 => 5, 8 => 10, 9 => 11, 10 => 8, 11 => 6, 12 => 6, 13 => 5, 14 => 5, 15 => 7, 16 => 10, 17 => 11, 18 => 8, 19 => 4];
        $dayFactor = [1 => 1.0, 2 => 0.9, 3 => 1.0, 4 => 1.05, 5 => 1.3, 6 => 1.55, 7 => 0.45];

        mt_srand(20261207);
        $orders = [];
        $today = new DateTimeImmutable('today');
        $nowHour = (int) date('G');
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = $today->modify("-$i days");
            $growth = 1 + (179 - min($i, 179)) / 179 * 0.35;          // about 35% more orders now than 6 months ago
            $count = (int) round(7 * $growth * $dayFactor[(int) $day->format('N')] + mt_rand(-2, 2));
            for ($n = 0; $n < $count; $n++) {
                $hour = self::pick($hourWeights);
                if ($i === 0 && $hour > $nowHour) { continue; }        // nothing from later today
                $method = self::pick($methodWeights);
                $items = [];
                $lines = self::pick([1 => 55, 2 => 32, 3 => 13]);
                $subtotal = 0.0;
                for ($l = 0; $l < $lines; $l++) {
                    $list = $byBrand[self::pick($brandWeights)];
                    $v = $list[mt_rand(0, count($list) - 1)];
                    $qty = self::pick([1 => 8, 2 => 18, 3 => 16, 4 => 14, 5 => 12, 6 => 9, 8 => 8, 10 => 8, 15 => 4, 20 => 3]);
                    $line = $qty * (float) $v['price'];
                    $subtotal += $line;
                    $items[] = ['brand' => $v['brand'], 'product' => $v['product'], 'qty' => $qty, 'line' => $line,
                        'label' => pack_label((int) $v['bottle_ml'], (int) $v['pack_qty'])];
                }
                $fee = match ($method) { 'pickup' => 0, 'tricycle' => 10 + 3 * mt_rand(2, 9), default => 20 + 4.5 * mt_rand(3, 14) };
                $orders[] = [
                    't'      => $day->setTime($hour, mt_rand(0, 59))->getTimestamp(),
                    'total'  => $subtotal + $fee,
                    'shop'   => self::pick($shopWeights),
                    'method' => $method,
                    'pay'    => mt_rand(1, 100) <= 57 ? 'paystack' : 'cash',
                    'items'  => $items,
                ];
            }
        }
        mt_srand();
        return $orders;
    }

    /** A random key from [key => weight]. */
    private static function pick(array $weights): int|string
    {
        $r = mt_rand(1, (int) array_sum($weights));
        foreach ($weights as $key => $w) {
            if (($r -= $w) <= 0) { return $key; }
        }
        return array_key_first($weights);
    }
}
