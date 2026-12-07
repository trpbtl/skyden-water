# Skyden: project proposal

## 1. Background

The client sells bottled water in packs (Verna, Awake, Voltic, Bel Aqua, Sky and others) to
retailers: individuals who run small shops, kiosks and stalls. She keeps stock in **three shops**
and also works a formal job, so the shops are not always staffed.

Today, customers phone her. She notes the order on her phone or on paper, then types a WhatsApp
message back to confirm it. She has no reliable stock record (an Excel sheet fell out of date),
deliveries depend on two tricycle riders plus Bolt / Uber / Yango, and customers sometimes wait
because she is busy at work.

## 2. Problem statement

1. Taking orders by phone and re-typing them on WhatsApp is slow and orders get lost.
2. She cannot see how much stock is left in each shop, so stock runs out unexpectedly.
3. Water expires after about a year, and nothing warns her before a batch expires.
4. Delivery is arranged ad hoc, with no record of who is delivering what.
5. Customers don't know when she will reply when she is busy.
6. Her customer base is small and limited to people who already know her.

## 3. Objectives

- Let retailers see live stock and order online at any time, from any of the three shops.
- Cut the owner's typing: one-tap WhatsApp confirmations written by the system.
- Track stock per shop with expiry dates, with low-stock and expiry warnings.
- Record how each order is delivered (own rider or ride app) and its status.
- Accept Mobile Money / card payments (Paystack) as well as cash.
- Help the business **double or triple its customer base within six months** by being
  findable online (website + Instagram page as proof of concept).

## 4. Users

| User | Needs |
|---|---|
| Retailer (customer) | See what is in stock and the price, order quickly, choose pickup or delivery, pay easily, know when the order is confirmed and when it arrives |
| Owner (admin) | One place for all orders (online + phone), stock per shop, expiry alerts, delivery assignment, quick WhatsApp messages, a way to say "I'm busy until …" |

## 5. Functional requirements

### Customer side
| ID | Requirement |
|---|---|
| FR-1 | Browse all water packs with brand, bottle size, pack size, price per pack and live stock. |
| FR-2 | Search by text and filter by brand, bottle size, price range and in-stock only; sort by popularity, price or name. Invalid filter values are ignored with a visible explanation. |
| FR-3 | View a product with all its pack sizes and stock in each shop. |
| FR-4 | Add to cart as a guest; change quantities; remove items; empty cart. Quantity can't exceed stock. |
| FR-5 | Register with name, optional business name, email, Ghana phone number and password. After registering, the user is sent to log in (not logged in automatically). |
| FR-6 | Log in / log out. Items added to the cart before logging in are still in the cart after login. |
| FR-7 | Checkout: choose the shop (the page shows which shops have everything), then pickup, our tricycle, Bolt, Yango or Uber. For delivery the customer searches an address, uses their location or taps a map; the road distance from the shop sets the fee for each option (worked out again on the server). With JavaScript off, the typed address is found on the map by the server. Payment method, notes. |
| FR-8 | Pay online with Paystack (Mobile Money or card) or pay cash / MoMo on pickup or delivery. Retry a failed online payment. |
| FR-9 | See "we will confirm by [time]", including the owner's busy period. |
| FR-10 | Order history and an order tracking page (status steps, map from the shop to the pin, rider or Bolt/Yango/Uber driver with name, phone, plate and live trip link, expected time). A signed tracking link can be shared on WhatsApp. |
| FR-11 | After ordering, one tap sends the full order (items, total, delivery pin, tracking link) to the owner on WhatsApp; it is also sent automatically when the WhatsApp Cloud API is set up. Contact page with shops, opening hours and a WhatsApp chat link; option to send the cart as a WhatsApp order. |
| FR-12 | Light / dark mode switch (also follows the device setting). |

### Owner (admin) side
| ID | Requirement |
|---|---|
| FR-13 | Dashboard: orders to confirm (late ones highlighted), orders in progress, today's orders, sales this month, packs in stock, low-stock list, expiring-stock list. |
| FR-14 | "Busy" switch (1, 2, 4 hours or until a chosen time) that moves the confirmation time customers see. |
| FR-15 | Orders list with search (order no, name, phone) and filters (status, shop, date range). |
| FR-16 | Order page: confirm with expected time; one-tap WhatsApp confirmation / status message; route map; tricycle orders: assign a rider and send them the job with Google Maps directions; Bolt / Yango / Uber orders: open the app with pickup and drop-off links, then save the driver's name, phone, plate and trip link (the order cannot go out for delivery until a rider or driver is saved); mark ready / out for delivery / completed; cancel (stock is returned); record cash payment. |
| FR-17 | Enter phone, WhatsApp and walk-in orders; stock is taken the same way as online orders. |
| FR-18 | Receive stock per shop with quantity, expiry date, date received and cost. |
| FR-19 | Stock levels per shop; batch list; write off damaged / expired packs; delete a batch only if it was never sold from. |
| FR-20 | Products: add / edit / photo upload / archive / delete; pack sizes with price and low-stock alert level. |
| FR-21 | Brands (categories): add / edit / delete. A brand with products can only be deleted after choosing a brand to move its products to. |
| FR-22 | Shops: add / edit (including map position) / close / delete (delete only if no orders or stock). Riders: add / mark unavailable / delete. |
| FR-23 | Settings: store name, WhatsApp number, Instagram link, confirmation time, delivery prices (tricycle base + per km + range; ride-app base + per km + booking fee + range), expiry warning days, opening hours, busy message. |
| FR-24 | Home page with 3D water packs (Three.js) of each brand floating past; hover shows the brand, click opens that brand in the shop. Falls back to photos without WebGL / JavaScript. |
| FR-25 | Demo mode: the login page lists the test logins with one-tap fill (turn off with `DEMO_MODE=0`). |

