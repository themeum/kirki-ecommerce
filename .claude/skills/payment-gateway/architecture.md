# Architecture

Facts checked against the code on 2026-11-30. If a path or method here does not
exist any more, check the code and fix this file.

## 1. Core payment layer (`app/Payment/`)

| Part                | File                                                       | What it does                                                                                                                            |
| ------------------- | ---------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| `PaymentProvider`   | `app/Payment/PaymentProvider.php`                          | Base class. Settings, admin fields, currencies, `pay()`, `refund()`, `webhook()`, `handle_return()`, `webhook_url()`, `has_webhook()`, `format_amount()` |
| `PaymentManager`    | `app/Payment/PaymentManager.php`                           | Registry. Builds the list from offline methods + PayPal + the filter. `Payment::get_provider($id)`                                      |
| `Payment` facade    | `app/Payment/Facades/Payment.php`                          | Static access to the manager                                                                                                            |
| `WebhookController` | `app/Payment/WebhookController.php`                        | `POST /payment/webhook/{id}` -> `webhook()`; `GET /payment/webhook/{id}` -> `handle_return($request)`                                   |
| `PaymentActionDTO`  | `app/DTO/Payment/PaymentActionDTO.php`                     | `{type, value}` that `pay()` returns                                                                                                    |
| `PaymentActionType` | `app/Constants/Payment/PaymentActionType.php`              | `REDIRECT` (value = URL) or `HTML` (value = markup)                                                                                     |
| `Order` facade      | `app/Facades/Order.php` -> `app/Managers/OrderManager.php` | The only way a gateway changes an order                                                                                                 |
| PayPal              | `app/Payment/Providers/PayPal.php`                         | Built-in gateway, not in the catalog                                                                                                    |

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
has_webhook()           false hides the URL in the admin dialog; default true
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
The edit dialog also shows `webhook_url`, so the merchant can copy it, unless
`has_webhook()` returns `false`.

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
payments/kirki-ecommerce-<slug>/
  kirki-ecommerce-<slug>.php                 plugin header + registration (below)
  composer.json                    PSR-4 "Kirki\\Ecommerce\\Payments\\": "src/"
  assets/logo.svg                  required; the build stops without it
  CHANGELOG.md                     "## <version>" + "- " items
  src/<Name>.php                   extends PaymentProvider
  src/<Name>Client.php             thin API client on framework Http
  src/<Name>TransactionBuilder.php Order -> gateway payload
  src/<Name>Constant.php           hosts, paths, statuses, limits, delays
  src/<Name>RejectedException.php  the gateway gave a final "no"
  src/<Name>UnknownResultException.php  no clear answer; money may have moved
  src/<Name>PaymentCheckJob.php    only when the gateway has no webhook (lifecycle.md section 7)
  src/<Name>RefundCheckJob.php     only when refunds finish later and send no webhook
```

`<Name>` is PascalCase with one capital (`Sslcommerz`, `Bkash`, `Paymongo`).
All add-ons share the namespace `Kirki\Ecommerce\Payments`, so class names must
be unique across add-ons. Use a Composer `require` only for an official SDK
that is maintained (Stripe); otherwise write the thin client.

### Plugin header and registration (copy from `kirki-sslcommerz.php`)

```php
/**
 * Plugin Name:       Kirki eCommerce <Name>
 * Description:       <Name> payment gateway for Kirki eCommerce.
 * Version:           1.0.0
 * Order:             <next free multiple of 10; highest today is 230 (Zip)>
 * Author:            Themeum
 * Author URI:        https://www.themeum.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kirki-ecommerce-<slug>
 * Requires Plugins:  kirki-ecommerce
 * Requires Kirki eCommerce: <lowest core version that has every core API you use>
 */
