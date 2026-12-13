-- AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
-- AI-assisted: debugging help and code review from Claude (Anthropic).
-- Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
-- Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.

-- =====================================================================
-- Skyden: database schema (MySQL 8 / Aiven MySQL compatible)
-- Every table has a primary key (Aiven enforces sql_require_primary_key).
-- Run this once on an empty database, then run seed.sql.
-- =====================================================================

SET NAMES utf8mb4;

-- People who can sign in. role = 'customer' (retailers) or 'admin' (the owner).
CREATE TABLE users (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name       VARCHAR(80)  NOT NULL,
  business_name   VARCHAR(100) NULL,
  email           VARCHAR(120) NOT NULL UNIQUE,
  phone           VARCHAR(15)  NOT NULL,              -- stored as 233XXXXXXXXX
  password_hash   VARCHAR(255) NOT NULL,
  role            ENUM('customer','admin','staff') NOT NULL DEFAULT 'customer',  -- admin = owner (full access)
  permissions     VARCHAR(255) NULL,                  -- staff only: comma list, see Auth::PERMISSIONS
  google_sub      VARCHAR(64)  NULL UNIQUE,           -- Google account id, for "Continue with Google"
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Failed sign-in attempts, used to slow down password guessing.
CREATE TABLE login_attempts (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(120) NOT NULL,
  ip            VARCHAR(45)  NOT NULL,
  attempted_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (email, attempted_at),
  INDEX (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The owner's three shops (stock is kept per shop).
CREATE TABLE shops (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(60)  NOT NULL UNIQUE,
  area        VARCHAR(80)  NOT NULL,
  address     VARCHAR(200) NOT NULL,
  phone       VARCHAR(15)  NULL,
  latitude    DECIMAL(9,6) NULL,                     -- where the shop is on the map (deliveries are priced from here)
  longitude   DECIMAL(9,6) NULL,
  is_active   TINYINT(1)   NOT NULL DEFAULT 1,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Product photos are stored in the database because Render's disk is wiped on every deploy.
CREATE TABLE images (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mime        VARCHAR(20)  NOT NULL,
  data        MEDIUMBLOB   NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Brands are the store's categories (Verna, Awake, Voltic ...).
CREATE TABLE brands (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(50)  NOT NULL UNIQUE,
  description  VARCHAR(255) NULL,
  color        CHAR(7)      NOT NULL DEFAULT '#0e7490',   -- used for the placeholder pack picture
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A product line, e.g. "Verna Natural Mineral Water".
-- brand_id is RESTRICT: a brand cannot be deleted while products still point at it
-- (the admin page offers to move those products first).
CREATE TABLE products (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  brand_id     INT UNSIGNED NOT NULL,
  name         VARCHAR(100) NOT NULL,
  description  TEXT NULL,
  image_id     INT UNSIGNED NULL,
  is_archived  TINYINT(1) NOT NULL DEFAULT 0,   -- archived instead of deleted when it has order history
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE RESTRICT,
  CONSTRAINT fk_products_image FOREIGN KEY (image_id) REFERENCES images(id) ON DELETE SET NULL,
  INDEX (is_archived)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A sellable pack size, e.g. "500ml x 24". Price is per pack in GHS.
CREATE TABLE product_variants (
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id           INT UNSIGNED NOT NULL,
  bottle_ml            SMALLINT UNSIGNED NOT NULL,
  pack_qty             SMALLINT UNSIGNED NOT NULL,
  price                DECIMAL(10,2) NOT NULL,
  low_stock_threshold  INT UNSIGNED NOT NULL DEFAULT 10,
  is_archived          TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  UNIQUE KEY uq_variant (product_id, bottle_ml, pack_qty)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Stock arrives in batches (the owner restocks about monthly). Each batch has
-- its own expiry date so the dashboard can warn before water expires.
-- Orders take stock from the batch that expires first (first-expiry, first-out).
CREATE TABLE stock_batches (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id     INT UNSIGNED NOT NULL,
  shop_id        INT UNSIGNED NOT NULL,
  qty_received   INT UNSIGNED NOT NULL,
  qty_remaining  INT UNSIGNED NOT NULL,
  cost_price     DECIMAL(10,2) NULL,
  expiry_date    DATE NOT NULL,
  received_on    DATE NOT NULL,
  note           VARCHAR(200) NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_batches_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT,
  CONSTRAINT fk_batches_shop    FOREIGN KEY (shop_id)    REFERENCES shops(id) ON DELETE RESTRICT,
  INDEX (variant_id, shop_id, expiry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Saved cart of a signed-in customer (guests keep their cart in the session;
-- it is merged into this table when they sign in).
CREATE TABLE cart_items (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  variant_id  INT UNSIGNED NOT NULL,
  qty         INT UNSIGNED NOT NULL,
  CONSTRAINT fk_cart_user    FOREIGN KEY (user_id)    REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_cart_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE,
  UNIQUE KEY uq_cart (user_id, variant_id)
) ENGINE=InnoDB;

-- Delivery riders: her own tricycle riders. Bolt/Uber/Yango trips are recorded on the order instead.
CREATE TABLE riders (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(80) NOT NULL,
  phone       VARCHAR(15) NOT NULL,
  vehicle     ENUM('tricycle','motorbike','car') NOT NULL DEFAULT 'tricycle',
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE orders (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_no         VARCHAR(20) NOT NULL UNIQUE,
  user_id          INT UNSIGNED NULL,                 -- NULL for phone / walk-in orders typed in by the owner
  customer_name    VARCHAR(80) NOT NULL,
  customer_phone   VARCHAR(15) NOT NULL,
  shop_id          INT UNSIGNED NOT NULL,
  delivery_method  ENUM('pickup','tricycle','bolt','yango','uber') NOT NULL,   -- see Delivery::OPTIONS
  delivery_address VARCHAR(255) NULL,
  delivery_lat     DECIMAL(9,6) NULL,                 -- the customer's pin on the checkout map
  delivery_lng     DECIMAL(9,6) NULL,
  distance_km      DECIMAL(6,1) NULL,                 -- road distance from the shop, used for the delivery fee
  delivery_fee     DECIMAL(10,2) NOT NULL DEFAULT 0,
  subtotal         DECIMAL(10,2) NOT NULL,
  total            DECIMAL(10,2) NOT NULL,
  payment_method   ENUM('paystack','cash') NOT NULL,
  payment_status   ENUM('unpaid','paid','failed','refunded') NOT NULL DEFAULT 'unpaid',
  paystack_ref     VARCHAR(60) NULL UNIQUE,
  status           ENUM('pending','confirmed','out_for_delivery','ready_for_pickup','completed','cancelled') NOT NULL DEFAULT 'pending',
  confirm_by       DATETIME NOT NULL,                 -- promise shown to the customer: "we will confirm by ..."
  eta_text         VARCHAR(100) NULL,                 -- e.g. "Today, 4-5 PM"
  rider_id         INT UNSIGNED NULL,
  driver_name      VARCHAR(80)  NULL,                 -- Bolt / Yango / Uber driver the owner booked
  driver_phone     VARCHAR(15)  NULL,
  driver_plate     VARCHAR(20)  NULL,
  tracking_url     VARCHAR(255) NULL,                 -- the trip-sharing link from the ride app
  owner_notified   TINYINT(1)   NOT NULL DEFAULT 0,   -- 1 when the WhatsApp Cloud API sent the order to the owner
  source           ENUM('web','phone','whatsapp','walk_in') NOT NULL DEFAULT 'web',
  notes            VARCHAR(500) NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_orders_user  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE SET NULL,
  CONSTRAINT fk_orders_shop  FOREIGN KEY (shop_id)  REFERENCES shops(id)  ON DELETE RESTRICT,
  CONSTRAINT fk_orders_rider FOREIGN KEY (rider_id) REFERENCES riders(id) ON DELETE SET NULL,
  INDEX (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Order lines keep a copy of the name and price, so old orders still read
-- correctly after a product is renamed or its price changes.
CREATE TABLE order_items (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id       INT UNSIGNED NOT NULL,
  variant_id     INT UNSIGNED NOT NULL,
  product_name   VARCHAR(150) NOT NULL,
  variant_label  VARCHAR(40)  NOT NULL,
  unit_price     DECIMAL(10,2) NOT NULL,
  qty            INT UNSIGNED NOT NULL,
  line_total     DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_items_order   FOREIGN KEY (order_id)   REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Which batches each order took stock from, so a cancelled order puts it back exactly.
CREATE TABLE order_stock_moves (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id  INT UNSIGNED NOT NULL,
  batch_id  INT UNSIGNED NOT NULL,
  qty       INT UNSIGNED NOT NULL,
  CONSTRAINT fk_moves_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_moves_batch FOREIGN KEY (batch_id) REFERENCES stock_batches(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Low-stock alerts for the owner, one per pack size per shop. A new alert is made when a shop's
-- stock of a pack drops to its low-stock level; it is "seen" when she opens the alerts page and
-- "resolved" when the shop is restocked above the level, so she is never alerted twice for the same dip.
CREATE TABLE stock_alerts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id   INT UNSIGNED NOT NULL,
  shop_id      INT UNSIGNED NOT NULL,
  qty          INT NOT NULL,                       -- packs left when last checked
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  seen_at      DATETIME NULL,
  resolved_at  DATETIME NULL,
  CONSTRAINT fk_alerts_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE,
  CONSTRAINT fk_alerts_shop    FOREIGN KEY (shop_id)    REFERENCES shops(id) ON DELETE CASCADE,
  INDEX (resolved_at, seen_at)
) ENGINE=InnoDB;

-- Simple key/value store settings the owner can change (delivery fee, busy hours ...).
CREATE TABLE settings (
  k  VARCHAR(50) PRIMARY KEY,
  v  VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
