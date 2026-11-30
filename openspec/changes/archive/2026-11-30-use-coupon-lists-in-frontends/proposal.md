## Why

The cart, calculation and order payloads now send `applied_coupons` and `order_targeted_coupons` next to `coupons`. The backend also attaches automatic coupons to a new manual order and accepts `excluded_coupon_codes`. The admin app and the storefront still read only `coupons`. So the admin cannot see or remove an automatic coupon on a new order, and the storefront mixes typed codes, automatic coupons and product coupons in one list.

## What Changes

- Admin order create: the discount editor shows every coupon of the latest calculation, typed and automatic. Removing an automatic coupon adds its code to `excluded_coupon_codes`, which the form sends in the calculation and create requests.
- Admin order create: the discount editor search lists coupons of every method. Selecting an excluded automatic coupon removes its exclusion. An automatic coupon that the next calculation does not apply is shown as rejected.
- Admin order edit: no change. Stored coupons stay in `coupon_codes`. `excluded_coupon_codes` is not sent.
- Admin schemas: read `method`, `applied_coupons` and `order_targeted_coupons` from the order and calculation payloads.
- Storefront checkout coupon form: lists `applied_coupons` only. The shopper removes only typed codes.
- Storefront checkout summary, account order details and the order email: one "Discount" row for each order-targeted coupon, with that coupon's amount. Free-shipping coupons are not shown as Discount rows; the Shipping row shows them.
- Storefront checkout: the Discount rows show even when the cart has only automatic coupons.
- Money fields: the admin discount editor shows `base_*` amounts. The checkout shows `display_*` amounts, and the account order details and order emails show `invoiced_*` amounts (the same customer-currency figure after the order exists). The shared email partial keeps `invoiced_*` in the admin emails too.
- Spec correction: `automatic-coupon-application` still says manual orders get no automatic coupons. The backend changed that in the previous change. This change updates the spec to match.

## Capabilities

### New Capabilities

- `admin-order-coupon-editor`: how the admin discount editor lists, removes, excludes and restores coupons when an admin creates or edits a manual order.
- `storefront-coupon-display`: which coupon list each storefront surface uses (checkout coupon form, checkout summary, account order details, order email), and the per-coupon Discount rows.

### Modified Capabilities

- `automatic-coupon-application`: "Automatic coupons are not attached to manual orders" is replaced. A new manual order gets valid automatic coupons, except the codes in `excluded_coupon_codes`. Order edit still does not attach them.

## Impact

- Admin app (`resources/app/features/orders/`): `schemas/catalog/order.ts`, `schemas/forms/order-form.ts` (+ payload test), `contexts/order-edit-context.tsx`, `components/order-form/payment/discount-popover.tsx`, related tests.
- Storefront script: `resources/site/ts/types.ts`, `resources/site/ts/components/checkout.ts` (+ `checkout.test.ts`).
- Views (overridable templates): `resources/views/site/checkout/parts/coupon-form.php`, `resources/views/site/checkout/parts/order-summary.php`, `resources/views/site/account/orders/details.php`, `resources/views/emails/parts/order/order-summary.php`.
- Docs: `docs/coupons.md` (where each list is used).
- REST API: no change. The frontends read fields that already exist and send `excluded_coupon_codes`, which the create and calculation requests already accept.
- Backward compatibility: `coupons` stays in every payload, so theme overrides of the changed views keep working. The markup of the Discount rows changes.
