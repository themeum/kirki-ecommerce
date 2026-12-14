## 1. Region and brand

- [x] 1.1 In `AfterpayConstant.php` add `REGION_US`, `BRAND_CASH_APP_AFTERPAY`, and the `US` entry (`USD`, Cash App Afterpay) to `REGIONS`
- [x] 1.2 In `Afterpay.php` add the "United States (Cash App Afterpay, USD)" option to the Region select, and update the description and the Region help text
- [x] 1.3 Update the plugin header description in `kirki-ecommerce-afterpay.php`
- [x] 1.4 Verify: `get_option` list, `supported_currencies()` and `title()` give the values in the spec for US and for no Region

## 2. Tests

- [x] 2.1 Add US to the region data provider in `AfterpayTest.php`; add USD to the no-region currency assertion; add a US title test using `title_name()`
- [x] 2.2 Add a US case to the credential-check currency mismatch test
- [x] 2.3 Check the title assertion in `ConcurrencySafetyTest.php` (no Region, no change expected) (checked: unchanged)
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=Afterpay` and the integration case `test_afterpay_provider_has_its_id`

## 3. Docs and standards

- [x] 3.1 Update `docs/afterpay.md` (regions table, currencies, brand names, "Where this differs" section, out of scope: Pay Monthly) and the row in `docs/payments.md`
- [x] 3.2 Update the `docs/ecommerce/online-payments/` Afterpay entries if they name the regions (checked: no change needed)
- [x] 3.3 Update `.claude/skills/payment-gateway/` only if a new fact needs a note (checked: no change needed)
- [x] 3.4 Verify: phpcs on the changed files (temporary config without the `payments/*` exclude), then `openspec validate add-afterpay-us-region --strict`

## 4. Sandbox checks (manual, with US sandbox credentials from the Afterpay account manager)

- [ ] 4.1 Save US credentials with Region "United States" and Sandbox on: the credential check passes
- [ ] 4.2 Pay a USD order with a US test address: confirm the same hosts and Basic auth work and the order becomes paid
- [ ] 4.3 Confirm a state given as a full name or as a 2-letter code is accepted; add a mapping only if it is not
- [ ] 4.4 Refund part of a US order and confirm the refund
- [ ] 4.5 Ask Afterpay for the live US host and any required "Cash App Afterpay" messaging; record the answers in `docs/afterpay.md`
