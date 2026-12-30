## Context

See `proposal.md` - Why. Current code (`payments/kirki-ecommerce-omise/src/Omise.php`):

- `checkout_markup()` calls `OmiseCard.open` and posts the value as `omise_token`.
- `handle_card_submission()` accepts only a card token, then `create_charge_for_order()` sends `card`.
- A pending charge with an `authorize_uri` already redirects the shopper, and the return, the webhook,
  and the 1-hour check already settle it through `confirm()`. Redirect methods reuse all of this.

Constraints: the admin form has only `text`, `password`, `checkbox`, and `select` fields. The only
core change is `show_if` (Decision 9). PHP 7.4.

Facts from the docs:

- `OmiseCard.open` takes `otherPaymentMethods` (comma-separated identifiers). The callback gets a
  token (`tokn_`) or a source (`src_`).
- Google Pay: `googlepayMerchantId` is needed only for live payments.
- Apple Pay: `applepayMerchantId` and `applepayValidationUrl`. The form POSTs Apple's `validationURL`
  to our URL, and expects the merchant session back. It needs a merchant identity certificate, a
  domain file at `/.well-known/apple-developer-merchantid-domain-association`, and an account in
  Singapore that Omise support enabled. (https://docs.omise.co/applepay,
  https://docs.omise.co/omise-js)
- `GET /sources/{id}` with the secret key returns the source with its `type`.
  (https://docs.omise.co/sources-api)

## Goals / Non-Goals

**Goals:** the merchant sets test mode with one switch that Omise confirms; the merchant chooses the methods; Google Pay, Apple Pay, and redirect methods work; an
order is paid only through the existing confirmation path.

**Non-Goals:** methods that the proposal does not name; a multi-select field in core; reading the
account's enabled methods; hosting the Apple domain file from the plugin.

## Decisions

### 1. One checkbox per method

A map in `OmiseConstant` links each setting name (`method_googlepay`, `method_grabpay`, ...) to its
Omise identifier: `googlepay`, `applepay`, `grabpay`, `truemoney_jumpapp`, `shopeepay`, `alipay_cn`,
`alipay_hk`, `gcash`, `dana`, `kakaopay`, `touch_n_go`, `rabbit_linepay`. The admin fields, the form
configuration, and the server check all read this map.

Alternative: a text field with identifiers (the merchant must know them), or a multi-select field
(core change). Both rejected.

Each description says that the Omise account must have the method enabled. Omise decides which
methods fit the account country and the currency.

### 2. Form configuration

`otherPaymentMethods` is the identifiers of the turned-on methods. With none on, the property is not
sent, and the markup is the same as today. `googlepayMerchantId` is sent when it is set.
`applepayMerchantId` and `applepayValidationUrl` are sent when Apple Pay is ready (Decision 5). The
card stays the default method. The callback posts the value in the same `omise_token` field.

### 3. The server tells a token from a source by its prefix

A `tokn_` value takes today's path. Google Pay and Apple Pay give card tokens, so they need no other
server change. A `src_` value is read with `GET /sources/{id}` first. The charge is created only when
the source `type` maps to a turned-on setting, and the source amount and currency equal the order.
An unknown result of this read fails the submission to the failed page, because no charge exists yet.
Then `build_charge()` sends `source` in place of `card`.

A token cannot be traced back to Google Pay or Apple Pay in a way that matters: cards are always
allowed, so there is nothing to block.

### 4. Redirect methods use the existing pending flow

A source charge returns `pending` with an `authorize_uri`. The current code redirects there, and the
return, the webhook, and the 1-hour check settle it. A failed or expired charge fails the order. The
check stays at 1 hour, and the webhook covers a payment that ends later.

### 5. Apple Pay is offered only when it can work

"Ready" means: the checkbox is on, the merchant ID, the certificate, and the key are set, and PHP has
cURL. Otherwise `applepay` is left out of the form. The certificate and key are pasted into password
fields, so the PEM line breaks are rebuilt as `AmazonpaySigner::normalize_key()` does. On save with
Apple Pay on, the plugin checks that the key matches the certificate
(`openssl_x509_check_private_key`). With Apple Pay off there is no check, because the error would
belong to a hidden field (Decision 9).

In test mode the docs say the form works without the merchant ID and validation URL, and also that
the Apple setup is needed. The plugin keeps one rule (Ready) for both modes.

### 6. Merchant validation endpoint

A POST to the webhook URL with `omise_return=applepay`.

1. Answer an error unless Apple Pay is ready.
2. Read `validationURL`. Accept it only when the scheme is `https` and the host matches
   `^(cn-)?apple-pay-gateway(-[a-z0-9-]+)?\.apple\.com$`. This stops a forged request from making the
   server send the certificate to another host.
3. POST `merchantIdentifier`, `displayName` (site name), `initiative: web`, and `initiativeContext`
   (site host) to that URL.
4. Return Apple's JSON as is. On an error, log it without the certificate and return an error status.

### 7. Client certificate through `http_api_curl` (rule exception)

The framework `Http` client has no client certificate option. CLAUDE.md 2a says to stop and ask; the
user chose this workaround over a framework change. The gateway:

- writes the certificate and key to two temporary files that only the owner can read,
- adds an `http_api_curl` action that sets `CURLOPT_SSLCERT` and `CURLOPT_SSLKEY` only when the
  request URL equals the validated Apple URL,
- sends the request with the framework `Http`,
- removes the action and deletes both files in a `finally` block.

Files are needed because cURL on PHP 7.4 cannot read a certificate from memory. When the framework
gets a client certificate option, replace this.

### 8. Sandbox Mode, confirmed by Omise

A `sandbox` checkbox, the same name and label as in the other gateways, off by default. As in the
other gateways, it is the last field of the form, after the keys and the payment method settings.
Omise has one
API host for test and live, so the checkbox alone changes nothing. `GET /account` with the secret key
returns `livemode` (https://docs.omise.co/account-api), and that is the check:

| Sandbox Mode | `livemode` | Account cannot be read |
|---|---|---|
| on | must be `false` | refuse |
| off | must be `true` | allow |

- **On save:** when the saved values hold the Secret Key or the checkbox, use the new value, or the
  stored one for a value that is not sent. A refusal is a validation error on `sandbox`.
- **On payment:** `pay()` checks before it creates the attempt. It reads the same cached account
  answer as `supported_currencies()`, which now keeps `livemode` too (12 hours, 5 minutes after a
  failed read, cache key from the Secret Key).
- Returns, webhooks, checks, and refunds are not gated, so a payment that already started still ends.

Remove the check that compares `_test_` in the two keys. The `pkey_` and `skey_` prefix checks stay,
because they only tell a public key from a secret key.

Alternatives: separate test and live key fields (more settings, same need to verify), or a checkbox
with no check (real charges while the box says sandbox). Both rejected by the user.

### 9. A field shows only while its switch is on (`show_if`)

An admin field can have `show_if`, the name of a checkbox field in the same form:

```php
['name' => 'googlepay_merchant_id', 'type' => 'text', 'show_if' => 'method_googlepay', ...]
```

`DynamicOnlinePaymentFields` watches the form values and does not render a field whose `show_if`
value is off. The form keeps the value of a hidden field, so a save does not erase it. The field
schema already passes unknown keys through, and PHP sends `admin_fields()` as it is.

The gateway puts each of these fields directly after its switch in the field list.

This is a core change in released code. It is additive: a field without `show_if` renders as today.
An older Kirki eCommerce version ignores the key and shows every field, so the gateway needs no
higher minimum version.

Alternative: move the fields under their switch and always show them (no core change). Rejected by
the user.

### 10. More methods in the Omise form

The method map gets these identifiers (https://docs.omise.co/omise-js): `boost`, `duitnow_obw`,
`duitnow_qr`, `fpx`, `maybank_qr`, `mobile_banking_bay`, `mobile_banking_bbl`,
`mobile_banking_kbank`, `mobile_banking_ktb`, `mobile_banking_scb`, `installment`,
`convenience_store`, `net_banking`, `pay_easy`, `promptpay`, `paynow`.

For most, the source `type` equals the identifier, and the charge redirects (Decision 4). Two differ,
so the server check maps the source type back to its setting:

- `installment` makes a source of type `installment_<bank>`. The server also sends the source's
  `zero_interest_installments` value on the charge, because Omise requires the two to agree.
- `convenience_store`, `net_banking`, and `pay_easy` all make an `econtext` source. The form
  collects the name, email, and phone. The shopper gets instructions at `authorize_uri` and can pay
  for 29 days, so the webhook settles the order. The 1-hour check only logs.

### 11. QR popup on the checkout page

The charge of a QR method holds the QR image at `source.scannable_code.image.download_uri`, and the
browser can load it without keys. The user chose a popup, not a new page. A test (2026-12-10) showed
that such a charge also has an `authorize_uri`, so the source type decides: PromptPay, PayNow,
Atome QR, and TrueMoney QR show the popup, and every other method redirects.

- For a QR method, the form script sends the source with `fetch` in place of a form post. The server
  creates the charge (same checks) and answers with the QR image URL, the expiry, and the status URL.
- The script shows a modal with the QR image, the amount, and a close button.
- Every 5 seconds it calls `omise_return=status` with the order UUID and the attempt token. The
  server compares the token with `hash_equals`, reads the charge, runs `confirm()`, and answers only
  `paid`, `pending`, or `failed` with the next page URL.
- `paid` goes to success, `failed` (also expired) to the failed page. Close goes to the failed page
  and does not change the order. The webhook and the 1-hour check still settle it.

### 12. Methods outside the Omise form are their own providers

The Omise form does not support Atome, Atome QR, PayPay, ShopeePay (app), WeChat Pay, OCBC Digital,
or TrueMoney QR. The Omise WooCommerce plugin shows each as its own checkout option and creates the
source on the server, and the user chose the same.

One class, `OmiseMethodProvider extends Omise`, built from a map: id (`omise_atome`, ...), title,
source type, currencies, flow (redirect or QR), and extra source fields. The plugin registers one
provider for each method that is on in the Omise settings.

- Keys, Webhook Secret, and Sandbox Mode come from the `omise` settings. The provider has no fields.
- It is offered when Omise is enabled and its switch is on. It has no row in the payment settings
  (Decision 13), so it has no enabled state of its own.
- `pay()` creates the charge with an inline `source`. A redirect method returns the core redirect
  action with `authorize_uri`, so `wp_safe_redirect` is not involved. A QR method returns the popup
  script of Decision 11.
- Webhook URL, return, confirmation, refunds, and the check jobs are inherited. The jobs must load
  the provider from the order's `payment_provider`, not the fixed id `omise`.

| Method | Source type | Currencies | Flow | Extra source fields |
|---|---|---|---|---|
| Atome | `atome` | THB, SGD, MYR | redirect | `phone_number`, `items`, `shipping` from the order |
| Atome QR | `atome_qr` | THB | QR | none (tested 2026-12-10) |
| PayPay | `paypay` | JPY | redirect | none |
| ShopeePay (app) | `shopeepay_jumpapp` | THB, SGD, MYR | redirect | `platform_type` |
| WeChat Pay | `wechat_pay` | THB | redirect | `ip` |
| OCBC Digital | `mobile_banking_ocbc` | SGD | redirect | `platform_type` |
| TrueMoney QR | `truemoney_qr` | THB | QR | none (tested 2026-12-10) |

`platform_type` is `IOS` or `ANDROID` from the user agent, and left out on a desktop. Omise accepted
each of these requests in test mode on 2026-12-10 (OCBC Digital and PayPay need other accounts).

Found while building:

- Core records a refund without calling the gateway when the order's provider is not registered. So a
  method that has taken a payment stays registered after its switch is off, only not offered.
- The `omise` provider's webhook also accepts the orders of these providers.
- The check jobs carry the provider id.

Alternative: one popup of our own that lists these methods in front of the Omise form. Rejected by
the user: it adds a step for card payments.

### 13. The extra providers are not listed in the payment settings

The user wants these methods at checkout only. Core builds both settings lists from every registered
provider, and the user approved a small core change:

- `PaymentProvider::is_listed()` is a new public method that returns `true`.
- `PaymentMethodService::get()` and `OnlinePaymentService::get()` leave out a provider that returns
  `false`. Checkout, webhooks, refunds, and `find()` by id do not change.
- `OmiseMethodProvider` returns `false`. Its `enabled()` ignores a stored `is_enabled`, because no
  screen can change it. Its option stays only as the mark that the method has taken a payment.
- Its description no longer warns about "Remove", because there is no row.

An unlisted provider has no place in the saved order of methods, so checkout shows it after the
ordered ones.

Alternative: the plugin removes the entries from the admin API response. Rejected by the user: it
depends on the route and the response shape.

## Risks / Trade-offs

- [An older Kirki eCommerce has no `is_listed()`] → it never calls it, and shows the rows as before.
- [The merchant cannot reorder these methods] → they show after the ordered methods.
- [Atome QR or TrueMoney QR gives no QR code] → their docs were not read. Verify them with the test
  account first, and remove a method that does not work.
- [A shopper closes the browser during a QR payment] → the webhook settles the order.
- [A method cannot be tested, because the account is in another country] → unit tests cover it, and
  the manual task says so.

- [The Public Key is for the other mode] → it cannot be checked with this call. Omise rejects the
  charge, because the token and the Secret Key do not match, so no money moves.
- [Omise cannot be reached while Sandbox Mode is on] → test payments stop until it answers. A live
  store is not affected.

- [The private key is on disk during one request] → owner-only files, deleted in `finally`.
- [The validation endpoint is public] → host allow-list, and it only returns a merchant session for
  this store.
- [A server without cURL] → Apple Pay is not offered, and the setting says why.
- [A method is on, but the account does not have it] → Omise shows an error in the form or rejects the
  charge. The setting description warns about it.
- [A listed method shows a QR code, not a redirect] → the sandbox check finds it, and the method is
  removed from the map.
- [Apple Pay cannot be tested without a Singapore account] → unit tests cover the endpoint, and the
  manual task stays open.

## Open Questions

Sandbox checks. None changes the approach.

1. The exact body of the validation POST from the form (JSON or form fields), and whether it is
   cross-origin and needs a CORS header.
2. Which listed methods redirect, and which currencies each accepts.
3. Whether the form hides a method that does not fit the order currency.
4. Which methods support refunds through the API. The docs say PromptPay does not.
5. The source fields and currencies of `atome_qr` and `truemoney_qr`.
6. Whether the browser can load the QR image URL directly, or the server must pass it through.
