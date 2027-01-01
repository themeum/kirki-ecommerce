# Proposal

## Why

The reviews backend (`feat/product-reviews-backend`, `docs/reviews.md`) gives Kirki eCommerce review data, eligibility, moderation and a REST API. The Kirki builder module (`kirki/`) cannot show or collect reviews yet: the rating metas and the review wrappers are stubs that show sample text, there is no review collection, and the module has no form element. Store designers need to build the review section of the storefront prototype (`storefront-rating&review.html`) in the Builder, with the same `kirki-ecom-*` pattern as the rest of the module.

The module also needs a form structure that the coupon and checkout forms can use later, so this change adds it as a general part, not as review-only code.

## What Changes

- Filters and sorts work with any module collection source, not only product collections. Review collections get a rating filter (one choice), a filter with the options All, Verified, 5 stars and Critical, and a sort.
- Two new elements, `kirki-ecom-form` and `kirki-ecom-input`, each with a factory keyed by `properties.type`, a base class and a canvas component. Errors, counters and submit reuse `kirki-ecom-meta` and `kirki-ecom-action`. The states of the form come from an instance of the new `form` library asset, whose `default` state holds the Cancel and Submit buttons, so the other states replace them; the button words come from the form class through a `form-button-label` meta. The default and error states of a field are `kirki-ecom-item` blocks. One shared frontend script sends a form to the plugin REST API and shows field errors and states.
- A `ReviewCollection` source (reviews of the current product), a module `ReviewResource`, real data in the rating metas and the rating-breakdown wrapper, new metas for review totals, and review fields for Kirki visibility conditions (`is_verified`, `has_reply`, `is_mine`).
- A review form in the new `review-form-popup` global asset, like the quick view popup: designed in Library Edit, with the settings overlay background, close on outside click and close button. It is not on the page and not in the Insert panel. The existing `submit-review` action gets the states write, login and blocked from the backend eligibility answer; "Write a review" opens the popup (the asset's `base` variant) empty. "Change your review" (`edit-review`) does not open the popup: it shows the asset's `inline` variant (the same states, no popup frame) in place of the shopper's review, with the review filled in. After a save the success state shows for a short time, then the popup closes (or the inline form goes) and the reviews reload. The shopper can edit and delete their own review.
- Prebuilts in a new "Rating & Review" group of the Insert panel's Product section, the review section in the product details template, and module docs.
- Out of scope: review photos and a photo lightbox (the backend stores no photos), the "Edited" label and the "With photos" and "Critical" filters (the public API has no data for them), the account-page review screens, and the admin Reviews page (separate changes).

## Capabilities

### New Capabilities
- `kirki-collection-filters`: module filters and sorts for any collection source that declares them.
- `kirki-ecom-forms`: the form and input elements, field errors, counters, submit, states and the shared form script.
- `kirki-review-display`: the review collection, the rating summary on products, review totals and review visibility conditions.
- `kirki-review-form`: writing, editing and deleting a review from the Builder storefront, and the states of the write button.

### Modified Capabilities
<!-- None in openspec/specs. The module has no main specs yet. -->

## Impact

- **Module PHP (`kirki/core/`):** new collection, resource, form and input renderers, new metas, factory entries, visibility-condition hooks in `KirkiCore`. Only `kirki/core/Resource/*Resource.php` calls plugin code (`ReviewService`, `ReviewEligibilityService`, `ProductService`).
- **Module JS (`kirki/src/`):** canvas components and settings for the new elements, a shared form script, and the filter scripts made source-aware.
- **Presets and prebuilts:** new review prebuilts and a product details template change, with a version bump in `kirki/assets/presets/index.json`.
- **Plugin backend:** no change. The module reads the backend API and services as they are.
- **Database and stored data:** no change. Element properties are stored in Builder page data, as for all module elements.
- **Backward compatibility:** `kirki/` is not on `origin/main`, so nothing here is released. The released `is_enabled_reviews` and `is_enabled_star_ratings` settings are only read.
