## 1. Review data for the storefront

- [x] 1.1 Add `max_rating` (`nullable|integer|min:1|max:5`) to `ReviewListRequest` and `ReviewListFilterDTO`, and use it in `ReviewService::paginated_for_product()`. Add the optional argument that leaves out one user's review.
- [x] 1.2 Add `ReviewEligibilityService::order_review_states()` (design decision 5). Add the `review` field to the orders of `get_current_customer_orders()`.
- [x] 1.3 Integration tests: `max_rating` (list, summary unchanged, 422 for 6); order states none, some and all reviewed, not delivered, deleted product, reviews off, and the same number of queries for 1 and 10 orders.
- [x] 1.4 Verify: `bash kirki-ecommerce-test integration --filter=Review` passes; `npm run typecheck && npm test` in `resources/app/` passes.

## 2. Stars on the shop cards and the product page

- [x] 2.1 Add the `star` and `badge-check` icons to `assets/icons`, the `site/reviews/stars.php` partial and `scss/components/_reviews.scss`.
- [x] 2.2 Show the stars and `(count)` in `shop/parts/product-card.php`, and the stars, average and linked count under the price in `shop/single.php`, only when the count is above zero.
- [x] 2.3 Add `aggregateRating` to `ProductJsonLd::build()`.
- [x] 2.4 Tests: the card and the API `format=html` with and without reviews and with reviews off; `ProductHeadMetaTest` for the three `aggregateRating` scenarios. (The `aggregateRating` scenarios are in `ReviewStorefrontPagesTest`, beside the review fixtures.)
- [x] 2.5 Verify: the tests above pass; `npm run typecheck && npm test` in `resources/app/` passes.

## 3. Customer Reviews section

- [x] 3.1 Load the summary, the first five reviews and the viewer answer in `SiteController::shop_single_page`, only while reviews are on.
- [x] 3.2 Add `site/reviews/section.php` and `site/reviews/item.php`: summary, bars, filters, sort, list, own review with its status, replies, empty texts and the action or note for the visitor. For the note after an order that is not delivered, find the customer's newest open order with the product. Include the section below the tabs.
- [x] 3.3 Add `format=html` to the public review list, rendered with `item.php`, without the own review.
- [x] 3.4 Add `ts/api/reviews.ts` and the `productReviews` component: filter, bar, sort, Load more, the "Showing X of Y" line and the error message. Add vitest tests for the query of each filter and for the paging state.
- [x] 3.5 Integration tests: section for each visitor type of the spec, escaped HTML, hidden reviews of others, `format=html` page 2, reviews off.
- [x] 3.6 Verify: integration tests pass; `npm run typecheck`, `npm run lint` and `npm test` in `resources/site/` pass; `npm run typecheck && npm test` in `resources/app/` passes.

## 4. Review window and the order pages

- [x] 4.1 Add `site/reviews/modal.php` and the `reviewModal` component (design decision 6): star radio group with the words Poor, Fair, Good, Very good and Excellent, title, text with a counter, honeypot, one or many products, messages for published and waiting. Add vitest tests for the payload, the skipped products and the text limits.
- [x] 4.2 Connect "Write a Review", "Edit Your Review" and delete (with a confirm window like `address-delete-modal.php`) on the product page.
- [x] 4.3 Add the review action to `account/orders/row.php` and `account/orders/details.php`, the latter only for the account page and not for the public tracking page. Include the window on the dashboard, orders and order details pages.
- [x] 4.4 Open the window from `?write_review=1` and then remove the argument. Keep the return address in `SiteAuthMiddleware` only for this argument.
- [x] 4.5 Integration tests: the action in each order state, also in `format=html` rows; no action on the tracking page; the login redirect with and without the argument. (In `ReviewStorefrontPagesTest`.)
- [x] 4.6 Verify: integration tests pass; `npm run typecheck`, `npm run lint` and `npm test` in `resources/site/` pass; `npm run typecheck && npm test` in `resources/app/` passes.

## 5. Review request email: backend

- [x] 5.1 Add `CustomerOrderNotification::REVIEW_REQUEST`, the default entry in `email.json` (off, text of design decision 11, shortcodes, four extra keys), the extra keys in `EmailSettings::to_array()`, and the rules and filters in `SettingsUpdateRequest` for this template only.
- [x] 5.2 Add `CustomerReviewRequestMail`, the `emails.parts.order.review-items` view and the entry in `EmailPreviewService`.
- [x] 5.3 Add `SendReviewRequestJob` and queue it in `SendOrderDeliveredNotificationsListener` (design decision 9).
- [x] 5.4 Add the unsubscribe link, page, route and endpoint (design decision 10).
- [x] 5.5 Integration tests: a stored email option without the new entry reads as off with the defaults and is not rewritten; other templates keep their shape; save and 422 cases of the extra keys; restore default; preview and test email; wait in days and hours; every skip case of the spec; the reminder; the delivered email is unchanged; unsubscribe, subscribe again, wrong signature, and opening the link changes nothing.
- [x] 5.6 Verify: `bash kirki-ecommerce-test integration` passes completely; `npm run typecheck && npm test` in `resources/app/` passes.

## 6. Review request email: admin editor

- [x] 6.1 Add "Review Request" to the labels and to `NOTIFICATION_TEMPLATES` in `features/settings/email/lib/utils.ts`, and the four optional keys to `EmailNotificationSchema`.
- [x] 6.2 Extend `email-notification-template-form.ts` and its payload test: the keys are sent for this template, and are not in the payload of other templates; limits 0 to 365 and 1 to 365.
- [x] 6.3 Show "Send after delivery" (number and unit), "Send one reminder" and its days in `edit-notification-template.tsx`, only when the template has the keys, with a help text that reviews must be on.
- [x] 6.4 Verify: `npm run typecheck && npm test` and the lint check in `resources/app/` pass.

## 7. Docs and final checks

- [x] 7.1 Update `docs/reviews.md`: storefront display, where customers write, reviews off, `max_rating`, `format=html`, the `review` field of orders, partials for themes, structured data, and the "Where this differs from WooCommerce" section.
- [x] 7.2 Update `docs/emails.md`: the email table, the wait, the reminder, unsubscribe, and extra keys for a template.
- [x] 7.3 Update the Bruno requests for the new parameters and the preference endpoint.
- [x] 7.4 Run `composer phpcs:wporg` and `composer phpcs:hooks`, the full integration suite, and the `resources/site` build.
- [x] 7.5 Verify: `npm run typecheck && npm test` in `resources/app/` passes. Ask the user to check the pages by eye, because this project does not use browser tests.

## 8. Follow-ups after review

- [x] 8.1 Show only the verified icon with a native tooltip, put the date directly below the name, and make both review buttons small and primary.
- [x] 8.2 Show "Edited on" on the product page from `updated_at` (owner's decision: no new column), and keep `updated_at` on a status change.
- [x] 8.3 Send an edit back to approval only when the title or text changed.
- [x] 8.4 Refuse the delete of a hidden or spam review by its author.
- [x] 8.5 Show "Update Your Review" on a delivered order when the review is older than that delivery.
- [x] 8.6 Show rating-only reviews last in "Most recent", with a note in the row.
