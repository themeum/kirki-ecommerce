## 1. Sandbox Mode

- [x] 1.1 Add the `sandbox` checkbox to the admin fields (off by default), with sanitizing (design Decision 8)
- [x] 1.2 Keep `livemode` from `GET /account` in the same cached answer as the supported currencies
- [x] 1.3 Check `livemode` against `sandbox` on save and in `pay()`, and remove the `_test_` key comparison
- [x] 1.4 Test: each row of the Decision 8 table on save and on payment, a partial save uses the stored value, no result depends on the key text, and a return or webhook is not gated. Replace the mixed-key test
- [x] 1.5 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 2. Method settings and payment form

- [x] 2.1 Add the method map (setting name to Omise identifier) to `OmiseConstant`, from design Decision 1
- [x] 2.2 Add one checkbox per method and `googlepay_merchant_id` to the admin fields, with validation and sanitizing. Each description says the Omise account must have the method enabled
- [x] 2.3 Add `otherPaymentMethods` and `googlepayMerchantId` to `checkout_markup()` (Decision 2)
- [x] 2.4 Test: all off gives the same configuration as today, turned-on methods are listed, the Google Pay merchant ID is sent only when set
- [x] 2.5 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 3. Source charges

- [x] 3.1 Add `get_source()` to `OmiseClient`, and a source ID pattern to `OmiseConstant`
- [x] 3.2 Accept a `src_` value in `handle_card_submission()`: read the source, check the type, amount, and currency (Decision 3), and send `source` in `build_charge()`
- [x] 3.3 Test: a turned-on source redirects to `authorize_uri`, a turned-off type, a different amount or currency, and an unreadable source create no charge, and a card token still sends `card`
- [x] 3.4 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Apple Pay

- [x] 4.1 Add `applepay_merchant_id`, `applepay_certificate`, and `applepay_private_key` settings. Rebuild the PEM line breaks, and reject a key that does not match the certificate
- [x] 4.2 Offer `applepay` in the form only when Apple Pay is ready (Decision 5), with `applepayMerchantId` and `applepayValidationUrl`
- [x] 4.3 Add the merchant validation endpoint (`omise_return=applepay`) with the Apple host allow-list (Decision 6)
- [x] 4.4 Add the client certificate request with the `http_api_curl` action and temporary files, removed in `finally` (Decision 7)
- [x] 4.5 Test: incomplete setup is not offered, a wrong key fails to save, another host sends no request, a valid request returns the session, and a failed request deletes the files and logs no key
- [x] 4.6 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 5. Documentation

- [x] 5.1 Update `docs/omise.md`: Sandbox Mode, the method list, the Google Pay setup, the Apple Pay setup (Omise support, certificate, domain file, Singapore only, cURL), and the "Where this differs" section
- [x] 5.2 Add the changelog line in `payments/kirki-ecommerce-omise/CHANGELOG.md`
- [x] 5.3 Update the `payment-gateway` skill with anything new (source charges, client certificate workaround, the account `livemode` check), without naming Omise as an example
- [x] 5.4 Verify: run `bash kirki-ecommerce-test unit`, phpcs on the plugin, then `npm run typecheck && npm test` from `resources/app/`

## 6. Sandbox checks (manual, with the user's Omise test keys)

- [x] 6.1 Turn Sandbox Mode on and save with test keys. Turn it off and check that the save is refused
- [x] 6.2 Pay with each turned-on redirect method. Record whether it redirects, and its currency. Remove a method that shows only a QR code
- [x] 6.3 Pay with Google Pay
- [x] 6.4 Pay with Apple Pay on a Singapore account, in Safari on HTTPS. Record the validation request format and any CORS need
- [x] 6.5 Refund one payment of each method that works, and record which methods refuse
- [x] 6.6 Answer the open questions in `design.md`
- [x] 6.7 Verify: after any code change from 6.1 to 6.6, run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 7. Wallet settings under their switch

