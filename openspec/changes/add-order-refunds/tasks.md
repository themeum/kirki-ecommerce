# Tasks

Run PHP tests with `composer test:unit` and `composer test:integration`, and lint with `composer phpcs:wporg`. Run `npm` commands in `resources/app/`.

## 1. Data model

- [x] 1.1 Add `CreateRefundItemsTable` (design decision 1) and list it under `// Since v1.1.1` in `config/migrations.php`. Verify: an integration test creates the table and deletes entries with their refund, and `MoneyColumnStorageTest` covers `refund_items.invoiced_amount`
- [x] 1.2 Add `RefundItemType` constants, the `RefundItem` model, and the relations `Refund::items()` and `OrderItem::refund_items()`. Verify: the test from 1.1 reads entries through both relations
- [x] 1.3 Add `Order::has_reserved_stock()` and use it in `DeleteOrderAction` in place of the inline rule. Verify: a unit test covers imported, cancelled, returned, refunded, delivered-paid, delivered-unpaid, shipped and unfulfilled orders, and the existing delete tests pass
- [x] 1.4 Verify: `composer test:unit`, `composer test:integration`, then `npm run typecheck && npm test`

## 2. Refund arithmetic and the read endpoint

- [x] 2.1 Add `RefundService` with the summary, the refundable quantities and amounts, the cap and the full-refund check (design decision 2). Verify: unit tests cover 116.71 over two units, tax and discounts, the cap with an exact sum, shipping included once, free shipping, a refund without entries, and an order that is only shipping
- [x] 2.2 Add `PaymentProvider::supports_refund()` and `cancel_refund()` (design decision 4). Verify: a unit test covers a provider that overrides `refund()`, one that does not, and the base cancel error
- [x] 2.3 Add `GET /orders/{order_id}/refundable` with its resource. Verify: integration tests cover the values with completed and pending refunds, an offline order, an unknown order, and access without permission in `AdminApiAccessTest`
- [x] 2.4 Verify: `composer test:unit`, `composer test:integration`, then `npm run typecheck && npm test`

## 3. Request a refund

- [x] 3.1 Extend `RefundCreateRequest` and `CreateRefundPayloadDTO` with `items`, `include_shipping` and `should_restock`, refuse mixed or empty requests, and convert the amount in the order currency. Verify: integration tests cover each refused body, the current `invoiced_amount` body, and an order in a currency without decimals
- [x] 3.2 Rewrite `CreateRefundAction` on `RefundService`: new eligibility, entries, cap, gateway call only when supported, `is_refund_initiated`, and no status change. Keep the lock and the gateway call in the transaction. Verify: integration tests cover the create scenarios of `order-refunds`, a refused gateway call that leaves no refund, and an unchanged stock
- [x] 3.3 Change `PerformOrderAction::guard()`: no block on `is_refund_initiated`, and a 422 for a status that is not in the matrix. Verify: tests ship a partially refunded order, run an action on an imported order with a partial refund, and get 422 on a refunded order
- [x] 3.4 Update `ConcurrencySafetyTest::refundable_minor()` and `bin/concurrency-stress.php` to the total with shipping, and add the two new scenarios of `refund-amount-atomicity`. Verify: `ConcurrencySafetyTest` passes
- [x] 3.5 Verify: `composer test:unit`, `composer test:integration`, then `npm run typecheck && npm test`

## 4. Complete and cancel

