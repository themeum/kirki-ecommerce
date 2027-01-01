# Global assets

Global assets are the toasts, banners, carts and panels that open after a shopper clicks a button:
add to cart, add to wishlist, quick view, write a review. This guide explains how they work, how to write the preview
script for one, and how to add a new one.

## How it works

1. **The designer picks what opens.** In the editor, a button's custom settings name the global asset it
   opens, e.g. add to cart: success `floating-cart`, fail `cart-fail-toast`. The asset itself is a normal
   library asset; its design and its own settings (dismiss, close on outside click) are edited in Library Edit.
2. **The page renders the button.** PHP prints the chosen assets and the product on the button and
   registers the assets for the page:
   ```html
   <button kirki-ecom-action="add-to-cart" data-product-id="3" data-variant-id="5"
           data-ecom-success="floating-cart" data-ecom-fail="cart-fail-toast">
   ```
3. **The footer holds hidden copies.** Before `</body>`, every asset the page uses is rendered once, hidden,
   in its `loading` state when it has one:
   ```html
   <div kirki-ecom-global-asset="floating-cart" hidden>...</div>
   ```
4. **The shopper clicks.** The feature script (e.g. `addToCart.js`) does the action through the ecommerce
   plugin API, then calls `openGlobalAsset()` with the success or fail asset.
5. **The asset opens and loads live content.** `openGlobalAsset()` shows the hidden copy right away, calls
   `GET /global-assets/{asset}` and puts the returned HTML in the container. An asset with its overlay
   background on also stops the page behind it from scrolling until it closes; without the overlay, the
   page stops only while the cursor is over the asset (`scrollLock.js`).
6. **The server renders the live version** with the visitor's cart, wishlist and the product, so every
   meta shows real data (titles, prices, counts, images, links).
7. **The asset closes** after its dismiss time, on a click outside (if its settings say so), on any
   `[data-ecom-close]` or `[data-ecom-cancel]` element inside it, or on Escape. Focus goes back to the button.
   While the container has `aria-busy="true"`, the shared handlers ignore those buttons, outside clicks and Escape.

In one line: the button says what to open, the footer already holds it, the click shows it, and the server
fills it.

## Files

| Part | File |
|---|---|
| List of global assets | `Ecommerce/core/GlobalAssets/GlobalAssetRegistry.php` |
| Footer copies and the live render | `Ecommerce/core/GlobalAssets/GlobalAssetRenderer.php` |
| Cart, wishlist and product data | `Ecommerce/core/Resource/{Cart,Wishlist,Product}Resource.php` |
| API `GET /global-assets/{asset}` | `Ecommerce/core/Http/Controllers/GlobalAssetController.php` |
| Button attributes (`data-ecom-*`, product, variant) | `Ecommerce/core/Renderers/Traits/OpensGlobalAssets.php` |
| Open, close (the 3 shared functions) | `globalAssets.js` (this folder) |
| Fetch the live HTML and put it in the container | `loadGlobalAsset.js` |
| Read the asset's `data-ecom-settings` (position, dismiss, click outside) | `settings.js` |
| List of open assets, auto dismiss timers | `openAssets.js` |
| The page behind an asset does not scroll (overlay on: while open; off: while hovered) | `scrollLock.js` |
| Close button, click outside, Escape | `events/handleEvents.js` (required in `../index.js`), `events/handleClick.js`, `events/handleKeydown.js` |
| Visual state of the containers: open, loading, and the wrapper's position, animation, overlay and close button settings | `styles/globalAssetStyles.js` (called from `globalAssets.js`) sets attributes and offset variables; `styles/globalAssets.scss` styles them, imported in `src/preview/styles/main.scss` (built to `assets/css/preview.min.css`) |
| Example feature script | `../addToCart/addToCart.js` |

## The shared JS functions

From `globalAssets.js`:

```js
import { openGlobalAsset, openMountedAsset, closeGlobalAsset, getGlobalAsset } from '../globalAssets/globalAssets';

openGlobalAsset(assetId, { productId, variantId, trigger }); // show, load live content, start dismiss timer
closeGlobalAsset(assetId);
getGlobalAsset(assetId); // the hidden container element, or null
openMountedAsset(assetId, container, trigger, onClose); // show existing content without fetching it
```

