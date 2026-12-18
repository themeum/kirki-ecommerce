## 1. Reply author type and own-review replies (backend)

- [x] 1.1 Add `author_type` (`string(20)`, default `store`) to `database/migrations/CreateReviewRepliesTable.php` and change the `user_id` comment to "The user who wrote the reply"; add `app/Constants/Review/ReviewReplyAuthor.php` (`STORE`, `CUSTOMER`); add `author_type` to `ReviewReply::$fillable`; update `tests/Integration/ReviewSchemaTest.php` for the column
- [x] 1.2 Load the own review with its replies (oldest first) in `ReviewEligibilityService::check()`; add an integration test in `ReviewStorefrontPagesTest.php` that has the owner see a store reply on their own review (bug 1)
- [x] 1.3 `ReviewReplyResource`: add `author_type`; `author_name` is the store name for a store reply and the review author name for a customer reply (D4; record the loading choice in design.md)
- [x] 1.4 `AdminReviewReplyResource`: add `author_type`; `AdminReviewResource::has_reply` counts store replies only
- [x] 1.5 Verify: `bash kirki-ecommerce-test integration --filter=Review` passes; `npm run typecheck && npm test` in `resources/app/`

## 2. Customer reply endpoints

- [x] 2.1 `ReviewReplyService`: add the `$author_type` parameter to `create()`; add customer create, update and delete that need the owned approved review (404 for another user's review, 422 for not approved) and a customer reply (404 for a store reply)
- [x] 2.2 Admin `ReviewController::update_reply` refuses a customer reply (404 through the author-type lookup; see the design correction)
- [x] 2.3 `Site\ReviewController::add_reply`, `update_reply` and `delete_reply` with `ReviewReplyRequest`; the responses carry `reply` and the rendered `site.reviews.reply` `html`; register the three routes in the authenticated group of `routes/api.php` (POST throttled 5/min); fire the existing reply-created action for customer replies
- [x] 2.4 Integration tests in `ReviewReplyApiTest.php`: create, edit and delete own reply; another customer's review (404); pending review (422); empty text (422); guest (401); store reply edit or delete by the customer (404); admin edit of a customer reply (404); admin delete of a customer reply; the customer reply stays a customer reply after the customer account is deleted
- [x] 2.5 Verify: `bash kirki-ecommerce-test integration --filter=Review` passes; `npm run typecheck && npm test` in `resources/app/`

## 3. Need-a-reply rule

- [x] 3.1 Add a `needs_reply` scope on `Review` (approved, and the newest reply is not a store reply, D6); use it in `ReviewService::store_summary()` and in the `needs_reply` filter of `paginated()`; update the docblocks
- [x] 3.2 Integration tests in `ReviewAdminApiTest.php` for the four thread shapes: no reply, store only, store then customer, customer only (count and filter)
- [x] 3.3 Verify: `bash kirki-ecommerce-test integration --filter=Review` passes; `npm run typecheck && npm test` in `resources/app/`

## 4. Storefront markup

- [x] 4.1 Add `assets/icons/reply.svg` (Lucide "reply", same stroke style as the other icons)
- [x] 4.2 New `resources/views/site/reviews/reply.php`: label ("Reply from {store}", fallback "Reply from the store", customer name, or "Your reply"), date, text, and for the owner's customer replies the Edit and Delete actions with the inline edit form and the confirm bar
- [x] 4.3 Rewrite `section.php` to the two-column layout: summary column (average, stars, "Based on N reviews", non-interactive bars, action per the visitor table, hidden when the visitor has a review), empty state (no stars, "No reviews yet", "Be the first to review this product.", action), list column (own review, list, "Showing X of Y", "Load more reviews"); remove the toolbar, the filters and the delete `<dialog>`
- [x] 4.4 Rewrite `item.php` to the prototype card: stars, title, meta line (name · date · Verified purchase · "Your review" chip), clamped text, status badges, thread through `reply.php`; for the own review: Edit, Delete and Reply actions (Reply only when approved), the inline edit form, the inline confirm bar, and the inline reply form; remove "Edited on", "(you)" and the "Rating only" note
- [x] 4.5 Update `ReviewStorefrontPagesTest.php` for the changed markup: no filters or sort, the empty state text, the own review with no aside button, the Reply action only on an approved own review, the reply labels
- [x] 4.6 Verify: `bash kirki-ecommerce-test integration --filter=Review` passes; `npm run typecheck && npm test` in `resources/app/`

## 5. Storefront scripts and styles

- [x] 5.1 `resources/site/ts/api/reviews.ts`: add `createReply`, `updateReply`, `deleteReply` and the `ENDPOINTS` entries
- [x] 5.2 Export the review-window field check from `review-modal.ts` and reuse it for the inline edit
- [x] 5.3 `product-reviews.ts`: remove filter and sort state and `FILTER_PARAMS`/`SORT_PARAMS`/`reviewListParams` filter logic; `load()` always asks for most recent first; add the `ownReview` component (one open mode at a time, edit save and reload, delete and reload, reply post/edit/delete that inserts or replaces or removes the returned HTML, Escape closes, errors keep the text); register it in `resources/site/ts/index.ts`
- [x] 5.4 Update `product-reviews.test.ts` (list params without filters; ownReview mode switching, reply insert and remove, error keeps the draft) and `review-modal.test.ts` for the exported check
- [x] 5.5 Rewrite `resources/site/scss/components/_reviews.scss` for the new blocks with design tokens only (D9): dark bar fill, success verified icon, primary/outline/destructive buttons, surface-alt reply and confirm bar, body font size in all inline forms; remove the styles of the removed toolbar, filters and delete dialog
- [x] 5.6 Verify: `npm run typecheck && npm run lint && npm test` in `resources/site/`; `npm run typecheck && npm test` in `resources/app/`

## 6. Admin modal

- [x] 6.1 Add `author_type` to the reply schema and type in `resources/app/features/reviews/` (and its schema test)
- [x] 6.2 `review-reply.tsx`: a customer reply shows the review author's initials and name, a "Customer" label, and only the delete button
- [x] 6.3 Update `review-modal.test.tsx` for a customer reply (label, no edit button, delete works)
- [x] 6.4 Verify: `npm run typecheck && npm test` in `resources/app/`

## 7. Docs and final checks

- [x] 7.1 Update `docs/reviews.md`: new section layout, customer replies (who, when, endpoints, the `author_type` field), the need-a-reply rule, the removed storefront filters, and the "Where this differs from WooCommerce" section (customer replies, no moderation of replies)
- [x] 7.2 Run phpcs on the changed PHP files (docker command from memory)
- [x] 7.3 Verify: `bash kirki-ecommerce-test integration --filter=Review` passes; `npm run typecheck && npm test` in `resources/app/` and in `resources/site/`; tell the user that the visual check against the prototypes is theirs to do (CLAUDE.md §0)

## 8. Rating-only reviews skip manual moderation

- [x] 8.1 `ReviewService::initial_status(bool $has_text = true)`: approve a review with no title and no text under any moderation; use it in `create()` and in `update()` when the text changes (D11)
- [x] 8.2 `ReviewController::store()`: the message waits when any stored review is `pending`
- [x] 8.3 Settings › Products: the "Review before publishing" description names the rating-only exception
- [x] 8.4 Tests: rating-only create under manual (`ReviewWriteTest`), removing all text on edit, mixed submit message (`ReviewStorefrontApiTest`)
- [x] 8.5 Update `docs/reviews.md` (moderation, edit rule, settings card)
- [x] 8.6 Verify: `bash kirki-ecommerce-test integration --filter=Review` passes; phpcs clean; `npm run typecheck && npm test` in `resources/app/`
