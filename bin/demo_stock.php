<?php
/*
 * AI declaration: AI-assisted about 70% · done independently by me (Eyram Awoye) about 30%.
 * AI-assisted: drafted with Claude.
 * Mine: what demo stock and orders the demo needs; checking the results.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Demo data for the live store, run once per DEMO_STOCK_VERSION (and only when DEMO_MODE=1):
 *  1. restocks every pack size in every shop with a fresh batch, so no shop shows "Out of stock";
 *  2. adds a few weeks of realistic orders (pickups, tricycle and Bolt deliveries, MoMo and cash),
 *     taking stock from the batches exactly like a real checkout (earliest expiry first);
 *  3. refreshes the low-stock alerts.
 * Runs on every Render start-up; does nothing once the version is recorded in settings.
 *
 *   php bin/demo_stock.php
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

const DEMO_STOCK_VERSION = 1;

if (env('DEMO_MODE', '1') !== '1') {
    echo "Demo stock skipped (DEMO_MODE is off).\n";
    exit(0);
}
$pdo = Database::pdo();
if (!$pdo->query("SHOW TABLES LIKE 'settings'")->fetchColumn()) {
    exit(0);
}
$done = (int) ($pdo->query('SELECT v FROM settings WHERE k = "demo_stock_version"')->fetchColumn() ?: 0);
if ($done >= DEMO_STOCK_VERSION) {
    echo "Demo stock is up to date.\n";
    exit(0);
}

mt_srand(20261213);
$shops = Database::all('SELECT id, name, latitude, longitude FROM shops WHERE is_active = 1 ORDER BY id');
$variants = Database::all('SELECT v.id, v.price, v.bottle_ml, v.pack_qty, v.low_stock_threshold, p.name AS product
    FROM product_variants v JOIN products p ON p.id = v.product_id
    WHERE v.is_archived = 0 AND p.is_archived = 0 ORDER BY v.id');
if (!$shops || !$variants) {
    exit(0);
}

$customers = [
    ['Akosua Mensah', '233244118230'], ['Kofi Boateng', '233201556782'], ['Efua Asante', '233557210934'],
    ['Yaw Owusu', '233246330178'], ['Abena Darko', '233208874521'], ['Kwabena Osei', '233549902316'],
    ['Adwoa Agyeman', '233243317650'], ['Kojo Appiah', '233265590441'], ['Esi Quaye', '233501447829'],
    ['Nana Ama Frimpong', '233242068815'], ['Fiifi Annan', '233209935067'], ['Ama Serwaa Kyei', '233558126473'],
];
$places = [
    ['Mama Esi Provisions, near the lorry station', 5.6702, -0.1665], ['Kofi Chop Bar, behind the market', 5.6810, -0.1580],
    ['Grace Kiosk, Junction road', 5.6915, -0.1702], ['Royal Events Hall', 5.6588, -0.1781],
    ['Life Chapel office', 5.6754, -0.1493], ['Blessed Hands Cold Store', 5.6869, -0.1834],
];
$riders = array_column(Database::all('SELECT id FROM riders WHERE is_active = 1 ORDER BY id'), 'id');
$webUser = Database::value('SELECT id FROM users WHERE email = ?', ['ama.demo@gmail.com']);

$pdo->beginTransaction();
try {
    // 1. Restock: every pack size in every shop gets a fresh batch up to a healthy level.
    $onShelf = $pdo->prepare('SELECT COALESCE(SUM(qty_remaining), 0) FROM stock_batches
        WHERE variant_id = ? AND shop_id = ? AND expiry_date >= CURDATE()');
    $addBatch = $pdo->prepare('INSERT INTO stock_batches (variant_id, shop_id, qty_received, qty_remaining, cost_price, expiry_date, received_on, note)
        VALUES (?, ?, ?, ?, ?, DATE_ADD(CURDATE(), INTERVAL ? DAY), DATE_SUB(CURDATE(), INTERVAL ? DAY), ?)');
    $batches = 0;
    foreach ($variants as $v) {
        foreach ($shops as $i => $s) {
            $onShelf->execute([$v['id'], $s['id']]);
            $have = (int) $onShelf->fetchColumn();
            $target = (int) $v['low_stock_threshold'] * 3 + mt_rand(20, 45) - $i * 5;
            if ($have >= $target) {
                continue;
            }
            $qty = (int) (ceil(($target - $have) / 5) * 5);
            $addBatch->execute([$v['id'], $s['id'], $qty, $qty, round((float) $v['price'] * 0.78, 2),
                mt_rand(300, 360), 15, 'Restock from distributor']);
            $batches++;
        }
    }

    // 2. Orders from the last two weeks, each shop busier lately than before.
    $insertOrder = $pdo->prepare('INSERT INTO orders (order_no, user_id, customer_name, customer_phone, shop_id, delivery_method,
            delivery_address, delivery_lat, delivery_lng, distance_km, delivery_fee, subtotal, total, payment_method, payment_status,
            status, confirm_by, eta_text, rider_id, driver_name, driver_phone, driver_plate, source, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $insertItem = $pdo->prepare('INSERT INTO order_items (order_id, variant_id, product_name, variant_label, unit_price, qty, line_total)
        VALUES (?, ?, ?, ?, ?, ?, ?)');
    $batchesFor = $pdo->prepare('SELECT id, qty_remaining FROM stock_batches
        WHERE variant_id = ? AND shop_id = ? AND qty_remaining > 0 AND expiry_date >= CURDATE()
        ORDER BY expiry_date ASC, id ASC');
    $take = $pdo->prepare('UPDATE stock_batches SET qty_remaining = qty_remaining - ? WHERE id = ?');
    $move = $pdo->prepare('INSERT INTO order_stock_moves (order_id, batch_id, qty) VALUES (?, ?, ?)');

    $plan = [];                                   // [days ago, shop index]
    foreach ($shops as $i => $s) {
        foreach ([13, 11, 9, 6, 5, 3, 2, 1, 1, 0] as $n => $ago) {
            if ($i > 0 && $n % 4 === 1) { continue; }   // smaller shops get a few fewer orders
            $plan[] = [$ago, $i];
        }
    }
    usort($plan, fn($a, $b) => $b[0] <=> $a[0]);

    $orders = 0;
    foreach ($plan as $k => [$ago, $i]) {
        $shop = $shops[$i];
        $when = (new DateTimeImmutable('today'))->modify("-$ago days")->setTime(mt_rand(8, 17), mt_rand(0, 59));
        if ($when > new DateTimeImmutable()) { $when = (new DateTimeImmutable())->modify('-' . mt_rand(20, 90) . ' minutes'); }
        [$name, $phone] = $customers[mt_rand(0, count($customers) - 1)];
        $method = ['pickup', 'tricycle', 'tricycle', 'pickup', 'bolt', 'tricycle', 'yango'][mt_rand(0, 6)];
        $source = ['web', 'web', 'whatsapp', 'phone', 'web', 'walk_in'][mt_rand(0, 5)];
        if ($source === 'walk_in') { $method = 'pickup'; }
        $pay = $source === 'web' && mt_rand(1, 10) <= 7 ? 'paystack' : 'cash';

        $lines = [];
        $subtotal = 0.0;
        foreach ((array) array_rand($variants, mt_rand(1, 3)) as $vi) {
            $v = $variants[$vi];
            $qty = [2, 3, 4, 5, 6, 8, 10][mt_rand(0, 6)];
            $lines[] = [$v, $qty];
            $subtotal += $qty * (float) $v['price'];
        }
        $km = $address = $lat = $lng = null;
        $fee = 0.0;
        if ($method !== 'pickup') {
            [$address, $lat, $lng] = $places[mt_rand(0, count($places) - 1)];
            $km = mt_rand(18, 95) / 10;
            $fee = (float) (Delivery::fee($method, $km) ?? 0);
        }
        $status = match (true) {
            $ago >= 2 => 'completed',
            $ago === 1 => $method === 'pickup' ? 'completed' : 'out_for_delivery',
            default => ['pending', 'confirmed', 'out_for_delivery'][$k % 3],
        };
        if ($status === 'out_for_delivery' && $method === 'pickup') { $status = 'ready_for_pickup'; }
        $paid = $pay === 'paystack' || $status === 'completed' ? 'paid' : 'unpaid';
        $rider = $method === 'tricycle' && $status !== 'pending' && $riders ? $riders[mt_rand(0, count($riders) - 1)] : null;
        $driver = Delivery::isRideApp($method) && $status !== 'pending'
            ? ['Ebenezer Tetteh', '233246617720', 'GR 4471-22'] : [null, null, null];
        $stamp = $when->format('Y-m-d H:i:s');
        $no = 'SKY-' . $when->format('ymd') . '-' . mt_rand(1000, 9999);

        $insertOrder->execute([$no, $source === 'web' ? $webUser : null, $name, $phone, $shop['id'], $method,
            $address, $lat, $lng, $km, $fee, $subtotal, round($subtotal + $fee, 2), $pay, $paid, $status,
            $when->modify('+1 hour')->format('Y-m-d H:i:s'), $method === 'pickup' ? null : 'Within 2 hours',
            $rider, $driver[0], $driver[1], $driver[2], $source, $stamp, $stamp]);
        $orderId = (int) $pdo->lastInsertId();

        foreach ($lines as [$v, $qty]) {
            $batchesFor->execute([$v['id'], $shop['id']]);
            $left = $qty;
            foreach ($batchesFor->fetchAll() as $b) {
                if ($left === 0) { break; }
                $n = min($left, (int) $b['qty_remaining']);
                $take->execute([$n, $b['id']]);
                $move->execute([$orderId, $b['id'], $n]);
                $left -= $n;
            }
            $insertItem->execute([$orderId, $v['id'], $v['product'], pack_label((int) $v['bottle_ml'], (int) $v['pack_qty']),
                $v['price'], $qty, $qty * (float) $v['price']]);
        }
        $orders++;
    }

    $pdo->prepare('INSERT INTO settings (k, v) VALUES ("demo_stock_version", ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')
        ->execute([(string) DEMO_STOCK_VERSION]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

Inventory::syncAlerts();
echo "Demo stock: $batches batches received, $orders orders added.\n";
