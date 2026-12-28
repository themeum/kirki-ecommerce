## Context

See proposal.md for the motivation. The facts that shape the approach:

- A gateway declares `admin_fields`. The API returns them unchanged, and `DynamicOnlinePaymentFields` draws them. The form is a passthrough record, so a new field type needs no schema change.
- `save_settings()` replaces all settings of the gateway. The dialog sends every form value, visible or not, so hidden values stay.
- The renderer returns nothing for an unknown field type.
- All gateways that have a Sandbox Mode setting name it `sandbox` and declare it last. Xendit, Flutterwave, PayTabs and Mercado Pago have none.

## Goals / Non-Goals

**Goals:**

- Core knows nothing about Omise. Labels, groups and option fields come from the gateway.
- Reuse the current field renderer, `Popover`, `Command`, `Separator` and `copyToClipboard`.

**Non-Goals:**

- Nested option lists, or an option field that depends on another field.
- Drag to sort. The order of the list has no effect at checkout.
- A server-side `option_list` helper in `PaymentProvider`. One gateway needs it now.

## Decisions

### 1. One generic `option_list` field

```php
[
    'name' => 'payment_methods',
    'type' => 'option_list',
    'label' => __('Payment options', '...'),
    'options' => [
        ['value' => 'promptpay', 'label' => 'PromptPay', 'group' => 'QR payments'],
        ['value' => 'applepay', 'label' => 'Apple Pay', 'group' => 'Wallets', 'fields' => [/* normal fields */]],
    ],
]
```

`group` and `fields` are optional. Alternatives: the existing `MultiSelectField` has no groups and no option fields. An Omise-only component would put gateway code in core.

### 2. The value is a list of option values, and option fields stay flat

The saved value is `['promptpay', 'applepay']`. The fields of an option save under their own names at the top level (`applepay_merchant_id`). Thus `applyServerErrors` finds them with no change, and a removed option keeps its values. A nested value would need new error paths.

### 3. Option fields use the same renderer

The option row calls the existing `renderField` for its fields. The list component is in its own file and receives the renderer as a prop, so there is no import cycle.

### 4. "Needs setup" comes from `required`

An added option needs setup when one of its fields with `required: true` is empty. The status is a hint and does not block a save, which is the same as Omise today: Apple Pay is not offered until it is complete. An option row opens when it is added with setup to do, and when one of its fields has a server error.

### 5. `show_if` is removed

It is unreleased and Omise is its only user. Two ways to do one task would be left if we keep it.

### 6. Dialog order

The dialog draws all fields except `sandbox`, then a separator, then `sandbox`, then the webhook URL. When a gateway has no `sandbox` field, the separator is before the webhook URL. When a gateway has neither, or has no field above the section, there is no separator. The separator is as wide as the fields and does not touch the edges of the dialog.

The renderer finds the switch by the name `sandbox`. A new field key would leave the released gateways without the separator until each one is updated.

### 7. Copy button

It uses `copyToClipboard`, which returns whether the copy worked. The check icon is the only success feedback, so the call turns the success toast off with `showSuccessToast: false`. The error toast stays. The button name also changes to "Webhook URL copied" for screen readers. On success the icon becomes a check in the success color for 2 seconds. On failure the icon does not change.

### 8. Omise values

The option values are the current setting names without the `method_` prefix (`method_konbini` becomes `konbini`). `METHOD_SETTINGS` and `OPTION_METHODS` lose the prefix from their keys. Sanitizing keeps only known values, one time each. The payment form gets the methods in the declared order, not in the order that the merchant added them.

### 9. Omise default methods

A store that has never saved the list starts with PromptPay and TrueMoney. They are the most used non-card methods in Thailand, which is the main Omise market, and they need no setup. The default is set when the settings load, so the dialog and checkout use the same list.

## Risks / Trade-offs

- [A store with an Omise account outside Thailand starts with two methods that it cannot use] → The merchant removes them in the dialog. The docs say so. A filter by account would solve this and is not in this change.

- [An older core draws nothing for `option_list`, so the merchant cannot choose methods] → Omise raises `Requires Kirki eCommerce` to the version that ships the field.
- [Test stores that saved the old `method_*` settings lose their selection] → Accepted. The plugin is unreleased, and only developers have such data.
- [`SetupChecklistService` casts a required setting to a string, which does not work for a list] → `option_list` does not support `required` at the top level. The docs say so.
- [The new section changes the dialog of every gateway] → Visual only. No setting, name or value changes.
