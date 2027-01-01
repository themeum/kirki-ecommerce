# Changelog

## 1.0.1

- Changed: A refund that Braintree refuses is now kept with the status "failed".
- Fixed: A refund that Braintree completes after it was cancelled or failed in the store now becomes completed.
- Fixed: A refund can be tried again after a failed refund, and is not paid twice.
- Requires Kirki eCommerce 1.1.1.
- A late payment message no longer changes an order that is partially or fully refunded.

## 1.0.0

- First release.
