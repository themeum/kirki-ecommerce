## Context

See proposal.md for the motivation. The facts that shape the approach:

- `payments/kirki-ecommerce-afterpay/` has 8 classes (about 2,100 lines) and 3 test files in
  `tests/Unit/Payment/` (about 1,850 lines). The region map is `AfterpayConstant::REGIONS`
  (AU, NZ, CA, GB, US). Only `Afterpay::region()`, `brand()`, `display_title()`, `brand_icon()`,
  `supported_currencies()`, `check_credentials()` and the admin fields read it.
- Every gateway add-on uses the same PSR-4 namespace `Kirki\Ecommerce\Payments\` and has its own
  Composer autoloader. When two active add-ons both hold a class with the same name, the first
  autoloader that runs wins.
- `PaymentProvider::icon_url()` returns `assets/logo.svg` from the plugin folder that holds the
  provider class. A separate Clearpay folder gets its own logo with no code.
- `payments/gulpfile.js` packs every `kirki-ecommerce-*` folder, so the new add-on needs no build
  change.
- Neither add-on is on `origin/main` or `origin/dev`. No store has Afterpay settings or orders.

## Goals / Non-Goals

**Goals:**

- Two add-ons that a store can activate alone or together, with no shared state.
- The Clearpay add-on has the same payment, settlement, check and refund rules as Afterpay.

**Non-Goals:**

- A shared library or base class for the two add-ons.
- Clearpay in France, Italy or Spain (Clearpay left these markets).
- A change to the payment lifecycle, the API version, or core code.
- Moving Cash App Afterpay (US) to an add-on of its own.

## Decisions

### 1. Copy the code and rename every class

The Clearpay add-on is a copy of the Afterpay add-on after the Afterpay changes in Decision 3. Every
class gets the `Clearpay` prefix: `Clearpay`, `ClearpayClient`, `ClearpayConstant`,
`ClearpayTransactionBuilder`, `ClearpayPaymentCheckJob`, `ClearpayRefundCheckJob`,
`ClearpayRejectedException`, `ClearpayUnknownResultException`. Methods with the brand in the name are
renamed too (`afterpay_return_url()` becomes `clearpay_return_url()`).

- Alternative: a shared Composer package. Rejected: no gateway uses one, and it adds a build and
  release dependency for two add-ons.
- Alternative: the same class names in both add-ons. Rejected: with both add-ons active, the first
  autoloader wins, and one provider silently runs the code of the other.
- Trade-off: a bug fix in the shared logic must go to both add-ons. Each add-on's `CHANGELOG.md`
  records it.

### 2. Every runtime key is unique per add-on

| Key | Afterpay | Clearpay |
|---|---|---|
| Provider id and settings key | `afterpay` | `clearpay` |
| Return query argument | `afterpay_return` | `clearpay_return` |
| Payment check queue | `afterpay-payment-checks` | `clearpay-payment-checks` |
| Refund check queue | `afterpay-refund-checks` | `clearpay-refund-checks` |
| Limits cache prefix | `afterpay_limits_` | `clearpay_limits_` |
| Text domain | `kirki-ecommerce-afterpay` | `kirki-ecommerce-clearpay` |
| `User-Agent` plugin name | `KirkiAfterpay` | `KirkiClearpay` |
| Check jobs resolve the provider | `get_provider('afterpay')` | `get_provider('clearpay')` |

The webhook route is built by core from the provider id, so it is different with no extra work.

### 3. Afterpay add-on: remove the United Kingdom

- `AfterpayConstant::REGIONS` loses `GB`. `REGION_GB`, `BRAND_CLEARPAY`, `TITLE_ANY_REGION` and
  `CLEARPAY_LOGO_FILE` are removed.
- `display_title()` returns `brand()`; with no Region the brand is "Afterpay".
- `brand_icon()` is removed, and the constructor sets the icon from `icon_url()` only.
  `assets/clearpay.svg` moves to the Clearpay add-on as `assets/logo.svg`.
- The Region select loses the United Kingdom option. The `in:` rule is built from `REGIONS`, so `GB`
  fails validation with no extra code.
- Texts drop "Clearpay": plugin name "Kirki Afterpay", description "Afterpay and Cash App Afterpay
  payment gateway for Kirki eCommerce.", the field descriptions, and the class docblocks.

### 4. Clearpay add-on: no Region

- `ClearpayConstant` has `CURRENCY = 'GBP'` and `BRAND = 'Clearpay'`, and no region map.
- `supported_currencies()` returns `['GBP']`. The title is "Clearpay". The admin fields are Merchant
  ID, Secret Key and Sandbox Mode.
- `check_credentials()` compares the account currency with `GBP`. A mismatch is a validation error on
  `merchant_id` (there is no Region field to name), with the text "This account uses {currency}.
  Clearpay accepts only GBP accounts. Use the Afterpay plugin for this account."
- The settings check runs when the Merchant ID, Secret Key or Sandbox Mode changes.
- Plugin header: name "Kirki Clearpay", `Order: 150` (the next free value after Afterpay's 140),
  text domain `kirki-ecommerce-clearpay`, `Requires Kirki eCommerce: 1.0.1` (same as Afterpay).

### 5. Clearpay hosts are constants of their own

`ClearpayConstant::SANDBOX_BASE_URL` and `LIVE_BASE_URL` start as the global Afterpay hosts, as the
archived design found that most Clearpay pages name them. The UK sandbox check (task group 9) confirms
them. If the check shows `api.sandbox.clearpay.co.uk`, only the constant changes.

### 6. Tests follow the code split

- `tests/Unit/Payment/AfterpayTest.php` and `AfterpayTestCase.php` lose the GB and Clearpay cases and
  get the "GB is not a Region" and "GBP order with no Region" cases.
- `ClearpayTestCase.php`, `ClearpayTest.php` and `ClearpayClientTest.php` are copies with renamed
  classes, GBP amounts, and the cases for Decision 4.
- `tests/Integration/ConcurrencySafetyTest.php` expects the Afterpay title "Afterpay" and gets a
  Clearpay case: the real constructor registers `clearpay`, and two confirmations settle once.

## Risks / Trade-offs

- [The two copies drift apart over time] → Both `CHANGELOG.md` files and the docs name the other
  add-on. A fix in one add-on gets a task to check the other.
- [The Clearpay sandbox host is different] → Decision 5; only a constant changes.
- [A UK merchant installs Afterpay by habit] → The Afterpay Region list has no United Kingdom, and the
  credential check fails with the account currency. `docs/afterpay.md` points UK merchants to
  Clearpay.
- [The `clearpay.svg` file is a trace, not the official logo] → The archived design already lists this
  for release. Replace `assets/logo.svg` in the Clearpay add-on with the official file before release.

## Migration Plan

None. Neither add-on is released, so no store has settings, orders or queued jobs with the id
`afterpay` in the United Kingdom. The remote catalog gets a new Clearpay entry at release.

## Open Questions

- The final Clearpay sandbox and live hosts (Decision 5). The UK sandbox check answers it; the answer
  changes only a constant.