- `productId`: the product the action was about (toasts, banners, quick view show it).
- `variantId`: the variant just added to the cart (the cart toast shows its variant and quantity, the mini
  cart opens in its `added` state).
- `trigger`: the clicked button, it gets the focus back on close.

The review delete popup uses `openMountedAsset()` for its existing confirmation dialog. Its `onClose` callback
removes the confirm listener and clears the error. During deletion the popup and trigger are busy.
On success the popup closes immediately and the trigger stays busy until the reviews finish refreshing.

Calling `openGlobalAsset()` again reloads the asset. Assets that are not on the page are ignored.

## The API

```
GET .../kirki/ecommerce/v1/global-assets/{assetId}?product_id=3&variant_id=5   (route global-assets.show)
→ { "html": "<div ...>the asset with live data</div>" }
```

`window.wp_kirki_ecommerce` gives `routes` (read them with `apiRoute()` from `src/utils/apiRoute.js`), `nonce` (send it as `X-WP-Nonce`, so logged-in shoppers are
recognised), `isLoggedIn` and `loginUrl`. `openGlobalAsset()` already calls this API; feature scripts only
call the ecommerce plugin's own APIs (cart, wishlist).

## Events

Named `kirki:ecom-<thing>-<change>` (like `kirki:ecom-variant-change`), dispatched from the element involved,
bubbling:

| Event                           | From               | Detail                                 |
| ------------------------------- | ------------------ | -------------------------------------- |
| `kirki:ecom-cart-update`        | add-to-cart button | `{ productId, variantId }`             |
| `kirki:ecom-wishlist-update`    | wishlist button    | `{ productId, variantId, wishlisted }` |
| `kirki:ecom-quick-view-open`    | quick-view button  | `{ productId, variantId }`             |
| `kirki:ecom-global-asset-open`  | asset container    | `{ assetId }`                          |
| `kirki:ecom-global-asset-close` | asset container    | `{ assetId }`                          |

Use events for "something happened" (many scripts may react). Use `openGlobalAsset()` for "open this"
(one clear response).

## What the server already gives you

No markup is built in JS. Inside every global asset:

- **Data metas** are filled by the server: `cart-count`, `cart-subtotal`, `cart-total`, `cart-item-price`,
  `cart-item-quantity`, `cart-item-variant`, `wishlist-count`, `product-title`, `regular-price`,
  `sale-price`, `category-title`, `description`, `product-image`, and in the floating cart's `free-shipping`
  instance `free-shipping-remaining`, `free-shipping-threshold` and `free-shipping-progress` (bar width).
- **Store links** are real `<a href>`: `view-cart-link`, `checkout`, `continue-shopping`, `view-wishlist`, `login`.
  They need no script. `view-cart` (in the `view-cart` instance, a cart button) is different: it has `data-ecom-show`
  (the asset to open, default `floating-cart`) and follows its href only when it sits inside that same asset.
- **Close buttons** have `data-ecom-close`; `globalAssets.js` handles them.
- **Cart lines** (`[kirki-ecom-item="cart"]`) have `data-cart-item-id`, `data-variant-id`, `data-quantity`
  and `data-max-quantity` (empty when unlimited) for quantity and remove buttons.
  `scripts/cart/cartLines.js` handles those buttons and reloads the cart they sit in.
- **Buttons inside an asset** (add to cart in quick view, "Try again" in fail toasts) get the product from
  the server, so the normal feature script handles their clicks.

If something should show different data, it belongs in the server render. Ask before working around it in JS.

---

## Writing a feature script (general steps)

1. **Create the file** `src/preview/scripts/<feature>/<feature>.js` and add
   `require('./<feature>/<feature>');` to `src/preview/scripts/index.js`.
2. **Listen for clicks** on the button, delegated on `document` so buttons rendered later work too:
   ```js
   const BUTTON_SELECTOR = '[kirki-ecom-action="<type>"]';
   document.addEventListener('click', handleClick);
   ```
3. **Read the button's data attributes**: `data-product-id`, `data-variant-id` and the asset ids
   (`data-ecom-success`, `data-ecom-fail`, `data-ecom-overlay`, ...).
4. **Do the action** with the ecommerce plugin API, if there is one. Send `X-WP-Nonce` and
   `credentials: 'same-origin'`. Mark the button busy (`aria-busy="true"`) while it runs.
