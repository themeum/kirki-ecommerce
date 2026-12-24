## Context

The add-on keeps one `REGIONS` map in `AfterpayConstant` (currency and brand per region code). The
provider reads it for the supported currencies, the title, the icon, the credential check and the
amount-limit message. Adding a region is mostly one new map entry, one select option, and tests. The
Region select, its validation rule (`in:` the map keys) and the settings list follow the map.

Facts from the Afterpay and Cash App developer docs (read for this change):

- The sandbox host is `global-api-sandbox.afterpay.com` for the US too. The docs list the global hosts
  for AU, NZ, CA, UK and US, and name no US-only host. Older `api.us.afterpay.com` hosts exist for
  merchants that integrated before; this add-on does not use them.
- HTTP Basic (Merchant ID as user name, Secret Key as password) is the documented primary method for
  all regions. OAuth Bearer is an alternative. Nothing says US merchants must use Bearer.
- US sandbox amounts are in USD. SMS code `111111` and card CVV `000` (approve) / `051` (decline) are
  the same as before.
- The docs do not state: the US live host in the pages read, any US address or state rule, or required
  "Cash App Afterpay" messaging. These stay open as sandbox checks.

## Goals / Non-Goals

**Goals:**

- A US store selects "United States", sees "Cash App Afterpay", and pays in USD.
- No change to the other four regions.

**Non-Goals:**

- Pay Monthly, Deferred Payment Flow, Express Checkout, on-site messaging, OAuth Bearer.

## Decisions

1. **One more map entry.** `US` => currency `USD`, brand "Cash App Afterpay". Add a
   `BRAND_CASH_APP_AFTERPAY` constant and a `REGION_US` constant, as for the other regions.
2. **Same client, same hosts.** No client change. The US assumption (same global hosts, Basic auth) is
   checked by a sandbox task, not by code.
3. **Title with no Region stays "Afterpay / Clearpay".** The user asked for that name. Showing
   "Cash App Afterpay" there too would make the title long and wrong for most regions. Only the supported
   currency list grows to five.
4. **Icon.** `assets/logo.svg` is the Cash App Afterpay mark (traced from the screenshot the user
   gave), so the US region keeps it. Only the UK region swaps to `clearpay.svg`. `brand_icon()` needs no
   new branch. The traced SVG is still not official and must be replaced before release.
5. **Address.** The builder already leaves out a billing or shipping Contact when city, state or
   postcode is missing. The US needs a state code; if the store saves a full state name the contact may
   be rejected. The sandbox check decides if a mapping is needed. No code is added now.
6. **Texts.** The description and the Region field help text say "Afterpay, Clearpay or Cash App
   Afterpay". The region option label is "United States (Cash App Afterpay, USD)".
7. **Tests.** Extend the region data provider with US, the no-region currency list with USD, and add a
   title test for US.

## Risks / Trade-offs

- **US host or auth differs from the assumption.** Mitigation: the first US sandbox call fails with a
  clear credential-check error on save, and nothing is charged. Sandbox tasks verify this.
- **State format.** A US checkout without a valid state may be rejected by Afterpay. Mitigation: the
  Contact is left out when the state is empty; a sandbox check shows if a 2-letter code is needed.
- **Pay Monthly.** US merchants may have Pay Monthly enabled. The add-on does not handle its flow; the
  docs state this as out of scope.
- **Compatibility.** An old store with no Region now also accepts USD. This only adds a currency.