- [x] 7.1 Support `show_if` in `DynamicOnlinePaymentFields`: do not render a field while the named checkbox is off (design Decision 9)
- [x] 7.2 Test: a field without `show_if` renders, a field with it follows the switch, and a hidden value is still submitted
- [x] 7.3 In the Omise admin fields, put `googlepay_merchant_id` after the Google Pay switch and the three Apple Pay fields after the Apple Pay switch, each with `show_if`
- [x] 7.4 Check the Apple Pay key against the certificate only when Apple Pay is on
- [x] 7.5 Move the `sandbox` field to the end of the Omise admin fields (design Decision 8)
- [x] 7.6 Test: the field order (`sandbox` last) and `show_if` values, and a save with Apple Pay off and a wrong key passes
- [x] 7.7 Update `docs/omise.md` (where the wallet fields and Sandbox Mode are), and the `payment-gateway` skill (`show_if`)
- [x] 7.8 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck`, `npm run lint`, and `npm test` from `resources/app/`

## 8. More methods in the Omise form

- [x] 8.1 Add the identifiers of design Decision 10 (without PromptPay and PayNow) to the method map, with one checkbox and currency note each
- [x] 8.2 Map an `installment_*` source to Installments and an `econtext` source to the three Japanese settings, and send `zero_interest_installments` from the source on the charge
- [x] 8.3 Test: each new identifier reaches the form, both mapped source types are charged only when their setting is on, and a pending `econtext` charge leaves the order unpaid
- [x] 8.4 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 9. QR popup

- [x] 9.1 Add PromptPay and PayNow, and answer a QR source submission with the QR image, expiry, and status URL (design Decision 11)
- [x] 9.2 Add the status endpoint (`omise_return=status`) that requires the attempt token and runs `confirm()`
- [x] 9.3 Add the popup script: QR image, amount, close button, 5-second status check, and the success or failed redirect
- [x] 9.4 Test: the QR answer, status paid, pending, expired, and a wrong attempt token
- [x] 9.5 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then pay a PromptPay test charge against the Omise test account

## 10. Separate checkout options

- [x] 10.1 Create a test source and charge for `atome_qr` and `truemoney_qr` with the test account, record their fields in design Decision 12, and remove one that gives no QR code
- [x] 10.2 Add `OmiseMethodProvider` and the method map, with settings from the `omise` option, and register one provider for each method that is on
- [x] 10.3 Build the redirect charge in `pay()` with the extra source fields (Atome items, phone, shipping; `platform_type`; `ip`), and allow each method's currencies only
- [x] 10.4 Use the QR popup for Atome QR and TrueMoney QR
- [x] 10.5 Make the check jobs load the provider from the order's `payment_provider`
- [x] 10.6 Test: registration follows the switches, each source type and extra field, Atome without a phone, currency filtering, a webhook and a refund of an extra provider, and the check job
- [x] 10.7 Verify: run `bash kirki-ecommerce-test unit` and `bash kirki-ecommerce-test integration --filter=Omise`, phpcs on the plugin, then `npm run typecheck && npm test` from `resources/app/`

## 11. Documentation for the new methods

- [x] 11.1 Update `docs/omise.md`: every new method with its country and currency, the QR popup, the separate checkout options, and "Where this differs"
- [x] 11.2 Update the changelog and the `payment-gateway` skill (several providers in one add-on, QR popup), without naming Omise as an example

## 12. Sandbox checks of the new methods (manual)

- [x] 12.1 Pay with each new method that the Thai test account offers: mobile banking, installments, PromptPay, Atome, Atome QR, TrueMoney QR, ShopeePay (app), WeChat Pay
- [x] 12.2 Record which methods could not be tested because the account is in another country

## 13. Extra methods at checkout only

- [x] 13.1 Add `PaymentProvider::is_listed()` (returns `true`) and leave unlisted providers out of `PaymentMethodService::get()` and `OnlinePaymentService::get()` (design Decision 13)
- [x] 13.2 Return `false` in `OmiseMethodProvider`, make `enabled()` ignore a stored `is_enabled`, and remove the "Removing it removes the Omise plugin" text
- [x] 13.3 Test: both lists leave out an unlisted provider and keep the others, checkout still offers it, and a stored `is_enabled` of false does not hide a turned-on method
- [x] 13.4 Update `docs/omise.md` (no rows in the payment settings) and the `payment-gateway` skill (`is_listed()`)
- [x] 13.5 Verify: run `bash kirki-ecommerce-test unit` and `bash kirki-ecommerce-test integration --filter=Omise`, phpcs on the changed files, then `npm run typecheck && npm test` from `resources/app/`
