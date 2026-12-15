## Context

See `proposal.md` for the motivation and `specs/` for the behavior. The admin design is `Kirki-application-review.html` (Reviews page and Settings › Products › Reviews card). The storefront design `storefront-rating&review.html` only decides which storefront routes stay; we build no storefront UI here.

What exists today and shapes the approach:

- The review backend from `add-product-reviews-backend` is on this branch only. `origin/main` and `origin/dev` have no review routes, tables or classes, so every review route and class can change freely. Its specs are synced into `openspec/specs/`.
- `origin/main` is version 1.0.4 and has no review code, but the review code says `@since 1.0.4`. The review code ships in 1.1.0, so its tags become `@since 1.1.0`. The migrator tracks migrations by class name, not by version, so the wrong tag does not stop a store from running the review migrations. Only the docblocks and the `// Since v1.0.4` comment in `config/migrations.php` are wrong.
- Released settings keys: `is_enabled_reviews` and `is_enabled_star_ratings` (the WooCommerce importer writes both). `AppSettings::set()` merges the sent keys into the stored option, so a key that the form stops sending keeps its stored value.
- Admin list pages follow one pattern (coupons, customers): a `types.ts` with `ListFilterConfig` and `UseListParamsOptions` (filters live in the hash URL), `useDataTableParams`, `DataTable` with `toolbar`, `bulkActions`, `onBulkApply`, `onRowClick` and `enableSelectAllMatching`, a `filter-popup` built on `DataTableFilterPopover` and `useFilterDraft`, `DataTableRowActions` for the row menu, `NotFoundState` for the empty store from `has_records`, and `useConfirmDelete` for confirms.
- A server-searched picker already exists: `discount-popover.tsx` uses `Command` with `shouldFilter={false}`, a debounced input and a query with `search` and `limit`.
- Cross-feature imports go only through a feature's `index.ts`. `useProductsQuery` is not exported from `@/features/products` yet.
- The admin menu is PHP: one `App\Menu\*` class per item, listed in `config/menu.php`.

## Goals / Non-Goals

**Goals:**
- Every action on the admin page uses one of the five admin routes; a single row uses the bulk route with one ID.
- The page reads the store with two queries (list, summary) and refreshes both after every write.
- Design tokens only: colors, spacing, radius, typography and shadows from `@/theme`. No hardcoded values from the HTML file.

**Non-Goals:**
- A unique database index for "one reply per review". The rule lives in the service; a schema change needs its own approval (project rule 4.5).
- The design's photo features, the pending badge on the sidebar item, review import, animated empty-state art, and the status chips row under the toolbar (the filter button count and "Clear" cover it).

## Decisions

### 1. Admin routes

| Route | Use |
|---|---|
| `GET /reviews` | List with `status`, `rating`, `product_id`, `needs_reply`, `search`, `sort_by`, `sort_order`, `page`, `limit`. Returns `{ reviews, counts }` as today. |
| `GET /reviews/summary` | Store summary with `pending_count` and `needs_reply_count`. |
| `POST /reviews/bulk` | `{ action, ids }`. The only status and delete path. |
| `PUT /reviews/{id}/reply` | `{ content }`. Creates (201) or updates (200) the one reply. |
| `DELETE /reviews/{id}/reply` | Deletes the reply. 404 when there is none. |

The bulk action names stay `approve`, `unapprove`, `spam`, `hide`, `delete`. The UI maps them to its labels (Publish, Not spam, Hide from store, Mark as spam, Delete). We keep `unapprove` though the design has no "move to pending" item: it costs nothing and removing it changes a tested path for no gain.

Alternative: a `PATCH /reviews/{id}` for single rows. Rejected: the user asked for one bulk path, and the bulk action already fires the same hooks after commit.

### 2. One reply per review, without a schema change

Add `Review::reply()` as `has_one(ReviewReply)`, which gives the oldest reply. `ReviewReplyService::upsert()` updates that reply or creates one, and `delete_for_review()` deletes it. The `replies()` relation stays for the public resource and for cascade deletes. The created-reply hook fires only on create, as today. A development database that already has more than one reply on a review shows and edits the oldest one; the public list still shows all of them. This is dev-only data, because nothing is released.

