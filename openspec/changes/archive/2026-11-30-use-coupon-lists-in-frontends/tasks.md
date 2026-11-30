## 1. Admin schemas and form field

- [x] 1.1 In `resources/app/features/orders/schemas/catalog/order.ts`, add `method` (coupon method schema, nullish) to `OrderCouponSchema` and `OrderCalculationCouponSchema`; add `applied_coupons` and `order_targeted_coupons` (`.default([])`) to the order and calculation payload schemas. Update `features/orders/tests/schemas/catalog/order.test.ts` for the new fields.
- [x] 1.2 In `resources/app/features/orders/schemas/forms/order-form.ts`, add `excluded_coupon_codes: z.array(z.string()).default([])` to `OrderFormShape`. Send it from `OrderFormSchema` and `OrderCalculationRequestSchema` only when `order_id` is empty (design D1). Update `features/orders/tests/schemas/forms/order-form.test.ts`: create payload holds the codes; edit payload and edit calculation request hold none.
- [x] 1.3 In `resources/app/features/orders/lib/order-items.ts`, make `toSelectedCoupon` accept an order coupon or a calculation coupon and copy `method ?? 'code'` (design D3). Update `features/orders/tests/lib/order-items.test.ts`. (A calculation coupon has no id, so its row gets id 0; rows are keyed by code.)
- [x] 1.4 Verify: `npm run typecheck && npm test` in `resources/app/`.

## 2. Admin order-edit context

- [x] 2.1 In `resources/app/features/orders/contexts/order-edit-context.tsx`, expose `automaticCoupons` (latest `calculation.coupons` with `method === 'automatic'`, mapped with `toSelectedCoupon`; empty when editing an existing order) (design D2).
- [x] 2.2 Add `restoredAutomaticCodes` tracking and, in the calculation reconciliation effect, add a restored code that is missing from `calculation.coupons` to `rejectedCouponCodes` (design D5). Make sure automatic codes in `calculation.coupons` are not treated as rejected `coupon_codes`. (A restored code is checked only once the debounced request no longer excludes it, so a stale in-flight result cannot reject it.)
- [x] 2.3 Update `features/orders/tests/hooks/use-order-edit.test.tsx`: automatic coupon is exposed on create and not on edit; excluded code is sent in the calculation request; restored but not applied automatic code is rejected.
- [x] 2.4 Verify: `npm run typecheck && npm test` in `resources/app/`.

## 3. Admin discount editor

- [x] 3.1 In `resources/app/features/orders/components/order-form/payment/discount-popover.tsx`, change the draft to `{ coupon_codes, excluded_coupon_codes }`; rows = draft codes + `automaticCoupons` minus draft excluded, deduplicated and keyed by code. Apply writes both form fields; Cancel drops the draft (design D2). Render every amount from `base_*` money objects only (design D8).
- [x] 3.2 Remove action: drop from draft `coupon_codes` when present; else add to draft `excluded_coupon_codes` (design D4).
- [x] 3.3 Search: drop `method: 'code'` from `useInfiniteCouponsQuery`. On create, selecting an automatic coupon removes its code from draft `excluded_coupon_codes` and reports it as restored on Apply; on edit, keep adding to `coupon_codes`. Check mark = coupon is a row (design D4). (Restored codes = form excluded codes minus draft excluded codes, computed on Apply. The restored row shows after the next calculation, not before Apply.)
- [x] 3.4 Add `features/orders/tests/components/discount-popover.test.tsx`: lists typed + automatic rows; removing automatic sets `excluded_coupon_codes`; selecting it in search restores it; Cancel changes nothing; on edit, removing a stored automatic coupon only changes `coupon_codes`. (File is at `features/orders/tests/components/order-form/discount-popover.test.tsx`, mirroring the source path.)
- [x] 3.5 Verify: `npm run typecheck && npm run lint && npm test` in `resources/app/`.
- [x] 3.6 Show a restored automatic coupon in the popup before Apply: in `order-edit-context.tsx`, remember each automatic coupon a calculation returns, and add the remembered coupons whose codes are in `excluded_coupon_codes` to `automaticCoupons`. Test it in `use-order-edit.test.tsx` and `discount-popover.test.tsx`.
- [x] 3.7 Verify: `npm run typecheck && npm run lint && npm test` in `resources/app/`.