## 6. Non-functional requirements

| Area | Requirement |
|---|---|
| Security | Only the public folder is served; no folder listing; prepared statements; CSRF tokens; hashed passwords; login rate limiting; session id regenerated at login; admin pages check the role; output escaping; Content-Security-Policy. |
| Validation | Every form is validated in HTML, JavaScript and PHP. PHP validation still runs with JavaScript disabled. Leading / trailing / repeated spaces are removed; whitespace-only input is rejected. |
| Feedback | Every action shows a success, warning or error message. Buttons show a loading state. Forms keep the user's input after an error. |
| No duplicates | Post/Redirect/Get after every form; single-use token on checkout and phone orders; double clicks are ignored. |
| Data integrity | Orders take stock inside a database transaction with row locks, first-expiry-first-out; cancelling returns stock to the same batches; foreign keys stop orphaned data. |
| Responsiveness | Fluid layouts that work from 320 px phones to wide screens and at any browser zoom level; tables scroll sideways on small screens. |
| Accessibility | Labels on every input, error messages linked to inputs, skip link, focus styles, good contrast in both themes. |
| Hosting | Render (Docker) + Aiven MySQL over SSL. |

## 7. Modules and their functions

| Module | Files | What it does |
|---|---|---|
| Catalogue | `Catalog.php`, `shop.php`, `product.php` | Search, filters, sorting, live stock per shop |
| Cart | `Cart.php`, `cart.php`, `cart-action.php` | Session cart for guests, database cart for users, merge at login, stock limits |
| Accounts | `Auth.php`, `register.php`, `login.php`, `logout.php`, `account.php` | Registration, login, throttling, role checks, order history |
| Checkout & orders | `OrderService.php`, `checkout.php`, `order.php` | Order placement in a transaction, statuses, cancellations, tracking |
| Payments | `Paystack.php`, `pay-callback.php`, `pay-retry.php` | Initialize and verify Paystack payments (amount checked) |
| Messaging | `WhatsApp.php` | New-order (customer → owner), confirmation, status and rider messages as wa.me links; optional Cloud API |
| Delivery & maps | `Delivery.php`, `delivery-quote.php`, `delivery-map.js`, `route-map.js` | Courier options, road distance (OSRM) and fees, address search (Nominatim), Leaflet maps, Google Maps directions |
| 3D home page | `index.php`, `hero3d.js` | Three.js packs built in code: lathe bottles, brand caps, painted labels, shrink-wrap film |
| Inventory | `Inventory.php`, `admin/stock.php` | Batches with expiry, levels, low stock, expiring stock, write-offs |
| Admin | `public/admin/*` | Dashboard, orders, phone orders, products, brands, shops, riders, settings |
| Validation & security | `Validator.php`, `Csrf.php`, `helpers.php`, `.htaccess`, `Dockerfile` | Server-side rules, CSRF, escaping, safe redirects, web-root lock-down |

## 8. Database design

`users`, `login_attempts`, `shops`, `brands`, `products`, `product_variants`, `images`,
`stock_batches`, `cart_items`, `riders`, `orders`, `order_items`, `order_stock_moves`, `settings`.

Key relationships and delete rules:

- `products.brand_id → brands` **RESTRICT** (move products before deleting a brand).
- `product_variants.product_id → products` **CASCADE** (only used when a product has no history).
- `order_items.variant_id → product_variants` **RESTRICT** (products with orders are archived, not deleted).
- `stock_batches → shops / variants` **RESTRICT**; `order_stock_moves → stock_batches` **RESTRICT**.
- `orders.rider_id → riders` **SET NULL** (a deleted rider's old orders stay).
- `orders.user_id → users` **SET NULL**; `cart_items.user_id → users` **CASCADE**.

## 9. Implementation

- **Front end:** HTML5 + CSS3 (custom properties for themes, CSS grid with `auto-fit`) + vanilla JavaScript, Three.js (3D home page) and Leaflet + OpenStreetMap (maps), both from the jsDelivr CDN.
- **Back end:** PHP 8.3, object-oriented classes with single responsibilities, page controllers in `public/`.
- **Database:** MySQL 8 (Aiven), InnoDB, utf8mb4.
- **Deployment:** Docker image (PHP + Apache) on Render; the database installs itself on first start.

## 10. Testing checklist (how each marking point is covered)

| Marking point | Where it is handled |
|---|---|
| Live server | Render + Aiven (see README) |
| Admin credentials | README "Test accounts" |
| Every form validates (HTML + JS + PHP) | `required` / `pattern` / `min` / `max` attributes, `app.js`, `Validator.php` |
| JavaScript turned off | All forms are normal POST forms; PHP validates everything; dark mode and cart work without JS |
| Whitespace | `Validator::cleanLine` trims and collapses spaces; whitespace-only values rejected |
| Mismatched passwords, bad emails, spaces in names | `Validator::password`, `email` (format + real domain), `personName` |
| Random input in search / filters | `shop.php`, `admin/orders.php` ignore invalid values and say why |
| Filters make a real difference | Brand, size, price, in-stock and sort change the SQL query |
| Cart kept after register / login | `Cart::mergeGuestCart` |
| One door through login | `register.php` redirects to `login.php` |
| Deletions | Brands: move products first. Products / pack sizes: archive if they have history. Shops: close instead. Riders: past orders kept. Batches: only if unused. |
| No folder browsing / can't go up the path | Apache document root is `public/`, `Options -Indexes`, everything else denied |
| Clean code | Comments, classes, functions, consistent naming and indentation |
| Responsive / zoom | Fluid grids, wrapping header, scrolling tables |
| Feedback for every action | Flash messages, inline errors, loading buttons, toasts |
