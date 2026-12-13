-- AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
-- AI-assisted: debugging help and code review from Claude (Anthropic).
-- Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
-- Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.

-- =====================================================================
-- Sample data so the store works on first run.
-- Prices, shop areas and rider names are PLACEHOLDERS: the owner should
-- replace them from the admin pages.
-- Users (admin + demo customer) are created by bin/install.php because
-- passwords must be hashed by PHP.
-- =====================================================================

-- latitude / longitude are approximate placeholders: set the real spots in Admin -> Shops.
INSERT INTO shops (name, area, address, phone, latitude, longitude) VALUES
 ('Main Shop',  'Madina', 'Near Madina Zongo Junction, Accra', '233240000001', 5.668900, -0.165600),
 ('Shop 2',     'Adenta', 'Adenta Housing Down, beside the barrier', '233240000002', 5.708000, -0.155900),
 ('Shop 3',     'Dome',   'Dome Market Road, opposite the filling station', '233240000003', 5.650500, -0.236000);

INSERT INTO brands (name, description, color) VALUES
 ('Verna',    'Natural mineral water bottled in Ghana.', '#1e40af'),
 ('Awake',    'Purified drinking water.', '#0f766e'),
 ('Voltic',   'Natural mineral water from the Akwapim hills.', '#0369a1'),
 ('Bel Aqua', 'Mineral water in handy pack sizes.', '#6d28d9'),
 ('Sky',      'Mineral water, popular with shops and events.', '#0891b2'),
 ('Perla',    'Mineral water by Multi Pac, Tema.', '#ea580c'),
 ('Slemfit',  'Purified water by Twellium.', '#4f46e5');

INSERT INTO products (brand_id, name, description) VALUES
 (1, 'Verna Natural Mineral Water', 'Clean, crisp mineral water. Sealed packs, ideal for resale in shops and kiosks.'),
 (2, 'Awake Purified Water',        'Purified drinking water in shrink-wrapped packs.'),
 (3, 'Voltic Natural Mineral Water','Natural mineral water. A strong seller for shops near offices and schools.'),
 (4, 'Bel Aqua Mineral Water',      'Mineral water at a friendly price for retailers.'),
 (5, 'Sky Mineral Water',           'Mineral water in pack sizes that move fast at events and chop bars.'),
 (6, 'Perla Mineral Water',         'Mineral water in 500 ml bottles, packed 24 to a pack.'),
 (7, 'Slemfit Purified Water',      'Purified drinking water from Twellium, the makers of Verna.');

-- product_id, bottle_ml, pack_qty, price (GHS per pack), low_stock_threshold
INSERT INTO product_variants (product_id, bottle_ml, pack_qty, price, low_stock_threshold) VALUES
 (1, 500, 24, 38.00, 15), (1, 750, 12, 36.00, 10), (1, 1500, 6, 32.00, 10),
 (2, 500, 24, 40.00, 15), (2, 1500, 6, 33.00, 10),
 (3, 500, 24, 45.00, 15), (3, 1500, 6, 38.00, 10),
 (4, 500, 24, 36.00, 15), (4, 750, 12, 34.00, 10),
 (5, 500, 24, 35.00, 15), (5, 1500, 6, 30.00, 10),
 (6, 500, 24, 36.00, 15),
 (7, 500, 24, 34.00, 15), (7, 750, 12, 32.00, 10);