## 4. Storefront checkout

- [x] 4.1 In `resources/site/ts/types.ts`, add `method` to `CartCoupon` and `applied_coupons`, `order_targeted_coupons` to `CartPricing`.
- [x] 4.2 In `resources/site/ts/components/checkout.ts`, add `setCouponLists(pricing)` that sets `appliedCoupons` from `applied_coupons` and `discountCoupons` from `order_targeted_coupons` without free-shipping coupons; call it everywhere `appliedCoupons` is set today. Remove `discount` and `getOrderDiscountDisplay` (design D6). `coupon_codes` on submit stays from `appliedCoupons`.
- [x] 4.3 In `resources/views/site/checkout/parts/coupon-form.php`, remove the `x-show="appliedCoupon.method === 'code'"` workaround.
- [x] 4.4 In `resources/views/site/checkout/parts/order-summary.php`, replace the single Discount row with an `x-for` over `discountCoupons` (label "Discount" + title or code, `'-' + display_discount_amount_money_object.display`). Show the order Total row when `discountCoupons.length > 0`. Use long-form Alpine attributes only.
- [x] 4.5 Update `resources/site/ts/components/checkout.test.ts`: automatic-only cart gives one discount coupon and no applied coupon; free-shipping coupon is left out; sum of discount coupon amounts equals `display_order_discount_money_object`; submit sends only applied codes.
- [x] 4.6 Verify: `npm run typecheck && npm test` in `resources/site/`, then `npm run typecheck && npm test` in `resources/app/`.

## 5. Account order details and order email

- [x] 5.1 In `resources/views/site/account/orders/details.php`, remove the `pricing.coupons` tag block and replace the single Discount row with one row per `pricing.order_targeted_coupons` entry that is not free shipping (amount `invoiced_discount_amount_money_object`, escaped). Show the Total row when that list is not empty (design D7).
- [x] 5.2 In `resources/views/emails/parts/order/order-summary.php`, do the same with `$order['order_targeted_coupons']`, amount `invoiced_discount_amount_money_object` (not `base_*`) for every email, admin emails included (design D8). Keep the markup email-client safe (tables/inline styles as the partial already does).
- [x] 5.3 Add or extend a PHP integration test (for example `tests/Integration/OrderApiTest.php`) that checks the order payload's non-free-shipping `order_targeted_coupons` amounts add up to `invoiced_order_discount_money_object`, and that a rendered order email shows one Discount row per such coupon. Include an order in a non-base currency and check that the customer email and the admin new-order email show the invoiced amount, not the base amount. (New file `tests/Integration/OrderDiscountRowsTest.php` with an in-memory order. Its currency code is the base code, but its invoiced amounts differ from its base amounts as a foreign-currency order's do, so the test catches a row that reads `base_*`. No second currency is seeded.)
- [x] 5.4 Run `composer phpcs:wporg` and `composer phpcs:hooks` on the changed views.
- [x] 5.5 Verify: `bash kirki-ecommerce-test integration` (Docker), then `npm run typecheck && npm test` in `resources/app/`.

## 6. Docs and spec correction

- [x] 6.1 Update `docs/coupons.md`: which surface uses `coupons`, `applied_coupons` and `order_targeted_coupons`; free-shipping coupons are not shown as Discount rows; the admin removes an automatic coupon from a new order through the discount editor.
- [x] 6.2 Verify: `openspec validate use-coupon-lists-in-frontends --strict`, then `npm run typecheck && npm test` in `resources/app/`. (Only `docs/coupons.md` changed after the last admin run, which passed typecheck and 2474 tests.)
