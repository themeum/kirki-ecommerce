# Proposal

## Why

Kirki eCommerce has two product settings for reviews (`is_enabled_reviews`, `is_enabled_star_ratings`) but no review data, no review API, and no way to moderate. Shoppers cannot rate a product, and merchants cannot see or answer feedback. The new storefront and admin screens need a solid backend first, so the frontend can be built on a stable contract.

## What Changes

- Add two tables: `kirki_ecommerce_reviews` and `kirki_ecommerce_review_replies`. There is no stats table: rating counts and averages are computed live from approved reviews.
- Add a `Product::approved_reviews()` relation, so shop lists load `with_count` and `with_avg` in the same query. The shop and product resources expose the average rating and the review count.
- Add two product settings: `review_permission` (`anyone`, `logged_in`, `verified_buyers`) and `review_moderation` (`auto`, `manual`). The existing `is_enabled_reviews` and `is_enabled_star_ratings` keys stay as they are, and reviews stay off for existing stores.
- Add one eligibility rule that the API and the UI both use: it answers "can this visitor review this product?" and sets the verified-purchase flag at submit time.
- Add storefront APIs: list reviews with summary and filters, check eligibility, submit a review, submit reviews for one order, list delivered items that wait for a review, and edit or delete your own review.
- Add admin APIs: review list with filters, search and status counts; a store-wide summary with "to publish" and "need a reply" counters; status change; bulk actions; and replies (add, edit, delete).
- Add rate limiting, a honeypot field, sanitizing, and hidden author emails on all public endpoints.
- Fire developer hooks for created, status-changed and replied events through `ActionHook`.
- Add `docs/reviews.md`.
- Out of scope: review photos, the storefront and admin screens, review emails, `aggregateRating` in the product JSON-LD, WooCommerce review import, and sorting products by rating.

## Capabilities

### New Capabilities
- `product-reviews`: the review record, its status lifecycle, moderation setting, and submit, edit and delete rules for shoppers.
- `review-eligibility`: the permission setting, verified-buyer detection, the eligibility answer, and the list of delivered items that can be reviewed.
- `review-listing-and-summary`: public review list with filters and sort, the rating summary, and the rating fields on shop and product responses.
- `review-replies`: store replies to reviews and how they appear to shoppers and admins.
- `review-admin-management`: admin review list, filters, search, counters, status changes, bulk actions and access control.

### Modified Capabilities
<!-- None: no existing requirement changes. The shop and product responses only gain new fields. -->

## Impact

- **Database:** two new tables, registered as new create migrations after `AddIsCombinableToCouponsTable`. No released table changes.
- **Stored data:** two new keys in the product settings option. This needs the owner's approval before apply (project rule 4.5).
- **PHP:** new models, constants, services, actions, requests, DTOs, resources, controllers, and hook names. `Product` gains one relation.
- **REST API:** new routes under `/products/{id}/reviews`, `/account/...` and admin `/reviews...`. Existing routes only gain response fields.
- **Docs and tests:** `docs/reviews.md`; unit and integration tests for eligibility, summary, permissions and moderation.
- **Backward compatibility:** every change is additive. Existing settings keys, defaults, routes and response fields keep their meaning.
