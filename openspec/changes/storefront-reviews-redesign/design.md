## Context

The Customer Reviews section (`resources/views/site/reviews/section.php`, `item.php`) is server-rendered PHP with Alpine.js (`resources/site/ts/components/product-reviews.ts`). The page rows are loaded again as HTML from `GET /products/{id}/reviews?format=html`. Store replies are rows of `kirki_ecommerce_review_replies` (`review_id`, `user_id`, `content`). Today only administrators write them (`POST /reviews/{id}/replies`).

Observed bugs:

1. `ReviewEligibilityService::check()` loads the own review with `Review::where(...)->first()` and no `replies` relation. Thus `ReviewResource::make($viewer->own_review)` in `ReviewService::storefront_section()` gives `replies: []`. Rows in the public list load replies, so only the owner does not see them.
2. The delete dialog's `.kecom-modal-body p` has no font size, so it uses the theme's body size.

Design references: `~/Downloads/Empty state-html/EmptyState.dc.html` and `~/Downloads/Product reviews-html/Main.dc.html`. Use their layout and UX. Do not use their colors or pixel spacing.

Reviews are not on `origin/main`. Thus the backward-compatibility rules do not apply.

## Goals / Non-Goals

**Goals:**
- Fix the two bugs.
- Use the prototype layout (summary column and list column), the empty state, and the inline edit, delete and reply forms.
- Let customers add replies, many times, on their own approved review. Let them edit and delete their own replies.
- Label customer replies in the admin modal. Count a customer follow-up in "Need a reply".

**Non-Goals:**
- Helpful votes, rating filters and sort (the prototype has them behind toggles; they are not part of this change).
- Reply moderation, and an email to the merchant when a customer replies.
- An admin edit of a customer reply.
- A restyle of the review window (`modal.php`). It stays as it is, and the "Write a review" button continues to open it.

## Decisions

### D1. `author_type` column, added to the unreleased migration
Add `$table->string('author_type', 20)->default('store')` to `CreateReviewRepliesTable`. Add a constant class `App\Constants\Review\ReviewReplyAuthor` with `STORE = 'store'` and `CUSTOMER = 'customer'`. Add `author_type` to `ReviewReply::$fillable`. Change the `user_id` column comment to "The user who wrote the reply".

- *Why a column and not `reply.user_id === review.user_id`:* both foreign keys use `null_on_delete`. After a customer account is deleted, that customer's replies would look like store replies.
- *Why edit the migration:* this is the user's decision. The table is unreleased.
- *Cost:* a dev or staging database that already created the table does not get the column. Fix it manually: drop `{prefix}kirki_ecommerce_review_replies`, delete its row from the migrations record, then let the migrator run again. Or reinstall the plugin on a fresh database. `docs/reviews.md` does not need this note, because no store has the table.

### D2. Reply service takes the author type
`ReviewReplyService::create(int $review_id, int $user_id, string $content, string $author_type = ReviewReplyAuthor::STORE)`. Admin calls do not change. New customer methods use `find_owned_or_fail()` on the review, plus an `approved` check (422 "You can reply only to a published review."). For edit and delete, the reply lookup also requires `author_type = customer` (404 for a store reply, as the spec says). The admin `update_reply` rejects a customer reply with 422 "Customer replies cannot be edited.".

**Correction during implementation:** the admin edit of a customer reply gives 404, not 422. `update()` takes an `$author_type` (default `store`), and the reply lookup filters on it. Thus one lookup serves both sides: an author cannot find a reply of the other author type to edit. `delete()` takes `?string $author_type`: null for the administrator (any reply) and `customer` for the customer. The reviews-off check (403) and the approved check (422) are in `CreateReviewReplyAction::execute_as_customer()`, next to the existing admin `execute()`. The reply-created action (`CreateReviewReplyAction`) is used for both authors, so developers get one hook.

### D3. Customer reply endpoints under the account group
In the authenticated site group, next to `PUT/DELETE /reviews/{id}` (`routes/api.php`):
- `POST /reviews/{id}/replies` → `SiteReviewController::add_reply` (throttle like `store`: 5 per minute)
- `PUT /reviews/{id}/replies/{reply_id}` → `update_reply`
- `DELETE /reviews/{id}/replies/{reply_id}` → `delete_reply`

These routes reuse `ReviewReplyRequest`, which has 1 to 1500 characters and the TEXTAREA sanitizer. The responses are `{ data: { reply: ReviewReplyResource, html: string } }`. `html` is the rendered `site.reviews.reply` part with `is_own = true`, so Alpine can insert or replace it. The HTML is rendered in one place only (the same pattern as `format=html` on the list).

### D4. Public reply resource
`ReviewReplyResource` adds `author_type`. `author_name` is the store name for a store reply, or the parent review's `author_name` for a customer reply. To get that name without an extra query, the resource takes it from the loaded `review` relation. `ReviewService` eager-loads `replies.review` with only the needed columns. If the framework cannot limit the columns of a nested eager load, the views pass the review `author_name` in, and the resource gets it from `$this->review_author_name`. Choose the smaller option during implementation, and record the choice here.

**Correction during implementation:** neither option was necessary. The framework `Resource::collection($items, ...$params)` gives the extra parameters to each constructor. Thus `ReviewResource` calls `ReviewReplyResource::collection($this->replies, $this->author_name)`, and the customer reply endpoints call `ReviewReplyResource::make($reply, $review->author_name)`. There is no extra query and no nested eager load.

### D5. Own review loads replies
In `ReviewEligibilityService::check()`, load the own review with the same `replies` closure that `paginated_for_product` uses (`order_by id asc`). This is the root-cause fix for bug 1. Every caller of `check()` gets the replies, at the cost of one extra query for the one own review.

