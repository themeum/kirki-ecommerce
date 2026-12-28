## Why

Omise has 35 optional payment methods, and the settings dialog shows each one as a switch. Core has no field for a long list of options where some options have their own settings. The dialog also shows the webhook URL in an alert with no way to copy it.

## What Changes

- Add a generic settings field type, `option_list`. A merchant adds and removes options from a grouped menu. An option can have its own fields. No part of it is specific to Omise, so any gateway can declare it.
- Omise declares one `option_list` field, `payment_methods`, in place of its 35 method switches. Its saved value is one list.
- Remove the `show_if` field key. Only Omise uses it, and the option fields replace it.
- Change the end of the payment method dialog for every gateway: a separator, the Sandbox Mode switch, then the webhook URL. The webhook URL and its label show on a light gray background with a copy button, not in an alert.
- Omise requires the Kirki eCommerce version that ships `option_list`.

Not in this change:

- A filter that shows only the methods of the merchant's Omise account, and the "Connect" step of the prototype that depends on it.
- A merge of the app and QR variants of ShopeePay, TrueMoney and Atome. They use different payment flows.
- New options for PayMongo and Paystack, which have fixed method lists in code.

## Capabilities

### New Capabilities

- `payment-option-list-field`: the `option_list` settings field: declaration, add and remove, option fields, setup status, and saved value.

### Modified Capabilities

- `payment-webhook-url-visibility`: adds the layout of the Sandbox Mode and webhook URL section, and the copy button.
- `omise-payment-gateway`: the merchant chooses methods in one option list, and the wallet settings are fields of their option.

## Impact

- **Admin app:** `resources/app/features/settings/payment/` (field renderer, edit dialog, new field component, tests).
- **Omise plugin:** `Omise.php`, `OmiseConstant.php`, `OmiseMethodProvider.php`, the plugin header, `tests/Unit/Payment/OmiseTest.php`.
- **Docs:** `docs/omise.md`, `docs/payment-gateways.md`, and the `payment-gateway` skill (`architecture.md`).
- **Backward compatibility:** `option_list` is an addition. The Omise plugin and `show_if` are not on `origin/main` or `origin/dev`, so the Omise settings format changes with no migration. The REST response keeps its shape. Other gateways change only in the look of their dialog.
