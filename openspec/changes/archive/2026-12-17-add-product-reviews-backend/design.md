# Design

## Context

See `proposal.md` for the motivation and `specs/` for the behavior. This design covers the backend only; the storefront and admin screens come later and read the API described here.

What exists today and shapes the approach:

- Product settings already hold `is_enabled_reviews` and `is_enabled_star_ratings` (on `origin/main`, both off by default). Defaults are layered from `resources/data/settings/<option key>.json` under the stored option, so a new key can ship with a default and no stored data is rewritten.
- Released stores are on 1.0.3. New work is tagged `@since 1.0.4`. New tables are new create migrations, registered after `AddMethodToOrderCouponsTable` under a `// Since v1.0.4` comment in `config/migrations.php`. Key names follow `{type}_kecom_{table}_{columns}`; status-like columns are strings with the allowed values in the comment.
- Customers link to WordPress users through `customers.user_id`; orders link to customers through `orders.customer_id`. Orders have `fulfillment_status`, `payment_status` and `delivered_at`. A guest order is merged into the account at login.
- List endpoints sort through `HasSortableColumns` (a sort field can be a column, a select alias, or a subquery) and `ListFilterDTO`. Relation aggregates `with_count` and `with_avg` take the relation's own constraints and add select subqueries.
- Layers used by the wishlist and brands: Model, Service, Action (with `DB::begin_transaction()` for multi-step writes), Request (rules and sanitizer filters), DTO, Resource, Controller, `Route` group with `AuthMiddleware` or `AdminMiddleware`. Hooks go through `FilterHook` and `ActionHook`, with names in `DevHookNames`.

## Goals / Non-Goals

**Goals:**
- A clean two-table schema with the integrity rules in the database, not only in PHP.
- One eligibility rule used by both the API answer and the submit paths.
- One place that computes ratings, so every screen shows the same numbers.
- An API shape that lets the frontend build every screen in the mock-ups with one call each.

**Non-Goals:**
- Photos, emails, JSON-LD `aggregateRating`, WooCommerce review import, mapping of WooCommerce review options, and sorting products by rating.
- The admin menu entry and its pending badge. The counter value is in the admin summary; the menu item ships with the admin screen.
- Helpful votes, review threads, and customer replies to a store reply.

## Decisions

### 1. Two tables, no stats table

```
kirki_ecommerce_reviews
  id
  product_id      unsigned big   FK products.id        cascade on delete
  user_id         unsigned big?  FK users.ID           null on delete
  order_item_id   unsigned big?  FK order_items.id     null on delete
  author_name     string(255)
  author_email    string(191)    never in storefront output
  rating          unsigned tiny integer   1..5
  title           string(150)?
  content         text?
  is_verified     boolean default 0
  status          string(20) default 'pending'   Available: pending, approved, spam, hidden
  created_at, updated_at (datetimes())

  uq_kecom_reviews_product_id_user_id
  uq_kecom_reviews_product_id_author_email
  idx_kecom_reviews_product_id_status_rating
  idx_kecom_reviews_product_id_status_created_at
  idx_kecom_reviews_product_id_status_is_verified
  idx_kecom_reviews_status_created_at            (admin list and counts)
  fk_kecom_reviews_product_id / _user_id / _order_item_id

kirki_ecommerce_review_replies
  id
  review_id   unsigned big   FK reviews.id   cascade on delete
  user_id     unsigned big?  FK users.ID     null on delete   (the admin)
  content     text
  created_at, updated_at
  fk_kecom_review_replies_review_id / _user_id    (the review_id FK also backs the lookup)
```

- `status` is a string with the allowed values in the comment, as the schema spec requires. `trash` is left out: delete is permanent, so three statuses are enough.
- `user_id` is nullable, and a unique key lets many NULLs through, so the key limits only logged-in users. The second unique key on `(product_id, author_email)` covers guests. The email is saved lower-cased and trimmed. Logged-in reviews also store the account email, so one email cannot hold two reviews of one product by either path. The email column is 191 characters, the same limit WordPress uses for indexed text, so the unique key fits any MySQL index-size limit. Request validation caps the email at 191.
- Both unique keys make the "one review per shopper" rule hold under concurrent requests. The service checks first for a clean 409, and also maps a duplicate-key error from the database to the same 409. Verify the framework's error type for this while implementing.
- `order_item_id` and `is_verified` are saved at submit time. A later order edit or refund does not remove a verified badge. The nullable link is a snapshot, so deleting the item only empties it.
- No stats table. Ratings are computed from `approved` rows. See `Risks`.

### 2. One place for rating numbers

