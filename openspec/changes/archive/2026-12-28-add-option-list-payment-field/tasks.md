## 1. Option list field (admin app)

- [x] 1.1 Add `resources/app/features/settings/payment/components/fields/option-list-field.tsx`: header with count, setup count, collapse and add button; rows with remove, open control and "Needs setup"; menu from `Popover` and `Command` with groups, marks, and a search above 10 options
- [x] 1.2 Open the list and the row when an option is added with setup to do, and when a field of the option has an error
- [x] 1.3 Add the `option_list` case to `dynamic-online-payment-field.tsx` and draw option fields with the same `renderField`; remove `show_if`
- [x] 1.4 Default an `option_list` field to `[]` in `buildFormValues` in `online-payment-edit-dialog.tsx`
- [x] 1.5 Replace the `show_if` tests in `dynamic-online-payment-field.test.tsx` with `option_list` tests: add, remove, search limit, option fields, kept values, "Needs setup", server error opens the row, submitted value
- [x] 1.6 Run `npm run typecheck && npm test` and lint in `resources/app/`

## 2. Sandbox Mode and webhook URL section (admin app)

- [x] 2.1 Add a webhook URL component: label and URL on a light gray background, URL that does not push the button out, copy button with `copyToClipboard`, success check icon for 2 seconds, timer cleared on unmount
- [x] 2.2 In the edit dialog, draw the other fields, the separator, `sandbox`, then the webhook URL; remove the `Alert`
- [x] 2.3 Extend `online-payment-edit-dialog.test.tsx`: order with and without `sandbox`, no separator when there is neither, icon change and return, no icon change after a failed copy
- [x] 2.4 Run `npm run typecheck && npm test` and lint in `resources/app/`

## 3. Omise plugin

- [x] 3.1 Remove the `method_` prefix from the keys of `METHOD_SETTINGS` and `OPTION_METHODS` in `OmiseConstant.php`
- [x] 3.2 Declare the grouped `payment_methods` field in `Omise.php` with the wallet fields in their options, and Apple Pay fields as required; keep the currency in the option label where a method has one
- [x] 3.3 Read methods from the list in `enabled_methods()`, `is_applepay_ready()`, and `OmiseMethodProvider` (`enabled()`, `registrable_switches()`)
- [x] 3.4 Validate and sanitize `payment_methods` as a list of unique known values; keep the Apple Pay key check only while Apple Pay is on
- [x] 3.5 Raise `Requires Kirki eCommerce` in `kirki-ecommerce-omise.php` to the version that ships the field (1.2.0, confirmed by the user)
- [x] 3.6 Update `OmiseTest.php` to the list format, and add tests for unknown and duplicate values
- [x] 3.8 Start a new store with PromptPay and TrueMoney; keep an emptied list empty; add tests
- [x] 3.7 Run the PHP unit tests and phpcs for the changed files, then `npm run typecheck && npm test` in `resources/app/`

## 4. Docs

- [x] 4.1 Update `docs/omise.md`: settings table, section 3, separate checkout options, troubleshooting
- [x] 4.2 Document `option_list` in `docs/payment-gateways.md`, with the limit on `required`
- [x] 4.3 Update the traps in `.claude/skills/payment-gateway/architecture.md` ("No multi-select field in core", `show_if`)
- [x] 4.4 Run `npm run typecheck && npm test` in `resources/app/` and `openspec validate add-option-list-payment-field --strict`
