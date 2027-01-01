# Changelog

## 1.0.3

- Changed: A refund that bKash refuses is now kept with the status "failed".
- Fixed: A refund that bKash completed stayed pending.
- Fixed: A failed refund no longer affects the check of the next refund with the same amount.
- Requires Kirki eCommerce 1.1.1.
- A late payment message no longer changes an order that is partially or fully refunded.

## 1.0.2

- The payment method settings no longer show a webhook URL, because bKash needs no webhook setup.

## 1.0.1

- Renamed the plugin slug to kirki-ecommerce-bkash. Kirki eCommerce moves an installed kirki-bkash plugin to the new slug.

## 1.0.0

- First release.
