# Changelog

## 1.0.2

- Added: A refund that is made in the Amazon Seller Central is recorded on the order.
- Changed: A refund that Amazon Pay refuses is now kept with the status "failed".
- Fixed: A refund that Amazon Pay completes after it was cancelled or failed in the store now becomes completed.
- Fixed: A refund can be tried again after a failed refund, and is not paid twice.
- Fixed: A completed refund that Amazon Pay later reports as failed now becomes failed. The order status and the stock change back.
- Requires Kirki eCommerce 1.1.1.
- A late payment message no longer changes an order that is partially or fully refunded.

## 1.0.1

- Renamed the plugin slug to kirki-ecommerce-amazon-pay. Kirki eCommerce moves an installed kirki-amazon-pay plugin to the new slug.

## 1.0.0

- First release.
