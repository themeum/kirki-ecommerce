## Why

The review backend (`add-product-reviews-backend`) is done, but merchants have no screen to read, publish or answer reviews, and the Settings › Products page has no review card. The backend also has more routes than the screens need: 9 admin routes and 7 storefront routes, with single-item twins of bulk routes and an order-only submit route. We build the admin screens now and shrink the API to what the admin design and the storefront design use, before any of it is released.

## What Changes

- Add a "Reviews" item to the WordPress admin sidebar. It opens `#/reviews`. It is always visible, also when reviews are turned off, so a merchant can still manage reviews that customers already wrote.
- Add a new `reviews` feature in `resources/app/features/` with:
  - A summary card: the average rating of all published reviews, one bar for each rating from 5 to 1 with its count, a "To publish" tile (pending reviews) and a "Need a reply" tile (published reviews with no reply). A bar or a tile filters the table.
  - A review table with the columns of the design (review, product, customer, date, actions), a search box (review title and text, author name and email), and a filter popover for status, rating and product. The product filter shows 20 products and loads other products from the server as the merchant types.
  - A row menu: Reply or View reply, Publish or Not spam, Hide from store, Mark as spam, Delete.
  - Row selection with bulk Publish, Hide, Mark as spam and Delete.
  - A review modal that shows the review and one public store reply, which the merchant can post, edit and delete. "Publish and reply" does both in one step.
  - An empty state for a store with no reviews.
- Add a "Reviews" card to Settings › Products: a header switch for `is_enabled_reviews` that collapses the card body when it is off, a "Who can review" select, and a "Review before publishing" switch. The card has no photos switch and no star-rating switch.
- **BREAKING (unreleased API only)** Remove guest reviews: `review_permission` keeps only `verified_buyers` (default) and `logged_in`. Name and email always come from the account.
- **BREAKING (unreleased API only)** Admin API, 9 routes to 5:
  - Keep `GET /reviews` and add a `needs_reply` filter. Each row holds its reply.
  - Keep `GET /reviews/summary`. "Need a reply" now counts every published review with no reply, at any rating.
  - Keep `POST /reviews/bulk` as the only way to change a status or delete. One row is a list with one ID.
  - Replace the three reply routes with `PUT /reviews/{id}/reply` (create or update) and `DELETE /reviews/{id}/reply`. A review has at most one reply.
  - Remove `GET /reviews/{id}`, `PATCH /reviews/{id}/status` and `DELETE /reviews/{id}`.
- **BREAKING (unreleased API only)** Storefront API, 7 routes to 5:
  - Replace `POST /products/{id}/reviews` and `POST /account/orders/{id}/reviews` with one `POST /account/reviews` that takes a list of reviews (one from the product page, several from the order modal).
  - Move the eligibility answer into the `GET /products/{id}/reviews` response as a `viewer` block, and remove `GET /products/{id}/reviews/eligibility`.
  - Keep `GET /account/reviewable-items`, `PUT /account/reviews/{id}` and `DELETE /account/reviews/{id}`.
- Reviews always have a 1 to 5 star rating. The `is_enabled_star_ratings` key stays stored and accepted by the settings API, but no screen or review response uses it.
- Update `docs/reviews.md` and the Bruno requests in `docs/ecommerce/reviews/` to match the new routes.
- Correct the `@since 1.0.4` tags of the review code to `1.1.0`: 1.0.4 is released without reviews, and reviews ship in 1.1.0.
- Out of scope: the storefront screens, review photos, review emails, and a pending-count badge on the sidebar item.

## Capabilities

### New Capabilities
- `review-admin-page`: the admin Reviews menu item and page: summary, tiles, table, search, filters, row menu, bulk actions, review modal with the reply, and the empty state.
- `review-settings-card`: the Reviews card in Settings › Products: the header switch, the "Who can review" select and the "Review before publishing" switch.

### Modified Capabilities
- `product-reviews`: guests can no longer review; one submit endpoint takes one or more reviews; the order-only submit is removed.
- `review-eligibility`: `review_permission` has two values; the eligibility answer moves into the public review list; the order-scoped rule is gone.
- `review-listing-and-summary`: the public list response gets the `viewer` block and loses the star-rating flag.
- `review-admin-management`: the list gets the `needs_reply` filter and the reply in each row; "need a reply" counts every published review with no reply; single-review status and delete routes are removed, and bulk is the only write path.
- `review-replies`: a review has at most one reply, written with one create-or-update route and removed with one delete route.

## Impact

- **Frontend:** new `resources/app/features/reviews/`, a `Reviews` route in `config/route-config.ts`, new endpoints in `config/endpoints.ts`, the router in `routes.tsx`, and the products settings card and form schema with its payload test.
- **PHP:** a new `App\Menu\Reviews` class in `config/menu.php`; review routes, controllers, requests, actions, DTOs, resources, services and constants; `SettingsUpdateRequest`; the integration tests in `tests/Integration/Review*`.
- **REST API:** removed and merged review routes, as listed above. None of them is on `origin/main`.
- **Stored data:** no schema change and no migration. No stored setting changes. A store that saved `review_permission = anyone` on a development build reads as the default after this change.
- **Backward compatibility:** `is_enabled_reviews` and `is_enabled_star_ratings` are released keys. Both keep their names, values and validation. The settings page stops showing the star switch, and the settings save merges keys, so the stored star value stays. No other released surface changes.
