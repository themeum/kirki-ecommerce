# Design

## Context

See `proposal.md` for the motivation and `specs/` for the behaviour. This design covers the Kirki builder module (`kirki/`) only. The backend is in place on this branch (merged from `feat/product-reviews-backend`) and is described in `docs/reviews.md` and `openspec/changes/add-product-reviews-backend/`.

What exists today and shapes the approach:

- **Backend contract.** `ReviewService::paginated_for_product(int $product_id, ReviewListFilterDTO $filters)` gives a page of approved reviews (`id`, `rating`, `title`, `content`, `author_name`, `is_verified`, `created_at`, `replies`). `ReviewService::summary(int $product_id)` gives `count`, `average`, `breakdown` (5 to 1) and `verified_count`. `ReviewService::review_count()` and `rating_average()` read the aggregates that `ProductService::paginated(..., $with_ratings = true)` loads. `ReviewEligibilityService::check(int $product_id, int $user_id)` gives `can_review`, `reason`, `would_be_verified`, `requires_guest_fields` and `own_review`. The list filters are `rating` (1 to 5) and `verified`; the sorts are `created_at` and `rating`, `asc` or `desc`.
- **Backend REST** (used by the browser): `POST /account/reviews` (logged-in customers only, honeypot `website`; correction 2026-12-21), `PUT /account/reviews/{id}`, `DELETE /account/reviews/{id}`. Errors: 422 with `errors` keyed by field; 401, 403, 404 or 409 with a reason from the eligibility rule.
- **Settings.** `is_enabled_reviews` (master switch) and `is_enabled_star_ratings` (draw stars or not), plus the backend's `review_permission` and `review_moderation`. The module reads them through the backend services; it adds no setting.
- **Module pattern.** Each `kirki-ecom-*` element has a factory keyed by `properties.type`, a base class and a canvas component. Rendering goes through `ElementGenerator`. `kirki-ecom-wrapper` types `review-form-popup`, `rating`, `rating-breakdown` and `rating-stars`, `kirki-ecom-meta` types `rating`, `rating-average` and `rating-count`, `kirki-ecom-action` type `submit-review` and the items type `review-images` exist as stubs.
- **Filters today.** `FilterWrapper`, `FilterItems`, `FilterController` (`/filters/render`, `/filters/count`) and `kirki/src/preview/scripts/filter/` work only with product collections (`PRODUCTS_TYPE` in `constants.js`, `ProductCollection` in the controller). Filter values live in the page URL (`?filter[color]=1,2`, `?sort=`).
- **Kirki visibility conditions.** `Preview::recGenHTML()` calls `HelperFunctions::checkVisibilityConditions($element, $options)` for every element, with the collection item's render options. Each condition carries a `source`, and Kirki calls `apply_filters('kirki_visibility_condition_check_' . $source, false, $condition, $options)`. The editor gets its field list from `kirki_visibility_condition_fields` with the collection data. So the module can add its own source without a Kirki change.

## Goals / Non-Goals

**Goals:**
- Build every part of the prototype's review section that the backend has data for, with `kirki-ecom-*` elements that the designer can restyle.
- A form structure that the coupon and checkout forms can reuse with one new form class, one endpoint and one preset.
- No backend change and no Kirki core change.

**Non-Goals:**
- Photos, the lightbox, the "Edited" label, the "With photos" and "Critical" filters (no backend data).
- Account-page review screens (`/account/reviewable-items`, order reviews) and the admin Reviews page.
- Sorting products by rating.

## Decisions

### 1. Filters for any collection source

