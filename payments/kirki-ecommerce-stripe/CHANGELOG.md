# Changelog

## 1.0.2

- Added: Cancel a refund that waits for the bank details of the customer.
- Added: The webhook now listens to `refund.updated` and `refund.failed`. To add these events to an existing webhook, clear the webhook secret in the Stripe settings and save.
- Added: A refund that is made in the Stripe dashboard is recorded on the order.
- Changed: A refund that Stripe refuses is now kept with the status "failed".
- Fixed: Only one refund of a payment was confirmed when the payment had many refunds.
- Fixed: A failed or cancelled refund stayed pending.
- Fixed: A completed refund that Stripe later reports as failed now becomes failed. The order status and the stock change back.
- Requires Kirki eCommerce 1.1.1.
- A late payment message no longer changes an order that is partially or fully refunded.

## 1.0.1

- Renamed the plugin slug to kirki-ecommerce-stripe. Kirki eCommerce moves an installed kirki-stripe plugin to the new slug.

## 1.0.0

- First release.