- `Product::approved_reviews()` is a `has_many` with `where status = 'approved'`. Shop lists call `with_count('approved_reviews')` and `with_avg('approved_reviews', 'rating')`. The framework turns these into select subqueries: no extra queries, no N+1. The result is `approved_reviews_count` and `approved_reviews_avg_rating` on each product.
- `ReviewService::summary(int $product_id)` returns count, average, the five breakdown counts and the verified count from one aggregate query (`COUNT`, `AVG`, `SUM(rating = n)`, `SUM(is_verified)`). `ReviewService::store_summary()` does the same for all approved reviews and adds the pending count and the "need a reply" count (approved, rating ≤ 2, no reply, through a `NOT EXISTS`). Resources and controllers never compute ratings themselves.
- The average is rounded to one decimal place in the service. A product with no approved reviews has `null`.
- When `is_enabled_reviews` is off, the shop and product resources skip the aggregates and return `0` and `null`, so a store with reviews off pays nothing.
- Alternative considered: a stats table or cached columns. Rejected for now: it adds writes on every status change, delete, bulk action and product delete, and it can drift. Moving to a cache later changes only `summary()` and `approved_reviews()`.

### 3. One eligibility rule

`ReviewEligibilityService::check(Product $product, ?int $user_id)` returns a small result object: `can_review`, `reason`, `would_be_verified`, `requires_guest_fields`, `own_review`. Order of checks:

```
reviews enabled?        no -> disabled
product published?      no -> product_unavailable
logged in? (permission needs it)   no -> login_required
already reviewed?       yes -> already_reviewed
verified buyers only and no delivered order -> purchase_required
else can_review = true
```

- The eligibility endpoint returns this result. `CreateReviewAction` calls the same method, so the answer and the submit cannot disagree. The reason maps to a status: `login_required` 401, `purchase_required` and `disabled` 403, `product_unavailable` 404, `already_reviewed` 409.
- Verified buyer: a delivered order of the user's customer record that has an item for the product. `ReviewEligibilityService::find_verified_order_item()` returns the most recent one by `delivered_at`. It is a join on `order_items` and `orders` filtered by `orders.customer_id` and `customers.user_id`, and uses the existing indexes on `orders.customer_id`.
- The same lookup runs for `logged_in` and `anyone` permission, so a logged-in buyer gets the badge in every mode.
- "Delivered" (not "paid" or "completed") is the rule because the mock-ups invite a review from a delivered order, and a review before delivery rates a package, not the product. The payment status is not checked: the customer received the product (PR 504 review). The rule lives in `ReviewEligibilityService::delivered_orders_query()` and `CreateOrderReviewsAction::is_delivered()`.
- `ReviewEligibilityService::reviewable_items(int $user_id)` builds the "waiting for a review" list: delivered items, one per product (latest delivery), published products only, minus products the user already reviewed.

### 4. Settings

