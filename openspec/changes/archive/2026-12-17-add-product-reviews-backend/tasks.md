# Tasks

Conventions for every task: PHP 7.4, `snake_case`, `protected` (no `private`), `static::`, a docblock with `@since 1.0.4` on every class and method, `defined('ABSPATH') || exit;`, `Sanitizer` for input, hooks only through `FilterHook`/`ActionHook`, and `themeum/framework` classes (`Request`, `Cache`, `Http`, `File`) before native WordPress or PHP calls. "Verify checks" means: `composer phpcs:wporg && composer phpcs:docblocks && composer phpcs:hooks`, the PHP test command named in the task, and `npm run typecheck && npm test` in `resources/app/` (no JavaScript changes are expected, so it must stay green).

## 1. Constants and settings

- [x] 1.1 Get the owner's approval for the two new stored settings keys (`review_permission`, `review_moderation`) before any code is written; record the answer here. (Approved by the owner during apply, with the defaults `verified_buyers` and `manual`.)
- [x] 1.2 Add `Constants/Review/ReviewStatus`, `ReviewPermission`, `ReviewModeration` and `ReviewBulkAction` (use `HasConstants`, `final`, constants only) and verify each exposes `join()` and its values.
- [x] 1.3 Add `review_permission` (default `verified_buyers`) and `review_moderation` (default `manual`) to the product settings defaults JSON in `resources/data/settings/`, and verify a store with a stored product option still reads the old values unchanged plus the new defaults.
- [x] 1.4 Add the validation rules and `Sanitizer::TEXT` filters for both keys to `SettingsUpdateRequest` and verify with an integration test that valid values save, an unknown value answers 422, and the existing review keys are unchanged.
- [x] 1.5 Start `docs/reviews.md` (table of contents, quick start, settings section) and verify the settings names and defaults match the code.
- [x] 1.6 Run the verify checks for this group.

## 2. Database and models

- [x] 2.1 Add `CreateReviewsTable` with the columns, the two unique keys, the four indexes and the three foreign keys from `design.md`, every key named by the `{type}_kecom_{table}_{columns}` scheme, and verify with a migration test that a fresh run creates the table and `down()` drops it.
- [x] 2.2 Add `CreateReviewRepliesTable` with its foreign keys and verify cascade delete from a review and `user_id` set to null when the admin is deleted.
- [x] 2.3 Register both migrations in `config/migrations.php` after `AddMethodToOrderCouponsTable` under a `// Since v1.0.4` comment, and verify the migrator runs them once on an upgrade and on a fresh install.
- [x] 2.4 Add the `Review` and `ReviewReply` models (`$fillable`, `$casts`, relations to product, user, order item, replies) and `Product::approved_reviews()`, and verify with a test that `with_count('approved_reviews')` and `with_avg('approved_reviews', 'rating')` return the right values and ignore `pending` and `spam` rows.
- [x] 2.5 Add a test that the unique keys refuse a second review for the same product and user, and for the same product and lower-cased email, at the database level.
- [x] 2.6 Add the database section of `docs/reviews.md` (columns, statuses, what is deleted with what) and verify it against the migrations.
- [x] 2.7 Run the verify checks for this group.

## 3. Eligibility