- [x] 4.1 Make `release_all_reserved_stock()`, `confirm_all_reserved_stock()` and `DeleteOrderAction` use the held units (design decision 6). Verify: tests cancel, deliver and delete an order after a partial restock while another order reserves the same variant, whose reservation does not change
- [x] 4.2 Add the restock of refund entries and the end of the reservation on a full refund to `InventoryService`. Verify: tests cover each row of the stock table, untracked and deleted variants, and both closing scenarios
- [x] 4.3 Rewrite `UpdateRefundAction` as the one settlement: lock, read again, update, complete or remove. Make `OrderService::mark_refund_as_completed()` leave the fulfillment status alone, and skip refunded orders in `find_open_order()`. Verify: tests cover the full-refund limit with and without shipping, the unchanged fulfillment status, a repeated completion, a gateway cancel, and a call with the payload shape that the add-ons send
- [x] 4.4 Rewrite `DeleteRefundAction` as the merchant's cancel through the gateway. Verify: tests cover a manual refund, an accepted and a refused gateway cancel, a gateway without cancel support, a missing provider with and without a reference, a completed refund, and a completion during the cancel
- [x] 4.5 Add `PATCH /orders/{order_id}/refunds/{id}/action` with its request, and send `PUT` with status `cancelled` through `DeleteRefundAction`. Verify: integration tests cover both actions, an unknown action, a refund of another order, and access without permission
- [x] 4.6 Add the `refund-updated` activity, the restocked quantity on completion, the "cancelled" wording, and the current user as actor. Add the type to `ActivityTypeSchema`. Verify: tests cover each refund scenario of `order-activity-log`, and a customer timeline without refund activities
- [x] 4.7 Verify: `composer test:unit`, `composer test:integration`, then `npm run typecheck && npm test`

## 5. Order response and list

- [x] 5.1 Add refund `items` and `refund_summary` to the admin `OrderResource`, and load the entries with the order. Verify: tests cover a partial refund, a full refund, an imported refund without entries, and an unchanged customer resource
- [x] 5.2 Update `RefundSchema` and the order schema in `resources/app/features/orders/schemas/catalog/order.ts`. Verify: `order.test.ts` parses an order with and without the new fields
- [x] 5.3 Change the "Refund requested" filter in `Order::scope_apply_status_filter()`. Verify: `RefundApiTest` covers a pending refund and a completed refund
- [x] 5.4 Verify: `composer test:unit`, `composer test:integration`, then `npm run typecheck && npm test`

## 6. Gateways

- [x] 6.1 Stripe: store the refund reference in `refund()`, add `cancel_refund()`, and make the webhook settle every refund of the charge, with `failed` and `canceled` as cancelled. Update its version and changelog. Listen to `refund.updated` and `refund.failed`, because Stripe reports a later result only there. Verify: integration tests cover two refunds on one charge, a failed refund, and an accepted and a refused cancel
- [x] 6.2 Billplz: return `false` from `supports_refund()`. Update its version and changelog. Update `docs/billplz.md` and the Billplz spec. Verify: a unit test, and an integration test that records a pending refund on a Billplz order
- [x] 6.3 Update `.claude/skills/payment-gateway` (`architecture.md` with gap 2, `lifecycle.md` section 8, `definition-of-done.md`) and `docs/payment-gateways.md` with the two new methods. Verify: no text still says that a missing `refund()` looks successful
- [x] 6.4 Verify: `composer test:unit`, `composer test:integration`, then `npm run typecheck && npm test`

## 7. Documentation

- [x] 7.1 Write `docs/refunds.md` in the structure of `docs/emails.md`: quick start, what can be refunded, amounts and cap, life cycle, stock, API, gateways, and "Where this differs from WooCommerce". Verify: each request example gives the documented response on a test order
- [x] 7.2 Update `docs/order-data-and-calculations.md` (sections 6 and 8, and gap G8) and `docs/concurrency.md`, and the API collection in `docs/ecommerce/orders/` (new `get-refundable.yml` and `refund-action.yml`, updated `create-refund.yml`). Verify: no text still says that shipping cannot be refunded or that a refund blocks order actions
- [x] 7.3 Verify: `composer phpcs:wporg`, `openspec validate add-order-refunds --strict`, then `npm run typecheck && npm test`

## 8. Revision: DTO flow, two currencies and reasons

This group replaces the parts of groups 1 to 7 that name `invoiced_amount` as an input, the `PUT` and `DELETE` routes, or the entry builders in `RefundService`.

