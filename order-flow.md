# Customer order and delivery-tracking flow

## Place a delivery order

1. A customer opens `shop.php`, which lists menu items marked available.
2. The customer selects quantities and provides their name, phone number,
   delivery address, and an optional delivery note.
3. The server validates the form and request token, re-reads the current
   available menu prices, calculates the total, and saves the order and
   item-price snapshots in a single transaction.
4. Cash-on-delivery orders are saved and sent to `track-order.php`. For manual
   transfers, the server saves a pending payment without treating it as paid.
   The customer transfers the exact order total and submits the transaction
   reference from the tracking page.
5. New ShurjoPay checkout is disabled. The return handler remains for
   verification of any ShurjoPay orders created before checkout was removed;
   it checks the merchant order reference, provider reference, amount, and BDT
   currency before marking payment paid.
6. For manual transfers, signed-in staff compare the submitted reference and
   amount with the cafe's mobile-wallet merchant account, then mark the
   payment verified or rejected from the dashboard. A submitted reference
   alone is never treated as proof of payment.
7. Customers can track the saved payment status with their order. A
   failed verification for an older ShurjoPay order or a manual transfer is
   never treated as a successful payment.

## Track and update an order

- Customers look up an order by entering both its order code and the phone
  number used at checkout. These details are submitted in a POST request and
  are not put into the page URL.
- Bangladesh phone numbers can be entered in local `01...` or international
  `+8801...` format; separators such as spaces and hyphens are ignored.
- Signed-in staff see recent orders in `dashboard.php` and can move each
  order through allowed delivery statuses using the explicit action button
  for the next step.
- Each accepted status change is saved to the order's status history and is
  shown on the customer's tracking page.
- Customers can use **Refresh status** to look up the latest saved status
  without re-entering their order details.
- Tracking shows an approximate remaining-time range based on the latest
  status: 30–45 minutes when received, 25–35 when confirmed, 15–30 while
  preparing, and 10–20 while out for delivery. The clock-time window uses the
  later of the current time and the order's latest update, so estimates do not
  appear earlier than the order activity. Refresh tracking for an updated
  estimate. Delivered orders show the recorded delivery time.
- Order states move from received to confirmed, preparing, out for delivery,
  and delivered. Staff may cancel an order before it goes out for delivery.

## Payment configuration

New checkout supports cash on delivery and manual wallet transfer only.
ShurjoPay hosted checkout is disabled for all new orders, even if its merchant
settings are present. The existing callback verification remains available for
any unsettled payments started before this change; keep the corresponding
server-side `SHURJOPAY_*` settings and public callback until those orders are
resolved.

Manual transfer instructions are in `config/payment-settings.php`.
`MANUAL_PAYMENT_INSTRUCTIONS` may override them in the PHP server environment.
Instructions are displayed to customers as escaped plain text; the option
stays unavailable if they are empty or longer than 2,000 characters. Do not
include PINs, OTPs, passwords, or other private credentials.

The existing ShurjoPay verification uses the documented `/api/get_token` and
`/api/verification` endpoints. Existing payment return data is not trusted by
itself: the application calls the verification endpoint and checks the
returned order identity, amount, currency, and `sp_code` before marking a
payment paid. A refund for a payment captured after an order was cancelled
must be handled through the merchant's provider dashboard; automated refunds
are not implemented.

Manual transfers have no provider callback. Staff must verify funds in the
merchant account before using **Verify & mark paid**; **Reject** leaves the
order unpaid. Orders cannot move through delivery statuses until verified.
Transfers received after an order is cancelled require a manual refund.

Provider references:

- [ShurjoPay official gateway and payment channels](https://shurjopay.com.bd/)
- [Official ShurjoPay PHP plugin request model and validation](https://github.com/shurjopay-plugins/sp-plugin-php/blob/main/src/PaymentRequest.php)
- [Official ShurjoPay PHP plugin validation](https://github.com/shurjopay-plugins/sp-plugin-php/blob/main/src/ShurjopayValidation.php)
- [Official ShurjoPay Android v2 checkout request model](https://github.com/shurjopay-plugins/sp-plugin-android/blob/main/sdk-v2/src/main/java/bd/com/shurjomukhi/v2/model/CheckoutRequest.kt)
- [ShurjoPay sandbox API collection](https://documenter.getpostman.com/view/6335853/U16dS8ig)

## Limits

- ShurjoPay credentials are not included; unresolved payments started before
  hosted checkout was removed may still require them for verification.
- Inventory is not automatically reduced because menu-to-ingredient recipes
  are not configured.
- The database stores customer contact and delivery details to support
  order processing and tracking.