**Correction during implementation:** there is no `Review::reply()` relation. The framework's `has_one` keeps the last matched row when it loads eagerly and the first row when it loads lazily, so "the oldest reply" would differ between the list and a single read. The list eager-loads `replies` ordered by ID and the resource takes the first one; `ReviewReplyService::find_for_review()` reads the oldest reply for writes. `CreateReviewReplyAction` became `SaveReviewReplyAction`, which returns the reply and whether it was created.

### 3. Admin row shape

`AdminReviewResource` drops `reply_count` and the optional `replies`, and adds `reply` (the oldest loaded reply) (`{ id, content, created_at, updated_at }` or null) and `order` (`{ id, order_number }` or null, from `order_item.order`). `has_reply` stays. The list eager-loads `product`, `replies` and `order_item.order`, so a page runs a fixed number of queries. The modal needs no extra request.

### 4. `needs_reply` filter

`needs_reply=1` adds `status = approved` and "has no reply" to the query, whatever the status filter. The tile sets only `needs_reply` and clears the other filters; clicking the active tile clears it again. The filter button counts it as an applied filter, and "Clear" in the popover removes it. The summary count uses the same rule (approved, no reply, any rating).

### 5. Storefront submit: `POST /account/reviews`

One route in the `AuthMiddleware` account group, throttled 5 per minute. Body: `{ reviews: [{ product_id, rating, title?, content? }], hp_url? }`. A filled honeypot answers 201 with the pending message and stores nothing, as today. One `CreateReviewsAction` replaces `CreateReviewAction` and `CreateOrderReviewsAction`: it refuses duplicate `product_id` values (422), checks each entry with `ReviewEligibilityService::check()`, links each verified entry to its most recent delivered order item, and stores all entries in one transaction. The created hook fires per review after commit. The requests `ReviewCreateRequest` and `OrderReviewsCreateRequest` become one `ReviewsCreateRequest` with the rules of the order request.

**Correction during implementation:** the duplicate `product_id` check is a closure rule on `reviews` in `ReviewsCreateRequest`, not a check in the action. The framework validator has no `distinct` rule, and other requests already use closure rules. The answer is the same 422. `OrderService::find_order_item_by_product()` and `ReviewService::email_has_reviewed()` went away with the old actions, because nothing else used them. A filled honeypot answers `data: []`, the list shape of the new response.

Alternative: keep the order route because it ties a review to one order. Rejected: the verified link is already found per product, and the order modal can send its product IDs.

### 6. `viewer` block in the public list

`GET /products/{id}/reviews` adds `viewer` from `ReviewEligibilityService::check($product_id, $user_id)`, also when reviews are off (reason `disabled`). The eligibility route, its controller method and `requires_guest_fields` go away. `is_enabled_star_ratings` leaves the response. `is_enabled_reviews` stays.

### 7. Two permission values

`ReviewPermission` keeps `LOGGED_IN` and `VERIFIED_BUYERS`. The eligibility service reads the setting through one helper that returns `verified_buyers` for a missing or unknown value. A guest gets `login_required` under both values. The guest name and email path in the create action and the per-email duplicate check go away. The reviews table keeps its email columns and unique keys; they still hold the account email.

### 8. Frontend feature layout

```
features/reviews/
  index.ts                         public API (routes only for now)
  routes.tsx
  types.ts                         ReviewListFilter, list options, status labels and options
  pages/reviews.tsx                page shell: heading, summary, table, empty state, error state
  components/review-summary.tsx    average, bars, tiles
  components/star-rating.tsx       read-only star row
  components/review-table/         review-table.tsx, columns.tsx, review-table-filters.tsx,
                                   filter-popup/filter-popup.tsx, filter-popup/product-filter.tsx
  components/review-modal/         review-modal.tsx, review-reply.tsx
  lib/review-actions.ts            which row and bulk actions apply to which statuses
  services/review.ts, services/query-keys.ts
  schemas/catalog/review.ts        list, row, counts and summary response schemas
  schemas/forms/review-reply-form.ts
  tests/                           lib and form schema tests
```

