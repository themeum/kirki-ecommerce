# Changelog

## 1.0.3

- Changed: A refund that SSLCommerz refuses is now kept with the status "failed".
- Fixed: A refund that SSLCommerz completes after it was cancelled or failed in the store now becomes completed.
- Fixed: A refund can be tried again after a failed refund, and is not paid twice.
- Requires Kirki eCommerce 1.1.1.
- A late payment message no longer changes an order that is partially or fully refunded.

## 1.0.2

- The payment method settings no longer show a webhook URL, because SSLCommerz needs no webhook setup.

## 1.0.1

- Renamed the plugin slug to kirki-ecommerce-sslcommerz. Kirki eCommerce moves an installed kirki-sslcommerz plugin to the new slug.

## 1.0.0

- First release.
