## Why

The Afterpay add-on works for Australia, New Zealand, Canada and the United Kingdom only. A store in
the United States cannot select a Region, and USD orders are refused. In the United States the same
product is called Cash App Afterpay.

## What Changes

- Add a fifth Region, United States, to the Region setting. Its currency is USD and its brand name is
  "Cash App Afterpay".
- Use the same Afterpay Online API v2, the same global hosts, and the same Basic authentication
  (Merchant ID and Secret Key) as the other regions. The Afterpay docs list no separate US host and no
  US-only auth method.
- With no Region selected, the store accepts USD as well (five currencies). The title stays
  "Afterpay / Clearpay".
- With the US Region selected, the title, the amount-limit message and the admin text say
  "Cash App Afterpay". The icon is the existing `assets/logo.svg` (the Cash App Afterpay mark).
- Update the tests, `docs/afterpay.md`, the plugin description text and the API collection note.

Out of scope: Pay Monthly (a separate US product with its own sandbox rules), Deferred Payment Flow,
Express Checkout, on-site messaging widgets, OAuth Bearer authentication, and Cash App Pay (a different
product).

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `afterpay-payment-gateway`: the requirements for the Region setting, and for the currency and brand
  name of each Region, now include the United States.

## Impact

- **Code:** `payments/kirki-ecommerce-afterpay/src/AfterpayConstant.php` (region and brand constants),
  `src/Afterpay.php` (region options, description text), the plugin header description.
- **Core code:** no change.
- **Released surfaces:** none changed in a breaking way. The Region setting gets one new allowed value
  (`US`). Stores that saved no Region or another Region keep their behaviour. A store with no Region
  also accepts USD from now on; this adds a currency and does not remove one.
- **Stored data:** no new key and no migration. Check the `origin/main` state of the add-on before
  apply: the add-on may not be released yet, and then none of the rules in CLAUDE.md section 4 apply.
- **Tests:** `tests/Unit/Payment/AfterpayTest.php`, `AfterpayTestCase.php`, and the title assertion in
  `tests/Integration/ConcurrencySafetyTest.php` if it changes.
- **Docs:** `docs/afterpay.md`, `docs/payments.md` row, `docs/ecommerce/online-payments/` entries if
  they name the regions.
- **External systems:** Afterpay Online API v2. No sandbox call has been made. The docs do not state a
  production host or address rules for the US. See design.md for the assumptions and sandbox checks.
- **Input needed:** US sandbox credentials from the Afterpay account manager (for the manual checks
  only). The logo needs no new file.
