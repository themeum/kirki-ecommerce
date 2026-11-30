# Architecture

Facts checked against the code on 2026-11-30. If a path or method here does not
exist any more, check the code and fix this file.

## 1. Core payment layer (`app/Payment/`)

| Part | File | What it does |
|---|---|---|
| `PaymentProvider` | `app/Payment/PaymentProvider.php` | Base class. Settings, admin fields, currencies, `pay()`, `refund()`, `webhook()`, `handle_return()`, `webhook_url()`, `format_amount()` |
| `PaymentManager` | `app/Payment/PaymentManager.php` | Registry. Builds the list from offline methods + PayPal + the filter. `Payment::get_provider($id)` |
| `Payment` facade | `app/Payment/Facades/Payment.php` | Static access to the manager |
| `WebhookController` | `app/Payment/WebhookController.php` | `POST /payment/webhook/{id}` -> `webhook()`; `GET /payment/webhook/{id}` -> `handle_return($request)` |
| `PaymentActionDTO` | `app/DTO/Payment/PaymentActionDTO.php` | `{type, value}` that `pay()` returns |
| `PaymentActionType` | `app/Constants/Payment/PaymentActionType.php` | `REDIRECT` (value = URL) or `HTML` (value = markup) |
| `Order` facade | `app/Facades/Order.php` -> `app/Managers/OrderManager.php` | The only way a gateway changes an order |
| PayPal | `app/Payment/Providers/PayPal.php` | Built-in gateway, not in the catalog |

Hook name: `DevHookNames::PAYMENT_PROVIDERS` = `kirki_ecommerce_payment_providers`.

### `PaymentProvider` members that a gateway sets or overrides

```
constructor : $this->id, settings_key, title, description, icon (icon_url()),
              is_offline=false, is_available=true, has_fields, then parent::__construct()
              (parent loads settings from Option, calls init_admin_fields(), reads is_enabled)
init_admin_fields()     set_admin_fields([...])          admin form
sanitize_settings()     Sanitizer::make(...)              runs before validate
validate_settings()     Validator::make(...)->validate()  all rules 'sometimes|...'
supported_currencies()  ISO codes; [] = no restriction
pay(Order)              -> PaymentActionDTO               runs once, on order placement
webhook()               POST to webhook URL, no Request arg; return bool (false = 400)
handle_return(Request)  GET to webhook URL; return RedirectResponse|null
refund(Order, Refund)   throw to stop; return value is ignored by core
webhook_events()        names shown in the admin dialog (Stripe only)
save_settings()         override only to add work (Stripe registers its webhook here)
```

Helpers on the base class: `$this->settings` (saved array), `$this->order_service`
(`find_order_or_fail()`, `lock_order()`), `$this->webhook_url()`,
`$this->return_url($order)`, `static::format_amount($minor, $code)`,
`$this->get_item_description($item, $code)`.

`webhook_url()` honours `KECOM_WEBHOOK_BASE_URL` in dev mode, so a tunnel can
reach a local site.

### Admin field types

The React form (`resources/app/features/settings/payment/components/fields/dynamic-online-payment-field.tsx`)
renders only `text`, `password`, `checkbox` (a switch) and `select`. Keys:
`name`, `label`, `type`, `required`, `description` (info text), `placeholder`,
`options` (`[{label, value}]`, for select). Any other type renders nothing.
The edit dialog also shows `webhook_url`, so the merchant can copy it.

### `Order` facade methods that gateways use

```
find_by_uuid(uuid)  find_by_transaction_id(id)  find_or_fail(id)
set_payment_metadata(id, json)  stores under payment_metadata['gateway'];
                                REPLACES that key, so merge first
set_transaction_id(id, txn)     core refunds call refund() only when this is set
mark_payment_as_paid(id)        fires paid emails/events; returns false if the
                                state machine refuses
mark_payment_as_failed(id)      fires the failed event once
mark_payment_as_unpaid(id)
mark_as_on_hold(id)
set_payment_provider_fee(id, minor_int)   also stores the base-currency fee
get_refund(order, refund_id)  update_refund(UpdateRefundPayloadDTO)
```

