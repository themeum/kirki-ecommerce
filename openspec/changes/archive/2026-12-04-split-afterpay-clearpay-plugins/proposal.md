## Why

The Afterpay add-on now holds two brands in one plugin: Afterpay (Australia, New Zealand, Canada,
and Cash App Afterpay in the United States) and Clearpay (United Kingdom). A UK merchant must
install a plugin named "Afterpay / Clearpay", select the United Kingdom region, and then reads
text that names three brands. Each brand must be a plugin of its own, so that a merchant installs
the brand that it uses, and each plugin accepts only the regions of its brand.

The add-on is not released (it is not on `origin/main` or `origin/dev`). This is the last time
that the split costs nothing for live stores.

## What Changes

- New add-on `payments/kirki-ecommerce-clearpay/` with the provider id `clearpay`. It is a copy of
  the Afterpay add-on with renamed classes (`Clearpay`, `ClearpayClient`, `ClearpayConstant`, and so
  on). It supports only the United Kingdom: currency GBP, title "Clearpay". It has no Region field.
- The Afterpay add-on supports only Australia, New Zealand, Canada and the United States. The
  United Kingdom region, the Clearpay brand, the Clearpay logo switch and the "Afterpay / Clearpay"
  title are removed. United States keeps the brand "Cash App Afterpay".
- With no Region selected, the Afterpay add-on accepts AUD, NZD, CAD and USD, and its title is
  "Afterpay".
- Each add-on has its own id, settings key, return query argument, queue names and limits cache
  prefix, so a store can activate both add-ons at the same time.
- The Clearpay host is a constant of its own. It stays on the global Afterpay host until a UK
  sandbox check confirms it.
- Docs: `docs/afterpay.md` and `docs/payments.md` lose Clearpay; new `docs/clearpay.md`; new Bruno
  requests for Clearpay under `docs/ecommerce/online-payments/`.
- Tests: the Afterpay tests lose the UK cases; new `tests/Unit/Payment/Clearpay*` tests; a Clearpay
  case in `tests/Integration/ConcurrencySafetyTest.php`.

This reverses Decision 1 of the archived change `2026-12-03-add-afterpay-payment-gateway`, which
chose one plugin. No **BREAKING** change for stores: neither add-on is released.

## Capabilities

### New Capabilities

- `clearpay-payment-gateway`: how a UK store takes and refunds Clearpay payments through the
  Clearpay hosted checkout, as a plugin of its own with the provider id `clearpay`.

### Modified Capabilities

- `afterpay-payment-gateway`: the regions are Australia, New Zealand, Canada and the United States
  only; the United Kingdom and the Clearpay brand move to `clearpay-payment-gateway`; with no Region
  the supported currencies are AUD, NZD, CAD and USD and the title is "Afterpay".

## Impact

- **Code:** `payments/kirki-ecommerce-afterpay/` (constants, provider, plugin header, assets);
  new `payments/kirki-ecommerce-clearpay/` (8 classes, plugin file, `composer.json`,
  `CHANGELOG.md`, `assets/logo.svg`).
- **Tests:** `tests/Unit/Payment/Afterpay*.php`, new `tests/Unit/Payment/Clearpay*.php`,
  `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** `docs/afterpay.md`, `docs/payments.md`, new `docs/clearpay.md`, Bruno files in
  `docs/ecommerce/online-payments/{Install,Edit,Set Enabled}/`.
- **Packaging:** the payments build (`payments/gulpfile.js`) finds every `kirki-ecommerce-*` folder,
  so it packs the new add-on with no change. The remote catalog needs a Clearpay entry.
- **Core:** no change. No database, settings-shape, hook or REST change in core.
- **Order:** the open change `rename-payment-gateway-slugs` (one manual task left) also touches the
  payment plugin folders. Archive it before this change is applied.
