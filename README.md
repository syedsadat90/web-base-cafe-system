# Coffee O'Clock — Online ordering and delivery tracking
Builds on staff access, menu, and inventory from the earlier
milestones. Customers can browse available menu items, place a home-delivery
order, pay cash on delivery, and track progress using their order code and
phone number. Staff can review recent orders and advance them through
delivery statuses. The customer and staff screens use larger text and
responsive layouts.

## Features

- Public online menu with quantity selection and delivery checkout.
- Menu search, category and maximum-price filters, and name/price sorting,
  with a live basket count and estimated subtotal.
- Local food photographs for menu items; photo sources and license                                          details are listed in `assets/images/menu/ATTRIBUTION.md`.
- Server-calculated order totals and a saved item/price snapshot for each
  order.
- Cash-on-delivery checkout and optional staff-verified manual transfers for
  bKash, Nagad, Upay, and Rocket mobile wallets. Hosted online checkout is
  disabled for new orders.
- Configurable manual mobile-wallet transfer instructions with a submitted
  transaction reference and staff verification before the order is marked paid.
- A unique order code and private tracking lookup that also requires the
  customer's phone number.
- Staff order list with validated status progression: received, confirmed,
  preparing, out for delivery, delivered, or cancelled.
- Status history visible to the customer in the tracking page.
- Approximate remaining delivery time adjusts to the latest order status;
  customers can refresh tracking for the latest estimate.
- Staff can edit sample menu details, prices, current stock levels, units, and
  reorder points before using the system with real cafe data.
- Staff-only sales reports for 7, 30, or 90 days, including CSV export,
  delivered orders, net sales, and coupon savings.
- Staff-managed percentage and fixed-value coupons, plus the seeded
  `WELCOME10` first-order demo code.
- Customer accounts with editable profile settings, private order and
  reservation histories, loyalty points, and password changes. Delivered
  orders earn 1 point per ৳100; 100 points redeem for ৳10, up to 20% of the
  discounted subtotal.
- Table reservation requests with live hourly seat availability, future-time
  validation, a 24-guest capacity per slot, and staff confirmation controls.
- Local AI assistant quick prompts, accessible loading/error feedback, and
  retry-friendly message handling. Chat stays on the configured local Ollama
  service.
- Staff-configured menu recipes that automatically deduct ingredient stock
  when orders are placed and return it if an order is cancelled.
- Existing staff sign-in, menu management, inventory, and stock-purchase
  features.
- Larger text, buttons, form controls, and responsive order/menu layouts.
- Sixteen example cafe menu items and starting stock levels are seeded
  idempotently by `database/schema.sql`. Menu cards use the bundled item
  photos or category illustrations.

## Important scope note

Inventory is deducted only for menu items with staff-configured recipes.
Configure each recipe using the ingredient quantity required for one serving;
items without recipes do not affect stock. Reservations are requests until
staff confirms them. New orders support cash on delivery and, when configured,
manual mobile-wallet transfers. ShurjoPay verification remains available for
payments started before hosted checkout was removed; new ShurjoPay orders are
not accepted.
The menu prices and opening quantities inserted by the schema are
demonstration examples, not verified Coffee O'Clock business data. Review and
correct them before using the system for real cafe operations.

## Run from VS Code with XAMPP

1. Start **MySQL** in the XAMPP Control Panel and leave it running.
2. Open `http://localhost/phpmyadmin`.
3. Import `database/schema.sql` first. It creates any missing base tables and
   adds example menu/stock records only when those names are absent; it does not
   drop or replace existing records.
4. Import `database/Final.sql` to add the rewards, coupon, reservation, recipe,
   stock-movement, and payment-record tables. Both scripts use
   `CREATE TABLE IF NOT EXISTS` and can be safely re-imported.
5. Open this `Update-4` folder in VS Code. In a PowerShell terminal opened in
   this folder, create a staff account for your own Gmail address if needed:

   ```powershell
   C:\xampp\php\php.exe scripts\create-user.php
   ```

   Enter your Gmail address and choose a Coffee O'Clock site password. This
   password is separate from your Gmail password; never enter or share your
   Gmail password in this script. Use this same email and site password on the
   staff sign-in page.

6. Start the website from the `Update-4` folder:

   ```powershell
   C:\xampp\php\php.exe -S 127.0.0.1:8004
   ```

7. Open `http://127.0.0.1:8004/shop.php` for customer ordering.
   Open `http://127.0.0.1:8004/` for staff sign-in and
   `http://127.0.0.1:8004/track-order.php` to track an order.
   `http://127.0.0.1:8004/reserve.php` is the table booking page, and
   `http://127.0.0.1:8004/customer-account.php` manages customer rewards.
   Stop the server with `Ctrl+C` when finished.

Staff must sign in on the same host and port as the running server to manage
orders. Advance each order in sequence: confirm it, mark it preparing, mark
it out for delivery, then mark it delivered. Customers track using the order
code shown after checkout and the same phone number submitted with the order.

The local database defaults are host `127.0.0.1`, database `coffee_oclock`,
user `root`, and a blank password. Configure `COFFEE_DB_HOST`,
`COFFEE_DB_NAME`, `COFFEE_DB_USER`, and `COFFEE_DB_PASSWORD` in the terminal
before starting PHP if your MySQL settings differ.

If the site reports that a table is missing, verify MySQL is running and that
the app is configured for the `coffee_oclock` database, then import
`database/schema.sql` followed by `database/Final.sql` in phpMyAdmin. Do not
drop the database to fix a missing-table error.

## Payments and production setup

New checkout offers cash on delivery and optional manual mobile-wallet
transfers; ShurjoPay hosted checkout is disabled, so new orders cannot pay
online through it.

Manual wallet transfer instructions are configured in
`config/payment-settings.php`; `MANUAL_PAYMENT_INSTRUCTIONS` can override them
in the server environment. Customers place the order first, transfer the exact
total, and submit the transaction reference on the tracking page. Staff must
verify funds in the merchant account and explicitly mark the order paid in the
dashboard. A submitted reference is not proof of payment, and this option does
not automatically verify transfers. Do not put customer PINs, OTPs, passwords,
or other private credentials in the instructions.

ShurjoPay callback verification remains in place for orders created before
hosted checkout was removed. If any such payments are still pending, retain
their server-side `SHURJOPAY_*` settings and public callback until resolved.
These settings do not re-enable new online checkout. See `docs/order-flow.md`
for details.

## Run the local AI chat assistant

The customer shop chat assistant uses Ollama on your computer. This requires
no API key or paid API calls. Install Ollama from
<https://ollama.com/download>, then download the default model once in
PowerShell:

```powershell
ollama pull llama3.2:3b
C:\xampp\php\php.exe -S 127.0.0.1:8004
```

Keep Ollama running while using the chat. The PHP backend connects only to
Ollama at `http://127.0.0.1:11434`; it does not send chat requests to an
external AI API. The chat uses the current available menu and does not expose
private order or account information. To use another model, pull it with
`ollama pull <model>` and set `OLLAMA_MODEL` in PowerShell before starting PHP;
the default is `llama3.2:3b`.

## Checks

```powershell
C:\xampp\php\php.exe tests\validation-test.php
C:\xampp\php\php.exe tests\feature-integration-test.php
Get-ChildItem -Recurse -Filter *.php | ForEach-Object {
    C:\xampp\php\php.exe -l $_.FullName
}
```

The integration test writes and removes temporary fixtures; point
`COFFEE_DB_NAME` at a dedicated test database initialized from
`database/schema.sql` and `database/Final.sql` before running it.

See `docs/order-flow.md` for the customer order and tracking flow.
