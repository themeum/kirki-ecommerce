# Changelog

## 1.0.1

- Added: A refund that is made in the Flutterwave dashboard is recorded on the order.
- Changed: A refund that Flutterwave refuses is now kept with the status "failed".
- Fixed: A refund that Flutterwave completes after it was cancelled or failed in the store now becomes completed.
- Fixed: A completed refund that Flutterwave later reports as failed now becomes failed. The order status and the stock change back.
- Requires Kirki eCommerce 1.1.1.
- A late payment message no longer changes an order that is partially or fully refunded.

## 1.0.0

- First release.
