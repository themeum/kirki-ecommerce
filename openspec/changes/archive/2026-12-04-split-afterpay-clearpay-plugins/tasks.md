## 0. Before you start

- [x] 0.1 Confirm that `rename-payment-gateway-slugs` is archived. If not, stop and ask the user.
      (Not archived: only its manual task 7.1 is open, and its folder renames are in the tree. The
      user chose to continue.)
- [x] 0.2 Run `git fetch origin main dev` and confirm that `payments/kirki-ecommerce-afterpay/` is on
      neither branch (no backward-compatibility rules apply).

## 1. Afterpay add-on: remove the United Kingdom

- [x] 1.1 `AfterpayConstant`: remove `GB` from `REGIONS`, and remove `REGION_GB`, `BRAND_CLEARPAY`,
      `TITLE_ANY_REGION` and `CLEARPAY_LOGO_FILE`; update the class docblock (design Decision 3)
- [x] 1.2 `Afterpay`: remove the United Kingdom option from the Region select; `display_title()`
      returns `brand()`; remove `brand_icon()` and its constructor call; drop "Clearpay" from the
      description, field descriptions and docblocks
- [x] 1.3 Plugin header: name "Kirki Afterpay", description "Afterpay and Cash App Afterpay payment
      gateway for Kirki eCommerce."
- [x] 1.4 Remove `assets/clearpay.svg` from the Afterpay add-on (moved in task 2.4)
- [x] 1.5 Update `tests/Unit/Payment/AfterpayTestCase.php` and `AfterpayTest.php`: remove the GB and
      Clearpay cases; change the GBP refund case to AUD; add "GB is not a Region" (validation error on
      `region`), "No Region gives AUD/NZD/CAD/USD and the title Afterpay", "a saved `GB` value acts as no
      Region", and "GBP order with no Region does not start"
- [x] 1.6 `tests/Integration/ConcurrencySafetyTest.php`: the Afterpay title is "Afterpay"
- [x] 1.7 Verify: `bash kirki-ecommerce-test unit --filter=Afterpay`, then
      `cd resources/app && npm run typecheck && npm test`

## 2. Clearpay add-on: skeleton

- [x] 2.1 Copy `payments/kirki-ecommerce-afterpay/` (after group 1) to
      `payments/kirki-ecommerce-clearpay/`, with no `vendor/`
- [x] 2.2 Rename every class and file to the `Clearpay` prefix, and every method with "afterpay" in its
      name (design Decision 1); `composer.json` name `kirki-apps/kirki-ecommerce-clearpay`
- [x] 2.3 Plugin file `kirki-ecommerce-clearpay.php`: name "Kirki Clearpay", `Order: 150`, text domain
      `kirki-ecommerce-clearpay`, `Requires Kirki eCommerce: 1.0.1`, registration function
      `kirki_clearpay_register_payment_provider`
- [x] 2.4 `assets/logo.svg` is the former `clearpay.svg`. It is a trace; leave a release note to
      replace it with the official logo
- [x] 2.5 `CHANGELOG.md` with `## 1.0.0` and `- First release.`
- [x] 2.6 Run `composer dump-autoload` in the new add-on and confirm that it loads only `Clearpay*`
      classes
- [x] 2.7 Verify: `bash kirki-ecommerce-test unit --filter=Afterpay` still passes, then
      `cd resources/app && npm run typecheck && npm test`

## 3. Clearpay add-on: GB only and unique keys

- [x] 3.1 `ClearpayConstant`: remove the region map and region constants; add `CURRENCY = 'GBP'` and
      `BRAND = 'Clearpay'`; set every key in the design Decision 2 table; keep the hosts as their own
      constants (Decision 5)
- [x] 3.2 `Clearpay`: id and settings key `clearpay`; title and description name Clearpay only; admin
      fields Merchant ID, Secret Key, Sandbox Mode; `supported_currencies()` returns `['GBP']`; remove
      `region()`, `valid_region()`, `brand()` and `display_title()`
- [x] 3.3 `Clearpay::check_credentials()`: compare the account currency with GBP; a mismatch is a
      validation error on `merchant_id` with the text in design Decision 4; the check runs when the
      Merchant ID, Secret Key or Sandbox Mode changes