- [x] 3.1 Add `ReviewEligibilityService::check()` with the ordered rules from `design.md` and a result object, and verify with an integration test for every reason: `disabled`, `product_unavailable`, `login_required`, `purchase_required`, `already_reviewed`, and the allowed case for each permission value.
- [x] 3.2 Add `find_verified_order_item()` (delivered, payment not failed or refunded, user's customer, most recent delivery) and verify with tests for: delivered order, shipped-only order, refunded order, a merged guest order, a guest visitor, and two orders for one product.
- [x] 3.3 Add `reviewable_items()` and verify with tests for one-per-product, newest delivery, already reviewed products, unpublished products, and reviews switched off.
- [x] 3.4 Add the eligibility and reviewable-items sections of `docs/reviews.md` and verify the reason list matches the code.
- [x] 3.5 Run the verify checks for this group.

## 4. Review writes

- [x] 4.1 Add `ReviewService` with `create()`, `update()`, `delete()`, `change_status()`, and the first-status rule from `review_moderation`, plus `DevHookNames` entries and `ActionHook::fire()` calls for created, status changed and deleted; (Done with a small change: the service only talks to the database and the Actions fire the hooks, so a bulk action can fire them after commit. The service method is `set_status()`.) verify with tests that each event fires once with the right arguments.
- [x] 4.2 Add `CreateReviewAction` (checks eligibility, takes name and email from the account for a logged-in user, lower-cases the email, stores the verified flag and order item, runs in a transaction) and verify with tests for guest, logged-in and verified submits and for the 401, 403, 404, 409 and 422 cases.
- [ ] 4.3 Map a duplicate-key error from the database to the same 409 as the pre-check and verify with a test that simulates the second insert. (BLOCKED by a framework bug: `Connection::is_unique_constraint_error()` looks for "Integrity constraint violation: 1062" but wpdb reports "Duplicate entry ...", so a duplicate key is thrown as `QueryException`, never as `UniqueConstraintViolationException`. `ReviewService::create()` already catches `UniqueConstraintViolationException`, and `ReviewWriteTest::test_database_duplicate_is_mapped_to_409` is written and skipped. The database still refuses the duplicate, so data stays correct. Waiting for the owner to fix the framework; also affects `CreateOrderAction` and `RecalculateCartAction`.)
- [x] 4.4 Add `CreateOrderReviewsAction` (all or none, entry must be in that order and owned by the customer) and verify with tests for two valid entries, one invalid entry, a product not in the order, and another customer's order.
- [x] 4.5 Add `UpdateReviewAction` and `DeleteReviewAction` for the owner only (other users get 404), the return to `pending` under `manual` moderation, and verify with tests for both moderation values and for review-again after delete.
- [x] 4.6 Add the write rules section of `docs/reviews.md` (statuses, moderation, one per shopper, edit and delete) and verify it against the tests.
- [x] 4.7 Run the verify checks for this group.

## 5. Storefront API

- [x] 5.1 Add the request classes and DTOs for list, create, update and the order bulk (rules, sanitizer filters, 150, 20 to 1500 and 191 character limits, honeypot field) and verify with request tests for every limit.
- [x] 5.2 Add `ReviewResource`, `ReviewReplyResource` and `ReviewSummaryResource` (no author email, no admin identity, store name as the reply author) and verify with a test that serialized output has no email field and no admin data.
- [x] 5.3 Add `ReviewService::paginated_for_product()` and `summary()` with `sortable_columns()` for `created_at` and `rating`, filters for rating and verified, replies loaded with one query, page size default 10 and maximum 50, and verify with tests for the filters, the sort fallback, the breakdown numbers, and the query count for a page of reviews.
- [x] 5.4 Add `Api/Site/ReviewController` and the routes in `routes/api.php` (public list, eligibility, submit with `throttle`; account order bulk, reviewable items, edit, delete with `AuthMiddleware`; digit constraints on `{id}`) and verify with API tests for status codes, bodies and throttling.
- [x] 5.5 Verify the honeypot path stores nothing and returns a success-looking response, and the `is_enabled_reviews` off path returns empty data.
- [x] 5.6 Add the API section and the "Where this differs from WooCommerce" section to `docs/reviews.md` (no photos, no helpful votes, verified means delivered, one review per shopper, moderation default, rating always required) and verify every route and parameter in it exists.
- [x] 5.7 Run the verify checks for this group.

## 6. Ratings on product responses

- [x] 6.1 Load `approved_reviews` count and average in the storefront shop list query (the single product resource reads one summary query itself), only when `is_enabled_reviews` is on, and verify with a test that the number of queries does not grow with the page size.
- [x] 6.2 Add `review_count` and `rating_average` to the shop and single product resources as new fields and verify with a test that every pre-existing field keeps its name and value, and that reviews off gives 0 and null with no review query.
- [x] 6.3 Add the product response fields to `docs/reviews.md` and verify the field names.
- [x] 6.4 Run the verify checks for this group.

## 7. Admin management API

- [x] 7.1 Add the admin request classes (list filters with the `status` value check, status change, bulk action) and `AdminReviewResource` (product and customer data, email visible, reply count) and verify with tests for a bad status value, a bad action and an empty ID list.
- [x] 7.2 Add the admin list in `ReviewService` (status default excludes spam, rating and product filters, search over title, text, name and email, status `counts` independent of filters, sort fallback) and verify with tests for each filter, combined filters and the counts.
- [x] 7.3 Add `store_summary()` with `pending_count` and `needs_reply_count` and verify with tests that spam and pending rows are not rated, and that a reply lowers `needs_reply_count`.
- [x] 7.4 Add `ChangeReviewStatusAction`, `BulkReviewAction` (one transaction, unknown IDs ignored) and admin delete, and verify with tests for approve, spam, unapprove, delete, the status hook, and a failed bulk that changes nothing.
- [x] 7.5 Add `Api/ReviewController` and the admin routes under `AdminMiddleware` with `/reviews/summary` and `/reviews/bulk` registered before `/reviews/{id}`, and verify with API tests that a guest gets 401 and a customer gets 403 on every route.
- [x] 7.6 Add the admin section to `docs/reviews.md` and verify it against the routes.
- [x] 7.7 Add the `hidden` status and the `hide` bulk action (default list and `all` count include `hidden`, author edit keeps `hidden`) and verify with tests for the list, the counts and the bulk action.
- [x] 7.8 Move response shaping into resources (`AdminReviewListResource`, `AdminReviewSummaryResource`, `ReviewListResource`) so the controllers only call `Resource::make()`, and verify the response shapes do not change.
- [x] 7.9 Run the verify checks for this group.

## 8. Replies

- [x] 8.1 Add `ReviewReplyService`, the reply request class, and the admin routes to add, edit and delete a reply, with the created-reply hook, and verify with tests for 201, 422 on empty text, 404 on a missing review, and 403 or 401 for a non-admin.
- [x] 8.2 Show replies in the public list oldest first, with the store name as author and no admin data, only under `approved` reviews, and verify with tests including that the replies of a page load with one query.
- [x] 8.3 Verify cascade rules with tests: deleting a review deletes its replies, and deleting the admin keeps the reply.
- [x] 8.4 Add the replies section to `docs/reviews.md` and verify it against the routes and tests.
- [x] 8.5 Run the verify checks for this group.

## 9. Final integration

- [x] 9.1 Run the whole PHP suite (`composer test`) and verify it passes, including the existing tests.
- [x] 9.2 Run an end-to-end API test of the full flow: settings set, order delivered, eligibility, submit, moderation, approve, list, summary, reply, edit, delete; verify every status code and the numbers in each step.
- [x] 9.3 Re-read `docs/reviews.md` against the shipped routes, settings and statuses and fix every mismatch.
- [x] 9.4 Write the "Backward compatibility" note for the change: released surfaces touched (product settings option gains two keys, shop and product responses gain two fields, `Product` gains one relation, `DevHookNames` gains four constants) and how each stays compatible; no released migration was edited. (Written in the final answer of the apply session and in `design.md`, "Corrections during implementation". Added to the list: `ProductService::paginated()` gains an optional last parameter `$with_ratings = false`; `ProductResource` and `ShopProductResource` gain the two fields; the review routes are all new and the `/reviews/{id}` admin routes do not touch a released route.)
- [x] 9.5 Run the verify checks for the whole change.

## 10. Align list code with the other services

- [x] 10.1 Keep the admin list filters (status default without spam, rating, product, search), `apply_sorting()` and the rating tie-break inside `paginated()`; no `list_query()` helper, because it would have one caller. Verify the existing admin list tests still pass.
- [x] 10.2 Use `Pagination::LIMIT` and `$filters->limit ?? Pagination::LIMIT`, `$filters->page ?? 1` in `paginated_for_product()` and `paginated()`, remove the service clamp and the `DEFAULT_LIMIT`, `MAX_LIMIT` and `ADMIN_MAX_LIMIT` constants (and every use, such as the empty `Paginator` in the site controller), and verify with a search that no constant is left.
- [x] 10.3 Cap `limit` in the request validation: `max:50` in `ReviewListRequest` and `max:100` in `AdminReviewListRequest`, and verify with tests that a larger value answers 422 and that no `limit` gives the `Pagination::LIMIT` page size.
- [x] 10.4 Wrap the `paginated()` result in `ListPaginator::from($page, Review::query())`, update `AdminReviewListResource` and `docs/reviews.md` for the new `has_records` key, and verify the admin list response shape in a test.
- [x] 10.5 Remove the redundant `isset($this->sortable_columns()[...])` check in `paginated_for_product()` and verify the public rating sort tests still pass.
- [x] 10.6 Check whether `where_any(..., 'like', ...)` escapes `%` and `_` in the admin search; if it does not, report it (do not work around it in the plugin) and verify with a test of the current behaviour. (Result: `where_any()` does not escape `%` and `_`, so they act as LIKE wildcards. This is a framework gap and also affects the other lists. `test_search_does_not_escape_like_wildcards` records it; the owner decides on a framework fix.)
- [x] 10.7 Run the verify checks for this group (`composer test`, `composer phpcs:wporg`, `composer phpcs:hooks`).

- [x] 10.8 Rename the list methods to the project pattern: the admin list `admin_paginated()` becomes `paginated()` (as in the other services), and the public list `paginated()` becomes `paginated_for_product()` (as `paginated_for_order()`), and verify with a search that no old call is left and the review tests pass.
- [x] 10.9 Move the published-product lookup from `ReviewService::find_published_product()` to `ProductService::find_published_or_fail()` (a product rule, new public method, `@since 1.0.4`), call it from the site controller, remove the unused imports, and verify the 404 test for a missing or unpublished product still passes.
- [x] 10.10 Make the write methods of `ReviewService` follow the other services: `update(UpdateReviewDTO $dto)` (the DTO carries the review ID, set by the Action), `set_status(int $id, string $status)` and `delete(int $id)` find the review themselves; the Actions keep the owner check and the hook data. Verify with the review tests, including the failed bulk test.
- [x] 10.11 Pass the entries of `CreateOrderReviewsAction` as `CreateReviewDTO[]` (built with `CreateReviewDTO::from_list()` in the controller); the action sets `user_id` and `order_item_id` on each entry and never takes them from the request. Verify with the order review tests.
- [x] 10.12 Change `ReviewReplyService::create()` to take the review ID (`create(int $review_id, int $user_id, string $content)`), like `update()` and `delete()` in the same service; the Action still loads the review for the 404 and the hook. Verify with the reply tests.
- [x] 10.13 Split `CreateReviewAction` into `create()` (no hook) and `execute()` (create plus the created hook), remove `fire_created()` and the `$fire_hook` flag, and let `CreateOrderReviewsAction` call `create()` and fire `REVIEW_CREATED` itself after the commit. Verify with the write and order review tests, including that no hook fires on a rollback.

## 11. PR 504 review feedback

- [x] 11.1 Make a delivered order verify a buyer whatever its payment status, in `CreateOrderReviewsAction::is_delivered()` and `ReviewEligibilityService::delivered_orders_query()` (replaces the payment rule of 3.2), and verify with a refunded-order test on both paths.
- [x] 11.2 Rename the review lookups that throw to `*_or_fail` (`ReviewService::find_or_fail()`, `find_owned_or_fail()`, `find_with_replies_or_fail()`, `ReviewReplyService::find_or_fail()`), and verify with a search that no old call is left.

## Workflow follow-up

- Ask the owner to run `/opsx:apply` by hand; do not apply this change automatically.
- Archive the change after review, then run `/opsx:sync` for the five new specs.
