## Context

Both add-ons have the same code. `check_refund()` and `find_refund()` read `GET /v2/payments/{orderId}` and match the unfiltered `refunds` array by `refundId` or `requestId`. See proposal.md for the problem.

Facts from the provider docs (read 2026-12-29):

- `successfulRefundsOnly` (boolean, default false) is on Afterpay "Get Payment By Token" only. It is not on "Get Payment By Order ID".
- The refund object has no status field. Create Refund documents a 201 whose `refundedAt` is the time the refund was completed.
- The Clearpay v2 docs do not list the parameter. Clearpay uses the same API hosts and paths.

Every order that our checkout paid stores its token, because settlement requires it. An imported WooCommerce order has a transaction ID but no token.

## Goals / Non-Goals

**Goals:** never accept or complete a refund that the provider did not accept, where a filtered read is possible.

**Non-Goals:**

- A new local refund status for a failed refund. It stays pending, and the last check writes a warning, as now.
- A change to refunds that are already completed.
- A change to the payment (capture) checks.

## Decisions

1. **Read by token with the filter.** `get_payment_by_token()` gets an optional last parameter, `bool $successful_refunds_only = false`. Existing callers do not change. `get_payment()` stays.
2. **No fallback to the unfiltered list when the filtered read fails or does not hold the refund.** A fallback removes the protection. The check tries again, and the search returns no result.
3. **No stored token: the check reads by order ID; the search returns no result.** Without this, imported orders could never complete a refund. The check only sees a `refundId` from a 201 reply for these orders, so the risk is low. `find_refund()` gets an optional `string $token = ''` as its last parameter.
4. **Do not send the refund again after an unclear result.** It is idempotent, but the docs do not say what a repeat returns for a failed refund.
5. **Same change for Clearpay** although the parameter is not documented there. An API that does not know it is expected to ignore it, which gives the current behaviour.

## Risks / Trade-offs

- [Clearpay ignores the parameter] → no protection and no new failure. A sandbox test cannot prove the filter without a failed refund. Ask Clearpay.
- [Clearpay refuses the parameter] → every refund read fails. Sandbox test before release.
- [A token read stops working for old payments; refunds are possible for 120 days] → the refund stays pending with a warning. Sandbox test with an older payment, and ask Afterpay.
- [An accepted refund appears late in the filtered list] → the existing retry delays cover about 23 hours.

## Migration Plan

Release both add-ons as 1.0.2. No data change. To roll back, install 1.0.1.

## Open Questions

- Can a refund with a 201 reply later become pending or failed? The answer does not change this design.