Order fields you read: `id`, `uuid`, `order_number`, `currency_code`,
`invoiced_total` (minor units, order currency), `invoiced_shipping_total`,
`payment_status`, `order_status`, `payment_transaction_id`, `payment_metadata`,
`items` (`product_name`, `quantity`, `invoiced_price`, `invoiced_total`),
`billing_*`, `shipping_*`, `customer_*` (`first_name`, `last_name`, `email`,
`phone`, `address_line1`, `address_line2`, `city`, `state`, `postal_code`,
`country`). `refunds()` gives the refund rows.

Statuses: `PaymentStatus` (`paid`, `unpaid`, `failed`, `pending`, `cancelled`,
`refunding`, `refunded`), `OrderStatus` (for example `pending`, `on_hold_unpaid`,
`failed_on_hold`, `unpaid_cancelled`, `failed_cancelled`), `RefundStatus`
(`pending`, `completed`, `cancelled`).

URLs: `Url::get_checkout_success_url($uuid)`, `Url::get_checkout_failed_url($uuid)`
(`app/Supports/Url.php`).

### Storefront side

`POST /checkout` (`app/Http/Controllers/Api/Site/CheckoutController.php`)
creates the order, then `OrderResource::resolve_payment_next_step()` calls
`Payment::pay()`. The checkout script (`resources/site/ts/components/checkout.ts`)
does `window.location.href = value` for `redirect`, and
`renderPaymentGatewayHTML(value)` (`resources/site/ts/utils/payment.ts`) for
`html`. That function puts the markup in the page and runs its `<script>` tags,
external ones first.

## 2. Add-on layout

```
payments/kirki-<slug>/
  kirki-<slug>.php                 plugin header + registration (below)
  composer.json                    PSR-4 "Kirki\\Ecommerce\\Payments\\": "src/"
  assets/logo.svg                  required; the build stops without it
  CHANGELOG.md                     "## <version>" + "- " items
  src/<Name>.php                   extends PaymentProvider
  src/<Name>Client.php             thin API client on framework Http
  src/<Name>TransactionBuilder.php Order -> gateway payload
  src/<Name>Constant.php           hosts, paths, statuses, limits, delays
  src/<Name>RejectedException.php  the gateway gave a final "no"
  src/<Name>UnknownResultException.php  no clear answer; money may have moved
  src/<Name>PaymentCheckJob.php    queued re-check of an open payment
  src/<Name>RefundCheckJob.php     only when refunds finish later
```

`<Name>` is PascalCase with one capital (`Sslcommerz`, `Bkash`, `Paymongo`).
All add-ons share the namespace `Kirki\Ecommerce\Payments`, so class names must
be unique across add-ons. Use a Composer `require` only for an official SDK
that is maintained (Stripe); otherwise write the thin client.

### Plugin header and registration (copy from `kirki-sslcommerz.php`)

```php
/**
 * Plugin Name:       Kirki <Name>
 * Plugin URI:        https://kirki.com/
 * Description:       <Name> payment gateway for Kirki eCommerce.
 * Version:           1.0.0
 * Order:             <next free multiple of 10; highest today is 120>
 * Author:            Kirki
 * Author URI:        https://kirki.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-<slug>
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: <lowest core version that has every core API you use>
 */
```

Then `require_once __DIR__ . '/vendor/autoload.php';`, and a function
`kirki_<slug>_register_payment_provider()` hooked to `plugins_loaded` and
`register_activation_hook`. It returns early when `DevHookNames` does not
exist, then adds the provider in the `DevHookNames::PAYMENT_PROVIDERS` filter
(`$providers[<Name>::class] = new <Name>();`).

Text domain: the add-on's own strings use `kirki-ecommerce-<slug>`.

The installed plugin must be at `<slug>/<slug>.php`. The provider `id` is the
slug without `kirki-` (`sslcommerz`), and `settings_key` is the same value.

## 3. Integration patterns

Every gateway is one of these. Choose one in `research.md`.

| | Pattern | `pay()` returns | Reference |
|---|---|---|---|
| A | Hosted page + server verify API: create a session, send the shopper there, then confirm with a server call | `REDIRECT` to the gateway page | SSLCommerz |
| B | Redirect + server execute/capture: the payment is not final until the store calls execute | `REDIRECT` | bKash |
| C | Signed form post: the store builds signed fields that the browser POSTs | `HTML` auto-submit `<form>` | Redsys (`RedsysSignature`), PayFast |
| D | JS widget or modal from the gateway's script | `HTML` with `<script src>` + init code | Razorpay |

