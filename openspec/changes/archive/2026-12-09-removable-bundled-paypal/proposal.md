## Why

PayPal is bundled in Kirki eCommerce core, so a merchant can only disable it. It
always stays in the Payment methods list, and it is not in the "Add a payment
method" popover. Merchants who do not use PayPal want to remove it from the list
the same way they remove other gateways, and add it again later if they need it.

## What Changes

- The Payment methods list shows the delete button on the PayPal row.
- Removing PayPal does not delete code. It adds `paypal` to a new
  `removed_providers` list in the `payment` settings option. A removed bundled
  provider is not registered: it is not in the list, not at checkout, and its
  webhooks and refunds do not resolve until it is added again (the same result as
  a deleted gateway plugin).
- PayPal's own settings option is not changed by removal. Adding PayPal again
  restores its credentials and its enabled state.
- `GET /online-payments/installable` also returns the bundled PayPal entry, with
  `is_installed` false when it is removed. The popover shows it with "Add" or
  "Added" like the catalog gateways.
- `POST /online-payments/install` with `id: "paypal"` takes PayPal out of
  `removed_providers`. Nothing is downloaded.
- `DELETE /online-payments/paypal` now succeeds (it returned 400 before).
- The remove confirmation for online gateways uses one generic text that does not
  mention plugins.
- The Payment methods card shows an empty state when no method is listed: no
  method was ever added, or all methods were removed or deleted.
- When the catalog server cannot be reached, the popover keeps its current error
  state (PayPal is not shown on its own).
- Existing stores have no `removed_providers` key, so PayPal stays listed. Fresh
  stores also list PayPal by default.

## Capabilities

### New Capabilities

_None._

### Modified Capabilities

- `payment-providers`: bundled providers are registered unless the merchant
  removed them; DELETE and install of a bundled online provider hide and restore
  it instead of touching plugins.
- `payment-gateway-catalog`: the installable list also contains the bundled
  gateways, and install of a bundled gateway re-adds it without a download.
- `payment-methods-list`: the PayPal row shows the delete button; the online
  remove confirmation uses a generic text; the card shows an empty state when
  the list has no rows.

## Impact

- PHP: `app/Payment/PaymentManager.php`, `app/Services/OnlinePaymentService.php`.
- React: `features/settings/payment/components/list/sortable-payment-method.tsx`
  (drop `UNDELETABLE_METHOD_IDS`), `features/settings/payment/components/list/payment-methods.tsx`
  (confirmation text).
- Stored data: new optional `removed_providers` key in the `payment` option. No
  migration. Approved during the grilling step.
- REST: no new routes and no removed fields. `DELETE` and `install` accept
  `paypal` where they rejected it before.
- Docs: `docs/payments.md`, `docs/payment-gateways.md`,
  `docs/ecommerce/online-payments/*.yml`.
