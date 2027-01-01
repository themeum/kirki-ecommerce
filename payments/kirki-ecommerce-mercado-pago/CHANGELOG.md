# Changelog

## 1.0.1

- Added: A refund that is made in the Mercado Pago dashboard is recorded on the order.
- Changed: A refund that Mercado Pago refuses is now kept with the status "failed".
- Fixed: A refund that Mercado Pago completes after it was cancelled or failed in the store now becomes completed.
- Fixed: A refund can be tried again after a failed refund, and is not paid twice.
- Fixed: A completed refund that Mercado Pago later reports as failed now becomes failed. The order status and the stock change back.
- Requires Kirki eCommerce 1.1.1.
- A late payment message no longer changes an order that is partially or fully refunded.

## 1.0.0

- First release.
