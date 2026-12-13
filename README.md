# Skyden: Online Water Store

An online store and stock system for Skyden, a bottled-water business that sells packs of Verna, Awake, Voltic, Bel Aqua, Sky, Perla and Slemfit to retailers from three shops. Built for CS442 E-Commerce at Ashesi University.

**Live site:** [https://skyden-water.onrender.com](https://skyden-water.onrender.com)

![Skyden home page](docs/screenshots/home.png)

---

## Table of Contents

1. [Overview](#overview)
2. [Key Features](#key-features)
3. [System Architecture](#system-architecture)
4. [Project Structure](#project-structure)
5. [Technology Stack](#technology-stack)
6. [Database Schema](#database-schema)
7. [Installation Guide](#installation-guide)
8. [Server Deployment](#server-deployment)
9. [Usage Guide](#usage-guide)
10. [Pages and Endpoints](#pages-and-endpoints)
11. [Security](#security)
12. [Screenshots](#screenshots)
13. [Contributors](#contributors)
14. [License](#license)

---

## Overview

Skyden sells water packs to people who run small shops, kiosks and stalls. The owner keeps stock in three shops and also works a formal job, so the shops are not always staffed.

### Problem Statement

Customers phone the owner, who notes the order on paper or her phone and then types a WhatsApp message back to confirm it. There is no reliable stock record, nothing warns her before a batch of water expires, deliveries are arranged ad hoc between her own tricycle riders and Bolt / Uber / Yango, and customers wait when she is busy at work.

### Solution

Skyden is a web store where retailers can:
- See live stock for every pack size in each shop
- Order at any time, as a guest or with an account
- Choose pickup or delivery, priced by road distance from the shop
- Pay with Mobile Money or card (Paystack), or cash on pickup / delivery
- Send the finished order to the owner on WhatsApp in one tap

And the owner gets a dashboard to confirm orders, assign riders, receive stock with expiry dates and see low-stock alerts.

---

## Key Features

### For Customers (Retailers)

| Feature | Description |
|---------|-------------|
| Brand row | Every brand sits under the logo for one-tap filtering |
| Shop and search | Search and filter by brand, bottle size and stock; sort by popularity or price |
| Live stock | Each pack size shows how many packs each shop has |
| Accounts | Register with email, or **Continue with Google** (only a WhatsApp number is asked after) |
| Cart | Works as a guest; you log in or register at checkout |
| Delivery map | Search an address, use your location or tap the map (Leaflet + OpenStreetMap) |
| Delivery options | Pickup, own tricycle, Bolt, Yango or Uber, each priced by road distance |
| Payments | Paystack (Mobile Money / card) or cash |
| WhatsApp order | The full order, map pin and tracking link open in WhatsApp, addressed to the owner |
| Order tracking | Status, driver name, phone, plate and trip link on the order page |
| Dark mode | Light, dark or follow the device |

### For the Owner (Admin)

| Feature | Description |
|---------|-------------|
| Business overview | Revenue, orders, average order and packs sold, with charts by day and by brand |
| Orders | Filter by status, shop and date; confirm or cancel with a ready-made WhatsApp message |
| Phone orders | Type in orders that come in by phone |
| Delivery | Assign a tricycle rider or save the Bolt / Yango / Uber driver's details |
| Stock | Receive stock per shop with expiry dates; orders take packs from the batch that expires first |
| Low-stock alerts | Bell count, banner and a restock list sent to the supplier on WhatsApp |
| Products and brands | Add products, pack sizes, prices, photos and low-stock levels |
| Shops and riders | Shop addresses and map positions; rider list |
| Settings | Store name, delivery prices, supplier number and a "busy" switch that tells customers when she will confirm |
| Team & access | Give staff their own admin login with only the privileges they need (orders, stock, products, shops and riders, settings, sales overview); a "who can do what" table |

### Stock Logic

- **Per shop, per batch:** every delivery of stock is a batch with a quantity and an expiry date.
- **First to expire, first out:** an order takes packs from the batch that expires soonest.
- **Expired stock is never sold.**
- **Alerts close themselves:** when a shop is restocked above the low-stock level, its alert is resolved, so the same shortage never alerts twice.

---

## System Architecture

```
┌──────────────────────────────────────────────────────────────┐
│                        CLIENT BROWSER                         │
│  ┌──────────────┐  ┌──────────────────┐  ┌────────────────┐  │
│  │  HTML5/CSS3  │  │ Plain JavaScript │  │ Leaflet + OSM  │  │
│  │  dark mode   │  │ form validation  │  │ delivery map   │  │
│  └──────────────┘  └──────────────────┘  └────────────────┘  │
└──────────────────────────────────────────────────────────────┘
                               │
                               ▼
┌──────────────────────────────────────────────────────────────┐
│             PHP 8.3 BACKEND (Apache, Docker on Render)        │
│  ┌──────────────┐  ┌──────────────────┐  ┌────────────────┐  │
│  │ public/ pages│  │  src/classes     │  │ Auth, CSRF,    │  │
│  │ store + admin│  │  Cart, Orders,   │  │ Validator      │  │
│  │              │  │  Inventory ...   │  │                │  │
│  └──────────────┘  └──────────────────┘  └────────────────┘  │
└──────────────────────────────────────────────────────────────┘
          │                    │                     │
          ▼                    ▼                     ▼
┌──────────────────┐  ┌──────────────────┐  ┌──────────────────┐
│ MySQL database   │  │ Paystack API     │  │ WhatsApp links / │
│ (TiDB Cloud)     │  │ + webhook        │  │ Cloud API, OSRM  │
└──────────────────┘  └──────────────────┘  └──────────────────┘
```

---

## Project Structure

```
skyden-water/
├── public/                     # The ONLY folder on the web (Apache document root)
│   ├── index.php               # Home page with the 3D pack scene
│   ├── shop.php                # Shop with filters
│   ├── product.php             # Product page with pack sizes and stock per shop
│   ├── cart.php                # Cart
│   ├── checkout.php            # Details, shop, delivery map and payment
│   ├── order.php               # Order status and tracking
│   ├── account.php             # Customer's orders
│   ├── login.php, register.php # Accounts
│   ├── paystack-webhook.php    # Paystack payment notifications
│   ├── admin/                  # Owner dashboard pages
│   └── assets/                 # CSS, JavaScript and images
│
├── src/                        # Not reachable from a browser
│   ├── bootstrap.php           # Config, session, security headers
│   ├── helpers.php             # Escaping, URLs, formatting
│   └── classes/                # Database, Auth, Cart, Catalog, OrderService,
│                               # Inventory, Delivery, Paystack, WhatsApp,
│                               # Analytics, Settings, Validator, Csrf, ImageUpload
│
├── templates/                  # Page layouts and partials
├── sql/
│   ├── schema.sql              # Tables
│   ├── seed.sql                # Sample data
│   └── images/                 # Pack photos loaded into the database
├── bin/                        # install.php and one-time update scripts
├── docker/                     # Apache config and start-up script
├── docs/
│   ├── PROPOSAL.md             # Proposal, requirements and modules
│   └── screenshots/            # Screenshots used in this README
├── Dockerfile                  # PHP 8.3 + Apache image for Render
├── render.yaml                 # Render blueprint
└── LICENSE                     # MIT License
```

---

## Technology Stack

### Frontend
| Technology | Purpose |
|------------|---------|
| HTML5 | Page structure |
| CSS3 | Responsive layout, CSS variables for dark mode |
| JavaScript (ES6+) | Form checks, cart, 3D home scene, charts |
| Leaflet + OpenStreetMap | Delivery map (free, no key) |

### Backend
| Technology | Purpose |
|------------|---------|
| PHP 8.3 (no framework) | Server logic in classes |
| MySQL 8 (TiDB Cloud) | Database; MariaDB works locally |
| PDO | Prepared statements |
| OSRM | Road distance for delivery prices |

### Services
| Service | Purpose |
|---------|---------|
| Render (Docker) | Hosting |
| Paystack | Mobile Money and card payments in GHS |
| WhatsApp | Click-to-chat links; optional Cloud API |

### Development Tools
| Tool | Purpose |
|------|---------|
| Git and GitHub | Version control |
| XAMPP | Local MySQL and PHP |
| VS Code | Code editor |

---

## Database Schema

### Entity Relationship Diagram

```
┌──────────────┐      ┌──────────────────┐      ┌──────────────────┐
│    brands    │      │     products     │      │ product_variants │
├──────────────┤      ├──────────────────┤      ├──────────────────┤
│ id (PK)      │◀─────│ brand_id (FK)    │◀─────│ product_id (FK)  │
│ name         │      │ id (PK)          │      │ id (PK)          │
│ color        │      │ name             │      │ bottle_ml        │
└──────────────┘      │ image_id (FK)    │      │ pack_qty, price  │
                      └──────────────────┘      │ low_stock_thresh.│
                                                └────────┬─────────┘
┌──────────────┐      ┌──────────────────┐               │
│    shops     │      │  stock_batches   │               │
├──────────────┤      ├──────────────────┤               │
│ id (PK)      │◀─────│ shop_id (FK)     │               │
│ name, area   │      │ variant_id (FK)  │───────────────┤
│ lat, lng     │      │ qty_remaining    │               │
└──────┬───────┘      │ expiry_date      │               │
       │              └────────┬─────────┘               │
       │                       │                         │
       ▼                       ▼                         ▼
┌──────────────────┐  ┌──────────────────┐      ┌──────────────────┐
│      orders      │  │order_stock_moves │      │   order_items    │
├──────────────────┤  ├──────────────────┤      ├──────────────────┤
│ id (PK)          │◀─│ order_id (FK)    │      │ order_id (FK)    │
│ user_id (FK)     │  │ batch_id (FK)    │      │ variant_id (FK)  │
│ shop_id (FK)     │  │ qty              │      │ unit_price, qty  │
│ rider_id (FK)    │  └──────────────────┘      └──────────────────┘
│ delivery_method  │
│ payment_status   │  ┌──────────────┐  ┌──────────────┐  ┌──────────────┐
│ status, total    │  │    users     │  │    riders    │  │ stock_alerts │
└──────────────────┘  │ id (PK)      │  │ id (PK)      │  │ variant_id   │
                      │ email, role  │  │ name, phone  │  │ shop_id, qty │
                      │ password_hash│  └──────────────┘  │ resolved_at  │
                      └──────────────┘                    └──────────────┘
```

### Table Descriptions

| Table | Description |
|-------|-------------|
| **users** | Customer, staff and owner accounts: hashed passwords, role, staff privileges and linked Google account |
| **login_attempts** | Failed logins, used to block repeated guessing for 15 minutes |
| **shops** | The three shops, with addresses and map positions |
| **brands** | Water brands and their colours |
| **products** | One product per brand, with its photo |
| **product_variants** | Pack sizes (bottle size × bottles per pack), prices and low-stock levels |
| **stock_batches** | Stock received per shop, with quantity left and expiry date |
| **cart_items** | Saved carts for logged-in customers |
| **orders** | Orders with delivery, payment, driver and status details |
| **order_items** | Items in each order, with the price at the time of ordering |
| **order_stock_moves** | Which batch each order's packs came from |
| **stock_alerts** | Low-stock alerts per shop and pack size |
| **riders** | The owner's tricycle riders |
| **images** | Product photos stored in the database |
| **settings** | Store name, delivery prices and other owner settings |

---

## Installation Guide

### Prerequisites

- XAMPP (PHP 8.1+ and MySQL / MariaDB)
- Git
- A web browser

### Local Development Setup

1. **Clone the repository**
   ```bash
   git clone https://github.com/trpbtl/skyden-water.git
   cd skyden-water
   ```

2. **Start MySQL** from the XAMPP control panel, then create the database:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -uroot -e "CREATE DATABASE skyden CHARACTER SET utf8mb4"
   ```

3. **Create `config.local.php`** in the project root (it is git-ignored):
   ```php
   <?php
   putenv('APP_ENV=development');
   putenv('DB_HOST=127.0.0.1');
   putenv('DB_NAME=skyden');
   putenv('DB_USER=root');
   putenv('DB_PASS=');
   putenv('APP_SECRET=any-long-random-text');
   // putenv('PAYSTACK_SECRET_KEY=sk_test_...');
   ```

4. **Install the tables and sample data**
   ```powershell
   C:\xampp\php\php.exe bin\install.php
   ```

5. **Run the site** and open http://localhost:8000
   ```powershell
   C:\xampp\php\php.exe -S localhost:8000 -t public
   ```

### Test Accounts

| Role | Email | Password |
|------|-------|----------|
| Admin (owner) | `admin@skyden.com` | `Skyden@2026` (or the `ADMIN_PASSWORD` set on Render) |
| Customer | `ama.demo@gmail.com` | `Customer@2026` |

The admin dashboard is at `/admin/index.php` (log in at `/login.php`).

---

## Server Deployment

The live site runs on **Render** (Docker, PHP + Apache) with a free **TiDB Cloud** MySQL database. Any MySQL 8 host works, Aiven included (see the notes in `render.yaml`).

### 1. Database (TiDB Cloud)
1. Sign up at tidbcloud.com and create a free **Starter** cluster.
2. Click **Connect** and note the host, port (`4000`), user and password.

### 2. Render
1. render.com → **New + → Blueprint** and pick this repository. Render reads `render.yaml` and the `Dockerfile`.
2. Fill in the secret values in the Render dashboard:

| Key | Value |
|-----|-------|
| `APP_URL` | your Render URL, e.g. `https://skyden-water.onrender.com` |
| `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS` | from TiDB Connect |
| `ADMIN_PASSWORD` | the owner's admin password |
| `PAYSTACK_SECRET_KEY` | Paystack secret key (`sk_test_...` while testing) |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Optional: turns on "Continue with Google" (see below) |
| `DEMO_MODE` | `1` shows the test logins and sample dashboard sales for marking; `0` for the real store |

3. Deploy. On first start the container runs `bin/install.php --if-empty`, which creates the tables, sample products and both test accounts. Later deploys leave the data alone and only add new brands and photos.

> Render's free plan sleeps after 15 minutes without visits, and the first visit after that takes about a minute. Open the site a few minutes before a demo.

### 3. Paystack
1. paystack.com → **Settings → API Keys & Webhooks**.
2. Put the secret key into Render as `PAYSTACK_SECRET_KEY`.
3. Set the webhook URL to `https://<your-site>.onrender.com/paystack-webhook.php`, so an order is marked paid even if the customer closes the tab before being sent back.
4. In test mode, use Paystack's test Mobile Money number or card. No real money moves.

### Optional: Continue with Google
1. console.cloud.google.com → **APIs & Services → OAuth consent screen**: set it up as **External** with the store's name.
2. **Credentials → Create credentials → OAuth client ID → Web application**.
3. Under **Authorized redirect URIs** add `https://skyden-water.onrender.com/google-callback.php` (and `http://localhost:8000/google-callback.php` for testing).
4. Put the client ID and secret into Render as `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`. The button appears on the login and register pages once both are set.

### Optional: automatic WhatsApp messages
Without setup, every WhatsApp message is a one-tap `wa.me` link. To send them automatically, create a WhatsApp Business app in Meta's developer console and add `WHATSAPP_TOKEN` and `WHATSAPP_PHONE_ID` to Render.

---

## Usage Guide

### For Customers

1. **Browse:** tap a brand under the logo, or open **Shop** and filter by brand or size.
2. **Add to cart:** pick a pack size and quantity on the product page.
3. **Check out:**
   - Enter your name and WhatsApp number
   - Pick the shop to buy from (it shows whether that shop has everything in your cart)
   - Choose pickup or delivery and set the drop-off on the map
   - Pay with Paystack, or choose cash
4. **Send on WhatsApp:** tap "Send my order on WhatsApp" so the owner gets it straight away.
5. **Track:** open **My orders** to see the status and driver details.

### For the Owner

1. **Confirm orders:** open **Orders**, check the order and tap the WhatsApp confirmation.
2. **Arrange delivery:** assign a rider, or book Bolt / Yango / Uber in the app and save the driver's details.
3. **Phone orders:** use **Phone order** to type in an order taken by phone.
4. **Receive stock:** **Stock → Receive new stock**, with the shop, quantity and expiry date.
5. **Restock:** **Alerts** lists low stock by shop; send the restock list to the supplier on WhatsApp.
6. **Settings:** delivery prices, supplier number and the "busy" switch.
7. **Team & access:** add a helper by their account email, pick a quick preset (Shop attendant, Stock keeper, Manager) or tick privileges one by one.

---

## Pages and Endpoints

### Store

| Page | Method | Description |
|------|--------|-------------|
| `index.php` | GET | Home page |
| `shop.php` | GET | Product list with filters (`q`, `brand`, `size`, `in_stock`, `sort`) |
| `product.php?id=` | GET | Product page |
| `cart-action.php` | POST | Add, update or remove cart items |
| `checkout.php` | GET / POST | Checkout form / place order |
| `delivery-quote.php` | GET | Road distance and delivery prices for a map pin (JSON) |
| `order.php?no=` | GET | Order status and tracking |
| `pay-callback.php` | GET | Return from Paystack; verifies the payment |
| `pay-retry.php` | POST | Try paying again |
| `paystack-webhook.php` | POST | Paystack's signed payment notification |
| `login.php`, `register.php`, `logout.php` | GET / POST | Accounts |

### Admin (`public/admin/`)

| Page | Description |
|------|-------------|
| `index.php` | Business overview |
| `orders.php`, `order.php` | Order list and order detail |
| `new-order.php` | Phone order |
| `stock.php` | Stock levels, batches and expiry |
| `alerts.php` | Low-stock alerts |
| `products.php`, `product-edit.php`, `brands.php` | Catalogue |
| `shops.php`, `riders.php`, `settings.php` | Shops, riders and settings |

---

## Security

- Only `public/` is served; `src/`, `templates/`, `sql/`, `bin/` and config are outside the web root, and folder listings are off.
- All SQL uses prepared statements (PDO, no emulation).
- Every POST form has a CSRF token; checkout uses a single-use token so a double click can't place two orders.
- Input is checked in HTML, in JavaScript and in PHP (`src/classes/Validator.php`). PHP decides, so turning JavaScript off bypasses nothing.
- Passwords are hashed with `password_hash`; repeated failed logins are blocked for 15 minutes.
- Google sign-in uses the authorization code flow with a random `state` and `nonce`; the ID token's issuer, audience, expiry and nonce are checked on the server. A Google login only joins an existing account when Google says the email is verified.
- Every admin page asks for one privilege (`Auth::requirePermission()`), checked against the database on every request, so removing a privilege works on the person's next click. Staff can't open Team & access, nobody can change their own access, and the last owner can't be removed.
- Session cookies are HttpOnly and SameSite, and the session id changes at login.
- All output is escaped, and a Content-Security-Policy blocks inline scripts and styles.
- Paystack payments are verified server-to-server, including the amount, before an order is marked paid.

---

## Screenshots

### Home Page
![Home page](docs/screenshots/home.png)

### Home Page (Dark Mode)
![Home page in dark mode](docs/screenshots/home-dark.png)

### Shop
![Shop with filters](docs/screenshots/shop.png)

### Product Page
![Product page with stock per shop](docs/screenshots/product.png)

### Cart
![Cart](docs/screenshots/cart.png)

### Checkout
![Checkout with shop and delivery choice](docs/screenshots/checkout.png)

### My Orders
![Customer's orders](docs/screenshots/account.png)

### Admin: Business Overview
![Admin dashboard](docs/screenshots/admin-dashboard.png)

### Admin: Orders
![Admin order list](docs/screenshots/admin-orders.png)

### Admin: Order Detail and Delivery
![Admin order detail](docs/screenshots/admin-order.png)

### Admin: Stock Board
![Stock board with per-shop bars and filters](docs/screenshots/admin-stock.png)

### Admin: Low-Stock Alerts
![Low-stock alerts](docs/screenshots/admin-alerts.png)

### Admin: Products
![Products](docs/screenshots/admin-products.png)

### Admin: Team &amp; Access
![Staff privileges](docs/screenshots/admin-team.png)

### Phone

| Home | Shop |
|------|------|
| ![Home on a phone](docs/screenshots/mobile-home.png) | ![Shop on a phone](docs/screenshots/mobile-shop.png) |

---

## Contributors

| Name | GitHub | Role |
|------|--------|------|
| Eyram-Makafui Awoye | [@trpbtl](https://github.com/trpbtl) | Design, development and deployment |

---

## License

This project is licensed under the MIT License. See the [LICENSE](LICENSE) file for details.

---

## Acknowledgments

- Ashesi University CS442 E-Commerce course
- The owner of Skyden, for the business details and feedback
- Leaflet and OpenStreetMap for the delivery map
- Paystack for payments

---

## Repository

GitHub: [https://github.com/trpbtl/skyden-water](https://github.com/trpbtl/skyden-water)

---

*Skyden Online Water Store · CS442 E-Commerce*  
*Ashesi University, 2026*