-- Stock per shop. Most batches expire in ~11 months; a few are set up to
-- show the "expiring soon" and "low stock" warnings on the dashboard.
INSERT INTO stock_batches (variant_id, shop_id, qty_received, qty_remaining, cost_price, expiry_date, received_on, note) VALUES
 (1, 1, 80, 64, 31.00, DATE_ADD(CURDATE(), INTERVAL 330 DAY), DATE_SUB(CURDATE(), INTERVAL 20 DAY), 'Monthly restock'),
 (1, 2, 40, 35, 31.00, DATE_ADD(CURDATE(), INTERVAL 330 DAY), DATE_SUB(CURDATE(), INTERVAL 20 DAY), NULL),
 (2, 1, 30, 22, 29.00, DATE_ADD(CURDATE(), INTERVAL 300 DAY), DATE_SUB(CURDATE(), INTERVAL 40 DAY), NULL),
 (3, 3, 30, 6,  26.00, DATE_ADD(CURDATE(), INTERVAL 25 DAY),  DATE_SUB(CURDATE(), INTERVAL 330 DAY), 'Old batch - sell first'),
 (3, 1, 20, 20, 26.00, DATE_ADD(CURDATE(), INTERVAL 340 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), NULL),
 (4, 1, 50, 41, 33.00, DATE_ADD(CURDATE(), INTERVAL 320 DAY), DATE_SUB(CURDATE(), INTERVAL 25 DAY), NULL),
 (4, 3, 40, 30, 33.00, DATE_ADD(CURDATE(), INTERVAL 320 DAY), DATE_SUB(CURDATE(), INTERVAL 25 DAY), NULL),
 (5, 2, 25, 8,  27.00, DATE_ADD(CURDATE(), INTERVAL 280 DAY), DATE_SUB(CURDATE(), INTERVAL 60 DAY), NULL),
 (6, 1, 60, 52, 38.00, DATE_ADD(CURDATE(), INTERVAL 335 DAY), DATE_SUB(CURDATE(), INTERVAL 15 DAY), NULL),
 (6, 2, 30, 28, 38.00, DATE_ADD(CURDATE(), INTERVAL 335 DAY), DATE_SUB(CURDATE(), INTERVAL 15 DAY), NULL),
 (7, 3, 20, 14, 31.00, DATE_ADD(CURDATE(), INTERVAL 45 DAY),  DATE_SUB(CURDATE(), INTERVAL 310 DAY), NULL),
 (8, 2, 50, 47, 29.00, DATE_ADD(CURDATE(), INTERVAL 345 DAY), DATE_SUB(CURDATE(), INTERVAL 5 DAY), NULL),
 (9, 2, 20, 4,  27.00, DATE_ADD(CURDATE(), INTERVAL 250 DAY), DATE_SUB(CURDATE(), INTERVAL 90 DAY), NULL),
 (10, 1, 40, 33, 28.00, DATE_ADD(CURDATE(), INTERVAL 320 DAY), DATE_SUB(CURDATE(), INTERVAL 30 DAY), NULL),
 (10, 3, 40, 38, 28.00, DATE_ADD(CURDATE(), INTERVAL 320 DAY), DATE_SUB(CURDATE(), INTERVAL 30 DAY), NULL),
 (12, 1, 40, 36, 29.00, DATE_ADD(CURDATE(), INTERVAL 330 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), NULL),
 (13, 2, 40, 37, 27.00, DATE_ADD(CURDATE(), INTERVAL 330 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), NULL),
 (14, 3, 30, 26, 25.00, DATE_ADD(CURDATE(), INTERVAL 330 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), NULL);
-- variant 11 (Sky 1.5L x 6) has no stock on purpose: it shows as "Out of stock".

INSERT INTO riders (name, phone, vehicle) VALUES
 ('Kwame (Tricycle 1)', '233240000011', 'tricycle'),
 ('Yaw (Tricycle 2)',   '233240000012', 'tricycle');

INSERT INTO settings (k, v) VALUES
 ('store_name',             'Skyden'),
 ('whatsapp_number',        '233244712830'),
 ('supplier_whatsapp',      ''),
 ('confirm_buffer_minutes', '60'),
 ('busy_until',             ''),
 ('busy_message',           'I am at work right now. I will confirm your order as soon as I am free.'),
 ('tricycle_base_fee',      '10.00'),
 ('tricycle_per_km',        '3.00'),
 ('tricycle_max_km',        '15'),
 ('ride_base_fee',          '15.00'),
 ('ride_per_km',            '4.50'),
 ('ride_booking_fee',       '5.00'),
 ('ride_max_km',            '60'),
 ('expiry_warning_days',    '60'),
 ('opening_hours',          'Mon-Sat, 7:00 AM - 7:00 PM'),
 ('instagram_url',          '');
