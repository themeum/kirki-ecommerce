## Context

See `proposal.md` for the motivation and `specs/` for the required behaviour. The research was done
on 2026-12-02 from the Braintree docs, the GraphQL schema
([schema.graphql](https://github.com/braintree/graphql-api/blob/master/schema.graphql)), and the
official SDK sources (`braintree_php` 6.40.1, `braintree-web` 3.148.0 of 2026-11-02,
`braintree-web-drop-in` 1.48.0).

Facts that shape the design:

- **Gateway pattern.** Braintree has no hosted payment page. The shopper pays in Braintree
  components on the store page (card iframes, wallet sheets, PayPal and bank pop-ups), and the
  browser gets a one-time payment method nonce. The store server must then charge the nonce. This is
  pattern D in the `payment-gateway` skill (a JS widget) with a server execute step, as in pattern B
  (bKash). `payments/kirki-amazon-pay` is the closest model for the HTML action, the structure and
  the delayed checks; `payments/kirki-sslcommerz` is the model for the attempt id and the order
  lookup.
- **Drop-in is deprecated.** The Drop-in UI is deprecated from 2026-10-01 (README: 2026-09-01) and
  unsupported from 2027-10-01. The docs point to the `braintree-web` components.
  ([Drop-in setup](https://developer.paypal.com/braintree/docs/guides/drop-in/setup-and-integration/javascript/v3))
- **API.** One GraphQL endpoint: `https://payments.sandbox.braintree-api.com/graphql` and
  `https://payments.braintree-api.com/graphql`. `Authorization: Basic base64(public:private)`,
  `Braintree-Version: YYYY-MM-DD` (required; 2021-02-01 or later for alpha-2 country codes), JSON
  body `{query, variables}`. The docs say the API answers HTTP 200 also for errors. Errors are in
  `errors[]` with `extensions.errorClass` and `extensions.legacyCode`. The schema says
  `VALIDATION`, `AUTHENTICATION`, `AUTHORIZATION`, `NOT_FOUND`, `RESOURCE_LIMIT` and
  `NOT_IMPLEMENTED` mean that no transaction was created, and `INTERNAL` leaves the result
  uncertain. The docs recommend a transaction search after a client timeout.
  ([Making API calls](https://developer.paypal.com/braintree/graphql/guides/making_api_calls/))
- **Client token and configuration.** `createClientToken(input: {clientToken: {merchantAccountId}})`,
  valid 24 hours. In the browser, `client.getConfiguration().gatewayConfiguration` tells which
  methods the account has: `paypalEnabled`, `payWithVenmo`, `applePayWeb`, `androidPay` (Google
  Pay), `usBankAccount`, `threeDSecureEnabled`. Each component's `create` also rejects when its
  method is off. These keys are in the `braintree-web` 3.x source, not in the guides.
  ([braintree-web source](https://github.com/braintree/braintree-web/tree/v3.x/src))
- **Charge mutations.** `chargeCreditCard` (cards, with 3D Secure options), `chargePaymentMethod`
  ("charge any payment method": PayPal, Venmo, Apple Pay, Google Pay, local methods),
  `chargeUsBankAccount` (ACH, after `vaultUsBankAccount`). All capture at once. Every mutation input
  has `apiRequestKey`, the idempotency key: the same key returns the same result for 30 days, and the
  same key with other inputs gives a `VALIDATION` error. A processor decline is a transaction with
  status `PROCESSOR_DECLINED`, not a GraphQL error.
  ([GraphQL transactions](https://developer.paypal.com/braintree/graphql/guides/transactions/))
- **Statuses.** Captured: `SUBMITTED_FOR_SETTLEMENT`, `SETTLING`, `SETTLED`,
  `SETTLEMENT_CONFIRMED`, `SETTLEMENT_PENDING`. Not captured: `AUTHORIZED`, `AUTHORIZING`. Final
  failure: `FAILED`, `GATEWAY_REJECTED`, `PROCESSOR_DECLINED`, `SETTLEMENT_DECLINED`, `VOIDED`,
  `AUTHORIZATION_EXPIRED`. `riskData.decision`: `APPROVE`, `REVIEW`, `DECLINE`, `NOT_EVALUATED`.
- **PayPal and Pay Later.** `paypal-checkout` component, which loads the PayPal JS SDK with
  `loadPayPalSDK({currency, intent})`. The 3.x default intent is `authorize`, so both calls must
  pass `capture`. Needs a linked PayPal business account. `orderId` holds at most 127 characters
  for PayPal and must be unique in the PayPal account. `PayPalTransactionDetails.transactionFee`
  reports the fee. Pay Later is a second button (`fundingSource: PAYLATER`) when `isEligible()`.
  ([PayPal one-time](https://developer.paypal.com/braintree/docs/guides/paypal/checkout-with-paypal/javascript/v3),
  [Pay Later](https://developer.paypal.com/braintree/docs/guides/paypal/pay-later-offers/javascript/v3))
- **Venmo.** US merchants only, approved by Braintree. `venmo` component, `isBrowserSupported()`,
  desktop QR code or the mobile app, `paymentMethodUsage: 'single_use'`. It does not work inside an
  iframe. ([Venmo](https://developer.paypal.com/braintree/docs/guides/venmo/client-side/javascript/v3))
- **Apple Pay.** `apple-pay` component with the native `ApplePaySession` (Safari). The merchant
  registers the domain in the Control Panel and hosts Braintree's domain association file at
  `/.well-known/apple-developer-merchantid-domain-association` (production). `session.begin()`
  throws outside a click.
  ([Apple Pay configuration](https://developer.paypal.com/braintree/docs/guides/apple-pay/configuration))
- **Google Pay.** `google-payment` component and `https://pay.google.com/gp/p/js/pay.js`. Production
  needs a Google merchant ID. `isReadyToPay` tells if the browser can pay. The payload says
  `isNetworkTokenized`; 3D Secure for other (`PAN_ONLY`) cards is docs silent.
  ([Google Pay](https://developer.paypal.com/braintree/docs/guides/google-pay/client-side/javascript/v3))
- **Local payment methods.** `local-payment` component; needs a linked PayPal account and
  `paypalEnabled`. `startPayment({paymentType, amount, currencyCode, ..., fallback,
  onPaymentStart})` opens the bank in a pop-up; `onPaymentStart` gives the `paymentId` before the
  pop-up opens. The merchant must implement webhooks: `local_payment_completed` carries the
  `payment-id` and a nonce, so the store can charge also when the shopper never comes back. If no
  transaction is created within 3 hours, Braintree refunds the payer and sends
  `local_payment_reversed`. Documented client types: `bancontact` (BE, EUR), `blik` (PL, PLN),
  `eps` (AT, EUR), `grabpay` (SG, SGD), `ideal` (NL, EUR), `mybank` (IT, EUR), `p24` (PL, EUR or
  PLN), `pay_upon_invoice` (DE, needs a birth date). Giropay, Sofort and Boleto are retired.
  ([LPM client](https://developer.paypal.com/braintree/docs/guides/local-payment-methods/client-side-custom/javascript/v3),
  [LPM server](https://developer.paypal.com/braintree/docs/guides/local-payment-methods/server-side))
- **ACH Direct Debit.** US merchant, USD. `us-bank-account` component; `tokenize({bankDetails,
  mandateText})` with the exact mandate text of the guide. The nonce is not chargeable: the server
  must `vaultUsBankAccount` with a verification method (`NETWORK_CHECK` is instant but not for all
  banks; micro-transfers take days), then `chargeUsBankAccount`. Settlement takes about 5 business
  days (`SETTLEMENT_PENDING`, then `SETTLED`); `transaction_settled` and
  `transaction_settlement_declined` webhooks report it, and a decline can come after `SETTLED`. No
  void; refund only when settled.
  ([ACH](https://developer.paypal.com/braintree/articles/guides/payment-methods/ach))
- **Webhooks.** Set up in the Control Panel only. POST form fields `bt_signature`
  (`publicKey|hexHmac` pairs joined by `&`) and `bt_payload` (base64 XML). `hexHmac =
  hash_hmac('sha1', payload, sha1(private_key, true))`; the SDK also accepts the payload with a
  trailing newline, and rejects a payload with characters outside `[A-Za-z0-9+=/\n]`. Retries hourly
  for 24 hours in production until a 2xx. For card, PayPal, Venmo, Apple Pay and Google Pay
  transactions, Braintree sends no settlement notification.
  ([parse](https://developer.paypal.com/braintree/docs/guides/webhooks/parse),
  [WebhookNotificationGateway.php](https://github.com/braintree/braintree_php/blob/master/lib/Braintree/WebhookNotificationGateway.php))
- **Search.** `transactions(input: {orderId: {is: "..."}}, first: N)`; `node(id:)` reads a
  transaction or a refund by global id.
- **Currencies.** Each merchant account has one currency.
  `viewer { merchant { merchantAccounts { ... id currencyCode isDefault status } } }` lists them.
  Zero-decimal currencies (JPY, KRW, ...) must not have decimals; KWD and BHD are not supported.
- **Refunds.** `refundTransaction` works only for a `SETTLING` or `SETTLED` transaction, more than
  once up to the total; `reverseTransaction` voids an unsettled transaction or refunds a settled one
  in full. PayPal and Venmo refunds are possible for 180 days.
- **Core payment flow.** `pay()` runs once, when the order is placed. `renderPaymentGatewayHTML()`
  (`resources/site/ts/utils/payment.ts`) appends the markup to `<body>`, loads external scripts in
  order, runs inline scripts, and then **submits any `<form>` in the markup**. "Try again" on the
  failed page makes a new order. `webhook()` can end a browser POST with a 303 through
  `RedirectResponse::send()`; otherwise `WebhookController` answers JSON `{success}` with 200 or
  400. Core has no "payment pending" state: an order that waits for settlement stays `unpaid`.
- **Tests** run on PHP 7.4 in Docker, so the plugin must not use PHP 8 syntax.

## Goals / Non-Goals

**Goals:**

- Every live Braintree method that fits a dialog after "Place order", shown only when the account
  and the browser can use it.
- No card or bank data on the store.
- At most one charge per payment attempt, also after a double submit, a webhook and a return that
  arrive together, or a lost answer.
- An order is paid only from a Braintree answer that names the attempt, the amount and the currency
  of the order; a bank debit only when the money settled.
- A lost answer, a lost return or a lost webhook does not lose a paid order.

**Non-Goals:**

- A dialog styled by the store theme. The dialog has its own small stylesheet.
- A merchant setting per method. A method is turned off in the Braintree Control Panel.
- A second attempt on the same order after a server-side decline.
- JavaScript unit tests for `assets/checkout.js`. The repo has no test runner for add-on scripts;
  the sandbox checks cover the dialog.

## Decisions

### 1. Plugin identity

`payments/kirki-braintree/kirki-braintree.php`, "Kirki Braintree", description "Braintree payment
gateway for Kirki eCommerce.", `Order: 140` (Amazon Pay has 130), text domain
`kirki-ecommerce-braintree`, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce:
1.0.1`. Provider id and settings key `braintree`. Classes `Braintree`, `BraintreeClient`,
`BraintreeTransactionBuilder`, `BraintreeConstant`, `BraintreeRejectedException`,
`BraintreeUnknownResultException`, `BraintreeWebhookVerifier`, `BraintreePaymentCheckJob`,
`BraintreeRefundCheckJob`. The SDK's global `\Braintree` class lives in another namespace, so the
names do not collide.

### 2. Own GraphQL client, no SDK

`BraintreeClient` on the framework `Http`: one `send(string $document, array $variables)` that
posts JSON with the basic auth, `Braintree-Version` (`BraintreeConstant::API_VERSION`, the
implementation date) and `timeout(BraintreeConstant::TIMEOUT_SECONDS)` (30, below the PHP default
execution time; a timeout is an unknown result, which a check resolves). Named methods:
`merchant_accounts()`, `create_client_token($account_id)`, `charge_credit_card($input)`,
`charge_payment_method($input)`, `vault_us_bank_account($input)`,
`charge_us_bank_account($input)`, `find_transactions_by_order_id($order_id)`, `get_node($id)`,
`refund_transaction($input)`, `reverse_transaction($input)`.

| Answer | Result |
|---|---|
| HTTP 200, JSON, no `errors` | the `data` array |
| `errors[]` with `VALIDATION`, `AUTHENTICATION`, `AUTHORIZATION`, `NOT_FOUND`, `RESOURCE_LIMIT`, `NOT_IMPLEMENTED` | `BraintreeRejectedException` (message, `error_class()`, `legacy_code()`) |
| `errors[]` with any other class, HTTP other than 200, non-JSON body, connection error, timeout | `BraintreeUnknownResultException` |

Messages never hold the keys, the `Authorization` header, a nonce or bank details.

Alternative: `braintree/braintree_php`. Rejected: XML API for most calls, and a large unprefixed
`Braintree\` namespace that another plugin can load first.

### 3. Settings

| Field | Type | Notes |
|---|---|---|
| `public_key` | text | Control Panel → API → API Keys |
| `private_key` | password | same place; also signs the webhooks |
| `google_merchant_id` | text | optional; Google Pay shows in live mode only when it is set |
| `sandbox` | checkbox | missing value = sandbox |

The descriptions say where to set the webhook URL (needed for local methods and ACH) and that each
method is turned on in the Braintree Control Panel. `sanitize_settings()`: `TEXT` for the public key
and the Google merchant ID, `TRIM` for the private key, `BOOL` for the switch.
`validate_settings()`: `sometimes|string`, `sometimes|boolean`. No Merchant ID field: the GraphQL
API and the client token do not need it (sandbox check). No method switches and no 3D Secure switch:
visibility and 3D Secure follow the Braintree account (Decision 7).

### 4. Merchant accounts and currencies

`merchant_accounts()` reads `id`, `currencyCode`, `isDefault`, `status`. Only `ACTIVE` accounts
count. The list is cached with `Cache` for 12 hours, keyed by environment and a hash of the public
key; a failed lookup caches an empty list for 5 minutes (the Authorize.net pattern).

- `supported_currencies()` returns the currencies of the active accounts, or `[]` when the
  credentials are empty or the lookup failed (no restriction, as documented in `docs/payments.md`).
- `pay()` and every charge use the active account for the order currency: the default account when
  it has that currency, otherwise the first in the list. No account → "Braintree has no merchant
  account for <CODE>" (logged, `pay()` throws).

### 5. Attempt id and idempotency keys

- Attempt id: `$order->id . '-' . bin2hex(random_bytes(6))` (at most 33 characters, inside the
  PayPal limit of 127), sent as the transaction `orderId`. Braintree echoes it, and search finds the
  transaction by it.
- Charge `apiRequestKey`: a UUID-shaped string from `sha256('kirki-braintree-charge|' . attempt)`.
  One attempt allows one charge, whatever the method: a repeat with the same nonce gets the first
  transaction back, and another nonce gets a `VALIDATION` error. So a double submit, or a local
  payment that the dialog and the webhook both charge, never charges twice.
- ACH vault `apiRequestKey`: from `sha256('kirki-braintree-vault|' . attempt)`.

### 6. Starting a payment

`pay()`:

1. Throws when disabled, when a credential is empty, when the currency has no merchant account, or
   when the client token call fails. Each reason is logged first (skill known gap 1).
2. Makes the attempt id and stores `{attempt, amount, currency, merchant_account_id}` with
   `set_payment_metadata`. The amount is the order total at currency scale
   (`Money::from_minor(...)->getAmount()`).
3. Creates a client token for the merchant account.
4. Returns an `HTML` action:
   - external scripts, in order: Braintree `client.min.js` from
     `https://js.braintreegateway.com/web/<VERSION>/js/` with `integrity` and
     `crossorigin="anonymous"`, then `assets/checkout.js?ver=<plugin version>` (`plugins_url()`);
   - `<link rel="stylesheet">` for `assets/checkout.css`;
   - the dialog markup, with no `<form>` (Decision 8);
   - one inline call `kirkiBraintreeCheckout(<config>)`. The config holds: the client token; the
     component script URLs with their SRI hashes; the charge URL, the local-start URL and the
     local fallback URL (Decision 10); the attempt id; the amount and currency; the environment;
     the Google merchant ID; the store name; the order's customer data for 3D Secure, PayPal
     shipping, local methods and ACH (email, names, phone, billing and shipping address, country
     codes); the local method table filtered to the order currency (Decision 9.6); the ACH mandate
     text; the failed page URL for "Cancel"; and the translated strings. It goes in through
     `wp_json_encode` with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`.

No check job starts in `pay()`: no money can move before a charge.

### 7. Method availability (automatic)

The script decides, after `braintree.client.create`:

| Method | Shown when |
|---|---|
| Card | always (Hosted Fields create succeeds) |
| 3D Secure on cards | `threeDSecureEnabled` |
| PayPal | `paypalEnabled` and the PayPal button `isEligible()` |
| Pay Later | PayPal shown and the Pay Later button `isEligible()` |
| Venmo | `payWithVenmo`, currency USD, and `venmo.isBrowserSupported({allowNewBrowserTab: false})` |
| Apple Pay | `applePayWeb`, `window.ApplePaySession`, `supportsVersion(3)`, `canMakePayments()` |
| Google Pay | `androidPay`, `isReadyToPay` true, and in live mode a Google merchant ID |
| Local methods | `paypalEnabled === true`, the order currency and the billing (else shipping) country in the method's row |
| ACH | `usBankAccount`, currency USD |

A component whose `create` fails is hidden, and the reason goes to the console. When no method is
left, the dialog says so and only "Cancel" remains. The server needs no copy of this logic: it
charges what the nonce is, and the transaction decides how it settles (Decision 12).

Alternative: a merchant switch per method (rejected by the user; the Braintree account is the one
place to turn a method on or off).

### 8. The checkout script (`assets/checkout.js`) and the dialog

Plain ES5-compatible JavaScript, one global function `kirkiBraintreeCheckout(config)`:

1. Show the dialog (`role="dialog"`, `aria-modal`, labelled, focus moves into it), with a loading
   state. Wallet buttons sit at the top (Apple Pay, Google Pay, PayPal, Pay Later, Venmo), then a
   choice of "Card", "Bank" (local methods) and "US bank account" (ACH), each only when shown.
2. `braintree.client.create`, then load only the component scripts that the configuration allows,
   in parallel, as `<script>` tags with the config's `integrity` (`hosted-fields`, `data-collector`,
   `three-d-secure`, `paypal-checkout`, `venmo`, `apple-pay`, `google-payment` and Google `pay.js`,
   `local-payment`, `us-bank-account`). Google `pay.js` and the PayPal SDK are not versioned, so they
   have no SRI hash.
3. Each method's flow (Decision 9) ends in a nonce. A field, tokenize, 3D Secure, wallet or pop-up
   error, or a cancelled pop-up, shows a message in the dialog and lets the shopper try again or
   choose another method; nothing is posted.
4. With a nonce, build a `<form method="post">` in JS with hidden `attempt`, `method`, `nonce` and
   `device_data` (from `data-collector`), append it, and submit it once. The form is never in the
   markup, because `renderPaymentGatewayHTML()` submits every form in the markup right after it
   renders.
5. "Cancel" goes to the failed page URL and changes nothing on the order.

Alternative: an inline script in the PHP markup (as Amazon Pay). Rejected: the script is several
hundred lines; a file is easier to read and review, and it ships in the zip with `assets/`.

### 9. Client flow per method

1. **Card.** Hosted Fields (number, expiry, CVV, cardholder name). `tokenize()`, then, when
   `threeDSecureEnabled`, `threeDSecure.verifyCard({amount, nonce, bin, email, billingAddress,
   onLookupComplete})` with 3D Secure customer data (ASCII names cut to 50, phone digits only).
   The server does not send `threeDSecureAuthentication.required`: it defaults to true for a nonce
   that came from 3D Secure, so an account without 3D Secure still works.
2. **PayPal and Pay Later.** `paypalCheckout.loadPayPalSDK({currency, intent: 'capture',
   'enable-funding': 'paylater'})`, then `paypal.Buttons` for `PAYPAL` and `PAYLATER`.
   `createOrder` → `createPayment({flow: 'checkout', amount, currency, intent: 'capture',
   enableShippingAddress: true, shippingAddressEditable: false, shippingAddressOverride})` with the
   order shipping address when the order has one. `onApprove` → `tokenizePayment(data)`.
3. **Venmo.** `venmo.create({client, allowDesktop: true, allowNewBrowserTab: false,
   mobileWebFallBack: true, paymentMethodUsage: 'single_use'})`; `tokenize()` on the button click.
   The dialog is not re-rendered on return, so `allowNewBrowserTab: false` keeps the same tab.
4. **Apple Pay.** In the button click: `new ApplePaySession(3, applePay.createPaymentRequest({total:
   {label: store name, amount}, currencyCode}))`; `onvalidatemerchant` → `performValidation`;
   `onpaymentauthorized` → `tokenize({token})` → `completePayment(SUCCESS)` only after the nonce is
   ready, `FAILURE` on an error.
5. **Google Pay.** `googlePayment.create({client, googlePayVersion: 2, googleMerchantId})`,
   `PaymentsClient({environment: TEST|PRODUCTION})`, `isReadyToPay`; in the click
   `loadPaymentData(createPaymentDataRequest({transactionInfo: {currencyCode, totalPriceStatus:
   'FINAL', totalPrice}}))` → `parseResponse`. When `threeDSecureEnabled` and the result is a card
   with `isNetworkTokenized` false, run `verifyCard` on that nonce first (sandbox check).
6. **Local methods.** The constant table holds `ideal`, `bancontact`, `blik`, `eps`, `p24`,
   `mybank` and `grabpay` with their countries, currencies and minimum amounts. `localPayment.create
   ({client, merchantAccountId})`; in the click `startPayment({paymentType, amount, currencyCode,
   givenName, surname, email, phone, address, fallback: {url, buttonText}, onPaymentStart})`.
   `onPaymentStart(data, start)` first posts `{attempt, payment_id}` to the local-start URL with
   `fetch` and calls `start()` only on success, so the order knows the `paymentId` before the bank
   opens. The promise resolves with the nonce. `pay_upon_invoice` is not offered (it needs a birth
   date that the checkout does not collect). Methods without documented client parameters are added
   only after a sandbox check.
7. **ACH.** A small form: routing number, account number, account type (checking, savings),
   ownership (personal, business), and the account holder or business name prefilled from the
   order; the billing address from the order. The mandate text (the exact English template of the
   Braintree guide with the store name; not translated, because Braintree requires the exact text)
   is shown above the button, and the button label is the one that the text names.
   `usBankAccount.tokenize({bankDetails, mandateText})`.

### 10. Routing on the webhook URL

| Request | Handler |
|---|---|
| POST `?braintree_return=charge` (dialog form) | charge path (Decision 11); ends with `->send()` on a 303 |
| POST `?braintree_return=local_start` (dialog `fetch`) | store the `paymentId` (below); returns `true` or `false` (JSON 200 or 400) |
| POST with `bt_signature` and `bt_payload` | webhook (Decision 15) |
| any other POST | `true`, no action |
| GET `?braintree_return=local&attempt=…` (local method fallback after an app switch) | run one payment check (Decision 16), then 303 to the success page; the order stays unpaid until a webhook or check settles it |
| any other GET | `null` |

Local start: the attempt must match the stored attempt of an unpaid Braintree order, and the
`paymentId` must match `^[A-Za-z0-9-]{1,64}$`. The store saves it as the provisional transaction id
`lpm:<paymentId>` with `set_transaction_id()`, so `Order::find_by_transaction_id()` finds the order
from a `local_payment_completed` webhook. Settlement replaces it with the Braintree transaction id.
It also goes into the metadata, and the delayed check job #0 is scheduled.

Alternative: find the order by a metadata search. Rejected: core has no lookup by metadata, and a
`LIKE` query on JSON would be slow and fragile.

### 11. Charge path

Every `Throwable` is caught and logged; the path always ends in a 303.

1. Read `attempt`, `method`, `nonce`, `device_data` with `Sanitizer::apply_rule(..., Sanitizer::TEXT)`.
   `method` must be one of `card`, `paypal`, `venmo`, `apple_pay`, `google_pay`, `local`, `ach`.
2. Find the order: attempt matches `^(\d+)-[a-f0-9]{12}$`, `find_order_or_fail()`, the order's
   `payment_provider` is `braintree`, and `hash_equals()` with the stored attempt. No match → 303 to
   `home_url()`, no gateway call.
3. Order already settled → success page, no call. Order cancelled or failed → failed page, no call.
4. Stored amount and currency differ from the order now (an admin edit after `pay()`) → hold +
   `critical` log, no call, success page.
5. Schedule `BraintreePaymentCheckJob` #0 **before** the charge (instant delays; delayed delays for
   `ach` and `local`), so a process that dies during the call still gets a check. A queue error only
   logs.
6. Charge with the stored amount, the merchant account, `orderId` = attempt, the charge
   `apiRequestKey` (Decision 5), and `riskData` (`deviceData`, `customerBrowser` cut to 255,
   `customerIp`):
   - `card` → `chargeCreditCard` with `customerDetails` and `options.billingAddress` from
     `BraintreeTransactionBuilder` (billing → shipping → customer fallback, Braintree limits);
   - `paypal`, `venmo`, `apple_pay`, `google_pay`, `local` → `chargePaymentMethod` (the typed
     `chargePayPalAccount` or `chargeVenmoAccount` only if the sandbox shows that the generic one
     refuses a nonce type);
   - `ach` → `vaultUsBankAccount` (`verificationMethod: NETWORK_CHECK`, the mandate text,
     `achMandateAcceptedAt` = the post time, vault `apiRequestKey`), then, only when the vaulted
     account is verified, `chargeUsBankAccount` (`achType: STANDARD`, `standardEntryClassCode:
     WEB`, the same mandate). A failed or unsupported network check → `OUTCOME_NOT_CONFIRMED`
     (failed page, order unpaid, warning log). Micro-transfers are not offered.
7. Confirm (Decision 12) and redirect: paid, already paid, held, pending, unknown → success page;
   failed or not confirmed → failed page.

### 12. Confirmation

`confirm_transaction(order, attempt, transaction)` reads one transaction array (from a charge
answer, a search or a webhook-led search). A transaction whose `paymentMethodSnapshot` is a US bank
account is a **bank debit**; the type comes from the transaction, not from the posted `method`.

| Transaction | Outcome |
|---|---|
| `orderId` is not the attempt | `OUTCOME_NOT_CONFIRMED`, `critical` log |
| bank debit `SETTLED` | settle (Decision 13) |
| bank debit `SETTLEMENT_PENDING`, `SUBMITTED_FOR_SETTLEMENT`, `SETTLING` | `OUTCOME_PENDING` (order unpaid, success page, delayed checks) |
| other method, captured status | settle |
| `AUTHORIZED`, `AUTHORIZING` | `OUTCOME_UNKNOWN` |
| final failure status | fail (Decision 14) |

Charge errors:

- Rejected: search by the attempt first (a second nonce on the same key, or a dialog and a webhook
  that charge together, must not fail a paid order). A matching transaction → confirm it; none →
  `OUTCOME_NOT_CONFIRMED`: the order stays unpaid, a warning is logged with the Braintree message,
  and the shopper goes to the failed page. A validation error made no transaction, so the order is
  not marked failed.
- Unknown → search by the attempt once; still unclear → `OUTCOME_UNKNOWN`, `critical` log, success
  page; the check job (already scheduled) resolves it.

### 13. Settlement under the lock

As SSLCommerz: every gateway call before the lock, then `DB::begin_transaction()`, `lock_order()`,
read the order again:

1. Paid, refunding or refunded → `OUTCOME_ALREADY_PAID`; `critical` log when the stored transaction
   id differs and is not a provisional `lpm:` id ("check for a double payment").
2. `unpaid_cancelled` or `failed_cancelled` → `critical` log "refund it in the Braintree Control
   Panel" → `OUTCOME_CANCELLED`.
3. Merge the safe fields into the metadata (`STORED_PAYMENT_FIELDS`: transaction `id`, `legacyId`,
   `status`, `amount`, `currencyCode`, `merchantAccountId`, the payment method type,
   `riskData.decision`, card brand and last four digits, 3D Secure `liabilityShifted`, PayPal payer
   email, local `paymentId`, bank account last four digits). No nonce, no device data, no BIN, no
   full account or routing number.
4. Amount (`Money::to_minor`) or currency differs from the order → `mark_as_on_hold` once +
   `critical` log with expected and received values → `OUTCOME_HELD`.
5. `set_transaction_id(<global id>)`, `mark_payment_as_paid()`, and
   `set_payment_provider_fee()` when PayPal reports `transactionFee` in the order currency (a fee in
   another currency goes only into the metadata) → `OUTCOME_PAID`.
6. `riskData.decision` is `REVIEW` → paid, then on hold, warning log (as
   `Sslcommerz::mark_risky_payment_as_paid()`).

### 14. Failure

Only a transaction with a final failure status, read from Braintree, fails an order:
`mark_payment_as_failed()` under the lock, unless the order is settled. The metadata gets the status
and, for a decline, the processor response message. A `SETTLEMENT_DECLINED` bank debit on an order
that is already paid (a late ACH return) puts the order on hold and logs `critical` "the bank
returned the payment"; core cannot move a paid order back. "Cancel", a closed pop-up and a
validation error change nothing.

### 15. Webhooks

`BraintreeWebhookVerifier::verify($signature, $payload)`: reject a payload with characters outside
`[A-Za-z0-9+=/\n]`; find the pair whose public key is the setting; compare with `hash_equals`
against `hash_hmac('sha1', $payload, sha1($private_key, true))` and the same with `"\n"` appended.
Then `base64_decode` and parse with `simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET)`
(no entity expansion). A bad signature or unreadable XML → warning log, `false` (400).

A webhook is a hint; every state change comes from an API read under the lock:

| Kind | Action |
|---|---|
| `local_payment_completed` | find the order by `lpm:<payment-id>`; if it has a `transaction/order-id`, run the payment check; else charge the `payment-method-nonce` with `chargePaymentMethod` and the attempt's `apiRequestKey` (the same rules as Decision 11, steps 3 to 7, without the redirect) |
| `local_payment_funded`, `transaction_settled`, `transaction_settlement_declined` | take `order-id` from the transaction; it must be an attempt stored on a Braintree order; run the payment check |
| `local_payment_reversed`, `local_payment_expired` | find the order by `lpm:<payment-id>`; run the payment check; still no captured transaction → fail the unpaid order, warning log |
| `check` and any other kind | `true`, no action |

The handler returns `true` when handled or ignored, and `false` only when a retry can help (an
unknown result from Braintree, no order yet for a known payment id).

Alternative: no webhooks (the first plan). Rejected with the wider scope: local methods require them
(a shopper may never return), and ACH settles days later.

### 16. Payment check job

`BraintreePaymentCheckJob(order_id, attempt, check, delayed)` on queue `braintree-payment-checks`.
Delays: instant `[300, 600, 2700, 18000, 64800]`; delayed (ACH, local methods)
`[3600, 21600, 86400, 172800, 345600, 604800]`. A check stops when the order is settled or failed,
or when the stored attempt differs. Otherwise it searches by the attempt and confirms each match
(Decision 12): settled → stop; pending or none → next check; after the last one, a warning. A search
that finds no transaction cannot fail the order. Dispatch goes through a protected method; a queue
error only logs.

### 17. Refunds

`refund()`:

- Needs a real `payment_transaction_id` (not `lpm:`); otherwise throws.
- Full refund (no earlier refund rows and the amount is the order total) → `reverseTransaction`.
  Partial refund → `refundTransaction` with the amount at currency scale. A bank debit is paid only
  when settled, so its refund never needs a void.
- `apiRequestKey`: UUID-shaped from `sha256('kirki-braintree-refund|' . order_id . '|' .
  earlier_refund_count . '|' . invoiced_amount . '|' . <UTC hour>)`; the refund `orderId` is
  `<order_id>-r<earlier_refund_count>`. The hour window lets a refused refund be sent again later,
  because the docs do not say whether Braintree keeps a refused answer for the key.
- Answer: a `Refund` → store its id on the row (`refund_id`), keep it pending, schedule
  `BraintreeRefundCheckJob`. A `VOIDED` transaction → store the transaction id, keep it pending,
  schedule the check.
- Rejected → throw with the Braintree message. A partial refund of an unsettled transaction adds:
  "Braintree can refund part of a payment only after it settles, usually within one day. Refund the
  full amount, or try again later."
- Unknown → read the transaction's `refunds` and look for our refund `orderId` with the same
  amount; found → as accepted; otherwise throw "Braintree did not confirm the refund. Check the
  Braintree Control Panel before you try again."

`BraintreeRefundCheckJob(order_id, refund_id, check)` on queue `braintree-refund-checks`, delays
`[3600, 18000, 64800, 172800, 345600]`: `node(id)` → a refund in `SETTLING` or `SETTLED`, or the
payment transaction `VOIDED` → `COMPLETED` through `Order::update_refund`; a refund in a final
failure status → `CANCELLED` + warning; otherwise check again; after the last check, a warning.
Refund webhooks are acknowledged with no action; the check decides.

### 18. Apple Pay domain

The merchant registers the store domain in the Braintree Control Panel and puts Braintree's domain
association file on the web server, as `docs/braintree.md` explains. The add-on does not serve the
file and does not call `registerApplePayDomains`: serving a path under `/.well-known/` from a plugin
depends on the web server, and the Control Panel is the documented way.

### 19. Logo

`assets/logo.svg` comes from the user. The build stops without it, so the task stays open until the
file is there. No substitute is drawn.

## Risks / Trade-offs

- [`chargePaymentMethod` may refuse some nonce types] → typed mutations as a fallback, chosen in the
  sandbox (tasks 13.x).
- [The `apiRequestKey` format is docs silent] → UUID shape, as in the schema examples; sandbox check.
- [`gatewayConfiguration` keys are not in the guides and change in `braintree-web` 4] → the version
  is pinned to 3.x; each component's own `create` failure also hides the method.
- [Many third-party scripts on the checkout page] → only the components that the account allows are
  loaded; Braintree files are pinned with SRI; PayPal and Google scripts come from their official
  hosts, which have no versioned files.
- [A local payment completes but the webhook URL is not set up] → the pop-up flow still returns the
  nonce to the dialog, which charges it; only a shopper who closes the browser needs the webhook.
  The doc and the settings description say that the webhook URL is required for local methods.
- [The provisional `lpm:` transaction id is visible on an unpaid order] → it is the PayPal payment
  id, which helps the merchant find the payment; settlement replaces it.
- [ACH network check fails for some banks] → the shopper goes to the failed page and can order
  again with another method; micro-transfers are out of scope.
- [ACH returns after settlement] → the order goes on hold with a critical log; the merchant decides.
- [3D Secure for Google Pay `PAN_ONLY` cards is docs silent] → sandbox check; without it the
  liability stays with the merchant, as for a card without 3D Secure.
- [A double submit gets a `VALIDATION` error while the first charge runs] → the script submits once
  and disables the buttons; the search after a rejected charge settles the order if the first charge
  went through.
- [Server-side decline needs a new order] → the dialog catches field, wallet, pop-up and 3D Secure
  errors before the post; only processor declines reach the failed page. Noted in the doc.

## Migration Plan

New add-on, first release `1.0.0`. No core change, no stored data change in core. Rollback: disable
or remove the add-on; orders keep their metadata.

## Open Questions

None that change the specs or tasks. The docs-silent items are sandbox checks in tasks group 13.

## Corrections during implementation

- **Every GraphQL request sends its own User-Agent (Decisions 2 and 6).** Sandbox checks showed
  `SERVICE_AVAILABILITY` "Request timed out" errors from `createClientToken` and from card charges.
  The same request from `curl` worked. The cause is the default WordPress User-Agent
  (`WordPress/x; <site URL>`): with any other User-Agent the request succeeds. `BraintreeClient::send()`
  now sends `Kirki Braintree/<version>`. The add-on needs no Merchant ID setting and no call to the
  XML gateway API.

- **The vault call has no idempotency key (Decisions 5 and 11).** The schema's
  `VaultUsBankAccountInput` has no `apiRequestKey`. The ACH path vaults without a key. A repeat of a
  used nonce is refused by Braintree, and the charge keeps the attempt's key, so the account is
  still charged at most once.
- **ACH mandate text (Decision 9.7).** The guide has a long "Single Entry" template that needs the
  bank name, which the store does not know before tokenization. The add-on uses the mandate text
  that the guide passes to `tokenize()` ("By clicking ["…"], I authorize Braintree, a service of
  PayPal, on behalf of <store> (i) to verify … and (ii) to debit my bank account."), with the fixed
  English button label "Authorize and pay", so the label in the text and on the button always match.
  `pay()` stores the text on the order, and the charge sends the stored text.
- **The script builds the dialog (Decisions 6 and 8).** The PHP markup is an empty root element,
  the stylesheet, the client script and the inline call. `assets/checkout.js` builds the dialog
  with `textContent` from the configuration, so no order or store value is ever parsed as HTML.
  `BraintreeCheckout` builds the configuration and the markup.
- **GraphQL documents live in `BraintreeQuery`**, not in `BraintreeConstant`, with two fragments
  (`KirkiBraintreeTransaction`, `KirkiBraintreeRefund`) that the client appends only when a
  document uses them (GraphQL refuses an unused fragment).
- **A changed order total goes to the failed page (Decision 11, step 4).** No money moved, so the
  outcome is `OUTCOME_HELD`, which shows the failed page, as in Amazon Pay. The success page stays
  for outcomes where money moved or may have moved.
- **A failed merchant account lookup does not stop `pay()` (Decision 4).** When the lookup fails,
  the client token and the charge name no merchant account, and Braintree uses the default account.
  Only a successful lookup with no account in the order currency stops the payment.
- **Delayed check delays** are counted from the check before, like the other delays:
  `[3600, 18000, 64800, 86400, 172800, 259200]` (1 hour, 6 hours, 1 day, 2 days, 4 days, 7 days).
- **A `local_payment_completed` webhook for an unknown payment ID is acknowledged (Decision 15).**
  Settlement replaces the provisional `lpm:` ID, so a repeat of the webhook for a paid order finds
  no order. The local start is recorded before the bank window opens, so an unknown ID never means
  "too early"; a retry cannot help.
- **The webhook parser refuses any payload with a DOCTYPE.** SimpleXML expands internal entities
  even without `LIBXML_NOENT`, and a Braintree notification has no DOCTYPE.
- **Checked against the live sandbox endpoint (no account, 2026-12-02):** a request with wrong keys
  gets HTTP 200, `data: null` and `errors[0].extensions.errorClass: AUTHENTICATION`, so the client
  maps it to a refusal, as designed. The other sandbox checks still need an account.
- **Script points for the sandbox checks (tasks 14.x).** Each braintree-web call was checked in the
  pinned 3.148.0 files. These parts were not in those files: the PayPal SDK calls (`paypal.Buttons`,
  `FUNDING.PAYLATER`, `isEligible()`), the Google `pay.js` calls and its `CANCELED` status, whether
  `localPayment` takes the merchant account from the client token, whether `startPayment` opens its
  pop-up at once (pop-up blockers), whether an ACH tokenize needs a billing address, and whether
  Google Pay needs `transactionInfo.countryCode` for EEA merchants. The dialog uses z-index 20000,
  below the Braintree modal frames (20001).
- **Logo (Decision 19).** The user asked for the logo to be found. Braintree publishes no vector
  of its square mark (the developer CDN, the WordPress.org plugin assets and six Braintree SDK
  repositories were searched). The current "PayPal Braintree" lockup
  (`paypalobjects.com/paypal-ui/logos/svg/braintree-pp-color.svg`) shrinks in the 20×20 icon slot
  to the PayPal "P", which merchants would read as the PayPal gateway. `assets/logo.svg` is
  Braintree's own square mark (white "B" on black, the mark of the Braintree favicon): the official
  avatar of `github.com/braintree` (200×200), cropped to the favicon's proportions (88×88, the "B"
  centred, nothing scaled or redrawn), embedded as PNG in a 20×20 SVG with the favicon's corner
  radius. It has no script, event attribute or external reference.
- **Test files.** The verifier tests are in `BraintreeWebhookVerifierTest.php` (as for Amazon Pay);
  the webhook handling through the provider is in `BraintreeTest.php`.
