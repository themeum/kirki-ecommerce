## 1. Backend: registry and remove/re-add

- [x] 1.1 `app/Payment/PaymentManager.php`: add `bundled_providers()` (returns `[new PayPal()]`) and `removed_provider_ids()` (reads `removed_providers` from the payment settings; non-array → `[]`; keeps only strings). In `init_registry()`, reset `$providers_registry` to `[]`, and give the hook only the bundled providers whose ID is not removed. Update the docblocks (`@since` the next version).
- [x] 1.2 `app/Services/OnlinePaymentService.php` `uninstall()`: for a bundled ID, append it to `removed_providers` (unique), call `Payment::init_registry()`, and return true. Do not touch the provider's own option. Update the docblock ("Built-in gateways cannot be removed" is no longer true).
- [x] 1.3 `OnlinePaymentService::install()`: after the 409 check, for a bundled ID, remove it from `removed_providers`, call `init_registry()`, and return `find_or_fail($id)`. Do not flush the catalog, look it up, or download.
- [x] 1.4 `OnlinePaymentService::all_installable_providers()`: after the catalog loads, drop catalog entries with a bundled ID, then prepend one entry per bundled provider (`id`, `name`, `description`, `icon_url`, `version` `''`, `is_installed`, `installed_version` null, `update_available` false, `update_blocked_reason` null).
- [x] 1.5 `tests/Integration/PaymentGatewayCatalogApiTest.php`: replace `test_remove_rejects_a_built_in_gateway` with tests for: remove PayPal (200, `removed_providers` has `paypal`, PayPal option unchanged, not in `GET /online-payments`); remove twice (404); installable list shows `paypal` `is_installed` false after remove and exactly one `paypal` entry; re-add (200, no HTTP request to the catalog, settings and enabled state restored); re-add when listed (409); catalog down still fails with PayPal removed.
- [x] 1.6 Add a checkout/registry test (in `tests/Integration/CheckoutPaymentProviderTest.php` or the closest existing file): with `removed_providers` = `['paypal']`, PayPal is not a checkout provider and `POST /payment/webhook/paypal` returns 404.
- [x] 1.7 Verify: `bash kirki-ecommerce-test integration --filter='PaymentGatewayCatalogApiTest|CheckoutPaymentProviderTest|OnlinePaymentSettingsApiTest|PaymentMethodApiTest'`, phpcs on the changed PHP files (docker runner), then `npm run typecheck && npm test` in `resources/app/`.

## 2. Admin UI

- [x] 2.1 `features/settings/payment/components/list/sortable-payment-method.tsx`: remove `UNDELETABLE_METHOD_IDS` and `isDeletable`, so that the delete button always renders.
- [x] 2.2 `features/settings/payment/components/list/payment-methods.tsx`: change the online confirmation description to "Customers will no longer be able to pay with this gateway at checkout. Its settings are saved, so you can add it back at any time with the Add button." Keep the title and the confirm text.
- [x] 2.3 Tests: in `tests/components/list/sortable-payment-method.test.tsx`, assert that the PayPal row shows a delete button. In `tests/components/list/payment-methods.test.tsx`, assert that the online confirmation text has no "plugin".
- [x] 2.4 Verify: `npm run typecheck && npm test` in `resources/app/`, and lint on the changed files.

## 3. Docs

- [x] 3.1 `docs/payments.md`: the delete row for PayPal in the controls table, the "Online gateways cannot be removed" gap, and a short section: remove PayPal, add it again, settings are kept, and refunds/webhooks of past PayPal orders do not work while it is removed.
- [x] 3.2 `docs/payment-gateways.md`: the `DELETE /online-payments/{id}` paragraph (PayPal is now hidden, not rejected), the install flow for bundled gateways, and the "PayPal is not in the catalog" note (it is in the installable list).
- [x] 3.3 `docs/ecommerce/online-payments/all-available-online-payments.yml` (and the Install request docs): show the PayPal entry and the bundled re-add.
- [x] 3.4 Verify: `npm run typecheck && npm test` in `resources/app/` (docs-only group; confirms nothing else moved).

## 4. Empty state

- [x] 4.1 `features/settings/payment/components/list/payment-methods.tsx`: when `orderedMethods` is empty, render an inner dark card (pattern of `tax-state-rows.tsx`: `cardStyles.innerDarkCard`, `innerDarkContent`, `PaymentIcon`, muted text) with "No payment methods yet. Add one so customers can pay at checkout." No other action.
- [x] 4.2 Test in `features/settings/payment/tests/components/list/payment-methods.test.tsx`: with `paymentMethods={[]}` the text shows and no "Delete" button exists; after confirming removal of the only row, the text shows.
- [x] 4.3 `docs/payments.md` section 2: one line on the empty state.
- [x] 4.4 Verify: `npm run typecheck && npm test` in `resources/app/`, and lint on the changed files.
