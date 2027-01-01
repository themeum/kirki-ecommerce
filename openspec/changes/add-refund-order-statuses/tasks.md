# Tasks

Archive `add-order-refunds` before this change is archived. Run PHP tests with `bash kirki-ecommerce-test unit|integration`, and lint with `composer phpcs:wporg`, `phpcs:hooks` and `phpcs:docblocks`. Run `npm` commands in `resources/app/`.

## 1. Statuses and the state matrix

- [x] 1.1 Add `PaymentStatus::PARTIALLY_REFUNDED`, its label, and `get_paid_statuses()`. Add the 12 `OrderStatus` constants with labels. Verify: a unit test checks that each constant has a label
- [x] 1.2 Add the 12 entries to `order-state-matrix.json` (design decision 1). Verify: a unit test checks that each pair is unique, each target exists, each `partially_refunded_*` entry mirrors its paid entry, and each `refunded_*` entry has only `archive-order`
- [x] 1.3 Add the new values to `OrderStatusSchema` and `PaymentStatusSchema`, and correct the comment about refund statuses in `OrderStatus`. Verify: `order.test.ts` parses each new value
- [x] 1.4 Verify: unit and integration tests, lint, then `npm run typecheck && npm test`

## 2. Refunds set the statuses

- [x] 2.1 Add `RefundService::get_payment_status()`, and allow `partially_refunded` in `has_refundable_status()`. Verify: unit tests cover none, partial, full, shipping only, and pending refunds
- [x] 2.2 Add `OrderService::update_payment_status()`, use it in `settle()` and `unsettle()`, and make `mark_refund_as_completed()` write the order status of the pair (design decision 2). Verify: integration tests cover a partial and a full refund for each fulfillment status, an unpaid order, and a dashboard refund
- [x] 2.3 Cover refunds that are taken back. Verify: integration tests cover refunded to partially refunded, partially refunded to paid, and an order with the old status `refunded`, with their stock
- [x] 2.4 Refuse tracking actions on a refunded order in `PerformOrderAction::guard()`. Verify: integration tests ship, deliver and cancel a partially refunded order, archive a refunded order, and get 422 for shipping and tracking on a refunded order
- [x] 2.5 Update `docs/refunds.md` (quick start, life cycle, API, differences from WooCommerce) and the statuses in `docs/order-data-and-calculations.md`. Verify: no text says that a partial refund keeps the order paid
- [x] 2.6 Verify: unit and integration tests, lint, then `npm run typecheck && npm test`

## 3. Partially refunded counts as paid

- [x] 3.1 Update `Order::has_reserved_stock()`, `OrderManager::mark_as_delivered()` and the "Orders to ship" query. Verify: `OrderReservedStockTest`, a delivery test that checks the committed stock, and a Home attention test
- [x] 3.2 Update `DashboardService`, `AnalyticsQueryService`, `CustomerService` and `OrderService::count_prior_orders()`. Verify: tests show that a partial refund does not change Gross sales and Orders, and that `refunded_*` orders do not count as prior orders
- [x] 3.3 Update the storefront: `resolve_payment_next_step()`, `Utils::get_status_badge_class()` and `order-success.php`. Verify: a test shows that a partially refunded order starts no payment
- [x] 3.4 Update `OrderSeeder` to write the new statuses. Verify: seeded refunded orders have a pair from the matrix, and the seeder creates no returned orders — Checked with a script that runs the refund step for 20,000 orders. The full seeder was not run.
- [x] 3.5 Update `docs/home.md` and `docs/analytics.md`. Verify: their lists of counted statuses match `get_paid_statuses()`
- [x] 3.6 Verify: unit and integration tests, lint, then `npm run typecheck && npm test`

## 4. Protection from late gateway messages

- [x] 4.1 Add the guard to the three `mark_payment_as_*` methods (design decision 4), and update their docblocks. Verify: integration tests call each method on a partially refunded and a refunded order, and check the statuses, `paid_at`, the timeline and the emails
- [x] 4.2 Update the two `paid` checks in core PayPal. Verify: `PayPalWebhookTest` repeats the capture message after a partial refund
- [x] 4.3 Update the add-ons that require core 1.1.1: Afterpay, Amazon Pay, bKash, Braintree, Clearpay, Flutterwave, Mercado Pago, PayTabs, Revolut, SSLCommerz, Stripe, Xendit. Verify: their tests cover a payment message for a partially refunded order — `AddonPaidStatusTest` checks each add-on. Xendit and Mercado Pago also test a payment message. The Stripe checks are covered by the source check and by the core guard only.
- [x] 4.4 Update the other add-ons in the same way, and raise `Requires Kirki eCommerce` to 1.1.1 (design decision 5): Authorize.Net, Billplz, eWAY, Klarna, Mollie, PayFast, PayMongo, Paystack, PayU, QuickPay, Razorpay, Redsys, Square, 2Checkout. Verify: `AddonPaidStatusTest` checks the method and the requirement of each add-on, and existing tests pass
- [x] 4.5 Compare each changed add-on with `origin/main`, and raise the version only where that version is released. Verify: `node --test bin/test/*.test.js`
- [x] 4.6 Update `docs/payment-gateways.md` and `lifecycle.md` of the payment-gateway skill with the "payment received" rule and the dispute limit. Verify: both name `partially_refunded`
- [x] 4.7 Verify: unit and integration tests, lint, then `npm run typecheck && npm test`

## 5. Refund state in the list

- [x] 5.1 Add the `refund_state` accessor and return it from the admin list and detail resources. Verify: tests cover pending, failed, a successful second try and no refund, and the query count is the same for 1 and 10 orders
- [x] 5.2 Add `OrderListStatus::PARTIALLY_REFUNDED` (`partially-refunded`) and `REFUND_FAILED` (`refund-failed`) with their queries. Verify: integration tests cover each scenario of `order-list-filters`
- [x] 5.3 Leave the badges, filter options and labels of the admin app out (user decision). Verify: `resources/app` changes only the two status enums, their test, and the two options of task 6.3
- [x] 5.4 Document `refund_state` and the two filters in `docs/refunds.md`. Verify: the names match the API
- [x] 5.5 Verify: unit and integration tests, lint, `openspec validate add-refund-order-statuses --strict`, then `npm run typecheck && npm test`

## 6. Cleanup of the old refund order statuses

- [x] 6.1 Write `refunded_cancelled` for refunded orders in the WooCommerce `OrderMapper`, and update `docs/migration.md` if it names the status. Verify: `WooCommerceOrdersGroupTest` checks the new status
- [x] 6.2 Remove the five unused old `OrderStatus` constants and the two `OrderListStatus` values, and deprecate `OrderStatus::REFUNDED` and `PaymentStatus::REFUNDING` (design decision 8). Verify: no code or released add-on uses the removed names, and a test reads an order with the status `refunded`
- [x] 6.3 Remove the two options from the order list filter of the admin app. Verify: `OrderApiTest` checks that the API refuses both values
- [x] 6.4 Mark the old statuses as deprecated in `docs/order-data-and-calculations.md`. Verify: each one names its replacement
- [x] 6.5 Verify: unit and integration tests, lint, `openspec validate add-refund-order-statuses --strict`, then `npm run typecheck && npm test`

## 7. Customer amount spent

- [x] 7.1 Subtract completed refunds from the amount spent in `CustomerService` and `CustomerListResource`. Verify: tests cover a partial refund, other refund statuses, kept shipping, a refunded order without a refund record, and both sort directions
- [x] 7.2 Update `docs/refunds.md` and the user guide. Verify: the text matches the tests
