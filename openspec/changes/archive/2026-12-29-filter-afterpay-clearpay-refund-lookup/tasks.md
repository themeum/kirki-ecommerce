## 1. Afterpay

- [x] 1.1 Add `bool $successful_refunds_only = false` to `AfterpayClient::get_payment_by_token()`, which adds `?successfulRefundsOnly=true` to the path; cover both values in `AfterpayClientTest`
- [x] 1.2 In `check_refund()`, read by the stored token with the filter; with no token, read by order ID
- [x] 1.3 In `find_refund()`, read by the token with the filter and return null with no token; pass the token from `refund()`
- [x] 1.4 Update `AfterpayTest`: found and not found by request ID, check completes and retries, and the two no-token cases
- [x] 1.5 Set version 1.0.2 and add the changelog entry
- [x] 1.6 Verify: run `AfterpayTest` and `AfterpayClientTest`, phpcs on the changed files, and `npm run typecheck && npm test` (from `resources/app/`)

## 2. Clearpay

- [x] 2.1 Make the same client change in `ClearpayClient`, with its test
- [x] 2.2 Make the same changes in `Clearpay::check_refund()`, `find_refund()` and `refund()`
- [x] 2.3 Update `ClearpayTest` with the same cases
- [x] 2.4 Set version 1.0.2 and add the changelog entry
- [x] 2.5 Verify: run `ClearpayTest` and `ClearpayClientTest`, phpcs on the changed files, and `npm run typecheck && npm test` (from `resources/app/`)

## 3. Before release (manual, needs sandbox accounts)

- [ ] 3.1 Afterpay and Clearpay: a successful refund is in the filtered list immediately, and the parameter causes no error
- [ ] 3.2 Afterpay and Clearpay: a token read works for a payment captured some days before
- [ ] 3.3 Ask Afterpay and Clearpay: can a refund be pending or failed after a 201 reply, how long does a token read work, and does Clearpay support `successfulRefundsOnly`
- [ ] 3.4 Verify: record the results in design.md, then run `npm run typecheck && npm test` (from `resources/app/`)