- [x] 8.1 Add `base_amount` to `CreateRefundItemsTable`. Add a new migration for `refunds.base_amount` and `refunds.reason_type` that fills `base_amount` of existing refunds, and list it under `// Since v1.1.1`. Update both models and `RefundSeeder`. Verify: an integration test fills an old refund on a foreign currency order, on an imported JPY order in a USD store, and on an order with a total of 0, a second run changes nothing, and `MoneyColumnStorageTest` covers both columns
- [x] 8.2 Give `RefundService` its totals, item amounts and shipping in both currencies, and make the full-refund check use the base currency (design decision 2). Verify: `RefundServiceTest` covers both currencies, and item amounts that add up to both item totals
- [x] 8.3 Add `CreateRefundDTO`, `CreateRefundItemDTO` and `RefundService::create_refund()`, which saves the refund and its items. Move the entry builders to `CreateRefundAction`, convert the custom amount there with the order's `base_currency_code` and `exchange_rate`. Verify: integration tests cover USD to EUR, USD to JPY, a changed current rate, a changed store base currency, several refunds that end at exactly both totals, and the invoiced amount that the gateway receives
- [x] 8.4 Add `RefundReasonType`. Change `RefundCreateRequest` to `base_amount`, `reason_type` and `reason`, without an order query, and update `CreateRefundPayloadDTO`. Verify: integration tests cover each reason scenario of `order-refunds` and each refused body
- [x] 8.5 Remove the `PUT` and `DELETE` refund routes, `RefundUpdateRequest`, `update_refund()` and `delete_refund()` of `OrderController`, and their tests. Keep `OrderManager::get_refund()` and `update_refund()`. Verify: `AdminApiAccessTest` and `RefundApiTest` pass, and no code refers to the removed class
- [x] 8.6 Add `base_*_money_object` fields and `reason_type` to `RefundableResource` and the admin `OrderResource`, and to the schemas in `resources/app/features/orders/schemas/catalog/order.ts`. Verify: `RefundApiTest` and `order.test.ts` cover the new fields, and the customer resource does not change
- [x] 8.7 Make `DashboardService` and `AnalyticsQueryService` sum `refunds.base_amount`, and make the WooCommerce import write it. Verify: `DashboardApiTest`, the analytics tests and the import tests pass, with a refund on a foreign currency order and an imported JPY refund in a USD store
- [x] 8.8 Update `ConcurrencySafetyTest` and `bin/concurrency-stress.php` to `base_amount`. Verify: `ConcurrencySafetyTest` passes
- [x] 8.9 Update `docs/refunds.md`, `docs/order-data-and-calculations.md`, `docs/concurrency.md`, `create-refund.yml`, `get-refundable.yml` and `refund-action.yml`, and delete `update-refund.yml` and `delete-refund.yml`. Check `.claude/skills/payment-gateway` for the removed routes. Verify: no doc names a removed route or `invoiced_amount` as an input
- [x] 8.10 Verify: `composer test:unit`, `composer test:integration`, `composer phpcs:wporg`, `openspec validate add-order-refunds --strict`, then `npm run typecheck && npm test`
- [x] 8.11 Record both amounts with their currencies in payment-completed and refund activities, and show the base amount, with a fallback to the released `amount` key. Verify: `RefundApiTest` and `OrderPaymentMetadataTest` cover a EUR order in a USD store and an old entry

## 9. Revision: statuses, queued gateway call and dashboard refunds

This group replaces the parts of groups 3, 4 and 6 that remove a cancelled refund, call the gateway in the request, or refuse a cancel. It does not change the order statuses, `PerformOrderAction::guard()` or the list filters.

