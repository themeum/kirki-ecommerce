## Context

See proposal.md - Why. The backend part is done: `CartResource`, `OrderCalculationResource` and both `OrderResource` classes send `coupons`, `applied_coupons` and `order_targeted_coupons` (each entry has `method` and `discount_target`), and the order create and calculation requests accept `excluded_coupon_codes`.

Current frontend state:

```
admin discount-popover.tsx
  draft  <- form.coupon_codes (CouponListItem[], typed codes only)
  search <- useInfiniteCouponsQuery({ method: 'code' })
  apply  -> form.coupon_codes
order-edit-context.tsx
  edit:  coupon_codes <- order.coupons.map(toSelectedCoupon)   (toSelectedCoupon forces method 'code')
  calc:  rejected = coupon_codes - calculation.coupons

storefront checkout.ts
  appliedCoupons <- pricing.coupons            (coupon form + discount row + submit)
  discount       <- getOrderDiscountDisplay(pricing, appliedCoupons)   (null when list empty)
coupon-form.php   x-show="method === 'code'"   (workaround)
order-summary.php / details.php / email        one Discount row from the order-discount total
```

## Goals / Non-Goals

**Goals:**
- Each surface reads the list made for it; no frontend filters by `method` itself, except the free-shipping rule for Discount rows.
- Keep the edit flow as it is.

**Non-Goals:**
- No backend or REST change. No change to `payment-summary-card.tsx` (it keeps `coupons`).
- No change to `order-success.php` (it keeps its single Discount row).
- No change to per-item coupon badges.

## Decisions

### D1. Keep `excluded_coupon_codes` as a form field next to `coupon_codes`
Add `excluded_coupon_codes: z.array(z.string()).default([])` to `OrderFormShape`. Both transforms (`OrderFormSchema`, `OrderCalculationRequestSchema`) send it only when `order_id` is empty, else `[]`/omitted. Since the calculation request is derived from form values, a change to the field triggers a new calculation through the existing debounce path with no new wiring.
- Alternative: hold exclusions in context state outside the form. Rejected: it would need its own plumbing into the calculation request and the create payload, and a form reset would not clear it.

### D2. Popup list = typed codes + automatic coupons from the calculation
`order-edit-context` exposes `automaticCoupons`: the latest `calculation.coupons` entries with `method === 'automatic'` (create flow only; empty on edit). The popup builds its rows as `draft.coupon_codes` + `automaticCoupons` minus `draft.excluded_coupon_codes`, deduplicated by code. Rows are keyed by `code` (calculation coupons have no `id`).
The popup draft becomes `{ coupon_codes, excluded_coupon_codes }`. Apply writes both fields; Cancel drops both.
- Alternative: read `paymentSummary.coupons`. Rejected: on edit that is `order.coupons`, which already sit in `coupon_codes`, so rows would double.

### D3. One coupon mapper, keep the real method
Generalize `toSelectedCoupon` (`features/orders/lib/order-items.ts`) to accept an order coupon or a calculation coupon and copy `coupon.method ?? 'code'` instead of forcing `'code'`. It fills the `base_*` fields from the calculation coupon's `base_discount_amount_fixed_money_object` or `base_discount_amount_money_object`. The popup uses it for the automatic rows so `getCouponSubtitle` works unchanged, and the popup renders only `base_*` fields (D8).

### D4. Remove / restore rules in the popup
- Remove a row: if the code is in `draft.coupon_codes`, drop it there (create and edit). Else (automatic row, create only) add the code to `draft.excluded_coupon_codes`.
- Search drops `method: 'code'`. Selecting a coupon with `method === 'automatic'` on create: remove its code from `draft.excluded_coupon_codes` and do not add it to `coupon_codes`. On edit, keep today's behavior: add to `coupon_codes` (the update path validates it like any code).
- Search check mark: a coupon is "selected" when it is a row in the popup.

### D5. Rejected restored automatic coupons
Track `restoredAutomaticCodes` (codes removed from `excluded_coupon_codes` on the last Apply) in `order-edit-context`. In the existing calculation reconciliation effect, a restored code missing from `calculation.coupons` joins `rejectedCouponCodes`. It is not removed from any form field (it is not in one). Clear the set after the check.
- Alternative: no feedback. Rejected by the spec: the admin would see nothing happen.

