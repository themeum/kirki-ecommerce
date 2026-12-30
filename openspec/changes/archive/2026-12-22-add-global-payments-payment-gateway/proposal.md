## Why

Kirki eCommerce has no gateway for merchants that have a Global Payments account. The Global
Payments developer portal offers apps for five regions: United States, Canada, United Kingdom,
Ireland, and Europe.

## What Changes

- Add a new gateway plugin, `payments/kirki-ecommerce-global-payments`, on the Global Payments
  GP API.
- **Hosted payment page**: the shopper pays on the Global Payments page. The page offers
  cards only.
- **Card fields in checkout** with 3-D Secure, for Asia Pacific, where the hosted page is not
  available. An Asia Pacific account country selects the card fields; there is no setting.
- **Account country**: the settings list only 50 countries that the Global
  Payments sandbox accepts.
- Mark an order paid only when Global Payments confirms the transaction (a query or a
  signed hosted result), and the reference, amount, and currency match.
- Full and partial refunds, completed by a scheduled refund check.
- Allow every currency of the merchant account.
- Add unit tests with fake HTTP, `docs/global-payments.md`, and API collection entries.

Out of scope: BLIK, bank payment (Open Banking), Apple Pay, Google Pay, PayPal, buy now pay later,
saved cards, recurring charges, and authorize-then-capture.

## Capabilities

### New Capabilities

- `global-payments-payment-gateway`: settings, hosted page, card fields with 3-D Secure,
  payment confirmation, status messages, failure handling, and refunds.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity` requirements.

## Impact

- **New code:** `payments/kirki-ecommerce-global-payments/`.
- **Core and framework code:** no change.
- **Agreed exception:** the framework can send only a redirect from the webhook URL. The
  add-on sends its HTML reply itself, in one method (design Decision 9).
- **Tests:** new `tests/Unit/Payment/Globalpayments*Test.php`, and a new case in
  `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/global-payments.md`, new `docs/ecommerce/online-payments/` entries.
- **External systems:** Global Payments GP API. The hosted page and card fields were tested in the sandbox
  with a European account, not with an Asia Pacific one.
- **Dependencies:** no new Composer or npm package. The official PHP SDK needs PHP 8.2.
- **Input needed:** the final `assets/logo.svg` (a placeholder is used until then). After the
  integration, the user saves a sandbox App ID and App Key in the gateway settings.

## Backward compatibility

A new, unreleased add-on. It changes no released surface.
