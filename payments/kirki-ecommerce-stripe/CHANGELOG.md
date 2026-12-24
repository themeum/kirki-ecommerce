# Changelog

## 1.0.2

- Added: Cancel a refund that waits for the bank details of the customer.
- Added: The webhook now listens to `refund.updated` and `refund.failed`. To add these events to an existing webhook, clear the webhook secret in the Stripe settings and save.
- Fixed: Only one refund of a payment was confirmed when the payment had many refunds.
- Fixed: A failed or cancelled refund stayed pending.

## 1.0.1

- Renamed the plugin slug to kirki-ecommerce-stripe. Kirki eCommerce moves an installed kirki-stripe plugin to the new slug.

## 1.0.0

- First release.