### D6. "Need a reply" means that the newest reply is not from the store
Both `store_summary()` and the `needs_reply` filter in `paginated()` use one shared scope on `Review` (`scope_needs_reply`). The scope selects approved reviews where no store reply is newer than each customer reply. In SQL:

```sql
NOT EXISTS (
  SELECT 1 FROM replies s
  WHERE s.review_id = reviews.id AND s.author_type = 'store'
    AND NOT EXISTS (SELECT 1 FROM replies c
                    WHERE c.review_id = s.review_id AND c.author_type = 'customer' AND c.id > s.id)
)
```

Use `where_raw` with the prefixed table names, because the framework has no nested `where_has` with a column comparison. Use `id` as the order, because IDs grow with time and the threads already sort by `id`. `AdminReviewResource::has_reply` becomes "has a store reply", which drives the "Replied" mark and the row menu.

### D7. Storefront markup
- `section.php` becomes the two-column layout. The summary column has the average, the stars (`stars.php`), "Based on N reviews", the bars (`<div>`, not `<button>`), and the action. The empty state is the same column with "No reviews yet", the sub-text and the action. The list column has the own review, then the list, then "Showing X of Y" and "Load more reviews". Remove the toolbar, the filters array and the delete `<dialog>`.
- `item.php` follows the prototype card. The order is: stars, title, a meta line (name · date · Verified purchase · "Your review" chip), the clamped text, the thread (`site.reviews.reply` for each reply), then the own-review actions and the inline forms. Remove "Edited on", the "(you)" text and the "Rating only" note. Keep the status badges.
- New `reply.php` part. Its data is `reply`, `is_own` (the viewer is the review author), and the store name fallback.
- New `assets/icons/reply.svg` (Lucide "reply", the same stroke style as the existing icons).

### D8. Alpine
- The own review card gets an `x-data="ownReview(config)"` component (in `product-reviews.ts`, so that no new entry point is necessary). Its state is `mode: 'view' | 'edit' | 'delete' | 'reply'`, the edit fields, the reply draft, `editingReplyId`, and `isSaving`/`error`. Only one inline form is open at a time, as in the prototype.
- Edit save calls `reviewsApi.update`, then `window.location.reload()`. This is the same as the review window does today, because the status, the summary and the bars can all change. Validation uses the same rules as the window: rating 1 to 5, title up to 150 characters, text 20 to 1500 characters when given. Export the window's check as a helper and reuse it, so that the rules are not written two times.
- Delete calls `reviewsApi.delete`, then a reload (this does not change).
- Reply post, edit and delete call the new `reviewsApi` methods. They insert or replace the returned `html`, or remove the node. There is no reload.
- `productReviews` loses `filter`, `sort`, `setFilter`, `setSort`, `FILTER_PARAMS`, `SORT_PARAMS` and `isDeleting/deleteError`. `load()` always sends `sort_by=created_at&sort_order=desc`.

### D9. Styles
Rewrite `_reviews.scss` for the new blocks with the existing tokens (`$spacing-*`, text, border and surface colors). Buttons use `.kecom-btn-primary`, `.kecom-btn-outline` and `.kecom-btn-destructive`. The bar fill uses the dark text-primary color. The verified icon uses the success color. The reply bubble and the confirm bar use the surface-alt background. The gold stars do not change. All inline form text uses the body font-size token, which is the class of bug 2. Map the prototype values to the nearest token: 48→`$spacing-16`, 36→`$spacing-13`, 24→`$spacing-10`, 10→`$spacing-5`, and so on.

### D10. Admin SPA
Add `author_type` to the reply catalog schema and type. In `review-reply.tsx`, a customer reply shows the review author's initials and name, a "Customer" label, and only the delete button. The work tiles and the filter need no UI change, because they read the server counts.

### D11. Rating-only reviews skip manual moderation

Under `manual`, a review with no title and no text is `approved` when it is stored, and when an edit leaves it with no text. Human moderation is for text (spam, abuse, private data); a star rating has nothing to check. This matches the existing edit rule (a rating-only change keeps the status) and how marketplaces treat star ratings (Amazon, Google Play count them and screen only text). The criterion is "has text", not the number of stars, so it applies to every rating the same way (FTC 16 CFR § 465.7 allows only rating-neutral withholding criteria). `ReviewService::initial_status()` takes a `$has_text` flag (default `true`, so other callers keep the old meaning). The risk of rating manipulation stays low: a review needs a login, one review per customer and product, and `verified_buyers` by default.

## Risks / Trade-offs

- [The edited migration does not reach dev databases] → The manual reset step is in D1. The schema test catches a missing column in CI.
- [The raw SQL in D6 depends on the table prefix] → Build the names from the model table names with the `$wpdb` prefix, in the same way as other `where_raw` users in the codebase. Integration tests cover the four thread shapes: none, store only, store then customer, and customer only.
- [Server HTML returned by the reply endpoints is a second rendering path] → This path uses the same `reply.php` part as the page, so the markup cannot drift.
- [Inline edit reloads, but a reply does not] → This is accepted. An edit can change the moderation status and the summary, but a reply cannot.
- [Removing the storefront filters makes the list endpoint parameters unused by the core] → Keep the parameters. They are a public REST surface for other code, and the cost to keep them is low.

## Migration Plan

This feature is unreleased, so no store migration is necessary. Developers with an existing replies table must reset it as D1 tells. There is no rollback concern beyond a revert of the commit.

## Open Questions

None. All the product decisions were made in the grilling session (2026-12-18).