`RouteConfig.Reviews = defineRoute('/reviews')`, `endpoints.REVIEWS`, `REVIEWS_SUMMARY`, `REVIEWS_BULK`, `REVIEW_REPLY(id)`. The router adds `...reviewsRoutes` beside the other features.

- The row menu is `DataTableRowActions` with the items from `lib/review-actions.ts`. The same file gives the bulk actions for a selection, so the menu, the bulk bar and the modal menu agree. This logic gets a unit test.
- `DataTable` runs with `enableRowSelection`, `enableSelectAllMatching={false}` and `onRowClick` to open the modal. The open review ID is component state, not a URL param, because the design does not link to one review.
- The modal reads the row from the list data. Its footer button and labels follow the spec table in `review-admin-page`. "Publish and reply" calls the bulk route, then the reply route; a failure of the reply call keeps the modal open with the text.
- Every write invalidates the review lists and the summary.
- Stars use `theme.colors` caution tokens; the bars use the surface and border tokens; the tiles use the warning and critical tokens of the design's "warn" and "crit" tones.

**Correction during implementation:** `features/reviews/index.ts` is not added, because nothing outside the feature imports from it. The status badge is its own component (`review-status-badge.tsx`), shared by the table and the modal. The modal menu reuses `DataTableRowActions`. The reply box shows whenever the review has no reply and is not spam; the row item "Reply" opens the modal and puts the focus in the box. The review mutations take `message: null` to skip their toast, so "Publish and reply" shows one toast.

### 9. Product filter

`product-filter.tsx` copies the `discount-popover.tsx` pattern: `Command` with `shouldFilter={false}`, a debounced search input and `useProductsQuery({ search, limit: 20 })`, which we export from `@/features/products`. No infinite scroll: the merchant types to find other products. The selected product ID lives in the URL. To show its name after a page reload without an extra request, the field uses the product title of the listed reviews, because every listed review is for that product (`shortcut: falls back to "Product #<id>" when no review matches, upgrade by asking the products API for one ID`).

**Correction during implementation:** the product field uses the shared `Combobox` with a new optional `onSearchChange` prop in place of a hand-built `Command` popover. With the prop set, cmdk does not filter on the client and the caller runs the server search. The rest of the behaviour is as above.

### 10. Settings card

`features/settings/products/pages/review.tsx` is rewritten and rendered in `products-settings.tsx`. The form schema drops `is_enabled_star_ratings` and adds `review_permission` (`verified_buyers` default) and a boolean `is_review_before_publishing` (default true). The transform sends `review_moderation: 'manual' | 'auto'` and does not send the boolean. `pickFormValues` gets an override that maps the stored `review_moderation` to the boolean. `ProductSettingsSchema` adds the two keys. The card header holds the switch; the body renders only while `is_enabled_reviews` is on (`useWatch`).

**Correction during implementation:** the header switch is a `SwitchField` with a new optional `ariaLabel` prop ("Enable reviews"), because ESLint does not allow a raw `Controller` and the switch has no visible label. The `pickFormValues` override also maps an unknown stored `review_permission` to `verified_buyers`. The moderation help text says "reviews are published" and not "they're published": the search index tokenizer splits "they're" into a word "re", which breaks the literal-search test for "va re".

### 11. Admin menu

`App\Menu\Reviews` copies `App\Menu\Coupons` with the slug `kirki-ecommerce#/reviews`, listed after `Customers` in `config/menu.php`. It is always registered.

## Risks / Trade-offs

- [A merchant who never turns reviews on sees an empty Reviews page] → The empty state text says reviews land there; the settings card is one click away. The user chose this so that reviews stay manageable after reviews are turned off.
- [The 5-per-minute throttle counts one multi-item submit as one request] → This is wanted: the order modal sends one request.
- [Dev databases with `review_permission = anyone` or several replies] → Both read safely (decisions 2 and 7). No migration, because nothing is released.
- [Product filter label after reload] → The shortcut in decision 9.
- [Removing routes breaks the Bruno flow and the integration tests] → Both are updated in the same change.

## Migration Plan

No data migration. Deploy is the plugin update. Rollback is a revert of the change; the stored settings keys it writes (`review_permission`, `review_moderation`) already exist in the backend change.
