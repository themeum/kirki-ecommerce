## Context

See `proposal.md` for the motivation and `specs/` for the required behaviour. The research was done
on 2026-11-30 from the Amazon Pay docs and the official PHP SDK 2.8.1 (2026-10-14).

Facts that shape the design:

- **Gateway pattern.** This is pattern D in the `payment-gateway` skill (a JS hosted checkout) with a
  server verify API, as in pattern B. `payments/kirki-sslcommerz` is the closest model for the
  structure: provider, thin client, builder, constants, two exception types, and check jobs.
- **No pure server redirect.** The docs describe the `ProcessOrder` ("end of checkout") flow only
  through the Amazon Pay script with a signed payload. A Checkout Session created by the server stays
  `Open` with the `BuyerNotAssociated` constraint and has no `amazonPayRedirectUrl`. The script
  offers `amazon.Pay.initCheckout({... createCheckoutSessionConfig: {payloadJSON, signature,
  algorithm, publicKeyId}})`, which starts the checkout with no button click.
  ([amazon-pay-script](https://developer.amazon.com/docs/amazon-pay-checkout/amazon-pay-script.html),
  [end-of-checkout](https://developer.amazon.com/docs/amazon-pay-checkout/end-of-checkout.html))
- **Core payment flow.** `pay()` runs once, when the order is placed. Its `HTML` action is put in the
  page by `renderPaymentGatewayHTML()`, which loads external scripts first and then runs inline ones.
  "Try Again" makes a new order, so each order has one Amazon Pay attempt.
- **Hosts and regions.** `pay-api.amazon.com` (`na`), `pay-api.amazon.eu` (`eu`, also UK),
  `pay-api.amazon.jp` (`jp`). Path `/{sandbox|live}/v2/...`, or `/v2/...` when the Public Key ID
  starts with `SANDBOX-` or `LIVE-`. Scripts: `static-na`, `static-eu`, `static-fe`
  `.payments-amazon.com/checkout.js`. Ledger currency: US `USD`, UK `GBP`, EU `EUR`, JP `JPY`.
- **Signing.** Canonical request: method, path, sorted query, sorted lowercase headers
  (`accept`, `content-type`, `x-amz-pay-date`, `x-amz-pay-host`, `x-amz-pay-region`, plus
  `x-amz-pay-idempotency-key` when sent), signed header list, hex SHA-256 of the body. String to sign:
  `AMZN-PAY-RSASSA-PSS-V2\n` + hex SHA-256 of the canonical request. RSASSA-PSS, SHA-256, MGF1
  SHA-256, salt 32. Header: `AMZN-PAY-RSASSA-PSS-V2 PublicKeyId=…, SignedHeaders=…, Signature=…`. The
  button payload is signed the same way over the payload JSON. PHP `openssl_sign` has no PSS mode.
  ([signing-requests](https://developer.amazon.com/docs/amazon-pay-api-v2/signing-requests.html),
  SDK `Client.php`)
- **Complete.** `POST /checkoutSessions/{id}/complete` with the same `chargeAmount`. 200 =
  `Completed` with `chargeId` and `chargePermissionId`. 202 only with pending authorization, which
  `AuthorizeWithCapture` does not allow. Errors: 409 `AmountMismatch`, 422 `CheckoutSessionCanceled`,
  `InvalidCheckoutSessionStatus`, `HardDeclined`, `AmazonRejected`, `TransactionTimedOut`,
  `PaymentMethodNotAllowed`, `MFANotCompleted`, 500 `ProcessingFailure`. A session that is not
  completed within 24 hours is cancelled, with its authorization.
- **Charge states.** `AuthorizationInitiated`, `Authorized`, `CaptureInitiated`, `Captured`,
  `Canceled`, `Declined`. With `AuthorizeWithCapture` and no pending authorization, Amazon answers
  within 15 s (30 s in JP) or declines with `TransactionTimedOut`.
- **Refunds.** `POST /refunds` with `chargeId`, `refundAmount`, an idempotency key (required, at most
  32 characters of `[A-Za-z0-9_-]`, kept forever; the same key with another body gives 400
  `DuplicateIdempotencyKey`). Always asynchronous: `RefundInitiated`, then `Refunded` or `Declined`.
  At most 10 refunds per charge. `GET /refunds/{id}`.
- **Notifications (IPN).** Set in Seller Central, separately for sandbox and live. AWS SNS envelope
  with `Type`, `Message` (JSON: `ObjectType` CHARGE, REFUND, CHARGE_PERMISSION or CHARGEBACK,
  `ObjectId`, `ChargePermissionId`, `NotificationId`), `SignatureVersion`, `Signature`,
  `SigningCertURL`. No state in the message; the docs say to call Get Charge or Get Refund. Retries on
  1xx and 5xx and timeouts.
- **Currencies.** Multi-currency (`presentmentCurrency` other than the ledger) only for EUR and GBP
  ledgers: AUD, GBP, DKK, EUR, HKD, JPY, NZD, NOK, ZAR, SEK, CHF, USD. US and JP charge only in the
  ledger currency. Amounts are decimal strings.
- **Framework.** `Http` returns a response and does not throw. `Superglobals::post()` returns the
  whole unslashed array. `php://input` holds the raw SNS body (sent as `text/plain`).
- **Tests** run on PHP 7.4 in Docker, so the plugin must not use PHP 8 syntax.

## Goals / Non-Goals

**Goals:**

- No path marks an order paid without a server answer that shows a matching captured charge.
- A forged return or notification cannot change an order or a refund.
- A lost return does not lose money: without Complete, Amazon Pay cancels the session and takes no
  money, and an unclear Complete is checked later.
- No private key, signature or authorization header reaches a log, an error or the storefront.

**Non-Goals:**

- Core changes.
- The express button, Sign in with Amazon, `PayAndShip`, deferred capture, recurring payments,
  chargeback handling, and provider fee tracking (Amazon Pay reports no fee per charge).

## Decisions

### 1. Plugin identity

Folder and slug `kirki-amazon-pay`, provider id and settings key `amazon-pay`, class prefix
`Amazonpay` (one capital, as `Sslcommerz` and `Twocheckout`), text domain
`kirki-ecommerce-amazon-pay`, `Order: 130`, `Requires Kirki eCommerce: 1.0.1`.

### 2. Own RSASSA-PSS signer, no Composer package

`AmazonpaySigner` implements EMSA-PSS-ENCODE (RFC 8017 §9.1.1) with SHA-256, MGF1 SHA-256 and a
32-byte salt from `random_bytes`, left-pads the encoded message to the key length, and applies the
raw private-key operation with `openssl_private_encrypt(..., OPENSSL_NO_PADDING)`. It also builds the
canonical request, the string to sign and the `authorization` header.

Alternatives: phpseclib 3 (the SDK's choice) is not prefixed in a gateway zip, so another plugin's
copy can load first; the user chose the own encoder. The official SDK uses its own curl transport,
which breaks the framework `Http` rule and the fake-HTTP tests.

Proof: a unit test verifies each signature with `openssl_public_decrypt(..., OPENSSL_NO_PADDING)`
plus EMSA-PSS-VERIFY, and a second test verifies with the `openssl dgst -sigopt
rsa_padding_mode:pss -sigopt rsa_pss_saltlen:32` command when the binary exists (skipped
otherwise). The sandbox check is the final proof: Amazon answers 403 `InvalidRequestSignature` to a
bad signature.

### 3. Private key in a single-line field

The admin form has no multi-line field, and a browser removes line breaks from an `<input>` value.
`sanitize_settings()` uses `Sanitizer::TRIM`, then `AmazonpaySigner::normalize_key()` finds the
`-----BEGIN … PRIVATE KEY-----` and `-----END … PRIVATE KEY-----` markers, removes all whitespace from
the base64 body, wraps it at 64 characters, and rebuilds the PEM. `validate_settings()` rejects a
non-empty key that `openssl_pkey_get_private()` cannot read, or that is not RSA, with a
`ValidationException` on `private_key`. The field is a `password` field.

This closes known gap 5 of the skill for PEM keys without a core change. Certificates or other
multi-line values still need a core field type.

### 4. Settings

`region` (`select`: US, UK, EU, JP; default US), `merchant_id`, `store_id`, `public_key_id` (`text`),
`private_key` (`password`), `sandbox` (`checkbox`; missing = sandbox). `validate_settings()` also
rejects a `SANDBOX-`/`LIVE-` prefix that does not match Sandbox Mode. Descriptions say where each
value is in Seller Central (Integration Central → API keys), and that the store domain must be in
the allowed JavaScript origins for live mode.

### 5. Client and outcomes

`AmazonpayClient` on `Http`, with a 30-second timeout and these calls: `get_checkout_session`,
`complete_checkout_session`, `get_charge`, `create_refund`, `get_refund`. Every request is signed
(Decision 2). Responses map to the three skill outcomes:

| Outcome | Condition |
|---|---|
| Success | HTTP 200 or 201 with a JSON object |
| Rejected | HTTP 400, 401, 403, 404, 409 or 422 with a JSON `reasonCode` |
| Unknown | Connection error, timeout, 408, 429, any 5xx, or a body that is not JSON |

`AmazonpayRejectedException` keeps the `reasonCode` as a property, because the provider branches on
it. Messages hold the `reasonCode` and Amazon's `message` only; never the URL, headers or body.
The client does not retry; check jobs and the idempotency key cover retries.

### 6. Starting a payment: signed payload for `initCheckout`

`pay()`:

1. Throws when disabled, when a credential is empty, or when the currency is not supported, before
   any work (each reason is logged first, skill known gap 1).
2. Makes an attempt token `bin2hex(random_bytes(16))`.
3. `AmazonpayTransactionBuilder` builds the payload:
   `webCheckoutDetails` (`checkoutMode: ProcessOrder`, `checkoutResultReturnUrl` and
   `checkoutCancelUrl` from Decision 7), `storeId`, `scopes: ["name", "email"]`,
   `paymentDetails` (`paymentIntent: AuthorizeWithCapture`, `canHandlePendingAuthorization: false`,
   `chargeAmount` and `presentmentCurrency` from the order, amount at currency scale),
   `merchantMetadata` (`merchantReferenceId` = order UUID, `merchantStoreName` = site name cut to 50,
   `customInformation` = the attempt token). No address: `productType` is `PayOnly`.
4. Stores `{attempt, amount, currency}` with `set_payment_metadata`.
5. Signs the payload JSON (the exact string that goes into the page) and returns an `HTML` action:
   the regional `checkout.js` and an inline call to `amazon.Pay.initCheckout` with `merchantId`,
   `ledgerCurrency`, `checkoutLanguage`, `productType: 'PayOnly'`, `placement: 'Checkout'`,
   `buttonColor: 'Gold'`, `sandbox` (only for an unprefixed key), and `createCheckoutSessionConfig`
   (`payloadJSON`, `signature`, `algorithm`, `publicKeyId`). Values go in through `wp_json_encode`
   with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`, and URLs through `esc_url`.

`checkoutLanguage` is the WordPress locale when the region allows it (US `en_US`; UK and EU `en_GB`,
`de_DE`, `fr_FR`, `it_IT`, `es_ES`; JP `ja_JP`), otherwise the region default (`en_US`, `en_GB`,
`en_GB`, `ja_JP`).

No check job starts in `pay()`: the store does not know the checkout session id until the return,
and without Complete Amazon Pay takes no money.

### 7. Return URLs and routing

Both URLs are `webhook_url()` with arguments, so no core route is needed:

- Result: `?amazon_pay_return=result&order=<uuid>`. Amazon appends `amazonCheckoutSessionId`.
- Cancel: `?amazon_pay_return=cancel&order=<uuid>`.

A GET goes to `handle_return()`. A POST (the IPN) goes to `webhook()`; if a POST carries
`amazon_pay_return`, `webhook()` sends the same 303 redirect, in case a return arrives as a POST. The
`order` argument is used only to choose the redirect target. The order that changes is always the
one that the server answer names (Decision 8).

Every return ends in a 303, and `handle_return()` catches every `Throwable` and logs it.

### 8. Order lookup and attempt check

On a result return: read `amazonCheckoutSessionId` (sanitised text, `[A-Za-z0-9-]` only), call Get
Checkout Session, take `merchantMetadata.merchantReferenceId` → `Order::find_by_uuid()`. Continue
only when that UUID equals the `order` argument and `customInformation` equals the stored attempt
(`hash_equals`). Otherwise log a warning and redirect home. No Complete call happens for a session
that fails this check.

### 9. Confirmation

`confirm(order, session_id)` makes every Amazon call before the lock:

| Session state | Action |
|---|---|
| `Open` | Check session `chargeAmount` and currency against the order (mismatch → hold + log, `OUTCOME_HELD`). Call Complete with the order amount. |
| `Completed` | Use its `chargeId`. |
| `Canceled` / `Declined` or `AmazonCanceled` | Fail the payment (Decision 11). |
| `Canceled` / `BuyerCanceled` or `Expired` | `OUTCOME_CANCELLED`, no order change. |

After Complete or a `Completed` session, call Get Charge. `Captured` → settle (Decision 10).
`AuthorizationInitiated`, `Authorized` or `CaptureInitiated` → `OUTCOME_UNKNOWN`. `Declined` or
`Canceled` → fail. Complete errors: `CheckoutSessionCanceled`, `HardDeclined`, `AmazonRejected`,
`PaymentMethodNotAllowed`, `MFANotCompleted`, `TransactionTimedOut` → read the session again and
follow the table; `AmountMismatch` → hold + log; `InvalidCheckoutSessionStatus` → read the session
again; Unknown → `OUTCOME_UNKNOWN`.

`OUTCOME_UNKNOWN` sends the customer to the success page, logs `critical`, and schedules a payment
check with the session id (Decision 12).

### 10. Settlement under the lock

As SSLCommerz Decision 5: `DB::begin_transaction()`, `lock_order()`, read the order again. Already
paid, refunding or refunded → `OUTCOME_ALREADY_PAID` (log `critical` when the stored charge id
differs). Cancelled order → log `critical` "refund it in Seller Central", `OUTCOME_CANCELLED`. Merge
the safe fields into the metadata (`checkoutSessionId`, `chargeId`, `chargePermissionId`, charge
state, `captureAmount`, `releaseEnvironment`). `captureAmount` amount and currency must equal the
order (compare in minor units with `Money::to_minor`); otherwise hold + log, `OUTCOME_HELD`. Then
`set_transaction_id(chargeId)` and `mark_payment_as_paid()`. A charge with reason code
`StopShipmentAtypicalAuth` is paid and then put on hold, with a warning log (as SSLCommerz risky
payments).

### 11. Failure

A failure comes only from a server answer (Decision 9), never from the cancel URL. Under the lock,
`mark_payment_as_failed()` unless the order is settled. The cancel URL only redirects to the failed
page of the `order` argument when that order exists and is an Amazon Pay order; it changes nothing.

### 12. Payment check job

`AmazonpayPaymentCheckJob(order_id, session_id, check)` on queue `amazon-pay-payment-checks`,
delays `[300, 600, 2700, 18000, 64800]`. Each check stops when the order is settled or failed, when
the stored attempt differs, or when `confirm()` gives a final outcome. It is scheduled only from an
unknown outcome, so it always has a session id. Dispatch goes through a protected method, and a queue
error only logs.

### 13. Refunds

`refund()`:

- Needs `payment_transaction_id` (the charge id); otherwise throws.
- Idempotency key: the first 32 hex characters of
  `sha256("kirki-amazon-pay|" . order_id . "|" . earlier_refund_count . "|" . invoiced_amount)`.
  A repeat after an unclear result sends the same key and body, so Amazon returns the first answer
  and never refunds twice.
- Amount at currency scale, currency = order currency.
- `RefundInitiated` → store `refundId` on the refund row (`refund_id`), keep it pending, schedule
  `AmazonpayRefundCheckJob`. `Refunded` → store the id and complete it through
  `Order::update_refund`. `Declined` → throw with the reason code.
- Rejected (`TransactionAmountExceeded`, `InvalidChargeStatus`, `TransactionCountExceeded`,
  `AmazonRejected`) → throw with the Amazon message. Unknown → throw "Amazon Pay did not confirm the
  refund. Try again; a repeat does not refund twice."

`AmazonpayRefundCheckJob(order_id, refund_id, check)` on queue `amazon-pay-refund-checks`, delays
`[3600, 18000, 64800, 172800, 345600]`: Get Refund → `Refunded` → `COMPLETED`; `Declined` →
`CANCELLED` + warning; otherwise check again.

### 14. Notifications

`webhook()` reads `php://input`, decodes the SNS envelope and verifies it with
`AmazonpayNotificationVerifier`:

- `SigningCertURL` must be `https`, host matching `^sns\.[a-z0-9-]+\.amazonaws\.com$`, path ending in
  `.pem`.
- The certificate is fetched with `Http` and cached with `Cache` by URL for 24 hours.
- String to sign per AWS SNS: for `Notification`, the keys `Message`, `MessageId`, `Subject` (only
  when present), `Timestamp`, `TopicArn`, `Type`, each as `key\nvalue\n`. For
  `SubscriptionConfirmation` and `UnsubscribeConfirmation`: `Message`, `MessageId`, `SubscribeURL`,
  `Timestamp`, `Token`, `TopicArn`, `Type`.
- `SignatureVersion` 1 → SHA1, 2 → SHA256, with `openssl_verify` against the certificate's public
  key.

A failed verification logs a warning and returns `false` (HTTP 400). A verified
`SubscriptionConfirmation` is logged and acknowledged; the store does not visit `SubscribeURL`
(Amazon Pay manages the subscription).

A verified `Notification`:

- `REFUND` → Get Refund (`ObjectId`) → find the order by its `chargeId`
  (`Order::find_by_transaction_id`) → find the refund row whose `refund_id` is the `ObjectId` → run
  the refund check.
- `CHARGE` → find the order by `ObjectId` as its transaction id; if it is found and not settled, run
  `confirm()` with its stored session id. An order that is not found yet is acknowledged (the return
  or the check job settles it).
- `CHARGE_PERMISSION`, `CHARGEBACK` → log (`CHARGEBACK` as a warning) and acknowledge.

Every verified notification returns `true`, also for one that the store ignores, so Amazon does not
send it again (skill known gap 7). A notification that hits an unknown result returns `false`, so
Amazon retries.

### 15. Logo

`assets/logo.svg` is the official Amazon Pay acceptance mark (`amazonpay-secondary-logo-rgb_clr.svg`,
the "pay" word with the smile, 400x267) from Amazon Pay's brand assets
(`developer.amazon.com/docs/amazon-pay-checkout/take-your-integration-live.html`), unchanged. It has
no script, no event attribute and no external reference. Amazon's brand rules forbid changing the mark.

The first version used the wide horizontal wordmark (575x110). The admin payment list shows a gateway
icon in a 20x20 box with `fit="contain"`, so that mark shrank to about 20x4 px and looked missing.
Amazon gives no square icon, and the acceptance mark is the most compact official file. Amazon's rules
say not to use the acceptance mark in advertising or as a checkout button; the admin list is neither.

## Risks / Trade-offs

- [Standalone `initCheckout` after an API response is not shown in the docs; the examples call it in
  a button click handler.] → Sandbox check 9.1. If the script needs a user gesture, the `HTML` action
  renders the official Amazon Pay button (`amazon.Pay.renderButton`) with a short instruction, and
  the shopper clicks it. Same payload, no core change.
- [Amazon's go-live review may ask for the official button on the cart and checkout pages.] → The
  doc states it. The express button is a separate change.
- [Own PSS code can have a subtle bug.] → Two independent verification tests (Decision 2) and the
  sandbox signature check.
- [The return query parameter name `amazonCheckoutSessionId` comes from Amazon's Magento plugin, not
  the docs.] → Sandbox check; the name is a constant.
- [Simulation header name differs between pages (`x-amz-pay-simulation-code` vs
  `x-amz-simulation-code`).] → Used only in manual sandbox tests; recorded after the check.
- [A lost return leaves the order unpaid; the shopper's money is not taken, but the order stays
  pending.] → Documented. Core known gap 1 already covers the shopper message.
- [The private key is stored in `wp_options`, like every gateway secret.] → Same as other gateways;
  the field is a password field and the key never leaves the server.
- [EU/UK multi-currency may need to be enabled on the merchant account.] → The list is an upper limit
  (`gateway-currency-support`); Amazon's `InvalidParameterValue` is shown as the payment error.

## Migration Plan

New plugin, no data migration. Release: version `1.0.0`, `npm run build:payments`, publish. Rollback:
remove the gateway from the catalog; installed copies keep working.

## Open Questions

- JPY decimals: the docs do not say; `"1000"` is sent. Confirm in the JP sandbox if a JP account is
  available.
- Whether Complete Checkout Session needs an idempotency key: the docs are inconsistent. Complete is
  safe to repeat (the session state decides), so no key is sent; confirm in the sandbox.

## Corrections during implementation

- **Decision 14, CHARGE notifications.** The design ran `confirm()` for a CHARGE notification of an
  unsettled order. The store sets the charge ID as the transaction ID only at settlement, and a
  charge exists only after the store's own Complete call, so such a lookup never finds an
  unsettled order; the return and the check job already cover that path. CHARGE and
  CHARGE_PERMISSION notifications are now acknowledged with no action.
- **Decision 13, a refund answered `Refunded` at once.** The design completed it inside `refund()`.
  `CreateRefundAction` sets the order status to `refund_requested` after `refund()` returns, so a
  completion inside `refund()` would be overwritten. The refund stays pending, and the first refund
  check completes it.
- **Decision 13, idempotency key.** Amazon Pay keeps a key forever and returns the first answer for
  it. If it also keeps a refused answer, a refused refund could never be tried again with the same
  amount. The key now also holds the current UTC hour: a repeat in the same hour cannot refund
  twice, and a refused refund can be tried again in the next hour or at once with another amount.
  The refund error and `docs/amazon-pay.md` state the window. Sandbox check 10.4 confirms what
  Amazon keeps for a refused request.
- **Decision 10, captured amount mismatch.** The design returned `OUTCOME_HELD`, which sends the
  customer to the failed page. The money already moved, and the failed page offers a second
  payment, so this outcome is now `OUTCOME_HELD_CAPTURED` and goes to the success page. A session
  mismatch before Complete (no money moved) keeps `OUTCOME_HELD` and the failed page. A capture on a
  cancelled order is `OUTCOME_ORDER_CANCELLED` (failed page), as in SSLCommerz.
- **Store name.** `clean_store_name()` uses PHP `html_entity_decode()` instead of
  `wp_specialchars_decode()`, so the builder needs no WordPress function. A `get_bloginfo()` stub
  was added to `tests/Support/StubsWordPressFunctions.php` for the Unit suite.
- **Verification.** The signer was checked against the `openssl dgst` command with salt length 32
  (verified) and 20 (rejected), for 2047, 2048 and 2049-bit keys in PKCS#1 and PKCS#8.