### D6. Storefront: two lists in the Alpine component
In `checkout.ts`:
- `appliedCoupons` <- `pricing.applied_coupons ?? []` at every place it is set today (init, apply, remove, refresh).
- New `discountCoupons` <- `(pricing.order_targeted_coupons ?? []).filter(c => c.discount_type !== 'free-shipping')`, set in one helper `setCouponLists(pricing)` called from those same places.
- Remove `discount` and `getOrderDiscountDisplay`; the view checks `discountCoupons.length`.
- `coupon_codes` on submit stays `appliedCoupons.map(code)`.
`types.ts`: `CartCoupon.method`, `CartPricing.applied_coupons`, `CartPricing.order_targeted_coupons`.

### D7. PHP views: per-coupon rows with a shared filter
`details.php` and the email partial read `order_targeted_coupons` (`$pricing[...]` / `$order[...]`), drop free-shipping entries inline with `array_filter`, and print one row per coupon: label "Discount" + coupon title or code, amount `-invoiced_discount_amount_money_object->display`. The existing order Total row shows when the filtered list is not empty. `details.php` drops its `pricing.coupons` tag block. A shared PHP helper is not added: two call sites, one-line filter.

### D8. Money field per surface
Admin surfaces show `base_*`. Customer surfaces show the customer-currency figure: `display_*` before the order exists (cart) and `invoiced_*` after it. `display_*` and `invoiced_*` are the same figure under two names.

| Surface | Audience | Source | Field family |
|---|---|---|---|
| Admin discount popup (all rows, search) | admin | `CouponListItem` + calculation | `base_*` |
| Checkout summary | customer | `CartResource` | `display_*` |
| Account order details | customer | Site `OrderResource` | `invoiced_*` |
| Order email partial | customer and admin | admin `OrderResource` | `invoiced_*` |

- The email partial is shared by the customer emails and `AdminNewOrderMail` / `AdminPaymentFailedMail`. Every figure in it is `invoiced_*` today. The Discount rows also use `invoiced_*` in all emails, so they match the subtotal and total of the same email. This is a known exception to "admin shows `base_*`".
- `CouponListItem` has both `base_*` and `display_*`; the popup uses `base_*` because the calculation coupons have only `base_*`. In wp-admin both hold the same value.
- Rule for new cases: use the family the payload has; when a payload has two that fit, ask first.

### Correction during implementation: no separate "restored" draft list
The popup draft is only `{ selected, excludedCodes }`. Restoring an automatic coupon is removing its code from `excludedCodes`; the restored codes are the form's excluded codes minus the draft's, computed on Apply and passed to `trackRestoredAutomaticCodes`. An excluded coupon is not in the calculation, so `order-edit-context` remembers each automatic coupon that a calculation returned, and `automaticCoupons` also holds the remembered coupons whose codes are in `excluded_coupon_codes`. The popup hides them while the draft excludes them, so a coupon selected again in search shows its row at once, before Apply. The memory is in the context, not the popup, because the popup mounts in two branches of `payment-summary-card.tsx` and can lose its own state. In `order-edit-context`, a restored code is checked only after the debounced request stops excluding it, so a stale in-flight result cannot mark it rejected. A calculation coupon has no id, so `toSelectedCoupon` gives it id 0; rows are keyed by code.

## Risks / Trade-offs

- [Sum of rows differs from the order discount] → For a non-free-shipping order coupon, the coupon's amount has no shipping part (`order-coupon-attribution`), so the rows add up. A test in `checkout.test.ts` and a PHP integration test on the order payload check the sum.
- [Theme overrides of the changed views] → `coupons` stays in the payload, so old overrides render as before. The new markup only reaches stores that do not override.
- [Automatic coupon selected in search on edit] → On edit it goes into `coupon_codes`. The backend accepts a stored or valid code; an invalid one goes through the existing rejected-code path.
- [Calculation coupons lack `id`] → Rows are keyed by `code`, which is unique per coupon.

## Migration Plan

Frontend-only. No data migration. Rollback = revert the commit; the backend fields stay and are harmless.
