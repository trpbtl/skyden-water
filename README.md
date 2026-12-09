# Skyden — online store for a bottled-water business

An online store and stock system for a business that sells bottled water packs
(Verna, Awake, Voltic, Bel Aqua, Sky ...) to retailers from three shops.

- **Customers** browse packs with live stock, add to cart as guests, register / log in,
  choose a shop, pick up or get delivery (own tricycle riders or Bolt / Uber / Yango),
  and pay with Paystack (Mobile Money / card) or cash on pickup / delivery.
- **The owner** confirms orders with a ready-made WhatsApp message, assigns riders,
  types in phone orders, receives stock with expiry dates, and sees low-stock and
  expiring-stock alerts. A "busy" switch tells customers when she will confirm.

> The store name can be changed in **Admin → Settings**.

## Test accounts

| Role | Email | Password |
|---|---|---|
| Admin (owner) | `admin@skyden.com` | `Skyden@2026` (or the `ADMIN_PASSWORD` set on Render) |
| Customer | `ama.demo@gmail.com` | `Customer@2026` |

Admin dashboard: `/admin/index.php` (log in at `/login.php`).

## Tech stack

| Layer | Used |
|---|---|
| Front end | HTML5, CSS3 (variables for dark mode, responsive grid), plain JavaScript |
| Back end | PHP 8.3 (no framework): classes in `src/classes`, pages in `public/` |
| Database | MySQL 8 on **Aiven** (MariaDB / XAMPP works locally) |
| Hosting | **Render** (Docker, PHP + Apache) |
| Payments | Paystack (GHS, Mobile Money + card) |
| Messaging | WhatsApp click-to-chat links (free); optional WhatsApp Cloud API |

## Folder layout

```
public/            the ONLY folder on the web (Apache document root)
  admin/           owner dashboard pages
  assets/          css, js, images
src/               PHP classes and helpers (not reachable from a browser)
  classes/         Database, Auth, Cart, Catalog, OrderService, Inventory,
                   Validator, Csrf, Paystack, WhatsApp, Settings, ImageUpload
templates/         page layouts and partials
sql/               schema.sql (tables) and seed.sql (sample data)
bin/install.php    creates tables, sample data and the test accounts
docker/            Apache config and start-up script for Render
docs/PROPOSAL.md   proposal, functional requirements, modules
```

## Run it locally (XAMPP)

1. Start MySQL from the XAMPP control panel.
2. Create the database:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -uroot -e "CREATE DATABASE skyden CHARACTER SET utf8mb4"
   ```
3. Create `config.local.php` in the project root (it is git-ignored):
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
4. Install the tables and sample data:
   ```powershell
   C:\xampp\php\php.exe bin\install.php
   ```
5. Run the site and open http://localhost:8000
   ```powershell
   C:\xampp\php\php.exe -S localhost:8000 -t public
   ```

## Put it live: Aiven (database) + Render (website)

### 1. Aiven MySQL
1. Sign up at aiven.io → **Create service** → **MySQL** → Free plan.
2. When it is running, open the service **Overview** and note **Host**, **Port**,
   **User** (`avnadmin`), **Password** and **Database** (`defaultdb`).
3. Download the **CA certificate** (`ca.pem`) and open it in Notepad; you will paste its text into Render.

### 2. GitHub
Push this folder to a GitHub repository and add the lecturer as a collaborator
(GitHub → repo → Settings → Collaborators → add `dsampah`).

### 3. Render
1. render.com → **New + → Web Service** → connect the GitHub repo. Render finds the `Dockerfile`.
   (Or **New + → Blueprint** to use `render.yaml`.)
2. Add these **Environment Variables**:

| Key | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_SECRET` | any long random text |
| `APP_URL` | your Render URL, e.g. `https://skyden-water.onrender.com` |
| `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS` | from Aiven |
| `DB_NAME` | `defaultdb` |
| `DB_SSL_CA_CONTENT` | the full text of Aiven's `ca.pem` |
| `ADMIN_PASSWORD` | the admin password you will give the lecturer |
| `PAYSTACK_SECRET_KEY` | your Paystack **test** secret key (`sk_test_...`) |
| `DEMO_MODE` | `1` shows the test logins on the login page and fills the dashboard charts with sample sales (for the demo and marking); `0` hides the logins and the charts use real orders |

