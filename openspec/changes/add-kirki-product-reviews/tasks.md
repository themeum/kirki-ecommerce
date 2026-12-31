# Tasks

Conventions for every task: read `.claude/rules/kirki-module.md` and `kirki/docs/ecommerce-module.md` first. Module PHP follows `phpcs.xml.dist` (PSR-12, `protected`, `static::`, `[]`, `defined('ABSPATH') || exit;`). Module JS follows Kirki's style and uses Kirki only through `window.kirki` and `kirki/src/preview/kirki.js`. Only `kirki/core/Resource/*Resource.php` calls plugin code. Do not edit `../kirki`, the backend (`app/`), or `vendor/libraries/framework/src/`. Do not run module build commands or JS linters; the developer builds.

"Verify checks" means: `php -l` on each changed PHP file, `php -d auto_prepend_file=bootstrap/abspath.php vendor/bin/phpcs kirki` (0 errors), `node --check` or an esbuild syntax check on each changed JS file, `npm run typecheck && npm test` in `resources/app/` (no change is expected there, so it must stay as before), and a browser check by the developer of the listed pages.

## 0. Setup

- [x] 0.1 Run the backend migrations on the dev site and confirm the tables `kirki_ecommerce_reviews` and `kirki_ecommerce_review_replies` exist. (The installed version was already 1.0.4, so the update step did not run them; ran `migrator()->run()` through `wp eval`. `wp kirki migrate` is Kirki's own command, not this plugin's.)
- [x] 0.2 Turn on `is_enabled_reviews`, seed 12 approved reviews on one product (mixed ratings, verified and guest, one with a reply), and record the product slug here for the browser checks. (Product `yoga-mat`, id 2: 12 approved, 1 pending, 1 reply on Daniel Kim's 2-star review. Dev settings: `is_enabled_star_ratings` on, `review_permission` `anyone`, `review_moderation` `auto`.)
- [x] 0.3 Run the verify checks for this group.

## 1. Filters for any collection source

- [x] 1.1 Make `FilterWrapper`, `FilterItems` and `FilterController` (`/filters/render`, `/filters/count`, `/filters/render-batch`) find the source through `CollectionRegistry` by the linked collection's type, and verify the product filter REST answers are byte-equal before and after for the shop page filters. (Smaller than planned: Kirki passes each source only its own keys, so only the sort options and the parent product needed a change. `SortItems` reads options by key from `CollectionRegistry::sort_options()`; `FilterWrapper` adds `parent_id` / `data-parent-id`; `/filters/count`, `default_key()` and the chip titles stay product-only because review filters do not use them. 14 pages and REST answers equal before and after.)
- [x] 1.2 Add `hasEcomFilters` to each collection in `kirkiCollections` and replace the `PRODUCTS_TYPE` checks in `kirki/src/preview/scripts/filter/` with it; verify the shop page filters, search, chips, counts, Apply and Clear all still work. (No flag needed: `getTargetCollections()` now takes the linked collection of any source; unlinked filters still apply to every product collection. Only product collections have filters today, so nothing changes for them. Browser check by the developer after a build.)
- [x] 1.3 Add single-choice filter options (`selection: 'single'`) in `FilterItems` and the filter script, and verify that picking a second option clears the first. (By wrapper type, not a setting: `FilterItems::SINGLE_CHOICE_TYPES` makes the inputs radios, which the browser keeps to one value, as the sort does already. No script change.)
- [x] 1.4 Update the "Filters and sorts" section of `kirki/docs/ecommerce-module.md`.
- [x] 1.5 Run the verify checks for this group. (`php -l`, phpcs 0 errors, esbuild syntax check on the changed JS. `npm run typecheck && npm test`: see the final report.)

## 2. Form and input elements

- [x] 2.1 Add `kirki/core/Renderers/Form/` (`FormFactory`, `Base/EcomForm`) and register `kirki-ecom-form` in `ElementGenerator`; verify an unknown type renders a plain `<form>` and does not fail. (Unknown type renders `<form kirki-ecom-form="nope" novalidate>` with no endpoint; render test with a fake `generate_element`.)
- [x] 2.2 Add `kirki/core/Renderers/Input/` (`InputFactory`, `Base/EcomInput`, types text, email, textarea, hidden) that read `properties.field` and the rules of the form type; verify the attributes for each type. (Render test: textarea gets `minlength`/`maxlength`, guest email gets `type="email"`, `required`, `maxlength="191"`.)
- [x] 2.3 Add the `rating` input type (5-star radio group, hidden value, word label) and verify keyboard use (arrow keys, focus ring) and the value sent. (Stars are any children with `data-rating-value`; `role="radio"`, roving `tabindex`, hidden input. Keyboard and focus ring: browser check by the developer after a build.)
- [x] 2.4 Add the `field-error` and `field-count` metas, the `form-submit` and `form-cancel` actions and the `form-state` item to their factories. (The `form-state` item is replaced in group 6.) (Also `rating-label` and `form-message` metas, in `FieldMeta`.)
- [x] 2.5 Add the canvas components and settings in `kirki/src/Elements/EcomForm/` and `EcomInput/` (form type, field, placeholder) and register them. (Placeholder is a normal Kirki attribute, so no own setting.)
- [x] 2.6 Add the shared script `kirki/src/preview/scripts/form/`: browser checks, JSON send with `X-WP-Nonce`, 422 `errors` to error metas, states, counters, and the `kirki-ecom:form-submitted` event; verify each path with a test form that posts to `POST /products/{id}/reviews`. (Event name `kirki:ecom-form-submitted`, the module's event prefix, not `kirki-ecom:form-submitted`. The 422 answer shape was checked with curl; the full browser path is for the developer after a build.)
- [x] 2.7 Add a "Forms" section to `kirki/docs/ecommerce-module.md` (element tree, how to add a form type) and the new folders to `kirki/README.md`.
- [x] 2.8 Run the verify checks for this group. (`php -l`, phpcs 0 errors on the new files, esbuild syntax check.)

## 3. Review display

- [x] 3.1 Check that Kirki's visibility condition editor lists fields from `kirki_visibility_condition_fields` for a module collection and saves `source: 'kirki-ecommerce'`. Record the result in design.md. If it fails, switch decision 5 to server-side states before the next tasks. (Passes by reading Kirki: `GroupItemPopover.js` saves `source: field.source`, `HelperFunctions::checkVisibilityConditions()` calls `kirki_visibility_condition_check_<source>`. Decision 5 stays.)
- [x] 3.2 Add `kirki/core/Resource/ReviewResource.php` (page, summary, eligibility, item arrays with `time_ago`, `has_reply`, first reply, `is_mine`) and verify its arrays against `GET /products/{id}/reviews` for the seeded product. (Verified with `wp eval` against the seeded product: 12 reviews, average 3.8, breakdown 5/3/2/1/1, filters and sort.)
- [x] 3.3 Add `ReviewCollection` (parent product, review filters and sorts with the `review_*` keys, pagination) to `CollectionRegistry::SOURCES`, and verify the list, the filters, the sort and "Load more" on the product page. (`items()` checked with `CollectionQuery::from_args()`: rating filter, sort, page 2, empty without product, samples in the editor. Page check by the developer.)
- [x] 3.4 Add `review_count` and `rating_average` to the module `ProductResource` (lists through `ProductService::paginated(..., true)`, one product through `ReviewService::summary()`), and give the `rating`, `rating-average` and `rating-count` metas real data; verify on a product card and the product page. (`paginate_with_variants()` cannot load the aggregates, and `app/` is out of scope, so `ProductResource` takes `ReviewService::summary()` per product: one query each, marked `ponytail:`. Render test: stars, "3.8", "(12 reviews)".)
- [x] 3.5 Add the `rating-breakdown` and `rating-stars` wrappers (counts, percent and fill CSS variables, breakdown rows as rating filter options) and verify that a row click filters the list. (No new wrappers: the breakdown is the `filter-rating` filter, whose options carry count and percent (`--kecom-rating-percent`, `rating-percent` meta); the stars are the `rating` meta. New presets `filter-rating-item` and `collection-filter-rating`, copied from the list filter. `/filters/render` checked.)
- [x] 3.6 Add the review metas (rating, title, content, author name, time ago, reply text, reply author), `review-total` and `review-showing`, and verify the totals after a filter change and a load more. (Changed: no review metas. The review text fields are collection fields, so Kirki's bound text shows them. No `review-total` / `review-showing`: `rating-count` gives the total.)
- [x] 3.7 Add `kirki/core/VisibilityConditions.php` (fields and check for source `kirki-ecommerce`), hook it in `KirkiCore`, and verify the badge, reply block and own links show only when their condition is true. (Checked through Kirki's own `checkVisibilityConditions()`.)
- [x] 3.8 Add sample reviews and sample summary numbers for the editor canvas, and verify the canvas with no reviews. (`ReviewCollection::samples()`; the rating metas keep their designed text on the canvas.)
- [x] 3.9 Add a "Reviews" section to `kirki/docs/ecommerce-module.md` (element tree, data, conditions, where this differs from the prototype).
- [x] 3.10 Run the verify checks for this group. (`php -l`, phpcs 0 errors, esbuild syntax check, 14 shop pages and REST answers equal before and after.)

## 4. Review form and access

- [x] 4.1 Add `ReviewForm` (fields and rules copied from `ReviewCreateRequest`, endpoint for new and edit, guest fields) and compare the rules with the backend request.
- [x] 4.2 Build the review form prebuilt `kirki/assets/prebuilts/product/reviews/elements/review-form.json` (stars, title, text with counter, guest name and email groups with the `requires_guest_fields` condition, Cancel, Submit, states). Inline on the page, not in the `review-form-popup` asset. (`review-form.json`, generated by the same script as the other review prebuilts. States are direct children of the form. The guest fields and the state blocks are replaced in group 6.)
- [x] 4.3 Give the `submit-review` action the states `write`, `edit`, `login` and `blocked` (translated reasons); `write` and `edit` scroll to the review form on the page and focus its first field. Verify each state with a guest, a customer without a delivered order, a verified buyer and a customer with a review. (`SubmitReviewAction` on `Actions/Base/StatefulAction`; states are `action-state` items; the blocked reason is the new `review-notice` meta. Checked: guest with `anyone` = write, guest with `verified_buyers` = login, customer without a delivered order = blocked with the plugin text. The edit state is not checked with a real review.)
- [x] 4.4 Add the `delete-review` action with an in-page confirm step (route `reviews.delete` in `UrlHelper`), and verify the delete and the reload. (`DeleteReviewAction`, route `reviews.delete`. The delete request itself is not run against the dev data.)
- [x] 4.5 Add `kirki/src/preview/scripts/review/`: on `kirki-ecom:form-submitted` of type `review` and after a delete, reload the review collection, the summary and the write button; verify with `auto` and `manual` moderation. (`scripts/review/review.js`; not run in a browser.)
- [x] 4.6 Update the "Reviews" section of `kirki/docs/ecommerce-module.md` with the form, the states and the moderation behaviour. ("Reviews" and "Forms" in `ecommerce-module.md`.)
- [x] 4.7 Run the verify checks for this group. (`php -l`, phpcs 0 errors, esbuild bundle of both entries, render tests of every prebuilt through Kirki, page and REST smoke checks.)

## 5. Prebuilts and template

- [x] 5.1 Add `kirki/assets/prebuilts/product/reviews/elements/` (full section, summary, list, toolbar, write button, review form) and an element group titled "Rating & Review" in `product/all.json`; the developer provides the webp thumbnails. The rating filter stays a library asset (`filter-rating-item`, `collection-filter-rating`). (6 prebuilts in `product/reviews/elements/`, group "Rating & Review" in `product/all.json`. The webp thumbnails are still missing.)
- [x] 5.2 Add the review section to the product details template in `kirki/assets/presets/templates/` and bump its version in `kirki/assets/presets/index.json`. (Product Details is a prebuilt, not a library asset, so no version bump: the section is the last child of its product item, after a new "Product main" row.)
- [x] 5.3 Update `kirki/docs/product-details.md` for the new nodes. (new "Ratings & reviews" section and the updated tree.)
- [ ] 5.4 Run the verify checks for this group, and a full browser check by the developer: shop page filters and search (unchanged), product page reviews (list, filters, sort, load more, write, edit, delete), and the editor canvas. (My part is done: 14 shop pages and REST answers are equal before and after, except the localized `wp_kirki_ecommerce` line, which now has `routes` instead of `restUrl`. The browser check is open for the developer.)

## 6. Form instance and field states

- [x] 6.1 Add the `form` library asset (`default`, `submitting`, `success`, `fail`) and `FormInstance`, and remove `FormStateItem` and the State setting of the form.
- [x] 6.2 Remove the guest name and email fields and the `requires_guest_fields` condition; send a new review to `POST /account/reviews`. (`reviews-section.json` still has the guest group. Its condition no longer exists, so it does not show.)
- [x] 6.3 Add the `field-state` item (`FieldStateItem`), the switch in `form.js` (`setFieldState()`) and the State setting of the input.
- [x] 6.4 Use the form instance and the field states in `review-form.json`, `reviews-section.json` and `product-details.json`. (Render test of the three forms: only `default` shows, and rating, title and content each have a default and an error input, the error one hidden and disabled.)
- [x] 6.5 Update the "Forms" section of `kirki/docs/ecommerce-module.md`.
- [ ] 6.6 Browser check by the developer after a build: field errors and their fix, submitting, success, fail and "Try again", and the State setting on the canvas.

## 7. Review filter with fixed options

- [x] 7.1 Replace the `review_verified` filter with `review_filter`: All, Verified, 5 stars and Critical, with counts from `ReviewService::summary()`; it shares the URL key `review_rating` with the breakdown. (Checked on `yoga-mat`: 12, 6, 5 and 2, equal to the filtered lists.)
- [x] 7.2 Take the filters of a wrapper on the canvas from its linked collection, so a review filter no longer turns into the first product attribute, and count for the product on the canvas.
- [ ] 7.3 Browser check by the developer after a build: the options and counts on the canvas, a pick in the filter and in the breakdown, and All.

## 8. Review form popup (global asset)

All popup work is in this group (design decision 8). Follow `src/preview/scripts/globalAssets/GlobalAssetReadme.md` ("Adding a new global asset") and the quick view popup.

- [x] 8.1 Add the library asset `kirki/assets/presets/templates/review-form-popup/base.json` (built like `quick-view-popup`: `states` root, `default` wrapper with the overlay meta, a box with a `data-ecom-close` button and the review form from `review-form.json`, and a `loading` state) and its entry in `kirki/assets/presets/index.json` (category and `metadata` as `quick-view-popup`). (No `loading` state: `quick-view-popup` has none, and the footer copy falls back to the first state. The form sits in a `div` box with the close button, because the overlay setting needs a `div` as the content.)
- [x] 8.2 Add `review-form-popup` to `GlobalAssetRegistry::ASSETS`, and `ReviewFormPopupWrapper` (like `QuickViewPopupWrapper`) in `WrapperFactory` in place of the `EcomWrapper` stub. Verify the footer copy, and that `GET /global-assets/review-form-popup?product_id=` gives the empty form for a new review and the filled form for a visitor with a review. (Checked: the asset renders with the overlay, the close button and the settings; with the product the form gets `POST account/reviews` and `product_id`. The dev site has reviews off, so the form itself shows only with the conditions forced in the test; the filled edit form is for the browser check. A new asset of a known source needs a Library refresh before it renders.)
- [x] 8.3 Add the wrapper's custom settings (overlay background, close button, close on outside click; the keys of `QuickViewOverlaySettings`, no position) in `src/Elements/EcomWrapper/CustomSettings/index.js`, and the centered position and animation durations in `globalAssets.scss` as for `quick-view-popup`.
- [x] 8.4 Use `OpensGlobalAssets` (key `popup`) and `add_product_attributes()` in `SubmitReviewAction` and `EditReviewAction`, and add their custom settings (the popup and "Edit response component", like `QuickViewSettings`).
- [x] 8.5 In `review.js`, open the popup from `write` and from `edit-review` with `openGlobalAsset()`; after `kirki:ecom-form-submitted` (type `review`) in the popup, keep the success state for `SUCCESS_CLOSE_DELAY` (2500 ms), close, and run `refreshReviews()` (also when the shopper closed it first). Keep `goToForm()` for a button without `data-ecom-popup`.
- [x] 8.6 Remove the review form from `reviews-section.json` and `product-details.json`, set `settings.popup` on their review buttons, and remove `review-form` from the "Rating & Review" group of `product/all.json` (keep the file). (Also `review-list.json` and `write-review-button.json`, which hold review buttons. The removed subtrees had no other references; `reviews-section.json` also lost its dead guest group.)
- [x] 8.7 Update `kirki/docs/ecommerce-module.md`, `kirki/docs/product-details.md` and the global asset list in `GlobalAssetReadme.md`.
- [x] 8.8 Run the verify checks for this group. (`php -l` and phpcs: 0 errors; esbuild on the changed JS; JSON valid; footer copy printed; product page 200 with no PHP notice. `resources/app` is unchanged: typecheck has 9 errors and Vitest 106 unhandled errors from before, 1493 tests pass. The SCSS was not compiled: the module's `sass` does not start (`chokidar` ESM).)
- [ ] 8.9 Browser check by the developer after a build and a Library accept: write, change with the saved values, close button, Cancel, Escape, outside click on and off, overlay on and off, success then close and reload, fail and "Try again", and Library Edit of the popup.

## 9. Form buttons in the form asset

Design decision 9.

- [x] 9.1 Add `labels()` to `Base/EcomForm` (default `[]`) and `labels` to its `context()`; add `ReviewForm::labels()` (`submit`: "Submit review", or "Update review" with an own review; `cancel`: "Cancel"; translated).
- [x] 9.2 Add the meta `form-button-label` (`FormButtonLabelMeta`, in `MetaFactory`): the word of `properties.label` from `ecom_form['labels']`, else the designed text. Verify with a render test: new review, own review, a form without labels.
- [x] 9.3 Add the meta's canvas title and its right panel setting (Label: Submit, Cancel) in `src/Elements/EcomMeta/`.
- [x] 9.4 Move the Buttons row (Cancel and Submit, each with a `form-button-label` meta) into the `default` state of `templates/form/base.json`, and bump `form` in `kirki/assets/presets/index.json`.
- [x] 9.5 Remove the Buttons row from the form in `templates/review-form-popup/base.json` (bump its version) and in `review-form.json`. Verify with a render test: the `default` state holds the buttons, the other states do not, and Submit is inside the `<form>`. (Checked after the Library accept: `default` shows Cancel and "Submit review" with their label metas, `submitting` has no button, `success` only Done, `fail` only Try again; no button outside the states; Submit is inside the `<form>`.)
- [x] 9.6 Update the "Forms" section of `kirki/docs/ecommerce-module.md`.
- [x] 9.7 Run the verify checks for this group. (`php -l` and phpcs: 0 errors; esbuild on the changed JS; JSON valid; label render test: new, own review and no labels; product page 200 with no PHP notice. `resources/app` unchanged.)
- [ ] 9.8 Browser check by the developer after a build and a Library accept of `form` and `review-form-popup`: the buttons hide while submitting and in success and fail, "Try again" brings them back, the words for a new and an edited review, and the canvas text.

## 10. Button label key from the button

Design decision 9 (correction 2026-12-28, button label key).

- [x] 10.1 In `FormButtonAction`, pass the button's key to its children as the `ecom_form_button` render option (`form-submit` → `submit`, `form-cancel` → `cancel`, `form-retry` → `retry`). In `FormButtonLabelMeta`, read that key instead of `properties.label`. Verify with a render test: the meta in each button shows that button's word, and a meta outside a button keeps its designed text.
- [x] 10.2 Remove the Label setting: delete `src/Elements/EcomMeta/CustomSettings/FormButtonLabelSettings.js` and its entry in `CustomSettings/index.js`, and make the canvas title "Button label".
- [x] 10.3 Remove `properties.label` from the two `form-button-label` metas in `templates/form/base.json`, and bump `form` in `kirki/assets/presets/index.json`.
- [x] 10.4 Update the "Forms" section of `kirki/docs/ecommerce-module.md`, and run the verify checks for this group. (`php -l` and phpcs: 0 errors; esbuild on the changed JS; JSON valid; render test of the key per button. The product page shows the 3 known Kirki warnings of `Preview.php:1205`, not from this change.)

## 11. States on the review form popup

Design decision 9 (correction 2026-12-30, states on the popup asset). This replaces the first version of group 11, which put a view rule in `form.js`.

- [x] 11.1 Undo the first version: remove `setFormView()` and its call from `setState()` in `src/preview/scripts/form/form.js`, and the matching text in the header comment and in the "Forms" section of `ecommerce-module.md`.
- [x] 11.2 In `templates/review-form-popup/base.json`: remove the `form` instance from the review form; put the Cancel and Submit buttons (with their `form-button-label` metas) back into the form; make `form-submit` stateful with the `action-state` items `default` and `submitting` ("Submitting…", the design's light blue bar); add the `success` state (success message with the `form-message` meta, and a `form-cancel` "Done" button) and the `fail` state (error message with the `form-message` meta, and a `form-retry` "Try again" button) as siblings of `default` under the `states` root, each a popup with the same overlay settings and content box. Take the designs of `success` and `fail` from `templates/form/base.json`. Bump `review-form-popup` in `kirki/assets/presets/index.json`.
- [x] 11.3 Render all states of `review-form-popup` (`GlobalAssetRenderer::render()` for this asset, both the footer copy and the live render): one copy per state with `data-popup-state`, all but `default` hidden (`data-element_hide`). `FormButtonAction`: `form-submit` passes `ecom_action` (state `default`) to its children so the `action-state` items render.
- [x] 11.4 In `form.js`: after a send show the popup state of the answer and hide the others; "Try again" shows `default` again with the typed values; `submitting` switches the Submit button to its `submitting` state and locks the form (`inert`, `aria-busy`); find the form and the `form-message` metas from the global asset container when the button or meta is outside the `<form>`; keep Done (`form-cancel`) resetting the form and closing the asset. Keep `review.js` closing after a success.
- [x] 11.5 Update the "Forms" section of `kirki/docs/ecommerce-module.md`, the review form popup text, and the header comments of `form.js` and `GlobalAssetReadme.md`.
- [x] 11.6 Follow the other overlay assets: render the states with `FormInstance` (`InstanceFactory`, `EcomInstance::render_asset()`) and remove `GlobalAssetRenderer::ALL_STATES`, `mark_state()` and `data-popup-state`; add the `position` setting and remove `showPosition`; in the template, put the content above the overlay (`z-index:1`), give all three states the white card and their own style blocks, and bump the version.
- [x] 11.7 Add `submitting` as a state of the asset (a disabled copy of the form with a full-width "Submitting…" button), fill it with the typed values in `form.js` (`fillSubmittingForm()`), and remove the `action-state` items of the Submit button and the `ecom_action` option of `FormButtonAction` (replaces that part of 11.2 to 11.4). Bump the version.
- [ ] 11.8 Browser check by the developer after a build and a Library accept of `review-form-popup`: default, submitting (the typed values show, every field is disabled, one "Submitting…" button), success (only the card and Done, then the popup closes), fail (only the card and Try again, then the form comes back with the typed values), a field error under a field, and Library Edit of the popup with its states.

## 12. Inline edit form (variant of the popup asset)

Design correction 2026-12-31 (inline edit form).

- [x] 12.1 Add the variant `inline` ("Inline edit", `templates/review-form-popup/inline.json`) to `review-form-popup` in `kirki/assets/presets/index.json`: the four states of `base.json` with no wrapper, overlay, content box or close button, fresh ids, heading "Edit your review". Bump the asset version.
- [x] 12.2 `EditReviewAction`: with `settings.popup`, render the `INLINE_VARIANT` variant of that asset hidden right after the button (`data-ecom-inline-form`, through `InstanceFactory`), print no `data-ecom-popup` and do not put the popup in the footer. No new setting.
- [x] 12.3 `ReviewPopupSettings.js`: the edit button's "Edit response component" opens the `inline` variant (`openEcommerceLibraryAssetEdit(assetId, assetVariantId)`); the write button's opens `base`.
- [x] 12.4 `review.js`: a click on "Change your review" moves the inline form into the review item, hides the review's parts and shows the form; Cancel and Done hide it and show the review; after a save wait `SUCCESS_CLOSE_DELAY`, then `refreshReviews()` (at once on Done). `form.js`: find the states and messages in the popup or inline container (`getFormContainer()`).
- [x] 12.5 Update `kirki/docs/ecommerce-module.md`, `product-details.md`, `GlobalAssetReadme.md` and the header comments, and run the verify checks for this group. (`php -l` and phpcs: 0 errors; esbuild on the changed JS; JSON valid; render test from the accepted 1.4.0 copy: the container follows the button, no `data-ecom-popup`, the popup not in the footer, four states with only `default` shown, `PUT /account/reviews/423`, "Update review", rating 4.)
- [ ] 12.6 Browser check by the developer after a build: on their own review, "Change your review" shows the form in place; Cancel shows the review again; a save shows the success state, then the list reloads with the updated review; a field error; a fail with "Try again"; "Write a review" still opens the popup; Library Edit of the `inline` variant from the edit button.
