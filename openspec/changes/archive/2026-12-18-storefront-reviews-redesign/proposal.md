## Why

The first storefront release of product reviews has two bugs and a layout that does not match the new design. A logged-in customer cannot see the store's reply to their own review. The delete confirmation text uses the theme's large body size. Also, customers cannot answer the store under their own review. The new prototypes (`EmptyState.dc.html`, `Main.dc.html`) give a simpler two-column section with inline actions.

## What Changes

- Fix: the customer's own review shows its replies (the own review loads without the `replies` relation today).
- Fix: the delete confirmation no longer uses a modal. The inline confirm bar uses the design-system font size, so the large-text bug goes away.
- Redesign the Customer Reviews section to the prototype layout: a summary column (average, stars, "Based on N reviews", rating bars, "Write a review" button) and a review list column. Colors and spacing come from the site design tokens. The rating bars fill in the dark text color.
- New empty state: no stars, "No reviews yet", "Be the first to review this product.", and a "Write a review" button that opens the existing review window.
- **BREAKING (unreleased only)**: remove the filters (All, Verified, 5 stars, Critical), the sort menu, and the click-to-filter on rating bars from the storefront. The list is always most recent first. The REST list endpoint keeps its filter and sort parameters.
- Review card follows the prototype: stars, title, "name · date", "Verified purchase", a "Your review" chip on the own review, text with Read more, store and customer replies. Remove the "Edited on" date and the "Rating only, no written review" note.
- The customer's own review stays at the top. Its Edit form and its Delete confirmation are inline in the card, as in the prototype. The summary column hides "Write a review" for a customer who already has a review.
- New: the customer can reply on their own approved review, many times, in a flat thread with the store replies (oldest first). The reply form is inline. The customer can edit and delete only their own replies. Customer replies go live at once (no moderation).
- Admin: the review modal labels customer replies as the customer's. The administrator can delete a customer reply but cannot edit it. "Need a reply" counts an approved review when it has no reply, or when its newest reply is from the customer.
- Moderation: under `manual` moderation a rating with no title and no text is published at once, because it holds nothing to check. A review with a title or text still waits. An edit that removes all text publishes the rating. The submit message waits when any stored review is pending. The settings switch description says so.
- Data: `kirki_ecommerce_review_replies` gets an `author_type` column (`store` | `customer`, default `store`). The user chose to add it to the unreleased `CreateReviewRepliesTable` migration.

## Capabilities

### New Capabilities

- `customer-review-replies`: a customer writes, edits and deletes replies on their own approved review from the product page; the REST endpoints and the rules for who may do what.

### Modified Capabilities

- `storefront-review-display`: new section layout, empty state, card content, replies thread with author labels; filters and sort removed from the storefront.
- `storefront-review-writing`: the action for a customer who already reviewed; inline edit and inline delete confirmation replace the modals for the own review; own review shows its replies.
- `review-replies`: replies have an author type; public replies show the store name or the customer's author name; admins cannot edit a customer reply.
- `review-admin-management`: "need a reply" uses the newest reply author.
- `review-admin-page`: the modal labels customer replies and shows only delete for them; tiles and filter use the new "need a reply" rule.
- `product-reviews`: under manual moderation a rating-only review is approved at once, on create and when an edit removes all text; the submit message checks every stored review.
- `review-settings-card`: the "Review before publishing" description names the rating-only exception.

## Impact

- PHP: `database/migrations/CreateReviewRepliesTable.php`, `app/Models/ReviewReply.php`, `app/Services/ReviewReplyService.php`, `app/Services/ReviewService.php` (`storefront_section`, `store_summary`, `paginated`), `app/Services/ReviewEligibilityService.php`, `app/Resources/Review/ReviewReplyResource.php`, `AdminReviewReplyResource.php`, `AdminReviewResource.php` (`has_reply`), `app/Http/Controllers/Api/Site/ReviewController.php`, a new request class, `app/Http/Controllers/Api/ReviewController.php` (refuse edit of a customer reply), `routes/api.php`.
- Views: `resources/views/site/reviews/section.php`, `item.php`, new reply part; `assets/icons/reply.svg`.
- Site front end: `resources/site/ts/components/product-reviews.ts` (+ test), `resources/site/ts/api/reviews.ts`, `resources/site/scss/components/_reviews.scss`.
- Admin SPA: `resources/app/features/reviews/` (reply schema/type, `review-reply.tsx`).
- REST: new `POST /account/reviews/{id}/replies`, `PUT` and `DELETE /account/reviews/{id}/replies/{reply_id}`; reply responses get `author_type`.
- Docs: `docs/reviews.md`.
- Tests: `tests/Integration/ReviewReplyApiTest.php`, `ReviewStorefrontPagesTest.php`, `ReviewAdminApiTest.php`, `ReviewSchemaTest.php`, site Vitest tests.
- Backward compatibility: reviews are not on `origin/main`, so no released surface changes. Dev and staging databases that already created the replies table must drop and re-create it (see design).
