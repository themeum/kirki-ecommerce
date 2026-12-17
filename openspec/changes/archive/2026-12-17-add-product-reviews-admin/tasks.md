## 1. Version tags

- [x] 1.1 Change `@since 1.0.4` to `@since 1.1.0` in every file that the review backend added or changed (find them with `git diff --name-only origin/dev...HEAD` and check that each tag is on review code, not on code that is on `origin/main`), and change the `// Since v1.0.4` comment above the review migrations in `config/migrations.php` to `// Since v1.1.0`. Do not edit any migration file. (Changed from 1.0.5 to 1.1.0 at the user's request.)
- [x] 1.2 Verify: `git grep -n "@since 1.0.4"` finds no review code; `npm run typecheck && npm test` in `resources/app/` passes.

## 2. Admin review API (5 routes)

- [x] 2.1 Change `ReviewReplyService` to `upsert(review_id, user_id, content)` (returns the reply and whether it was created) and `delete_for_review(review_id)` (404 when there is no reply). Keep the created-reply hook on create only. (No `Review::reply()` relation: see the correction in design.md decision 2. `CreateReviewReplyAction` became `SaveReviewReplyAction`.)
- [x] 2.2 Replace the three reply routes with `PUT /reviews/{id}/reply` (201 on create, 200 on update) and `DELETE /reviews/{id}/reply` in `routes/api.php` and `ReviewController`. Remove `CreateReviewReplyAction` if the upsert makes it unused.
- [x] 2.3 Remove `GET /reviews/{id}`, `PATCH /reviews/{id}/status`, `DELETE /reviews/{id}` with their controller methods, `ReviewStatusRequest`, `ChangeReviewStatusAction` and any service method that only they used. Keep `DeleteReviewAction` only if the storefront delete still uses it.
- [x] 2.4 Change `AdminReviewResource`: drop `reply_count` and `replies`, add `reply` and `order` (`{ id, order_number }` or null). Eager-load `product`, `reply` and `order_item.order` in `ReviewService::paginated()`.
- [x] 2.5 Add the `needs_reply` filter (`nullable|boolean`) to `AdminReviewListRequest` and `AdminReviewListFilterDTO`; in the query it adds `status = approved` and "has no reply". Change `store_summary()` so `needs_reply_count` counts approved reviews with no reply at any rating.
- [x] 2.6 Update `tests/Integration/ReviewAdminApiTest.php` and `ReviewReplyApiTest.php`: single-row publish, hide and delete through bulk; `needs_reply` filter and count at any rating; reply upsert 201 then 200; delete reply and 404 with no reply; row holds `reply` and `order`; removed routes answer 404. (Also scoped the counts in `test_bulk_status_actions` to its own review IDs: the bulk action's own transaction commits rows of earlier tests, which the old order hid. Removed the `ChangeReviewStatusAction` and admin-delete tests from `ReviewWriteTest`; the bulk tests cover them.)
- [x] 2.7 Verify: `bash kirki-ecommerce-test integration --filter=Review` passes; `npm run typecheck && npm test` in `resources/app/` passes.

## 3. Storefront review API (5 routes) and two permission values

- [x] 3.1 Remove `ReviewPermission::ANYONE`. Add one helper in `ReviewEligibilityService` that reads `review_permission` and returns `verified_buyers` for a missing or unknown value. A guest always gets `login_required`. Remove `requires_guest_fields` from the result and from `ReviewEligibilityResource`. Update the `review_permission` rule in `SettingsUpdateRequest` (it reads `ReviewPermission::join()`) and the default in the product settings defaults file if it lists `anyone`.
- [x] 3.2 Add `ReviewsCreateRequest` (rules of `OrderReviewsCreateRequest`, plus a closure rule on `reviews` that refuses a repeated `product_id`; the framework validator has no `distinct` rule) and `CreateReviewsAction` (eligibility per entry, verified order item per product, one transaction, created hook per review after commit). Remove `ReviewCreateRequest`, `OrderReviewsCreateRequest`, `CreateReviewAction`, `CreateOrderReviewsAction`, and the guest name and email code in the DTO and the service.
- [x] 3.3 Routes: add `POST /account/reviews` (account group, throttle 5 per minute, honeypot `website`); remove `POST /products/{id}/reviews`, `POST /account/orders/{id}/reviews` and `GET /products/{id}/reviews/eligibility` with their controller methods.
- [x] 3.4 `GET /products/{id}/reviews`: add `viewer` (the eligibility result for the current user, also when reviews are off) to `ReviewListResource` and remove `is_enabled_star_ratings` from it.
- [x] 3.5 Update `ReviewWriteTest`, `ReviewOrderReviewsTest` (renamed to `ReviewSubmitManyTest`), `ReviewStorefrontApiTest`, `ReviewEligibilityTest`, `ReviewSettingsApiTest`, `ReviewEndToEndTest` and `tests/Support/CreatesReviewFixtures.php`: one and many entries, all-or-nothing on 409 and 422, duplicate product 422, guest 401 under both permissions, `anyone` refused with 422 on save and read as `verified_buyers`, `viewer` block cases, honeypot and throttle.
- [x] 3.6 Verify: `bash kirki-ecommerce-test integration --filter=Review` and `--filter=Settings` pass; `npm run typecheck && npm test` in `resources/app/` passes.

## 4. Admin menu, route and feature scaffold

- [x] 4.1 Add `app/Menu/Reviews.php` (copy of `Coupons.php`, slug `kirki-ecommerce#/reviews`, title "Reviews") and list it after `Customers::class` in `config/menu.php`.
- [x] 4.2 Add `Reviews: defineRoute('/reviews')` to `config/route-config.ts`, the endpoints `REVIEWS`, `REVIEWS_SUMMARY`, `REVIEWS_BULK` and `REVIEW_REPLY(id)` to `config/endpoints.ts`, and `features/reviews/routes.tsx` (no `index.ts`: nothing outside the feature imports it); add `...reviewsRoutes` to `routes.tsx`.
- [x] 4.3 Add `features/reviews/types.ts` (`ReviewListFilter` with `search`, `status`, `rating`, `product_id`, `needs_reply`; the filter config and list options with 20 per page, newest first; status values and their labels, with `approved` shown as "Published").
- [x] 4.4 Add `schemas/catalog/review.ts` (row with `reply` and `order`, list response `{ reviews, counts }`, summary) and `services/query-keys.ts` and `services/review.ts`: `useReviewsQuery`, `useReviewSummaryQuery`, `useBulkReviewMutation`, `useSaveReviewReplyMutation`, `useDeleteReviewReplyMutation`. Every mutation invalidates the lists and the summary and toasts the messages from the `review-admin-page` spec.
- [x] 4.5 Export `useProductsQuery` from `@/features/products/index.ts`.
- [x] 4.6 Verify: `npm run typecheck && npm test` and the lint check in `resources/app/` pass.

## 5. Reviews page: summary, table, search and filters

- [x] 5.1 Add `components/star-rating.tsx` (read-only star row with an `aria-label` such as "4 out of 5 stars", star color from the theme caution token).
- [x] 5.2 Add `components/review-summary.tsx`: average, star row, published count, the 5-to-1 bars (buttons with `aria-pressed`; click sets or clears `rating`), and the "To publish" and "Need a reply" tiles (click sets `status=pending` or `needs_reply=1` and clears the other filters; click on the active tile clears it; count 0 shows "All caught up" and is not a button). Hidden when there is no published review.
- [x] 5.3 Add `pages/reviews.tsx`: page heading "Reviews", the summary, the table, `QueryErrorState`, and the empty state (`NotFoundState`, "No reviews yet") when `has_records` is false.
- [x] 5.4 Add `components/review-table/columns.tsx` and `review-table.tsx`: the columns from the spec (stars and status badge, title, one-line text, "Replied" mark; product or "Deleted product"; customer with a verified badge and tooltip; date), "No reviews match" with "Clear search and filters", `onRowClick` for the modal.
- [x] 5.5 Add `review-table-filters.tsx` (debounced `Searchbox` and the filter popup) and `filter-popup/filter-popup.tsx` (status with counts from the list response, rating) and `filter-popup/product-filter.tsx` (`Command` with `shouldFilter={false}`, debounced search, `useProductsQuery({ search, limit: 20 })`, label from the listed reviews as in design decision 9). The applied count includes `needs_reply`; "Clear" removes all filters.
- [x] 5.6 Verify: `npm run typecheck && npm test` in `resources/app/` passes.

## 6. Row menu, bulk actions and the review modal

- [x] 6.1 Add `lib/review-actions.ts`: the row menu items for a status and reply state, and the bulk actions for a set of selected statuses, as in the `review-admin-page` spec; add `tests/lib/review-actions.test.ts` for every status and for mixed selections.
- [x] 6.2 Wire the row menu (`DataTableRowActions`) and the bulk bar (`bulkActions`, `onBulkApply`, `enableRowSelection`, `enableSelectAllMatching={false}`) to `useBulkReviewMutation`; confirm deletes with `useConfirmDelete`.
- [x] 6.3 Add `schemas/forms/review-reply-form.ts` (`content`: trimmed, 1 to 1500 characters) and its payload test `tests/schemas/forms/review-reply-form.test.ts`.
- [x] 6.4 Add `components/review-modal/review-modal.tsx` (dialog with product, order link to `RouteConfig.Orders.get('OrderDetail')`, customer, verified mark, date, status badge, stars, title, text, and the modal menu) and `review-reply.tsx` (store reply with edit and delete-with-confirm, "Write a public reply" box, footer button labels and "Publish and reply" as in design decision 8, spam note).
- [x] 6.5 Verify: `npm run typecheck && npm test` in `resources/app/` passes.

## 7. Settings › Products › Reviews card

- [x] 7.1 Update `features/settings/products/schemas/forms/products-settings-form.ts`: remove `is_enabled_star_ratings`, add `review_permission` (default `verified_buyers`) and `is_review_before_publishing` (default true), and send `review_moderation` (`manual` or `auto`) from the transform. Update its payload test `tests/schemas/forms/products-settings-form.test.ts` in the same task (default values, both moderation values, no star key in the payload).
- [x] 7.2 Add `review_permission` and `review_moderation` to `ProductSettingsSchema` in `schemas/catalog/settings.ts` and update `settings.test.ts` if it lists the product keys. Map the stored `review_moderation` to the boolean in the `pickFormValues` override in `products-settings.tsx`.
- [x] 7.3 Rewrite `features/settings/products/pages/review.tsx` (header switch for `is_enabled_reviews`, body only while on, "Who can review" select with its help text, "Review before publishing" switch) and render `<Review />` in `products-settings.tsx`. Keep the `data-search-id` and add the search keywords "who can review, moderation, publish".
- [x] 7.4 Verify: `npm run typecheck && npm test` in `resources/app/` passes; `bash kirki-ecommerce-test integration --filter=Settings` passes.

## 8. Docs and Bruno requests

- [x] 8.1 Update `docs/reviews.md`: settings (section 2), who can review (section 4, no guests), storefront API (section 6: one submit route, `viewer`), admin API (section 8: five routes, `needs_reply`), replies (section 9: one reply), a new section for the admin Reviews page and the settings card, and the "Where this differs from WooCommerce" section (no guest reviews, one reply, no star switch).
- [x] 8.2 Update the Bruno collection in `docs/ecommerce/reviews/`: remove the requests for removed routes (`get-review`, `update-status`, eligibility, product submit, order submit), add requests with tests for `POST /account/reviews`, `PUT` and `DELETE /reviews/{id}/reply`, and single-row bulk; update `docs/ecommerce/README.md` if it names removed routes.
- [x] 8.3 Verify: `git grep -n "reviews/eligibility\|orders/{id}/reviews\|/status'" docs routes` finds no removed route; `npm run typecheck && npm test` in `resources/app/` passes.

## 9. Several replies per review (replaces the one-reply rule in 2.1, 2.2, 2.4 and 8.1)

- [x] 9.1 Bring back `CreateReviewReplyAction` and `create`, `update` and `delete` in `ReviewReplyService`, and the routes `POST /reviews/{id}/replies`, `PUT` and `DELETE /reviews/{id}/replies/{reply_id}`. Remove `SaveReviewReplyAction` and the two `/reply` routes.
- [x] 9.2 Return `replies` (oldest first) in `AdminReviewResource` in place of `reply`.
- [x] 9.3 Show every reply in the modal with edit in place, and always show the box for a new reply unless the review is spam.
- [x] 9.4 Update `docs/reviews.md`, the Bruno collection and the tests.