```

Then `require_once __DIR__ . '/vendor/autoload.php';`, and a function
`kirki_ecommerce_<slug>_register_payment_provider()` hooked to `plugins_loaded` and
`register_activation_hook`. It returns early when `DevHookNames` does not
exist, then adds the provider in the `DevHookNames::PAYMENT_PROVIDERS` filter
(`$providers[<Name>::class] = new <Name>();`).

Text domain: the add-on's own strings use `kirki-ecommerce-<slug>`.

The installed plugin must be at `<slug>/<slug>.php`. The provider `id` is the
slug without `kirki-ecommerce-` (`sslcommerz`), and `settings_key` is the same value.

## 3. Integration patterns

Every gateway is one of these. Choose one in `research.md`.

|    | Pattern                                                                                                                                  | `pay()` returns                                                       | Reference                                                                           |
| -- | ---------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| A  | Hosted page + server verify API: create a session, send the shopper there, then confirm with a server call                               | `REDIRECT` to the gateway page                                        | SSLCommerz                                                                          |
| B  | Redirect + server execute/capture: the payment is not final until the store calls execute                                                | `REDIRECT`                                                            | bKash, Zip (Merchant API: checkout, then `/charges`)                                |
| C  | Signed form post: the store builds signed fields that the browser POSTs                                                                  | `HTML` auto-submit `<form>`                                           | Redsys (`RedsysSignature`), PayFast                                                 |
| D  | JS widget, modal or hosted checkout started by the gateway's script                                                                      | `HTML` with `<script src>` + init code                                | Amazon Pay (`initCheckout` with a server-signed payload), Razorpay                  |
| D+ | Payment fields or wallets in the store page (the gateway's iframes and sheets) give a one-time nonce; the store charges it on the server | `HTML`: an empty root, the add-on's `assets/checkout.js` and a config | Braintree (Hosted Fields, PayPal, Venmo, Apple Pay, Google Pay, local methods, ACH) |

Confirmation methods (one or more):

| Method                                                | How to trust it                                                                                                                  | Reference                                        |
| ----------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------ |
| Server query/validate API                             | Trust only this answer                                                                                                           | SSLCommerz `validate()`, bKash `query_payment()` |
| Signed webhook (HMAC)                                 | Verify the signature on the raw body with `hash_equals`, then still match amount and currency                                    | Stripe (`Webhook::constructEvent`), Razorpay     |
| HMAC over a manifest, not the body                    | Build the documented manifest from query values and headers, `hash_hmac` + `hash_equals`; with a query API, a bad signature only logs and the query decides | Mercado Pago (`MercadopagoSignature`)            |
| IPN/ITN with a signature                              | Verify, then confirm with the query API if one exists                                                                            | PayFast, SSLCommerz IPN                          |
| No webhook                                            | Browser return + `PaymentCheckJob` polling (the only case for a payment job)                                                                                      | bKash                                            |
| AWS SNS notification (no state inside)                | Verify the SNS signature (`SigningCertURL` on `sns.<region>.amazonaws.com`, SHA1/SHA256), then read the object with the API      | Amazon Pay (`AmazonpayNotificationVerifier`)     |
| Form-posted signed XML (`bt_signature`, `bt_payload`) | HMAC-SHA1 keyed with the raw SHA-1 of the private key, also over the payload plus `"\n"`; then read the transaction with the API | Braintree (`BraintreeWebhookVerifier`)           |

Prefer a server query over any message. A browser return or a webhook is only
a hint, unless it is signed and the gateway has no query API.

Where the gateway has a webhook for the state, use the webhook and add no check
job (`lifecycle.md` section 7). Revolut is the model: return and webhook only,
refunds completed by the refund-order webhook.

Other patterns in the repo:

- **OAuth-style access token** that expires: cache it with `Cache`, renew under
  `Cache::lock()`, key it by environment + account (`BkashClient::get_token()`).
- **One currency fixed by the account country** and no documented account
  API: a `select` setting for the country, `supported_currencies()` returns its
  one currency (`[]` with no country), and `pay()` compares the country that the
  create answer reports (`site_id`) before it redirects
  (`Mercadopago::pay()`).
- **No sandbox host**: when test and live use one host and the credential
  prefix does not tell the mode, add no Sandbox Mode switch (it would change
  nothing). Say in the field description which credential tests, and store the
  gateway's live/test flag in the metadata (Mercado Pago `live_mode`).
- **Dotted query keys**: PHP turns `?data.id=1` into `$_GET['data_id']`. Read
  `Superglobals::query('data_id')`, with the JSON body as a fallback.
- **Search by our reference**: when the store does not know the gateway's
  payment id until the return, the check job searches by the attempt
  reference (`MercadopagoClient::search_payments()`), and checks the echoed
  reference on each result.
- **Currencies from the merchant account**: read once, cache 12 h, cache a
  failure 5 min, return `[]` on failure (`Authorizenet::supported_currencies()`).
- **Webhook registered by API** when settings are saved: override
  `save_settings()`. Model: `Revolut::save_settings()`. Register only when
  the secret key is set and the webhook secret field is empty (list, delete the
  same-URL webhook, create), store the signing secret in that same field, and
  throw on any failure so nothing is saved and a wrong key shows at once. A
  filled field is the admin's own secret: make no call. The admin clears the
  field to register again after a change of key, mode or URL. Keep no hidden
  webhook ID or fingerprint setting. Build the client through a protected
  `make_client()` so tests can replace it. (`Stripe::setup_webhook_endpoint()`
  is older and registers on every save without a secret.)
- **Webhook URL set in the vendor dashboard only** (Xendit): `webhook()` reads the
  event name from the body, and every event is only a hint that names an
  object. The API read decides, so no token or signature field is needed. The
  `secret_key` description tells the merchant to add the URL. Keep the
  `webhook_url()` shown by core and say the dashboard steps in `docs/<slug>.md`.
- **Gateway order with its own final state** (Revolut order `failed` or
  `cancelled` after `expire_pending_after`, Xendit session `EXPIRED`): the hosted page can retry, but the
  gateway order is final, so any path that reads it may fail the store order
  (`lifecycle.md` section 6). The gateway sends a webhook for the expiry, so no check job is needed.
- **Idempotency key** on create: `'kirki-<slug>-' . $order->uuid` (Stripe, Klarna,
  PayMongo, Square).
- **Return and IPN on one URL**: add a query argument to the return URLs
  (`?sslcommerz_return=success|fail|cancel`). `webhook()` checks it and calls
  `->send()` on a 303 redirect for a browser POST return (`send()` ends the
  request). A GET return goes to `handle_return()`.
- **Fee**: `Order::set_payment_provider_fee($id, Money::to_minor($fee, $code))`
  when the gateway reports it.
- **Signed requests (RSA)**: every API call carries a signature over a
  canonical request (AWS SigV4 style). Build the headers, sign, then send the
  exact signed bytes with `Http::with_headers()->with_body($body, 'application/json')->post()`.
  Leave `content-type` out of `with_headers()` for a POST, because `with_body()`
  sets it and a second copy duplicates the header (`AmazonpayClient::send()`).
- **RSASSA-PSS without a library**: PHP `openssl_sign()` has no PSS mode. Encode
  with EMSA-PSS (RFC 8017 9.1.1) in PHP and apply raw RSA with
  `openssl_private_encrypt(..., OPENSSL_NO_PADDING)`; left-pad to the key
  length (`AmazonpaySigner`). Prove it with `openssl dgst -sigopt