3. Deploy. On first start the container runs `bin/install.php --if-empty`, which creates
   the tables, sample products and both test accounts. Later deploys leave the data alone.

> Render's free plan sleeps after 15 minutes without visits; the first visit after that takes
> about a minute to wake up. Open the site a few minutes before a demo or marking.

### 4. Paystack
1. paystack.com → sign up → **Settings → API Keys & Webhooks**.
2. Copy the **Test Secret Key** into Render as `PAYSTACK_SECRET_KEY`.
3. On the same Paystack page, set the **Test Webhook URL** to `https://<your-site>.onrender.com/paystack-webhook.php`.
   Paystack then tells the store directly when a payment succeeds, so the order is marked paid even if the
   customer closes the tab before being sent back. The message is checked against Paystack's signature, and
   the store still asks Paystack's API for the result before marking anything paid.
4. In test mode, pay with Paystack's test Mobile Money number or test card shown on their checkout page.
   No real money moves. Switch to the live key only when the owner's Paystack account is verified.

### Delivery, maps and prices
- Checkout has a map (Leaflet + OpenStreetMap, free, no key). The customer searches an address, uses
  their location or taps the map. The server measures the road distance from the chosen shop
  (public OSRM route server; straight line × 1.3 if it is down) and prices every option.
- Prices are set in **Admin → Settings**: tricycle base + per km + furthest distance, and for
  Bolt / Yango / Uber a base fare + per km + your booking fee.
- Each shop needs its map position (**Admin → Shops → Edit**: latitude and longitude from Google Maps).
- Bolt, Yango and Uber have no public booking API for small shops, so the owner books the ride in the
  app (the order page links the pickup and drop-off), then saves the driver's name, phone, plate and
  trip link. The customer sees them on their order page.

### Optional: automatic WhatsApp messages
Without setup, every WhatsApp message is a one-tap `wa.me` link: after ordering, the customer taps
"Send my order on WhatsApp" and the full order (items, total, map pin, tracking link) opens in WhatsApp,
addressed to the owner. The owner's confirmations and rider jobs work the same way.
To send them automatically, create a WhatsApp Business app in Meta's developer console and add
`WHATSAPP_TOKEN` and `WHATSAPP_PHONE_ID` to Render.

## Low-stock alerts

- Each pack size has a low-stock level (Admin → Products). When a shop's stock of a pack it carries drops to that level, an alert appears: a 🔔 count on **Alerts** in the admin menu and a banner on every admin page.
- **Admin → Alerts** lists them by shop. "Send restock list on WhatsApp" opens WhatsApp with the list already typed, addressed to the supplier number in Settings (or to a contact you pick).
- Opening the Alerts page marks them as seen. An alert closes by itself when that shop is restocked above the level, so the same shortage never alerts twice.
- With the WhatsApp Cloud API keys set, an order that causes a new alert also sends it to the owner's WhatsApp.

## Security summary

- Only `public/` is served; `src/`, `templates/`, `sql/`, `bin/` and config are outside the web root.
  Folder listings are off (`Options -Indexes`).
- All SQL uses prepared statements (PDO, no emulation).
- Every POST form has a CSRF token; checkout uses a single-use token so a double click can't place two orders.
- Validation happens three times: HTML attributes, JavaScript (`assets/js/app.js`) and PHP
  (`src/classes/Validator.php`). PHP is the one that decides, so turning JavaScript off doesn't bypass anything.
- Passwords are hashed with `password_hash`; repeated failed logins are blocked for 15 minutes.
- Registration never logs you in: you are sent to the login page (one way in).
- Session cookies are HttpOnly + SameSite; the session id changes at login.
- All output is escaped with `h()`; a Content-Security-Policy blocks inline scripts.
- Paystack payments are verified server-to-server, including the amount, before an order is marked paid.