- [x] 3.4 Check jobs resolve `get_provider('clearpay')` and check `instanceof Clearpay`
- [x] 3.5 Replace every remaining "Afterpay" in log text, error text, order notes and docblocks with
      "Clearpay" (`git grep -i afterpay payments/kirki-ecommerce-clearpay` finds only the API host)
- [x] 3.6 Verify: `cd resources/app && npm run typecheck && npm test`

## 4. Clearpay tests

- [x] 4.1 `tests/Unit/Payment/ClearpayTestCase.php`, `ClearpayTest.php` and `ClearpayClientTest.php`
      as copies of the Afterpay tests with the renamed classes, `clearpay` id, webhook URL and GBP
      amounts
- [x] 4.2 Test: id `clearpay`, online, currencies exactly `GBP`, title "Clearpay", missing `sandbox`
      means the sandbox host, admin fields have no `region`
- [x] 4.3 Test: credential save with a non-GBP account fails on `merchant_id`; 401 fails on
      `secret_key`; timeout saves and logs
- [x] 4.4 Test: a non-GBP order does not start; the return argument is `clearpay_return`; the queues are
      `clearpay-payment-checks` and `clearpay-refund-checks`; the limits cache key starts with
      `clearpay_limits_`
- [x] 4.5 Keep every lifecycle case from the Afterpay tests (capture, forged token, mismatch, repeat,
      cancelled order, declined, unclear result, checks, refunds, no secret in logs)
- [x] 4.6 `tests/Integration/ConcurrencySafetyTest.php`: the real `Clearpay` constructor registers
      `clearpay` with the title "Clearpay", and two confirmations settle one payment once
- [x] 4.7 Test: with both add-ons loaded, `Afterpay` and `Clearpay` resolve to their own classes and
      their own settings keys
- [x] 4.8 Verify: `bash kirki-ecommerce-test unit --filter=Clearpay`,
      `bash kirki-ecommerce-test unit --filter=Afterpay`,
      `bash kirki-ecommerce-test integration --filter=ConcurrencySafetyTest`, then
      `cd resources/app && npm run typecheck && npm test`

## 5. Docs

- [x] 5.1 `docs/afterpay.md`: remove the United Kingdom and Clearpay; the no-Region title is
      "Afterpay"; add a note that UK merchants use the Clearpay plugin; update "Where this differs"
- [x] 5.2 New `docs/clearpay.md` in the `docs/emails.md` structure: table of contents, quick start,
      settings (no Region), requirements and limits (GBP only), payment flow, refunds, troubleshooting,
      and "Where this differs from the official Clearpay plugin"
- [x] 5.3 `docs/payments.md`: Afterpay row without GBP; new Clearpay row (GBP)
- [x] 5.4 New Bruno files `Clearpay.yml` in `docs/ecommerce/online-payments/Install/`, `Edit/` and
      `Set Enabled/` with the id `clearpay`; remove `region` from the Clearpay Edit body
- [x] 5.5 Verify: `cd resources/app && npm run typecheck && npm test`

## 6. Specs and release

- [x] 6.1 At archive, update the Purpose of `openspec/specs/afterpay-payment-gateway/spec.md`: Afterpay
      for Australia, New Zealand, Canada and the United States (Cash App Afterpay); Clearpay is in
      `clearpay-payment-gateway`
- [x] 6.2 Run `openspec validate split-afterpay-clearpay-plugins --strict`
- [x] 6.3 Run the payments build and confirm that it packs `kirki-ecommerce-clearpay` and that the
      Afterpay zip has no `clearpay.svg`
- [ ] 6.4 Ask the user to add a Clearpay entry to the remote catalog
- [ ] 6.5 Ask the user to run the UK sandbox check with a Clearpay sandbox account: save credentials,
      pay, return, refund. If the sandbox host is not the global host, change only the Clearpay host
      constants and record a "Correction during implementation" note in design.md
- [ ] 6.6 Ask the user to activate both add-ons on a test site and confirm that each settings page
      saves only its own values
- [x] 6.7 Verify: `cd resources/app && npm run typecheck && npm test`