- `review_permission` (`anyone | logged_in | verified_buyers`) and `review_moderation` (`auto | manual`) are added to the product settings. Constants live in `Constants/Review/ReviewPermission` and `ReviewModeration`, using `HasConstants` like `ProductStatus`.
- Defaults go in `resources/data/settings/<product option key>.json`: `review_permission = verified_buyers`, `review_moderation = manual`. The strictest values are the default, and reviews stay off for stores that never turned them on. `SettingsUpdateRequest` gets rules (`in:` the constants' `join()`) and `Sanitizer::TEXT` filters for both keys. The onboarding `SettingsSeeder` is not changed.
- `is_enabled_star_ratings` is not an input to the backend rules. A rating is always required. The flag is returned in the review list response, so the frontend can decide whether to draw stars. If a merchant needs text-only reviews, that is a later change that makes `rating` nullable.

### 5. Layers and file map

```
app/Constants/Review/       ReviewStatus, ReviewPermission, ReviewModeration, ReviewBulkAction
app/Constants/Hooks/DevHookNames.php   + REVIEW_CREATED, REVIEW_STATUS_CHANGED, REVIEW_DELETED, REVIEW_REPLY_CREATED
app/Models/                 Review, ReviewReply;  Product::approved_reviews()
app/Services/               ReviewService, ReviewEligibilityService, ReviewReplyService
app/Actions/Review/         CreateReviewAction, CreateOrderReviewsAction, UpdateReviewAction, DeleteReviewAction, ChangeReviewStatusAction, BulkReviewAction
app/DTO/Review/             CreateReviewDTO, UpdateReviewDTO, ReviewListFilterDTO (extends ListFilterDTO)
app/Http/Requests/Review/   ReviewCreateRequest, ReviewUpdateRequest, OrderReviewsCreateRequest, ReviewListRequest,
                            AdminReviewListRequest, ReviewStatusRequest, ReviewBulkRequest, ReviewReplyRequest
app/Resources/Review/       ReviewResource (public), ReviewListResource (public page), AdminReviewResource, AdminReviewListResource (page + counts),
                            ReviewReplyResource, ReviewSummaryResource, AdminReviewSummaryResource (summary + counters)
app/Http/Controllers/Api/Site/ReviewController      (public and account endpoints)
app/Http/Controllers/Api/ReviewController           (admin)
database/migrations/        CreateReviewsTable, CreateReviewRepliesTable   (@since 1.0.4)
config/migrations.php, routes/api.php, docs/reviews.md
```

- Multi-step writes (create and verify, order bulk, bulk action) run inside `DB::begin_transaction()` in an Action, like `CreateCouponAction`. The order bulk request commits all entries or none.
- Services own queries. Resources only shape output: controllers pass data to a resource and never build or merge a response array themselves, so each list or summary response has one wrapper resource that composes the item resources. Sort fields are declared once in each service through `sortable_columns()`: `created_at` and `rating`, with `created_at desc` as the tie-breaker. The public list default sort is newest first; the page size has a default of 10 and a maximum of 50.
- Every class has a docblock with `@since 1.0.4`. Methods and variables are `snake_case`, members are `protected`, and `static::` replaces `self::`.

### 6. API

Storefront (public unless marked):

| Method and path | Purpose |
|---|---|
| `GET /products/{id}/reviews` | Reviews page, summary, and the `is_enabled_reviews` / `is_enabled_star_ratings` flags. Params: `rating`, `verified`, `sort_by`, `sort_order`, `page`, `limit` |
| `GET /products/{id}/reviews/eligibility` | The eligibility result for the current visitor |
| `POST /products/{id}/reviews` | Submit one review; throttled; honeypot field |
| `POST /account/orders/{id}/reviews` | (logged in) Bulk submit for one order |
| `GET /account/reviewable-items` | (logged in) Delivered items waiting for a review |
| `PUT /account/reviews/{id}` | (logged in) Edit own review |
| `DELETE /account/reviews/{id}` | (logged in) Delete own review |

Admin (`AdminMiddleware`):

| Method and path | Purpose |
|---|---|
| `GET /reviews` | List with `status`, `rating`, `product_id`, `search`, sort, page; returns `reviews` (the paginated list) and `counts` (by status) |
| `GET /reviews/summary` | Store-wide rating summary plus `pending_count` and `needs_reply_count` |
| `GET /reviews/{id}` | One review with replies |
| `PATCH /reviews/{id}/status` | Set status |
| `POST /reviews/bulk` | `approve`, `unapprove`, `spam`, `hide`, `delete` for a list of IDs |
| `DELETE /reviews/{id}` | Delete one review |
| `POST /reviews/{id}/replies` | Add a reply |
| `PUT /reviews/{id}/replies/{reply_id}` and `DELETE` | Edit or delete a reply |

- Static admin paths (`/reviews/summary`, `/reviews/bulk`) are registered before `/reviews/{id}`, and `{id}` routes get a digit `where` constraint, as the wishlist routes do.
- Responses use the project's `{data, message}` shape and `Resource::paginated()`. Correctable failures answer 422, 404 or 409, never 500, as the `user-facing-error-status` spec requires.
- Public replies show the store name (general settings `store_name`) as the author, never the admin user.
- The public throttle uses the framework `->throttle()` route method like checkout and coupon routes. Exact numbers are chosen when the routes are written. The honeypot is a hidden request field that is dropped silently when filled: the response looks like success, nothing is stored.

### 7. Rules decided here (assumptions to confirm in review)

- `content` is optional; when present it is 20 to 1500 characters. The product modal says "at least 20 characters" and the order modal says optional, so the rule that fits both is "optional, but not tiny".
- Editing a review under `manual` moderation sends it back to `pending`. A `spam` or `hidden` review keeps its status.
- An unreviewed item can be reviewed from the order screen with no time limit.
- `unapprove` sets `pending`. A `spam` or `hidden` review is restored with `approve` or `unapprove`.

## Risks / Trade-offs

- [Sorting by a live aggregate gets slow on very large catalogs] → Nothing here sorts products by rating. The `(product_id, status, rating)` index keeps `with_count`/`with_avg` cheap. If it is slow on a real store, add cached columns behind `approved_reviews()` and `summary()`.
- [Guests can use many emails to review one product repeatedly] → Throttling, the honeypot, and manual moderation (the default) limit this. It cannot be fully stopped without accounts.
- [`verified_buyers` default blocks stores whose orders never reach `delivered`] → Admin screens mark orders as delivered; the setting can be changed to `logged_in` at any time. The rule is in one method.
- [The email unique key limits email length to 191] → Validation refuses longer addresses with 422; real addresses do not reach this length.
- [A duplicate-key race returns the database error type] → The service maps it to the same 409 as the pre-check, and a test covers it.
- [Review edit returns an approved review to `pending`] → This is the safe default for `manual`; it is documented and tested.
- [New settings keys are stored data] → Needs owner approval before apply (rule 4.5). They are additive, validated, and defaulted from JSON.

## Migration Plan

1. Add `CreateReviewsTable` and `CreateReviewRepliesTable`, register them in order after `AddMethodToOrderCouponsTable` under `// Since v1.0.4`. Fresh installs and upgrades run the same sequence through the existing migrator. Each `down()` drops its table (replies first).
2. Add the setting defaults to the product settings JSON. No stored option is rewritten.
3. Ship the routes and code. With `is_enabled_reviews` off (the default for every existing store) the public endpoints answer with empty data and the submit paths refuse with 403, so nothing visible changes.
4. Rollback: remove the code; the empty tables and unused setting keys are harmless. Do not edit a released migration.

## Corrections during implementation

<!-- Record here any place where the plan above turned out wrong, with the date and what changed. -->

2026-11-27, storefront, admin, replies and product fields:

- **Hooks live in the Actions.** `ReviewService` and `ReviewReplyService` only talk to the database. The Actions fire `REVIEW_CREATED`, `REVIEW_STATUS_CHANGED`, `REVIEW_DELETED` and `REVIEW_REPLY_CREATED`, so a bulk action can fire them after the commit. A new `CreateReviewReplyAction` and `BulkReviewAction` follow this rule.
- **Throttle and limits chosen.** The public submit route allows 5 requests a minute per visitor (`->throttle(5, 1)`); every attempt counts, also a refused one. The honeypot field is `hp_url`. The admin list page size has a default of 10 and a maximum of 100.
- **Request fields are checked before eligibility.** A guest body with no name or email answers 422 before the eligibility reason (401, 403, 404, 409) is known. A full body shows the reason. This is documented in `docs/reviews.md`.
- **Eligibility endpoint answers 200** for every reason, including `product_unavailable`. Only the submit paths turn a reason into a status.
- **Rating fields.** `ProductService::paginated()` has a new optional last parameter `$with_ratings`. Only the shop page passes `true`, and when reviews are on it adds the approved review count and average to the product query. `ReviewService::review_count()` and `rating_average()` read them, and `ShopProductResource` never queries by itself, so cards from the wishlist show `0` and `null`. `ProductResource` reads `ReviewService::summary()` with one query, because a product from create, update or show is loaded without the aggregates, so the admin product response is still true.
- **Admin list entry.** `customer` holds `name`, `email` and `user_id`. `is_verified` stays a review field. The admin product data is `product` with `id`, `title` and `slug`.
- **Test fixture.** `created_at` is not fillable, so `make_review()` sets it with an update query.

2026-11-30, list code aligned with the other services:

- **Same shape as Coupon, Brand and Category.** The admin list builds its query inside `paginated()` (no `list_query()` helper, because it has one caller; the other services have one for `paginated()` and `all()`) and pages it with `Pagination::LIMIT` and `$filters->page ?? 1`. The admin result is wrapped in `ListPaginator::from()`. The service no longer clamps the page size and the `DEFAULT_LIMIT`, `MAX_LIMIT` and `ADMIN_MAX_LIMIT` constants go away.
- **Naming follows the other services.** The admin list is `paginated()`, as in Coupon and Brand. The public list is `paginated_for_product()`, as `paginated_for_order()` in `OrderActivityService`.
- **The size cap moves to validation.** `ReviewListRequest` allows `limit` up to 50 and `AdminReviewListRequest` up to 100. A larger value answers 422 instead of being cut silently. The default stays 10, because `ListFilterDTO::$limit` is 10 and `Pagination::LIMIT` (15) is only the fallback for a null value, as in the other services. All of this is unreleased, so no released surface changes.
- **Product rules live in `ProductService`.** The published-product lookup is `ProductService::find_published_or_fail()`, not a review method. `WishlistService::add_item()` and `ReviewEligibilityService` still have their own inline copies; they are not changed here.
- **Write methods take an ID or a DTO, like the other services.** `update(UpdateReviewDTO $dto)`, `set_status(int $id, $status)` and `delete(int $id)` find the review themselves. The Actions still check the owner first (`find_owned_or_fail()`, as `AddressController` does for addresses) and read the previous status, so a status change or a delete finds the review twice. The cost is accepted for the same shape in every service. `BulkReviewAction` loops over these methods inside its transaction, because a builder-level bulk `UPDATE` would not set `updated_at`.
- **Order review entries are DTOs.** `CreateOrderReviewsAction::execute()` takes `CreateReviewDTO[]`, as `CreateCurrencyDTO::from_list()` is used for lists in `CurrencyController`. The action always sets `user_id` and `order_item_id` itself, so a request cannot choose them.
- **Open point.** If `where_any()` with `like` does not escape `%` and `_`, that is a framework gap. Report it; do not add a workaround here.