- A collection source declares its filters and sorts (`filters()`, `sorts()`) as `ProductCollection` does. `FilterWrapper`, `FilterItems` and `FilterController` get the source from `CollectionRegistry` by the linked collection's type, not a fixed `ProductCollection`.
- `kirkiCollections` (frontend) gets a flag `hasEcomFilters` per collection. `filter.js`, `collections.js` and `summary.js` use it instead of `collectionType === PRODUCTS_TYPE`. `getTargetCollections()` keeps its rule: the linked collection, or every collection of the same source on the page.
- A filter option list can be single choice (`selection: 'single'`): picking an option clears the others of that key. The rating filter uses it.
- **URL keys.** A product page can hold a product collection (related products) and a review collection. The review filters use the key `review_rating` (the breakdown and the All / Verified / 5 stars / Critical filter share it, as in the plugin's section) and the sort uses `review_sort`, so they never touch the product filters or the product `sort`.
- Alternative considered: a review-only toolbar script. Rejected: the sort and filter wrappers, chips and counts already exist and the next sources (orders, wishlist) need the same.

### 2. Form and input elements

```
kirki-ecom-form   type: review | (later: coupon, checkout-…)   FormFactory
│  Base EcomForm: <form kirki-ecom-form="review" novalidate data-endpoint data-method>,
│  REST nonce, hidden context (product_id, review_id), honeypot field
├─ div (Kirki)                       one field group; the designer styles it
│  ├─ label (Kirki)
│  │  the blocks below sit in one kirki-ecom-item type: field-state per state (default | error)
│  ├─ kirki-ecom-input  type: text | email | textarea | rating | hidden   InputFactory
│  │     properties.field = server key (title, content, rating)
│  │     Base EcomInput: name, value, required, minlength, maxlength from the form class
│  ├─ kirki-ecom-meta   type: field-error  (properties.field)
│  └─ kirki-ecom-meta   type: field-count  ("0 / 1500")
├─ kirki-ecom-action  type: form-submit | form-cancel
└─ instance           assetId: form  (default: Cancel, Submit | submitting | success | fail)
```

- Only two new elements, because a form and an input need their own tag, attributes and behaviour. Field groups and labels are plain Kirki elements. Errors and counters are metas, submit and cancel are actions. The form states are an instance of the `form` library asset, and the field states are items (corrections 2026-12-21 and 2026-12-23).
- **Rules live in the form class.** `ReviewForm::fields()` returns each field with its rules, copied from the backend request (`rating` 1 to 5 required, `title` up to 150, `content` 20 to 1500 when given). `EcomInput` writes them as HTML attributes. The server stays the authority; the browser check only saves a round trip.
- **The rating input** is a `kirki-ecom-input` type `rating`: a radio group of 5 stars with a hidden value, plus a label meta that shows the word for the value (Poor … Excellent). The star icons are child elements, so the designer can change them.
- **One shared script** (`kirki/src/preview/scripts/form/`): checks the fields, sends the form as JSON to `data-endpoint` with `X-WP-Nonce`, writes 422 `errors` into the matching `field-error` metas, switches the states of the form instance and of the fields, and fires `kirki:ecom-form-submitted` with `{ type, data }`. It knows nothing about reviews.
- **A new form type later:** one form class (rules and endpoint), one preset. Inputs, errors, states and the script stay the same.
- Alternative considered: a `kirki-ecom-wrapper` type `form` and action types for inputs. Rejected: a wrapper is not a `<form>`, and input attributes would spread over the action renderers.

### 3. Review collection and resource

- `ReviewCollection` (collection type `kirki_ecommerce_reviews`, item type `kirki_ecommerce_review`) takes the product from its parent, as `ProductCollection::related_filters()` does: on a product page the parent type is `kirki_ecommerce_product` and the parent id is the product. Without a product parent (editor, other pages) it shows sample reviews (decision 6).
- `kirki/core/Resource/ReviewResource.php` is the only file that calls the backend: `ReviewService::paginated_for_product()` with a `ReviewListFilterDTO` built from the review URL keys, `summary()`, and `ReviewEligibilityService::check()`. It returns plain arrays.
- Each review item array gets the API fields plus `time_ago` (from `created_at`, with `human_time_diff()`), `has_reply`, the first reply's text and the store name as its author, and `is_mine` (the review id equals `own_review.id` from the eligibility answer for the current user).
- Pagination uses Kirki's collection pagination (`load_more`), so "Load more reviews" needs no new script. The total for "Showing X of Y" comes from the paginated result.
- With `is_enabled_reviews` off, the collection is empty and the review section renders nothing (decision 5).

### 4. Rating data on products

- The `rating`, `rating-average` and `rating-count` metas read `rating_average` and `review_count` from the product array. The module `ProductResource` adds both: lists through `ProductService::paginated(..., true)` and `ReviewService::review_count()` / `rating_average()`, one product through `ReviewService::summary()`.
- The `rating-breakdown` wrapper repeats its item for 5 to 1 stars with the count and the percent (`--kecom-rating-percent` CSS variable for the bar width). Each row is a `review_rating` filter option, so a click filters the list.
- `rating-stars` draws the filled stars from the average: the item sets `--kecom-rating-fill` (0 to 100 percent), so the designer's star icons can be masked by CSS. When `is_enabled_star_ratings` is off, the star wrappers render nothing.

### 5. Conditional parts: Kirki visibility conditions

- The module registers the condition source `kirki-ecommerce` in `KirkiCore`: `kirki_visibility_condition_fields` adds a "Review" group for review collections (`is_verified`, `has_reply`, `is_mine`) and a "Reviews" group for any element (`is_enabled_reviews`, `is_enabled_star_ratings`). `kirki_visibility_condition_check_kirki-ecommerce` reads the value from `$options['kirki_ecommerce_review']` or from the settings.
- The Verified/Guest badge, the store reply block and the own Change/Delete links are plain elements with a condition. No special renderer is needed.
- First task of the group: confirm in the editor that the field list shows for a module collection and that the saved condition keeps `source: 'kirki-ecommerce'`. If it does not, fall back to server-side states (the `data-ecom-state` pattern of the product ribbon) and record a correction here.

### 6. Editor canvas

- On the canvas, and on a product with no approved reviews in the editor preview, the collection shows 3 sample reviews (one verified with a reply, one guest, one short). The summary metas show sample numbers. On the live frontend a product with no reviews shows the empty state the designer adds to the collection.

### 7. Review form and the write button

- The review form is a prebuilt (`kirki-ecom-form` type `review`) that the designer drops on the page; it is not a library asset and not in a popup (correction 2026-12-14). Replaced by decision 8 (correction 2026-12-24): the form is in the `review-form-popup` global asset. `ReviewForm` sets `data-endpoint`: `POST /account/reviews` for a new review, or `PUT /account/reviews/{id}` with the own review's values for an edit.
- The `submit-review` action renders one of four states from `ReviewEligibilityService::check()`: `write` (`can_review`), `edit` (`own_review` present), `login` (`login_required`, links to the account login page), `blocked` (other reasons, with a translated note: `purchase_required` "Only verified buyers can review this product", `disabled` hides the action). Only logged-in visitors review, so the form has no name or email field (correction 2026-12-21).
- The own review's "Delete" link is a `kirki-ecom-action` type `delete-review` that calls `DELETE /account/reviews/{id}` after a confirm step in the page (no browser `confirm()`).
- After `kirki:ecom-form-submitted` with type `review`, the review script reloads the review collection (`reloadCollection()`), the summary and the write button. With `manual` moderation the success state shows the backend message ("waits for approval"), and the list does not change.

### 8. Review form popup (global asset)

```
templates/review-form-popup/base.json      library asset, category and conventions of quick-view-popup
states  (assetId: review-form-popup)
├─ kirki-ecom-wrapper  type: review-form-popup  state: default   ReviewFormPopupWrapper
│  │  settings: overlayBackground, overlayCloseBtn, closeOnOutsideClick (ReviewFormPopupSettings)
│  ├─ kirki-ecom-meta  type: overlay
│  └─ div (Kirki)      Content, the box: close button (data-ecom-close), then
│     └─ kirki-ecom-form  type: review   (fields, field states, form instance, Cancel, Submit)
```

No `loading` state, as `quick-view-popup`: the footer copy is the `default` state. The content is a `div`, because the
overlay setting (`toggleOverlay()`) takes a `div` child as the content.

- **Same path as quick view.** `review-form-popup` is listed in `GlobalAssetRegistry::ASSETS`. `SubmitReviewAction` and `EditReviewAction` use `OpensGlobalAssets` with the setting key `popup` (`data-ecom-popup="review-form-popup"`, `data-product-id`), so the footer has the hidden copy. A click calls `openGlobalAsset('review-form-popup', { productId, trigger })`, and `GET /global-assets/review-form-popup?product_id=` renders the form with `kirki_ecommerce_product` and the visitor (X-WP-Nonce). `ReviewForm` sets the endpoint and fills the saved review itself, so the edit needs no extra code.
- **Settings** are the wrapper's own, edited in Library Edit and printed as `data-ecom-settings`: overlay background, close button and close on outside click, the keys of `QuickViewOverlaySettings` (`overlayBackground`, `overlayCloseBtn`, `closeOnOutsideClick`). `globalAssets.js` already reads them. The position is a setting too, center by default, so the default animation is the centered zoom.
- **Buttons.** The button's custom settings show the popup it opens and an "Edit response component" link to Library Edit, like `QuickViewSettings`. The prebuilt buttons save `settings.popup: "review-form-popup"`.
- **Close.** The close button (`data-ecom-close`), Escape, an outside click (when set) and the form's Cancel (`form-cancel` already closes the global asset it is in).
- **After a save.** The success state shows for `SUCCESS_CLOSE_DELAY` (2500 ms, so "waits for approval" can be read), then `closeGlobalAsset()` and `refreshReviews()`. If the shopper closes it first, the reviews still reload. `openGlobalAsset()` loads the asset again on each open, so the next "Change your review" has the new values. A fail keeps the popup open with "Try again".
- **Not on the page.** The review form is removed from `reviews-section.json` and `product-details.json`, and `review-form` is removed from the "Rating & Review" group of `product/all.json`. The file `review-form.json` stays, so the change can be reverted. `goToForm()` stays for a button without a popup (a page built before this change).
- **Alternative considered:** keep the form on the page, shown in place on the canvas and opened as a mounted popup on the frontend (`openMountedAsset()`, like the filter drawer). Rejected 2026-12-24: the popup is to be a normal global asset, designed once in the Library.

### 9. Form buttons in the form asset, words from the form class

```
instance assetId: form   (inside kirki-ecom-form)
└─ states
   ├─ default      Buttons row: kirki-ecom-action form-cancel  > kirki-ecom-meta form-button-label  (word: cancel)
   │                            kirki-ecom-action form-submit  > kirki-ecom-meta form-button-label  (word: submit)
   ├─ submitting   "Submitting…"
   ├─ success      message, Done (form-cancel)
   └─ fail         message, Try again (form-retry)
```

- **The states replace the buttons.** Cancel and Submit move from each form into the `default` state of the shared `form` asset. `FormInstance` and `form.js` already show one state at a time, so no script change is needed: in `submitting`, `success` and `fail` the buttons are hidden. The buttons still sit inside the `<form>`, so Submit submits it and the form's own `data-endpoint` is used.
- **Words at render time.** `EcomForm::context()` adds `labels` (default `[]`), from a new `labels()` method of the form class. `ReviewForm::labels()`: `submit` "Submit review" ("Update review" when the visitor has a review), `cancel` "Cancel", with `__()`. The new meta `form-button-label` (`FormButtonLabelMeta`) shows the word of the button it sits in: `FormButtonAction` passes its own key to its children as the `ecom_form_button` render option (`form-submit` → `submit`, `form-cancel` → `cancel`, `form-retry` → `retry`), and the meta reads `ecom_form['labels'][ecom_form_button]`. Without that key it keeps its designed text. No renderer checks the form type.
- **Canvas.** The meta shows its designed text and has no setting: the word always belongs to the button around it, so it cannot show the submit word in the Cancel button. The meta never changes the button's role or the API call: the role comes from the button's action type, the call from the form class. A designer who wants fixed words replaces the meta with plain text.
- **Alternatives considered:** a CSS rule that hides the form's own buttons outside `default` (keeps a styled empty row, and the words stay in each form); one `form` asset variant per form type (a new variant file per form, and the words cannot follow new or edit). Rejected 2026-12-28.

### 10. Files

```
kirki/core/Collections/ReviewCollection.php              new; listed in CollectionRegistry::SOURCES
kirki/core/Resource/ReviewResource.php                   new; the only caller of the review services
kirki/core/Resource/ProductResource.php                  + review_count, rating_average
kirki/core/Renderers/Form/                                new: FormFactory, Base/EcomForm, ReviewForm
kirki/core/Renderers/Input/                               new: InputFactory, Base/EcomInput, RatingInput
kirki/core/Renderers/Meta/                                RatingMeta, RatingAverageMeta, RatingCountMeta (real data),
                                                          FieldErrorMeta, FieldCountMeta, ReviewTotalMeta, ReviewShowingMeta,
                                                          ReviewTimeMeta and review field metas
kirki/core/Renderers/Actions/                             SubmitReviewAction (states), FormSubmitAction, DeleteReviewAction
kirki/core/Renderers/Item/FieldStateItem.php              new; one state of a field
kirki/core/Renderers/Instance/FormInstance.php            new; the states of the form asset
kirki/assets/presets/templates/form/                      new `form` asset; listed in index.json
kirki/core/Renderers/Wrapper/RatingBreakdownWrapper.php   new; rating-stars wrapper
kirki/core/VisibilityConditions.php                       new; hooked in KirkiCore
kirki/core/Renderers/Wrapper/ReviewFormPopupWrapper.php   new; the review form popup (decision 8)
kirki/core/Renderers/Meta/FormButtonLabelMeta.php        new; button words from the form class (decision 9)
kirki/assets/presets/templates/review-form-popup/         new `review-form-popup` global asset; listed in index.json;
                                                          base.json (the popup) and inline.json (the inline edit variant)
kirki/assets/presets/templates/review-form/               new hidden `review-form` asset: the states of both variants
                                                          (correction 2026-12-31, one form); listed in index.json
kirki/core/Renderers/Actions/EditReviewAction.php         renders the inline variant in place (correction 2026-12-31)
kirki/core/Renderers/Wrapper/FilterWrapper.php, Items/Base/FilterItems.php, Http/Controllers/FilterController.php
                                                          source-aware
kirki/src/Elements/EcomForm/, EcomInput/                  new canvas components and settings
kirki/src/preview/scripts/form/, review/                  new
kirki/src/preview/scripts/filter/*                        source-aware
kirki/assets/prebuilts/product/reviews/                   new; "Rating & Review" group in product/all.json
kirki/assets/presets/templates/ (product details)         + review section; version bump in index.json
kirki/docs/ecommerce-module.md, product-details.md, README.md
```

- Module PHP follows the plugin style (`phpcs.xml.dist`, PSR-12, `protected`, `static::`, `[]`). Module JS follows Kirki's style. JS uses Kirki only through `window.kirki` and `kirki/src/preview/kirki.js`.

## Risks / Trade-offs

- [Visibility conditions may not reach module collection items in the editor] → First task checks it; the fallback is server-side states (decision 5).
- [Server-side eligibility and `is_mine` break full-page caching] → The review section depends on the visitor. Page caches already skip logged-in users. For guests the answer is the same for every guest, so a cached page stays correct.
- [The generalised filter scripts can break the product filters] → The product filter behaviour must stay the same; each filter task re-checks the shop page filters, search, chips and counts.
- [The review URL keys add a second sort key on product pages] → They are prefixed (`review_*`), so they cannot collide with product keys.
- [Rules copied from the backend request can drift] → The form class reads them in one place; the server still validates. A task compares them with `ReviewCreateRequest` when the backend changes.

## Migration Plan

1. The backend migrations must run on the dev site (`kirki_ecommerce_reviews`, `kirki_ecommerce_review_replies`) before the review tasks can be tested.
2. Ship the module code and prebuilts. Existing pages do not change until a designer inserts a review prebuilt or re-inserts the product details template.
3. Rollback: remove the code. No stored data is written by the module.

## Corrections during implementation

<!-- Record here any place where the plan above turned out wrong, with the date and what changed. -->

2026-12-11, group 1 (filters):

- **Kirki already scopes filter keys per source.** The collection bridge passes a source only the keys it lists in `filters()` and `sorts()`, and `UrlFilterTargets` sends a URL key only to the linked collection. So the filter system did not need a source lookup everywhere. Only two things were product-only and mattered: the sort options (`SortItems`) and the missing product context of a review filter. `SortItems` and `SortLabelMeta` now read the options of the source that lists the key (`CollectionRegistry::sort_options()`), and `FilterWrapper` passes the product page's product as `parent_id` (`data-parent-id`, `parentId` in `/filters/render`).
- **No `hasEcomFilters` flag.** `getTargetCollections()` takes the linked collection of any source. Unlinked filters still go to every product collection.
- **Single choice is a wrapper type, not a setting.** `FilterItems::SINGLE_CHOICE_TYPES` (`sort`, `filter-rating`) renders radios, so the browser keeps one value. No script change.
- **Not changed:** `/filters/count`, `FilterWrapper::default_key()` and the chip titles stay product-only. Review filters always have a key and do not use the Apply count or chips.

2026-12-11, group 2 (forms):

- **Event name** is `kirki:ecom-form-submitted` (`FORM_EVENTS.SUBMITTED` in `customEvents.js`), to match the module's other events (`kirki:ecom-cart-update`).
- **Two more metas:** `rating-label` (word of the picked rating) and `form-message` (the server's message) are in `FieldMeta` with `field-error` and `field-count`.
- **No placeholder setting:** a placeholder is a normal Kirki attribute on the input.
- **Backend note:** the 422 messages of the review requests have an empty field label ("The  field is required."). The form shows them as they come. Fix in the backend request classes if wanted.

2026-12-11, group 3 (display):

- **Visibility conditions work** without a Kirki change (task 3.1). Decision 5 stays.
- **No rating-breakdown or rating-stars wrapper.** The breakdown is the `filter-rating` filter (rows are its options, with count and percent), so a row click filters the list through the normal filter path. The stars are the existing `rating` meta, which marks its star children with `data-rating-active` and sets `--kecom-rating-fill`.
- **No review metas.** Review fields are collection fields; Kirki's bound text shows them. Only `rating` (review or product) and `rating-percent` are module metas. `review-total` and `review-showing` are dropped.
- **Product ratings cost one query per product**, because `ProductService::paginate_with_variants()` does not load the rating aggregates and the backend is out of scope. Add the aggregates there later (`ponytail:` note in `ProductResource`).
- **New library assets need a library refresh** on a site before they render (`LibraryAssetService::refresh('ecommerce')`, which the editor runs).


2026-12-14, REST URLs:

- **No hand-written REST paths.** `kirki/core/Helpers/UrlHelper.php` holds every route the module calls, by name and API version (`v1` = `kirki/ecommerce/v1`). PHP calls `UrlHelper::api()` / `UrlHelper::method()`; JS reads `window.wp_kirki_ecommerce.routes` through `src/utils/apiRoute.js`. `ReviewForm` prints the full URL in `data-endpoint`. `restUrl` and `KIRKI_ECOM_ELEMENTS_REST_NAMESPACE` are gone. The framework cannot build URLs of named REST routes (`SiteRouter::url()` is for site routes only), and the framework and backend stay unchanged for now; when the framework gets that, `UrlHelper` can read the plugin's named routes instead of its own table.
- **Group 4** adds its routes there first: `reviews.delete` (`DELETE account/reviews/{id}`) for task 4.4.

2026-12-14, Insert panel:

- **Review parts are prebuilts, not library assets.** The review section, summary (rating breakdown), review list, toolbar (rating filter and sort), write button and review form are droppable prebuilts in `kirki/assets/prebuilts/product/reviews/`, listed in `product/all.json` as an element group titled "Rating & Review" (the sub heading under Product). There is no "Reviews" group in `filters/all.json`.
- **The review form is inline.** It is a prebuilt dropped on the page, not a preset inside the `review-form-popup` global asset. The `submit-review` action in the `write` and `edit` states takes the shopper to the form on the page (scroll and focus its first field). The `review-form-popup` wrapper type stays as an unused stub; it is not removed in this change.
- **The rating filter stays a library asset.** `filter-rating-item` and `collection-filter-rating` stay in `assets/presets/index.json`, because the filter render endpoint renders option rows from an item asset id and Kirki's "Filter & sort" inserts filters from an asset, as for every other filter. The toolbar prebuilt uses them like the Shop Page uses the other filters.

2026-12-14, groups 4 and 5:

- **Stateful actions.** `submit-review` and `delete-review` extend `Actions/Base/StatefulAction.php`. It picks the state, passes it down as the `ecom_action` render option, and the `action-state` items (`ActionStateItem`) hide unless they are that state. The canvas shows `settings.state` (`src/Elements/EcomAction/actionStates.js`). The old `SubmitReviewSettings.js` (the "Show: Review form" popup picker) is removed.
- **Blocked reason** is a new meta `review-notice` with the plugin's own text (`ReviewIneligibleReason::get_messages()`, through `ReviewResource::eligibility()['message']`).
- **New condition** `requires_guest_fields` for the guest name and email group.
- **Bug fixed from group 3:** `filter-rating` was missing in `WrapperFactory` and in `FILTER_ITEM_ASSETS`, so a rating breakdown dropped on a page rendered as an empty wrapper.
- **Product Details is a prebuilt**, not a library asset, so task 5.2 needs no version bump. Its root becomes a column, with a new "Product main" row for the gallery and the information, then the review section.
- **Star colors.** `src/preview/scripts/review/styles/rating.scss` dims stars without `data-rating-active`, because Kirki class styles cannot target that attribute.
- **Reload after a change** uses a fresh page load and replaces parts by Kirki id, instead of new JSON endpoints, so the server stays the single renderer.

2026-12-21, form states and guest reviews:

- **The form states are a library instance.** Each form holds an `instance` of the `form` asset (`assets/presets/templates/form/base.json`), a `states` root with `default` (empty), `submitting`, `success` and `fail`, like add to cart. `FormInstance` renders every state as `data-form-state` and hides all but `default`; `form.js` switches them. `FormStateItem`, the `form-state` item type and the State setting of the form are removed. Reason: the designer edits the messages once in Library Edit, not in every form. A `form-state` item in page data or a prebuilt no longer hides, so all its states would show at once: do not bring those blocks back when the prebuilt JSON is exported again.
- **No guest reviews.** The backend takes reviews from logged-in customers only (`POST /account/reviews`). The guest name and email fields and the `requires_guest_fields` condition are removed. This replaces the 2026-12-14 note about that condition.

2026-12-23, field states:

- **A field has one block per state.** `kirki-ecom-item` type `field-state` (`FieldStateItem`, `properties.state` `default` or `error`) holds the input as designed for that state, and in `error` also the `field-error` meta. The rating works the same way. The input's right panel has a State setting that picks the state the canvas shows (`settings.preview`).
- **Only the shown input counts.** The server disables the inputs of the hidden state. `setFieldState()` in `form.js` switches the blocks, moves the value, the rating and the focus, and enables the shown input, so each field is sent once.
- **No `error` state in the `form` asset.** The form instance covers the whole form; field errors belong to the fields. An `error` state in the asset was tried and dropped because it repeated the field states.

2026-12-24, review form popup:

- **The review form is a global asset.** It moves into `review-form-popup` (decision 8), with the quick view popup's settings and conventions. It is not on the page and not in the Insert panel. This replaces the "review form is inline" note of 2026-12-14; the `review-form-popup` wrapper type is no longer a stub.

2026-12-28, form buttons:

- **Cancel and Submit are in the `form` asset's `default` state**, so the `submitting`, `success` and `fail` states replace them (decision 9). Their words come from the form class through the `form-button-label` meta. This replaces "`default` (empty)" of 2026-12-21.

2026-12-28, button label key:

- **The label key comes from the button, not from a setting.** The first version gave the meta a Label setting (`properties.label`). It could put the submit word in the Cancel button, so it is removed: `FormButtonAction` passes `ecom_form_button`, and the meta reads it (decision 9).

2026-12-30, states on the popup asset (replaces the first 2026-12-30 note, which put the view rule in `form.js`):

- **Why.** The `form` instance states only replaced the buttons, and the first fix hid the fields with a script rule. The design wants the states on the review popup itself: `default` is the normal form, `success` is the success design with no form element, `fail` is the error design with no form element. `submitting` is the form with all fields disabled and a "Submitting…" button.
- **The states are the `states` root of the `review-form-popup` asset.** It gets four children: `default` (the popup with the form, its fields and its Cancel and Submit buttons), `submitting` (below), `success` (the popup with the success message and "Done") and `fail` (the popup with the error message and "Try again").
- **The form no longer holds a `form` instance.** Cancel and Submit move back into the form, in the `default` state of the popup (the `form-button-label` meta keeps their words). The success and fail designs move from the `form` asset into the popup's `success` and `fail` states. The `form` asset and `FormInstance` stay in the repository, unused by the review form, so saved templates that hold the instance still render; they are removed in a later change.
- **Submitting is a state of the asset.** `submitting` holds a second copy of the form: one input per field (no field states), a disabled look, and a full-width "Submitting…" button without Cancel. The designer edits it in Library Edit like the other states. Before it shows, `form.js` (`fillSubmittingForm()`) puts the typed values in it, disables its controls and makes it `inert`. The form of `default` stays the one that is sent, so it keeps the values for "Try again". This replaces the `action-state` items of the Submit button.
- **Render all states.** The popup is rendered once per state, each copy marked `data-form-state`, and only `default` is shown. `GlobalAssetRenderer` renders through `InstanceFactory`, which gives the asset to `FormInstance`, so there is no rule for one asset id in the renderer. The page footer copy and the live render both do this, so the default copy keeps the typed values while the success or fail copy shows.
- **Script.** After a send, `form.js` shows the popup state that matches the answer (`success` or `fail`) and hides the others. "Try again" (`form-retry`) shows `default` again with the typed values. The message metas and the buttons of `success` and `fail` are outside the `<form>`, so the script finds the form and the messages from the global asset container instead of `closest('form')`. `form-cancel` (Done) still resets the form and closes the asset. A form outside a global asset has no states.
- **Canvas.** The designer edits `success` and `fail` in Library Edit of `review-form-popup`, with the states switcher of the asset, and the popup shows the form as `default`.
- **Alternatives considered:** the `form.js` view rule that hides the fields (first 2026-12-30 note: the success design stayed inside the form and the designer saw the fields next to it in the `form` asset); `submitting` as a state of the Submit button only (the designer did not see it as a popup state).

2026-12-31, inline edit form (a variant of the popup asset):

- **Why.** "Change your review" is to edit the review where it is: the visitor's review hides and the edit form shows in its place. "Write a review" keeps the popup.
- **A Library variant, not a new asset.** `review-form-popup` gets a second variant, `inline` ("Inline edit", `templates/review-form-popup/inline.json`): the same four states (`default` and `submitting` are a `kirki-ecom-form`, `success` and `fail` the message blocks) with no wrapper, wrapper settings, overlay, content box or close button, and the heading "Edit your review". Library Edit shows the four states as canvases. `base` stays the popup.
- **No setting.** Each button shows a fixed variant of the asset that its existing `settings.popup` names: `submit-review` opens `base` as a popup; `edit-review` always renders `inline` (`EditReviewAction::INLINE_VARIANT`). The edit button's "Edit response component" link opens the `inline` variant in Library Edit (`openEcommerceLibraryAssetEdit(assetId, assetVariantId)`). Without `settings.popup` the edit button goes to a review form on the page, as before.
- **Rendered hidden on load, as any asset variant.** `EditReviewAction` renders the variant right after the button, in `<div data-ecom-inline-form hidden>`, through `InstanceFactory` → `FormInstance` → `selected_template()` (all states, only `default` shown). The review item's render options give the product, so `ReviewForm` sets `PUT /account/reviews/{id}`, "Update review" and the saved values itself. The button prints no `data-ecom-popup`, so the popup is not put in the footer. The button shows only on the visitor's own review (`is_mine`), so a page has at most one inline form.
- **Script.** On a click `review.js` moves the container into the review item (the item of the review collection), hides the item's other parts and shows the form. Cancel and Done hide the form and show the review again. After a save the success state shows for `SUCCESS_CLOSE_DELAY`, then `refreshReviews()` replaces the item with the updated review and a new hidden form (Done before the delay reloads at once). `form.js` finds the states and messages of the form in its popup or inline container (`getFormContainer()`), as it did for the popup.
- **Alternatives considered:** a separate asset for the inline form (two assets to keep in step); fetching the variant on click from `GET /global-assets/{asset}` (global assets have no asset-variant parameter, and the popup path would need a variant in the registry, the controller and the footer copy); a "Show" setting on the edit button to pick popup or inline (not wanted: the edit button always edits in place).

2026-12-31, one popup frame, states in a shared `review-form` asset (replaces the four-popup states of the 2026-12-30 note and the four-state `inline` variant of the note above):

- **Why.** Each state of the popup was a full popup (wrapper, overlay, content box, close button), so the designer edited the frame four times and the page swapped whole popups. The popup must have one wrapper, one overlay, one close button and one form, and only the form's content changes per state.
- **The form is the popup box.** `review-form-popup/base.json`: `states` > one wrapper (`default`, the wrapper settings) > overlay meta + `kirki-ecom-form` type `review`. The form has the box style and is the overlay content (`overlayContentPosition.contentId`); it holds the close button (`data-ecom-close`, `type="button"`) and an `instance` of `review-form`. No content `div`: `toggleOverlay()` takes a `kirki-ecom-form` child as the content, and the zoom rule of `globalAssets.scss` targets `> form`.
- **The `inline` variant** is `states` > `kirki-ecom-form` type `review` > the same `review-form` instance, with no wrapper, overlay or close button.
- **The states are a hidden library asset, `review-form`** (`templates/review-form/base.json`, `visibility: false`, element `div`): `states` > four `div`s. `default` holds the fields with their field states and the Cancel and Submit buttons; `submitting` a copy of the fields (one input per field) and a "Submitting…" button; `success` the success message and Done; `fail` the error message and Try again. Both variants show it, so the states are designed once. Library Edit of `review-form` shows the four states; Library Edit of the popup shows the frame with the `default` state.
- **Render.** `InstanceFactory` maps `review-form` (not `review-form-popup`) to `FormInstance`, so the popup and the inline variant render through the normal instance path with their one root state. `FormInstance` renders each state of `review-form` as `data-form-state`, hides all but `default`, and disables the inputs of the hidden states, because the submitting copy now sits in the same `<form>` and must not be sent. The `form` asset has no inputs in its states, so it is not changed by this.
- **Script.** The states, their buttons and their message metas are inside the form, so `form.js` works on the form only: `getFormContainer()` and `INLINE_FORM_ATTRIBUTE` are removed from it (`review.js` keeps its own `INLINE_FORM_ATTRIBUTE`), `fillSubmittingForm()` fills `[data-form-state="submitting"]`, and `visibleInputs()` skips the inputs of a hidden form state. `review.js` and `EditReviewAction` are unchanged.
- **Alternatives considered:** four root-state popups with one frame used on the page (the canvas still had four frames); `form-state` items directly in the one form (the states would be edited in the popup, but `inline.json` needs its own copy of them, and wrapper edit shows all four states); every state as its own `kirki-ecom-form` in `review-form` (four `<form>`s and honeypots).
