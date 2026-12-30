## Why

The refund API is complete (`add-order-refunds`), but the admin app has no screen for it. A merchant cannot refund an order. The reference is `Kirki-eCommerce-Refund-Spec.md` with the prototype `Kirki-Prototype-1.0.4.html`.

This is a frontend change. The backend is owned by the backend team and this change does not edit it.

## What Changes

- A **Refund** button in the Payment card of the order details page, and a refund window over the order: items form (default) and amount form.
- The refund window matches the layout and behavior of the prototype, with the app's components, font and colors.
- The admin sees **base currency** amounts on all refund screens. Invoiced amounts are for the customer dashboard.
- The app calculates the total that the window shows, from the refundable data.
- A refund list in the Payment card, with **Mark as refunded** and **Cancel refund** on pending refunds. Each asks for confirmation.
- Every new refund stays pending, also for an offline payment. The merchant marks an offline refund as refunded after the money is paid, or cancels it.
- **Cancel order** on an order with money left opens a dialog that can also refund that money.
- "Refund processing" (offline: "Refund pending") and "Partially refunded" badges, and refund states in the status box, on the order details page.

Not in this change (each needs more backend work): failed refunds (red block, Try again, Paid back another way, "Refund failed" badge and filter, Home card), the Order Refunded email, refund badges in the orders list, the Move to trash dialog, returns.

## Capabilities

### New Capabilities
- `admin-order-refunds`: How a merchant starts, follows, completes and cancels a refund in the admin app.

### Modified Capabilities

None.

## Impact

- **Backend:** no change. The app uses `GET /orders/{order_id}/refundable`, `POST /orders/{order_id}/refunds` and `PATCH /orders/{order_id}/refunds/{id}/action`.
- **Admin app:** `features/orders` (services, schemas, pages, components), `config/endpoints.ts`, the currency formatter hook.
- **Database:** no change.
- **Docs:** `docs/refunds.md` (only the line that says there is no admin screen).