- [x] 9.1 Add `RefundStatus::FAILED`. Make `UpdateRefundAction` follow the status table of design decision 3, keep cancelled and failed refunds, and give it a settlement method without a transaction. Keep `is_refund_initiated` correct. Verify: tests cover each cell of the table, the refundable amount and quantities after a cancel and a failure, and a late success with restock
- [x] 9.2 Add the `refund-failed` activity, the reason and warning in the cancel activity, and the type in `ActivityTypeSchema`. Verify: tests cover the new scenarios of `order-activity-log`
- [x] 9.3 Add `SendRefundToGatewayJob` with `$tries = 1`, and dispatch it from `CreateRefundAction` in the transaction that saves the refund. Verify: tests cover each gateway answer, a refund cancelled before the job, an order without gateway support that queues no job, and `ConcurrencySafetyTest` passes
- [x] 9.4 Rename `DeleteRefundAction` to `CancelRefundAction` with the rules of design decision 3, and let the merchant complete only a pending refund. Verify: tests cover an accepted, a refused and an unsupported gateway cancel, a missing provider, each status that cannot be cancelled or completed, and a completion during the cancel
- [x] 9.5 Add `OrderManager::record_gateway_refund()` (design decision 9). Verify: tests cover a partial and a full dashboard refund, a repeated call, a known reference, a failed refund without a reference, an amount above the rest, nothing left, and an order in another currency
- [x] 9.6 PayPal: add the idempotency key, store the refund ID, and handle failed and dashboard refunds. Check the webhook event names in the PayPal docs and update the event list in the settings text. Verify: tests cover each case and a repeated webhook
- [x] 9.7 bKash: return `'completed'` from `refund()`, and leave failed refunds out of `count_earlier_refunds()`. Verify: tests cover both
- [x] 9.8 Leave failed refunds out of the refund key or reference in Afterpay, Clearpay, Amazon Pay, Braintree, Mercado Pago, SSLCommerz, Revolut, Xendit and PayTabs. Verify: a test per add-on gets the same key for a second try after a failed refund
- [x] 9.9 Stripe, Amazon Pay, Flutterwave, Revolut, Xendit and PayTabs: send `failed` for a failed refund, accept late results, and record dashboard refunds. Verify: a test per add-on covers a failed refund, a late success and a dashboard refund
- [x] 9.10 Afterpay, Clearpay, Braintree, Mercado Pago and SSLCommerz: send `failed` for a failed refund, and let the refund check continue for a cancelled refund. For Braintree and Mercado Pago, check the provider docs for a refund webhook and record dashboard refunds if there is one. Verify: a test per add-on covers a failed refund and a late success after a cancel
- [x] 9.11 Update the version and changelog of each changed add-on, and the docblocks that say "CreateRefundAction ignores the return value". Raise `Requires Kirki eCommerce` to 1.1.1 (approved by the owner)
- [x] 9.12 Add `failed` to `RefundSchema` in `order.ts`. Verify: `order.test.ts` parses each status
- [x] 9.13 Update `docs/refunds.md` (life cycle, gateways, dashboard refunds, troubleshooting, "Where this differs from WooCommerce"), `docs/payment-gateways.md`, `docs/concurrency.md`, `docs/order-data-and-calculations.md`, `.claude/skills/payment-gateway`, `create-refund.yml` and `refund-action.yml`. Verify: no text says that a cancelled refund is removed or that a refused refund leaves no record
- [x] 9.16 Calculate `is_refund_initiated` from the refunds, give `CancelRefundAction` a DTO with `is_merchant` in place of the extra argument, and replace the `refund-deleted` activity with `refund-cancelled` (removal approved by the owner). Verify: tests cover the list value and the cancel activity
- [x] 9.15 Let a gateway take back a completed refund: `failed` and `cancelled` results reverse the stock, the reservation and the order status. Stripe, Amazon Pay, Flutterwave, Revolut, Xendit, PayTabs and Mercado Pago send such a result to core. Verify: tests cover each fulfillment status with a custom amount, restock and no restock, one of two refunds, units that were sold again, a cancelled order, and a test per add-on
- [x] 9.14 Verify: `composer test:unit`, `composer test:integration`, `composer phpcs:wporg`, `openspec validate add-order-refunds --strict`, then `npm run typecheck && npm test`

## Workflow follow-up

- Release core before the gateway add-ons.
- Later decision: the order status of a partial refund, the guard for it, and the "Refund in progress" and "Refund declined" list filters.
- Follow-up changes: the admin refund screen, and the refund email.