5. **Open the result asset** with `openGlobalAsset(assetId, { productId, variantId, trigger: button })`.
6. **Dispatch an event** if other parts of the page should react (see Events).

Keep the style of `addToCart.js`: a comment block at the top describing the markup, small named functions,
no clever one-liners.

---

## Wishlist script

1. Create `src/preview/scripts/wishlist/wishlist.js` and require it in `index.js`.
2. Listen for clicks on both button types:
   ```js
   const BUTTON_SELECTOR = '[kirki-ecom-action="add-to-wishlist"], [kirki-ecom-action="remove-from-wishlist"]';
   ```
3. The button already has:
   ```html
   <button kirki-ecom-action="add-to-wishlist" data-product-id="3" data-variant-id="5"
           data-ecom-success="mini-wishlist" data-ecom-fail="login-prompt-overlay">
   ```
   Success is a toast, a banner or `mini-wishlist`; fail is a toast, a banner or `login-prompt-overlay`.
4. Call the plugin API (logged-in shoppers only, guests get 401). You can check
   `wp_kirki_ecommerce.isLoggedIn` first and go straight to the fail asset:
   - add: `apiRoute('wishlist.add')` (`POST account/wishlist`) with body `{ "variant_id": 5 }`
   - remove: `apiRoute('wishlist.remove', { id: 5 })` (`DELETE account/wishlist/5`, the variant id)
5. Open `data-ecom-success` on success, `data-ecom-fail` otherwise:
   ```js
   let assetId = button.dataset.ecomFail;
   if (ok) {
   	assetId = button.dataset.ecomSuccess;
   }
   if (assetId) {
   	openGlobalAsset(assetId, { productId, trigger: button });
   }
   ```
6. Switch the button state. The add-to-wishlist asset has the states `add-to-wishlist`,
   `remove-from-wishlist` and `loading`; the page renders the right one on load (already wishlisted products
   show `remove-from-wishlist`). After a toggle, show the other state. Agree with the team on how: re-render
   the button, or render both states and toggle them like the product details scripts do.
7. Dispatch `kirki:ecom-wishlist-update` with `{ productId, variantId, wishlisted }`.

Notes:
- The login prompt needs no code: Sign in is a real link back to the page, Continue browsing has
  `data-ecom-close`.
- "Try again" in the wishlist fail toast / banner is an `add-to-wishlist` button with the product, so your
  click handler covers it. It has no success / fail settings of its own; reuse the first button's assets if
  it should open something.

## Quick view script

1. Create `src/preview/scripts/quickView/quickView.js` and require it in `index.js`.
2. Listen for clicks on `[kirki-ecom-action="quick-view"]`.
3. The button already has:
   ```html
   <button kirki-ecom-action="quick-view" data-product-id="3"
           data-ecom-overlay="quick-view-popup"
           data-ecom-settings='{"closeOnOutsideClick":true,"overlayCloseBtn":true,"overlayBackground":true}'>
   ```
   `data-ecom-overlay` is one of `quick-view-side-panel`, `quick-view-popup`, `quick-view-bottom-drawer`,
   `quick-view-card-overlay`.
4. There is no plugin API to call. Open the overlay; the server renders the product in it:
   ```js
   openGlobalAsset(button.dataset.ecomOverlay, { productId: button.dataset.productId, trigger: button });
   ```
5. For `quick-view-card-overlay`, move the container into the clicked product card first:
   ```js
   const card = button.closest('[kirki-ecom-item="product"]');
   const container = getGlobalAsset('quick-view-card-overlay');
   if (card && container) {
   	card.appendChild(container);
   }
   ```
6. Apply the button's overlay settings from `data-ecom-settings`: `closeOnOutsideClick`, `overlayCloseBtn`
   (show or hide `[data-ecom-close]`), `overlayBackground` (backdrop). The animation is not a setting:
   it follows the asset's position (`styles/globalAssetStyles.js`).
   `globalAssets.js` only reads settings from the asset's own wrapper (`data-ecom-settings` on its
   `kirki-ecom-wrapper`), so handle these in `quickView.js` or extend `globalAssets.js` to accept settings
   passed in.
7. Nothing else is needed inside the panel: its add-to-cart button already has the product and variant
   (`addToCart.js` handles it), and its close button has `data-ecom-close`.

## Review form popup