Confirmation methods (one or more):

| Method | How to trust it | Reference |
|---|---|---|
| Server query/validate API | Trust only this answer | SSLCommerz `validate()`, bKash `query_payment()` |
| Signed webhook (HMAC) | Verify the signature on the raw body with `hash_equals`, then still match amount and currency | Stripe (`Webhook::constructEvent`), Razorpay |
| IPN/ITN with a signature | Verify, then confirm with the query API if one exists | PayFast, SSLCommerz IPN |
| No webhook | Browser return + `PaymentCheckJob` polling | bKash |

Prefer a server query over any message. A browser return or a webhook is only
a hint, unless it is signed and the gateway has no query API.

Other patterns in the repo:

- **OAuth-style access token** that expires: cache it with `Cache`, renew under
  `Cache::lock()`, key it by environment + account (`BkashClient::get_token()`).
- **Currencies from the merchant account**: read once, cache 12 h, cache a
  failure 5 min, return `[]` on failure (`Authorizenet::supported_currencies()`).
- **Webhook registered by API** when settings are saved: override
  `save_settings()` (`Stripe::setup_webhook_endpoint()`).
- **Idempotency key** on create: `'kirki-<slug>-' . $order->uuid` (Stripe, Klarna,
  PayMongo, Square).
- **Return and IPN on one URL**: add a query argument to the return URLs
  (`?sslcommerz_return=success|fail|cancel`). `webhook()` checks it and calls
  `->send()` on a 303 redirect for a browser POST return (`send()` ends the
  request). A GET return goes to `handle_return()`.
- **Fee**: `Order::set_payment_provider_fee($id, Money::to_minor($fee, $code))`
  when the gateway reports it.

## 4. Packaging and release

`npm run build:payments` builds changed gateways into `gateways/` (zip,
`logo.svg`, `meta.json`, catalog). `npm run publish:payments` uploads to S3.
A code change needs a new `Version` and a `CHANGELOG.md` entry, or it does not
ship. Full details: `docs/payment-gateways.md`.

## 5. Known gaps

These are open problems in core or in the older add-ons. The user decided to fix
them later. A new gateway uses the workaround. When one is fixed, delete its row
and its workaround here and in `lifecycle.md`.

| # | Gap | Where | Workaround for a new gateway |
|---|---|---|---|
| 1 | When `pay()` throws, the shopper sees "Order placed successfully!" and an "Unpaid" badge. No error, no retry, no log | `OrderResource::resolve_payment_next_step()` | `Log::error()` the reason before you throw from `pay()`, so the merchant can find it |
| 2 | Base `refund()` returns true and does nothing. 13 of 16 add-ons do not override it, so an admin refund looks done but no money moves | `PaymentProvider::refund()` | Always override `refund()`: call the API, or throw "Refund this payment in the <Name> dashboard" |
| 3 | `format_amount()` always gives 2 decimals. Wrong for JPY (0) and KWD/BHD/OMR (3) | `PaymentProvider::format_amount()` | Use the currency's own scale (`lifecycle.md` section 2) |
| 4 | No authorize-then-capture in core. No capture on shipment | core order flow | Use sale / auto-capture. If the gateway only authorizes, capture right after the confirmed authorization, inside the settlement path |
| 5 | Only 4 admin field types. No multi-line field for a PEM key or certificate | React field renderer | Stop and ask. Do not ask the merchant to paste a key on one line |
| 6 | Only bKash and SSLCommerz check amount and currency, lock the order, and have tests | older add-ons | Copy only bKash and SSLCommerz |
| 7 | Razorpay returns `false` (HTTP 400) for events it does not handle, so Razorpay sends them again and again | `Razorpay::webhook()` | Return `true` for an event you do not handle |
| 8 | Older headers say "for Kirki ecommerce" | add-on `Description` headers | New headers say "for Kirki eCommerce" |
| 9 | No saved cards, subscriptions or recurring charges in core | core | Out of scope; say so in the gateway doc |