rsa_padding_mode:pss` in a test. Do not ship phpseclib in a gateway zip: it
  is not prefixed, and another plugin's copy can load first.
- **Server-signed payload for a JS checkout**: sign the exact JSON string that
  the page passes to the script. Encode it with `JSON_UNESCAPED_SLASHES |
JSON_UNESCAPED_UNICODE` and remove quotes and backslashes from free text, so
  the string holds no backslash (Amazon Pay strips escapes before it checks).
  Put it in the page with `wp_json_encode(..., JSON_HEX_TAG | JSON_HEX_AMP |
JSON_HEX_APOS | JSON_HEX_QUOT)`.
- **Session ID unknown until the return**: when the gateway script creates the
  session, store a private attempt token on the order in `pay()`, send it in the
  gateway's private metadata field, and require it (`hash_equals`) on the
  session before any state-changing call (`Amazonpay::order_for_session()`).
  Schedule the check job only from an unclear result, because only then is the
  session ID known.
- **PEM key in a single-line field**: a browser removes line breaks from an
  `<input>`. Rebuild the PEM from the markers and the base64 body, and check it
  with `openssl_pkey_get_private()` in `validate_settings()`
  (`AmazonpaySigner::normalize_key()`).
- **One add-on, several API families, one currency or region rule** (Zip): put the payment rules in the
  provider and everything particular to one API behind a small `<Name>Gateway` interface (`start`,
  `read_return`, `lookup`, `complete`, `refund`) with plain value types (`<Name>Payment` with a state
  such as `APPROVED`, `PAID`, `PENDING`, `EXPIRED`). A gateway class reads an `Order` to build a
  request, and never changes an order or takes a lock. The provider builds it in a protected
  `make_gateway()`, so a test replaces it with a fake that lives in `tests/Support/` (one class per
  file). Build the seam for the API you can verify; add a second driver (and the interface methods it
  needs, such as `polls()` or `read_notification()`) only when its credentials exist.
- **Currency decides the region** (Zip Merchant API): when the API routes by the order currency, save
  no country. `supported_currencies()` is a constant list, and an account that is not set up for a
  currency gets a message that names it (Zip answers a bare HTTP 500 for it, and a checkout create
  moves no money, so show that as a refusal).
- **Trap: the gateway rounds the amount silently** (Zip turned `50.005` into `50.01`). Send an odd
  amount in the sandbox before you list a currency. Leave out every currency whose scale the gateway
  does not keep (BHD, KWD, OMR), and compare the amount that the gateway reports with the order
  before any call that moves money.
- **Public key and private key** (Zip dashboard): the private key is the Bearer key of the API. The
  public key only identifies the merchant on the hosted page. Prove it with three calls: the key, a
  made-up key and no key give different answers.
- **Provisional transaction id when the return names only the gateway session** (Zip, Braintree,
  Billplz): store `<prefix>:<session id>` with `Order::set_transaction_id()` in `pay()`. Strip a region
  prefix from the id before you compare it (Zip returns `co_...` for `au-co_...`), and refuse the
  prefix in `refund()`.
- **A gateway that charges only when the store calls it** (Zip): an older, approved checkout is never
  charged, because the store charges only the checkout that the order stores. A check of an older
  attempt can stop with no call.
- **Authorize is signed in a header, so call it from the server** (Zip US): a browser form cannot set a
  header, so when the docs show JSON and a required signature header, send the call server-side with
  `with_options(['redirection' => 0])` and read `Location` from `Response::header()`. Treat a missing
  or non-HTTPS `Location` as a refusal.
- **Signature over a query with dotted names** (Zip US return `customer.firstName`): PHP renames the
  key in `$_GET`, so verify from the raw `QUERY_STRING`. When the docs do not say whether values are
  signed decoded or as sent, accept a match in each reading (each is a real HMAC). Make the test
  vectors with `openssl dgst -sha256 -hmac <secret> -binary | openssl base64`, not with the PHP under test.
- **A status answer with no amount** (Zip US): the amount comes from the signed return or callback, and
  a payment is never paid from a signal that was not verified. Carry it in the signal value type.
- **Two APIs behind one currency** (Zip: USD is on both): the merchant picks the account type in a
  setting, and `supported_currencies()` follows it. Look up the order by the attempt reference when the
  return echoes it, and by a provisional transaction id when it names only the session.
- **Trap: no `<form>` in HTML markup that is not ready to submit.**
  `renderPaymentGatewayHTML()` submits every form in the markup right after the
  scripts run. A widget that posts a nonce later must build its form in JS at
  that moment (`assets/checkout.js` in Braintree).
- **Payment dialog built by an add-on script (pattern D+)**: the PHP markup is
  an empty root element, a `<link>` to `assets/checkout.css`, the gateway's
  first script, `assets/checkout.js` (`plugins_url()`, `?ver=` from
  the file time), and one inline call with a JSON config. The script builds the
  DOM with `textContent` from the config, so no order value is parsed as HTML,
  and it loads only the component scripts that the account allows, in
  parallel, with the URLs from the config (`BraintreeCheckout`). The
  build zip ships everything in the add-on folder except `vendor/`.
- **Pin the gateway's scripts**: use the vendor's versioned URL and keep the
  version in the constants class. Do not add SRI hashes: no other gateway here
  uses them, and a vendor file change would break checkout.
- **GraphQL APIs**: errors come with HTTP 200 in `errors[].extensions.errorClass`.
  Map each class to rejected (no change) or unknown, and treat any other HTTP
  status as unknown. A document must not define a fragment that it does not
  spread, so append fragments only when used (`BraintreeClient::with_fragments()`).
  Download the official `schema.graphql` and check every field and input name
  against it before you write a document.
- **Idempotency key in the request body** (`apiRequestKey`): derive it from the
  attempt (`sha256` shaped as a UUID), so one attempt allows one charge even
  when a dialog and a webhook charge together. Check which mutations have no
  key (Braintree `vaultUsBankAccount`).
- **Order lookup from a webhook that names only the gateway's payment ID**:
  before the gateway page opens, store `<prefix>:<payment id>` with
  `Order::set_transaction_id()` and find the order with
  `Order::find_by_transaction_id()`. Settlement replaces it with the real
  transaction ID, and `refund()` must refuse the prefix (Braintree `lpm:`).
  Billplz does the same with `billplz:<bill id>`, and settlement writes the plain
  bill id. The lookup then tries both forms, and checks that the order's stored
  bill id equals the incoming one with `hash_equals`.
- **Callback and return URL set on each request** (Billplz `callback_url` and
  `redirect_url` on every bill): the merchant has no webhook to set up, so
  override `has_webhook()` to return `false`. Send `webhook_url()` for both URLs:
  POST goes to `webhook()`, GET goes to `handle_return()`. A gateway that
  appends its own query arguments to a URL that already holds `?` (plain
  permalinks) must be tested for that: Billplz appends with `&` and works. PHP
  turns `billplz[id]=x` into an array, so read it with
  `Superglobals::query('billplz', [], Sanitizer::ARRAY)`.
- **Hosted page that stays payable after a failure** (Billplz bill stays `due`):
  never fail the order from a return or a callback; a return of an unpaid bill
  goes to the failed page and changes nothing (Mercado Pago model).
- **Signed callback that the query makes unnecessary** (Billplz X Signature):
  when the lookup needs a stored id and the query API decides with the secret
  key, skip the extra signature secret. Write the reason in `design.md` and the
  doc ("Where this differs from ...").
- **XML webhook payloads**: SimpleXML expands internal entities even without
  `LIBXML_NOENT`. Refuse a payload that has a `<!DOCTYPE`, and parse with
  `LIBXML_NONET`.
- **Delayed settlement (bank debits: ACH, SEPA)**: the order stays unpaid with
  an `OUTCOME_PENDING` (success page) until the gateway reports it settled;
  checks run for days; a return after the order is paid puts it on hold with a
  critical log. Decide "bank debit" from the transaction, never from a value
  the browser posts.

## 4. Packaging and release

`npm run build:payments` builds changed gateways into `gateways/` (zip,
`logo.svg`, `meta.json`, catalog). `npm run publish:payments` uploads to S3.
A code change needs a new `Version` and a `CHANGELOG.md` entry, or it does not
ship. Full details: `docs/payment-gateways.md`.

## 5. Known gaps

These are open problems in core or in the older add-ons. The user decided to fix
them later. A new gateway uses the workaround. When one is fixed, delete its row
and its workaround here and in `lifecycle.md`.

| #   | Gap                                                                                                                                  | Where                                        | Workaround for a new gateway                                                                                                                                      |
| --- | ------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | When `pay()` throws, the shopper sees "Order placed successfully!" and an "Unpaid" badge. No error, no retry, no log                 | `OrderResource::resolve_payment_next_step()` | `Log::error()` the reason before you throw from `pay()`, so the merchant can find it                                                                              |
| 2   | Base `refund()` returns true and does nothing. 13 of 16 add-ons do not override it, so an admin refund looks done but no money moves | `PaymentProvider::refund()`                  | Always override `refund()`: call the API, or throw "Refund this payment in the <Name> dashboard"                                                                  |
| 3   | `format_amount()` always gives 2 decimals. Wrong for JPY (0) and KWD/BHD/OMR (3)                                                     | `PaymentProvider::format_amount()`           | Use the currency's own scale (`lifecycle.md` section 2)                                                                                                           |
| 4   | No authorize-then-capture in core. No capture on shipment                                                                            | core order flow                              | Use sale / auto-capture. If the gateway only authorizes, capture right after the confirmed authorization, inside the settlement path                              |
| 5   | Only 4 admin field types. No multi-line field                                                                                        | React field renderer                         | A PEM private key: use a `password` field and rebuild the PEM (section 3, Amazon Pay). Any other multi-line value (certificate chain, config block): stop and ask |
| 6   | Only bKash, SSLCommerz, Amazon Pay and Mercado Pago check amount and currency, lock the order, and have tests| older add-ons                                | Copy only bKash, SSLCommerz, Amazon Pay and Mercado Pago                                                                                                                        |
| 7   | Razorpay returns `false` (HTTP 400) for events it does not handle, so Razorpay sends them again and again                            | `Razorpay::webhook()`                        | Return `true` for an event you do not handle                                                                                                                      |
| 8   | Older headers say "for Kirki ecommerce"                                                                                              | add-on `Description` headers                 | New headers say "for Kirki eCommerce"                                                                                                                             |
| 9   | No saved cards, subscriptions or recurring charges in core                                                                           | core                                         | Out of scope; say so in the gateway doc                                                                                                                           |
