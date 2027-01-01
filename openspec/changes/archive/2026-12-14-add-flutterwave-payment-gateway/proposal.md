## Why

Kirki eCommerce has no Flutterwave gateway, so stores that sell in African markets cannot take cards, bank transfer or mobile money through Flutterwave.

## What Changes

- New add-on `payments/kirki-ecommerce-flutterwave/` (provider id `flutterwave`) on the Flutterwave v3 hosted payment page ("Flutterwave Standard").
- A payment is confirmed in two ways: at once on the browser return, and by the Flutterwave webhook. Both read the transaction from the Flutterwave API before the order changes.
- Full and partial refunds from the store admin. The refund webhook completes them.
- No scheduled payment check and no scheduled refund check (user decision).
- Gateway doc `docs/flutterwave.md`, API example files, unit and integration tests.

Non-goals: Flutterwave v4, card fields or the inline popup in the store page, saved cards, subscriptions, payment plans, split payments, a payment method selector (the Flutterwave dashboard controls the methods).

## Capabilities

### New Capabilities

- `flutterwave-payment-gateway`: take and refund payments through the Flutterwave hosted payment page.

### Modified Capabilities

None.

## Impact

- New files only, in the add-on folder, `tests/Unit/Payment/`, and `docs/`. One new case in `tests/Integration/ConcurrencySafetyTest.php`.
- No core change, no database change, no new Composer dependency.
- Backward compatibility: no released surface changes.
