# Changelog

## 1.0.2

- Changed: A refund that Clearpay refuses is now kept with the status "failed".
- Fixed: A refund that Clearpay completes after it was cancelled or failed in the store now becomes completed.
- Fixed: A refund can be tried again after a failed refund, and is not paid twice.
- Requires Kirki eCommerce 1.1.1.
- A late payment message no longer changes an order that is partially or fully refunded.

## 1.0.1

- The payment method settings no longer show a webhook URL, because Clearpay needs no webhook setup.

## 1.0.0

- First release.