`review-form-popup` (`assets/presets/templates/review-form-popup/`, `ReviewFormPopupWrapper`) holds the review
form. It follows the quick view popup:

1. The buttons are `submit-review` (state `write`) and `edit-review` ("Change your review"). Their setting
   `popup` names the asset (`ReviewPopupSettings.js`), printed with the product:
   ```html
   <button kirki-ecom-action="edit-review" data-ecom-popup="review-form-popup" data-product-id="3" data-review-id="7">
   ```
2. `scripts/review/review.js` opens it: `openGlobalAsset(button.dataset.ecomPopup, { productId, trigger: button })`.
   The server renders the form for the visitor, so "Change your review" gets the saved review with no extra code.
3. The settings are on the asset's own wrapper (Library Edit), as quick view: `position`, `overlayBackground`,
   `overlayCloseBtn`, `closeOnOutsideClick`.
4. One popup, one overlay and one form: the `kirki-ecom-form` is the popup box (`toggleOverlay()` and the zoom rule
   accept a form as the content). The states are an instance of the hidden `review-form` asset inside the form:
   `default` (the fields), `submitting` (a disabled copy of them), `success` and `fail`, all rendered side by side
   (`FormInstance`, `data-form-state`); `scripts/form/form.js` shows the state of the answer inside the form.
   `submitting` is filled with the typed values before it shows.
5. After `kirki:ecom-form-submitted` (type `review`) inside it, `review.js` waits 2.5 seconds on the success state,
   calls `closeGlobalAsset()`, and on `kirki:ecom-global-asset-close` reloads the reviews.
6. The asset has a second variant, `inline`, with no wrapper: it is not opened as a global asset. The `edit-review`
   button always renders it in place, hidden (`EditReviewAction`, `data-ecom-inline-form`), and so neither prints
   `data-ecom-popup` nor puts the popup in the footer; only `submit-review` opens the base variant as a popup. Its form holds the same
   `review-form` instance, so the popup and the inline edit share one design of the states.

---

## Adding a new global asset

Example: a "stock alert" toast opened by a new `notify-me` button.

**Asset (library):**

1. Add the template under `Ecommerce/assets/presets/templates/<folder>/base.json` and its entry in
   `Ecommerce/assets/presets/index.json` (see `Ecommerce/assets/presets/templates/create.md`).
2. Use a `states` root with a `kirki-ecom-wrapper` per state (`default`, and `loading` / `empty` if useful).
3. Use data elements, not sample text, for anything that shows shopper or store data:
   `kirki-ecom-meta` (title, price, image, counts), `kirki-ecom-item` / `kirki-ecom-items` (lists),
   `kirki-ecom-action` with tag `a` for store links. Sample text in `contents` stays as the fallback.
4. Add `data-ecom-close` (`properties.attributes`) to its close buttons.

**Server:**

5. Add the asset id to `GlobalAssetRegistry::ASSETS`.
6. In the button's renderer (`Renderers/Actions/`), use the `OpensGlobalAssets` trait:
   ```php
   $this->add_global_assets( $tags, array( 'success', 'fail' ) ); // the setting keys holding asset ids
   $this->add_product_attributes( $tags, $options );
   ```
7. If the asset needs data that is not there yet, add it in the matching `core/Resource/` class and pass it in
   `GlobalAssetController::show()` as a render option, then read it in a meta or item renderer.
8. If the wrapper has behaviour settings (dismiss, ...), add its custom settings component in
   `src/Elements/EcomWrapper/CustomSettings/index.js`; `EcomWrapper` prints them as `data-ecom-settings`.
9. Bump the asset version in `presets/index.json` so sites get the update.

**Editor:**

10. Add the asset to the button's custom settings options (e.g. `AddToCartCustomSettings.js`), with the
    asset id as the value.

**Preview script:**

11. Write the feature script with the general steps above.

**Check:**

12. Open the page with the button: the asset is in the footer (hidden), the click opens it, the live
    content has no sample text, the links have the right href, and it closes with its settings, its close
    button and Escape. Test logged in and logged out when the data depends on the user.

## Known gaps

- A wishlist or cart count badge outside the global assets must listen to `kirki:ecom-wishlist-update` /
  `kirki:ecom-cart-update` and update itself.
- Quick view has no variant picker yet (comes with the product details variants work).
- `cart-fail-toast` (base) still has success content; free shipping text in the floating cart is static.
