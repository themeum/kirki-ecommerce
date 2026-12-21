## Why

Zip is a buy-now-pay-later (BNPL) service for Australia, New Zealand and the United States, and it
also serves some other markets. Kirki eCommerce has no Zip gateway, so a store in these markets
cannot offer it.

Zip is not one API. The docs show two separate families with different credentials, signing and
confirmation models: the **Merchant API** (Bearer key, `/checkouts` then `/charges`, no webhook)
and the **US gateway** (HMAC-signed form post, per-request callback, status query). A gateway that
hard-codes one of them works in one country only. This change builds one add-on that works in every
country that Zip supports, with the differences between countries kept in small, replaceable parts.

## What Changes

- Add a new gateway plugin, `payments/kirki-ecommerce-zip`: a hosted Zip page where the shopper
  gets approved, then the store confirms and settles. Card data never touches the store.
- Split the plugin into a **region-independent core** and one **driver per Zip API family**:
  - The core (`Zip`) owns settings, the payment lifecycle (return, notification, settlement under the
    order lock, failure, check job, refund bookkeeping). It knows only a small `ZipGateway`
    contract and a normalised `ZipPayment` result.
  - Each driver (`ZipMerchantGateway`, `ZipUsGateway`) owns its host, authentication, request
    format, signature and status mapping. A driver never touches an order.
  - A new API family is one driver class.
- The **order currency** picks the Zip region, so the merchant saves only an API key and a sandbox switch. The
  plugin accepts every currency that Zip's API lists and that has two decimals: AED, AUD, CAD, CZK, GBP,
  MXN, NZD, PHP, PLN, SAR, USD and ZAR. BHD, KWD and OMR are left out, because the sandbox shows that Zip
  rounds amounts to two decimals.
- Build the **Merchant API driver** now (it is the only API that the test account can verify). The US
  gateway driver is a later change, when US credentials exist; the contract keeps the seam for it.
- Mark an order paid only after Zip's own API reports an approved or completed payment whose
  reference, amount and currency match the order. The return, the notification and the scheduled
  check share one settlement path, under the order lock.
- Use a scheduled check because the Merchant API has no webhook (the reason is in the design).
- Send admin refunds (full and partial) to the driver's refund API with a deterministic reference.
- Add unit tests with fake HTTP, a concurrency case, `docs/zip.md`, API collection entries, a row in
  `docs/payments.md`, and updates to the `payment-gateway` skill.

Out of scope: the Zip widget and "Pay in 4" messaging on product pages, tokenised and saved accounts,
Login with Zip, in-store QR and barcode APIs, authorize-now-capture-later (uses sale / auto-capture),
and countries whose API or currency the docs do not confirm (United Kingdom, Singapore, South Africa,
Mexico). Each of them can be added as a region row after a sandbox check.

## Capabilities

### New Capabilities

- `zip-payment-gateway`: Zip settings and country selection, starting a payment, the customer return,
  payment confirmation and settlement, failure handling, notifications, scheduled checks and refunds,
  for every supported country.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity`, `gateway-currency-support`,
`payment-webhook-authentication` and `payment-providers` requirements.

## Impact

- **New code:** `payments/kirki-ecommerce-zip/` (plugin file, `composer.json`, `CHANGELOG.md`,
  `assets/logo.svg`, `src/`).
- **Core code:** no change. The gateway uses the existing `PaymentProvider` contract, the
  `kirki_ecommerce_payment_providers` filter, the `payment/webhook/{provider_id}` routes, the
  `REDIRECT` and `HTML` payment actions, the framework queue, and `OrderManager::update_refund`.
- **Backward compatibility:** a new add-on only. It changes no released public surface of core.
- **Minimum core version:** `Requires Kirki eCommerce: 1.0.1`, as the other add-ons.
- **Tests:** new `tests/Unit/Payment/ZipTest.php`, one test file per driver and client, and a new
  case in `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/zip.md`, a new row in `docs/payments.md`, and new
  `docs/ecommerce/online-payments/` collection entries.
- **Skill:** `.claude/skills/payment-gateway/` gets the multi-region driver pattern.
- **External systems:** the Zip Merchant API and the Zip US gateway. No sandbox call has been made
  yet. The Zip docs conflict in several places, so the tasks hold a sandbox check for each one.
- **Dependencies:** no new Composer or npm package.
- **Input needed:** the official Zip logo SVG, and sandbox credentials for **each** API family that
  ships (a Merchant API key; a US merchant id and secret) for the manual checks. The US credentials
  must be requested from Zip.
