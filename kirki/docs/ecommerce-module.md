# Ecommerce Module (`kirki/`)

`kirki/` is the single ecommerce module. It registers Builder elements and Insert-panel content, supplies
product/category/brand collections, provides editable ecommerce library assets, and renders those elements on the
frontend. Human-facing overview: `kirki/README.md`.

Paths that start with `kirki/`, `core/`, `src/` or `assets/` are in this module. Other paths (`builder/`, `app/`,
`includes/`) are in Kirki core at `../kirki`. What the module uses from Kirki: [`kirki-core.md`](kirki-core.md).

Do not create a second `EcommerceLibrary/` or `EcommerceElements/` module. `KirkiCore::bootstrap()`
(`kirki/core/KirkiCore.php`) is the only PHP entry point for this feature. `kirki-ecommerce.php` calls it on
`plugins_loaded` when Kirki is active; it defines the module constants and registers every hook. The REST routes
(`kirki/routes/api.php`) are loaded by the plugin's router in `bootstrap/app.php`.

## Data from the kirki-ecommerce plugin

Only `core/Resource/*Resource.php` call the plugin's models, DTOs, resources and services. Collections,
renderers and controllers get plain arrays from them; each Resource documents its array shape at the top.
Need new product/cart/... data? Add it to the matching Resource, not to a renderer.

REST URLs: no PHP or JS file writes a REST path or the namespace. `core/Helpers/UrlHelper.php` holds every
route the module calls (this plugin's `routes/api.php` and `kirki/routes/api.php`) by name and API version:

- PHP: `UrlHelper::api('reviews.update', ['id' => 2])` gives the full URL, `UrlHelper::method('reviews.update')`
  the HTTP method.
- JS: `Asset.php` localizes the table for both bundles as `window.wp_kirki_ecommerce.routes`
  (`{ name: { method, url } }`, URLs with `{params}`). `apiRoute(name, params, query)` in `src/utils/apiRoute.js`
  fills them and returns `{ method, url }`. A renderer that picks the route on the server (`ReviewForm`) prints
  the full URL in `data-endpoint` instead.
- Versions: `ROUTES` has one list per version, oldest first. A new version lists only the routes it adds or
  changes; every other name falls back to the version before it, with that version's namespace. So v1 callers
  keep their URLs when v2 comes. To add a version, add it to `NAMESPACES` and `ROUTES`, then move
  `DEFAULT_VERSION` when the module should use it.
- A new API call: add its route to `ROUTES` of the version that has it, then call it by name.

Prices and currency: never format or convert money in Kirki. The plugin's resources
(`ProductListWithVariantsResource`, `Cart\CartResource`, `Wishlist\WishlistResource`) already convert the
`display_*` prices to the visitor's currency (cookie `kecom_currency`, set by `[kecom_currency_switcher]`,
which reloads the page). Kirki's Resources copy those formatted strings, the currency (`currency`, `currency_symbol`)
and the price without its symbol (`display_price_amount`, `ProductResource::price_amount()`) into their arrays.
The Currency dropdown prebuilt (`assets/prebuilts/product/listing/elements/currency.json`) works like the shortcode:
its JSON has one sample `currency-option`; `CurrencyDropdownWrapper` (type `currency-dropdown`) lists the store's
active currencies (`CurrencyResource`, Settings > Currency in the plugin), renders that option once per currency
(`CurrencyOptionItem`, render option `kirki_ecommerce_currency`), shows the visitor's currency in the trigger and
renders nothing with fewer than two currencies. Picking one sets the cookie and reloads
(`src/preview/scripts/currencyDropdown`). It opens and closes like the sort dropdown (next paragraph).

Dropdowns (the sort and the currency wrapper) take the Show on / Dismiss settings of a Kirki navigation item, not the
navigation element itself. The right panel (`EcomWrapper/CustomSettings/DropdownSettings.js`) stores `properties.dropdown`:
`{ showOn: click | hover | always, dismissOn: click | mouseleave }`. `EcomWrapper::dropdown()` renders it as
`data-dropdown` and `data-dropdown-dismiss` (default click / click, so a wrapper without settings works as before).
`src/preview/scripts/dropdown/dropdown.js` opens and closes it (`data-open` on the wrapper; click outside, Escape and a pick close it; with Dismiss `mouseleave` it closes 300 ms after the pointer leaves, so the pointer can cross the gap to the list) and
`styles/dropdown.scss` hides the list while it is closed. The trigger is `[data-dropdown-trigger]` or the older
`[data-filter-dropdown]`, the list `[data-dropdown-list]` or the sort's option list. The list is a normal design block, so the designer
styles it freely (position, animation, size); it does not need `display:none`. On the canvas the list is hidden, as a Kirki navigation item hides its sub menu, until the wrapper or something inside it is selected (or Show on is Always), so the open state is designed on its own (`useSelectionInside` in `EcomWrapper/index.js`, which uses `kirki.subscribe`).
There is no Sub items setting: the options come from data.

## Rendering rules (read before adding ecommerce rendering)

All ecommerce frontend rendering goes through `core/ElementGenerator.php` and the ecommerce elements.
Do not add parallel rendering paths.

- Model data-bound parts of a template as ecommerce elements: `kirki-ecom-item` (one entry: a product, an image,
  a variant value), `kirki-ecom-items` (a group of entries), `kirki-ecom-meta` (text or a value from data),
  `kirki-ecom-action` (a button or control), `kirki-ecom-wrapper` (an asset's container). Their blocks use
  `source: "KirkiEcommerce"`; a block with `source: "kirki"` never reaches `ElementGenerator`.
- Each element fills in its own data in its renderer (`value()` for metas, `decorate()` for the others) from the
  render options (`kirki_ecommerce_product`, `kirki_ecommerce_attribute`, the collection item, ...). If no type
  fits, add a new type (a renderer class listed in its factory) or a new kind, as described in "PHP rendering flow".
- Data that an outer element owns reaches the elements inside it as a render option: the outer renderer adds
  it to `$options` before it renders its children (`ecom_form` from `EcomForm`, `ecom_filter` from
  `FilterWrapper`, `kirki_ecommerce_cart` from `CartWrapperInstance`). Never climb `parentId` through
  `$props['elements']` to find an ancestor and read its properties; a form state reads `ecom_form['state']`,
  it does not search for its form. Reading the direct parent's children (the sample siblings below) is fine.
- Link two elements by id only when one can sit outside the other: a filter or a product search beside its
  collection (`collectionFilter.collectionId`), a global asset opened from a button. An element that is always
  inside its owner gets the owner's data as a render option, not as a link.
- To repeat an element once per entry (images, variant values, cart lines), let the first item of that type loop
  and render itself once per entry with the entry in the options; the sample siblings return `''`
  (`EcomItem::is_first_of_type()`, see `ProductImageItem` and `VariantValueItem`).
- Never rewrite a template's blocks before rendering it (no "populator" that finds blocks by position or id and
  edits them), and never special-case asset IDs inside `RendersLibraryAsset`. Templates are edited by users in
  Library Edit, so code that depends on their block layout breaks.
- `Renderers/Instance/InstanceFactory.php` is only for what no element inside a template can do: rendering the
  template more than once (every state of Add to cart and Quantity stepper, for the preview scripts to switch),
  or picking the state from the visitor's data (Add to wishlist, Cart wrapper). Assets that only show data need
  no entry there.

## Layout

```text
kirki/
  conf.js                           Insert-panel asset URL: local (localized PHP data), or S3 in production builds once set
  routes/api.php                    REST routes (kirki/ecommerce/v1), loaded by the plugin's router
  assets/
    prebuilts/
      index.js                      Product Insert-panel source configuration
      product/all.json              Listing group and insertable card entries
      product/listing/elements/     Insertable JSON and WebP thumbnails
      filters/<wrapper type>.json   Filter and sort presets dropped by "Filter & sort"
      filters/search/elements/      Product Search prebuilt and its WebP thumbnail
    presets/
      index.json                    Library provider catalog and variants
      templates/create.md           Instructions for authoring template JSON
      templates/                    Editable Builder templates by asset
    js/editor.min.js                Built editor bundle (from src/main.js)
    js/preview.min.js               Built frontend bundle (from src/preview/index.js)
  core/
    KirkiCore.php                   bootstrap(): module constants and every add_action / add_filter
    Asset.php                       Editor and preview scripts (wp_kirki_ecommerce), is_editor()
    LibraryProvider.php             Registers the kirki-ecommerce library source
    TemplateInclude.php             Store pages (utility and item pages) render their template; page type constants
    Http/Controllers/               FilterController, GlobalAssetController, LibraryAssetController
    GlobalAssets/                   Global asset registry and renderer
    ElementGenerator.php            Dispatches ecommerce source elements
    Resource/                       namespace Kirki\EcommerceElements\Resource: the ONLY code that calls the
                                    kirki-ecommerce plugin's models, DTOs, resources and services. Each class
                                    documents the array shape it returns.
      ProductResource.php           Products (paginate, find by id or column, category_ids, count, price_bounds)
      AttributeResource.php         Attributes and their values with product counts
      CategoryResource.php          Categories
      BrandResource.php             Brands
      CartResource.php              The visitor's cart
      WishlistResource.php          The visitor's wishlist
    Collections/                    namespace Kirki\EcommerceElements\Collections
      CollectionRegistry.php        Registers the collection sources (kirki_collection_sources)
      {Product,Category,Brand,Wishlist}Collection.php
    Renderers/                      namespace Kirki\EcommerceElements\Renderers
      Actions/                      ActionFactory and action renderers
      Instance/                     InstanceFactory; library instances by assetId (Add to cart, Quantity stepper, Add to wishlist, Cart wrapper, Rating, variant selectors)
      Item/                         ItemFactory; product, product image, and variant items
      Items/                        ItemsFactory; variant group, gallery
      Meta/                         MetaFactory; product/category/brand/cart/variant metadata
      Wrapper/                      WrapperFactory; cart, wishlist, quick-view assets
      Traits/RendersLibraryAsset.php
      */Base/                       Base renderer of each kind (EcomAction, EcomItem, ...)
  src/
    main.js                         Registers Builder elements
    InsertPanel/                    eCommerce category, icons, and subcategories
    Elements/
      EcomAction/                   kirki-ecom-action and type-based settings
      EcomItem/                     kirki-ecom-item and variant item settings
      EcomItems/                    kirki-ecom-items and variant group settings
      EcomMeta/                     kirki-ecom-meta
      EcomWrapper/                  kirki-ecom-wrapper and type-based settings
    utils/libraryAssetEdit.js       Opens an ecommerce asset in nested Library Edit
    utils/filterApi.js              POST /filters/render-batch, shared by the editor and preview bundles
    preview/                        Frontend bundle and scripts
```

The editor bundle loads on the Builder page, the preview bundle on public pages. The preview bundle implements
filters, sorts, and product variation preview state. Rebuild a bundle only when its source files change (the
developer builds, not the agent).

## Insert panel and collections

`src/InsertPanel/index.js` calls `window.kirki.addEcommerceCategory()`. The eCommerce section has **Product**,
**Search, filter & sorting**, and **Cart & Checkout**. Each reads `assets/prebuilts/<folder>/all.json`: Product
(`product/`: Product Card, Product Details, Related Products, and the "Rating & Review" group in
`product/reviews/elements/`, see "Reviews" below), Search, filter & sorting (`filters/`: Shop Page: a product collection with
Product Card items, numeric pagination, a product search, a sort dropdown and every filter, linked by `collectionFilter.collectionId`;
Product Search (`filters/search/elements/`): the search box alone, see "Product search" below;
Filter Panel (`filters/panel/elements/`): the panel with filters, chips, Clear all and Apply, each piece alone, and the Filter Button, see
"Filter panels, chips and counts" below),
Cart & Checkout (`cart/`: Cart Page, View Cart). Filter headings (`data-filter-collapse`) fold and the sort button (`data-filter-dropdown`) opens its list via `scripts/dropdown/dropdown.js`. Every filter wrapper
saves its key (`collectionFilter.key`, e.g. `color`); the Shop Page sets the store-specific ones (`color`, `size`). When the store has no filter with that key and type,
the editor switches the wrapper to the store's first filter of its type once it shows on the canvas, as "By" does
(`EcomItems` `FilterOptions`, `changeFilter()` in `FilterSettings.js`), so it is saved with the page.
A wrapper without a key (the page templates' `collection-filter-*` instances, `assets/pages/**/package.zip`) uses the
store's first filter of its type, attributes used by a published product first (`FilterWrapper::default_key()`, also
used by `FilterController` for the editor canvas). Such an instance has no collection link, so it filters every product collection.
Core's collection "Filter & sort"
inserts the single presets in `assets/presets/templates/collection-filters/` (registered in `assets/presets/index.json` as hidden assets `collection-<type>`). `core/Asset.php` exposes the prebuilt base URL as
`window.wp_kirki_ecommerce.ecommerceAssetBaseUrl/prebuilts`.

These Insert-panel prebuilts are separate from the library assets in `assets/presets/`. Product, category, and brand
collection sources are registered through `kirki_collection_sources` (see
[`kirki-core.md`](kirki-core.md#external-collections)). Item types: `kirki_ecommerce_product`,
`kirki_ecommerce_category`, `kirki_ecommerce_brand`; collection types add an `s` / `ies`.

Image fields of the collections (`type => 'image'` in `fields()`) must hold a URL, `''` when there is no image. Kirki
does not resolve attachment ids: it would print `src="http://96"`. The plugin stores the category `image`, brand `logo`
and store collection `banner` as attachment ids, so `to_array()` of their resource class converts them with
`wp_get_attachment_image_url($id, 'large')`. Product and wishlist images are already URLs.

## Library provider and preset catalog

`core/LibraryProvider.php` registers source `kirki-ecommerce` for library `ecommerce`; `LibraryAssetController` serves
`GET /wp-json/kirki/ecommerce/v1/builder-assets`. It reads `assets/presets/index.json` and returns one record per
variant (invalid or unsafe template paths are skipped). Kirki groups those records into assets, stores accepted
versions, and supplies their templates to instances and Library Edit. See [`kirki-core.md`](kirki-core.md#library-assets).

Catalog (template file names in parentheses; each asset has `base.json` unless shown):

| Category     | Asset IDs and variants                                                                                                                                                                                                                  |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Product list | `product-grid-01` (base, secondary), `quick-view` (base, icon), `quick-view-side-panel`, `quick-view-popup`, `quick-view-bottom-drawer`, `quick-view-card-overlay`, `variant-color` (base, secondary), `variant-list` (base, secondary) |
| Cart         | `add-to-cart` (base, small), `view-cart` (base, secondary), `cart-item` (base, mini, large; hidden), `floating-cart`, `free-shipping`, `mini-cart-overlay`, `cart-success-toast` (base, small), `cart-fail-toast` (base, small), `cart-success-banner`, `cart-fail-banner`                                      |
| Wishlist     | `add-to-wishlist` (base, icon), `wishlist-item` (hidden), `wishlist-success-banner`, `wishlist-fail-banner`, `wishlist-success-toast`, `wishlist-fail-toast`, `mini-wishlist`, `login-prompt-overlay`                                                             |
| Filter       | `filter-category-item`, `filter-brand-item`, `filter-color-item`, `filter-list-item`, `filter-price-item`, `sort-item` (states `default`, `checked` / `active`, `disabled`; price has only `default`)                                   |

The catalog stores the exact template path per variant; some folders differ from asset IDs: `product-grid-01` uses
`templates/product-card/`, `mini-cart-overlay` uses `templates/mini-cart/`, `mini-wishlist` uses
`templates/wishlist-mini/`, cart banners/toasts use `banner-cart-*` / `toast-cart-*`. The `product-grid-01` asset ID
and `product-grid-01-green` variant ID stay stable (visible title is now Product card, file `secondary.json`).

### Template structure

`assets/presets/templates/create.md` is the authoring guide. Templates have `blocks`, `styles`, `root`,
`customFonts`. A `states` root records `library: "ecommerce"`, `sourceId: "kirki-ecommerce"`, and the catalog
`assetId`; each direct state child has its own `properties.state`. A variant is a separate JSON file; states are
conditions inside that file.

```json
{
	"name": "kirki-ecom-action",
	"source": "KirkiEcommerce",
	"properties": { "tag": "button", "type": "add-to-wishlist", "state": "add-to-wishlist" }
}
```

- `name` selects the registered Builder element and the `case` in `ElementGenerator.php`; it is not the type.
- `source: "KirkiEcommerce"` routes rendering to the ecommerce generator. Ordinary layout/text nodes use `"kirki"`.
- `properties.type` selects the renderer within that element kind and its custom settings.
- `properties.state` marks a state child; it does not replace `type`.

Use registered values exactly: an unknown type falls back to the base renderer with no settings; a wrong `name` or
`source` bypasses the ecommerce path. Keep block/style IDs and parent/child references valid, never put
`libraryNodeId` in source JSON, and leaf text nodes with `properties.contents` must omit `children: []` (the PHP
preview skips their text otherwise). `add-to-cart/small.json` and `mini-cart/base.json` keep older structures.

## Builder elements and PHP renderers

`src/main.js` calls `window.kirki.RegisterElement()` for EcomAction, EcomItem, EcomItems, EcomMeta,
EcomWrapper, EcomForm, and EcomInput. Each sets `visibility: false`, so Kirki's Insert panel hides them from Base
Elements; they reach the canvas through presets and prebuilts. Custom-settings components take no props; they read the selection through
`kirki.getSelectedElementId()` and dispatch on `properties.type`.

| Element name                   | Role                        | PHP selection                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| ------------------------------ | --------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `kirki-ecom-action`            | Buttons and filter controls | `Actions/ActionFactory.php`: `filter`, `filter-button`, `price-range`, `add-to-cart`, `remove-from-cart`, `add-to-wishlist`, `quick-view`, `product-search` / `product-search-input` / `product-search-clear` (`ProductSearchAction`); others (e.g. `filter-load-more`) use base `EcomAction`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| `kirki-ecom-item`              | One product or variant item | `Item/ItemFactory.php`: `product`, `product-image`, `variant`, `variant-color`, `variant-list`; others (e.g. `filter-category`) use base `EcomItem`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                |
| `kirki-ecom-items`             | A group of items            | `Items/ItemsFactory.php`: `gallery`, `variant-group`, `variants`, `filter-category`, `filter-brand`, `filter-color`, `filter-list`, `sort`, `filter-children`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| `kirki-ecom-meta`              | Product/category/price text | `Meta/MetaFactory.php`: `category-title`, `brand-title`, `filter-title`, `filter-count`, `filter-name` (the wrapper's filter, e.g. an attribute name), `sort-label` (the sort in use), `price-min`, `price-max`, `product-title`, `regular-price`, `sale-price`, `gallery-main-product-image`, `variant-name`, `variant-selected-value`, `variant-value`, cart prices, `regular-price-amount` / `sale-price-amount` (the price without its symbol), `currency-code` / `currency-symbol` / `currency-name` / `currency-flag` / `currency-sublabel` (`CurrencyMeta`; in the Currency dropdown its `kirki_ecommerce_currency`, else, for the code and symbol, the currency the prices around it are in: the product's `currency` / `currency_symbol`, else the cart line's money object, else the cart total's money object; `cart-currency` is the older name of `currency-code`), rating, description, quantity info, `overlay` (`OverlayMeta`, no text; added and removed by a panel wrapper's overlayBackground toggle, `toggleOverlay` in `EcomWrapper/CustomSettings/utils.js`, for every state of the asset at once). |
| `instance` (ecommerce library) | A library asset             | `Instance/InstanceFactory.php` by `properties.assetId`: `add-to-cart`, `add-to-wishlist`, `cart-item`, `cart-wrapper`, `free-shipping`, `product-price`, `quantity-stepper`, `rating` / `rating-stars` (`RatingInstance`), `variant-color` / `variant-list` (`VariantInstance`), `wishlist-item`; others use base `EcomInstance`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| `kirki-ecom-wrapper`           | Response, overlay or filter | `Wrapper/WrapperFactory.php` by `properties.assetId`, falling back to `properties.type` (`filter-*`, `sort` => `FilterWrapper`).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |

### PHP rendering flow

Classes under `Kirki\EcommerceElements\` load through Kirki eCommerce's Composer autoloader (PSR-4 entry in
`composer.json`: `Kirki\EcommerceElements\X\Y` => `kirki/core/X/Y.php`). Use `use` statements, never
`require_once`. After you add the namespace or move the folder, run `composer dump-autoload`.

`core/ElementGenerator.php` is registered (in `core/KirkiCore.php`) under `kirki_element_generator_KirkiEcommerce`:

1. An ecommerce library `instance` goes to `InstanceFactory` (by `assetId`); otherwise a `switch` on the element
   name calls the factory of its kind.
2. The factory's `make($element)` picks the renderer class by `properties.type` from its const array.
3. The renderer gets the element in its constructor and returns HTML from `render($props)`: it calls
   `$props['generate_element']` for Kirki's markup, then adds `kirki-ecom-<kind>="<type>"` with
   `WP_HTML_Tag_Processor`.

- Actions, items and item groups override `decorate(WP_HTML_Tag_Processor $tags, array $options)`.
- Instances: `EcomInstance` renders the accepted template inside the instance element with the current options;
  `AddToCartInstance` / `QuantityStepperInstance` / `FormInstance` override `asset_html()` and use
  `render_states()` to output every state with `data-ecom-state*` (forms: `data-form-state`) attributes.
- Free shipping (`free-shipping` asset, an `instance` in the floating cart): states `pending` and `reached`.
  `CartResource::current( $token, true )` adds `free_shipping` to the cart; only `CartWrapperInstance` and
  `GlobalAssetController` (for `floating-cart`) ask for it.
  - Method: the one checkout uses, i.e. the chosen method, or the first enabled one when none is chosen. No
    shipping address: nothing shows.
  - Reached: a free shipping coupon, or `ShippingService::get_calculated_decision_context()` gives 0 shipping.
  - Progress: only from "subtotal `>` X" free shipping rules, towards the nearest threshold (`>` needs one cent
    more). Other free shipping rules only show the reached state.
  - Metas `free-shipping-remaining`, `free-shipping-threshold`, `free-shipping-progress` (inline `width:{percent}%`).
- Cart wrapper (`cart-wrapper` asset, used by the Cart Page prebuilt as an `instance`): states `added`, `empty`,
  `loading`, each a `kirki-ecom-wrapper` type `cart-wrapper` (`CartWrapper`). `CartWrapperInstance` loads the cart,
  renders `empty` or `added` and a hidden `loading` copy, and marks its root `kirki-ecom-instance="cart-wrapper"`.
  Lines are paginated on the server from the wrapper's settings (`CartWrapperSettings.js`): `limit` lines per page
  (empty shows every line) and `pagination` (`load-more`, `infinite-load`; adding one sets `limit` 10 in the editor).
  The `ecom_cart_page` query arg is how many pages show (`CartItem` slices, `cart-show-more` carries
  `data-next-page` and hides without a limit or when every line shows, `cart-hidden-count` shows the rest). `scripts/cart/cartWrapper.js` shows `loading` and
  re-renders the instance on Show more (clicked on scroll for `infinite-load`) and on `CART_EVENTS.UPDATE`.
- Mini wishlist: its `kirki-ecom-items` (type `wishlist`, plain `EcomItems`) holds a Kirki `collection` of type
  `kirki_ecommerce_wishlist` (`WishlistCollection`), so the user edits it with the collection settings. It is a
  registered source that extends `ProductCollection` with `is_listed()` false, so it is not in the pickers or the
  insert panel. Items are `WishlistResource::current()` products (item type `kirki_ecommerce_product`), empty for
  guests (empty state). In the editor (admin-ajax) with an empty wishlist it lists products, so the item can be
  designed. The mini wishlist's state comes from the wishlist (`empty` / `default`), not the cart.
- Wishlist item (`wishlist-item` asset, hidden; one per mini wishlist item): states `default`, `removing`, with
  `add-to-cart` and `add-to-wishlist` instances. With a product, `WishlistItemInstance` renders both states
  (`removing` hidden) with `data-ecom-state="wishlist-item"`, `data-ecom-state-value` and
  `data-ecom-wishlist-line` (product id). `WishlistResource` adds `selected_variant_id` /
  `selected_variant_status` (the wishlisted variant's stock), read by `AddToCartInstance`. In Library Edit (no
  product) the add-to-wishlist instance shows its first state. `addToWishlist.js`: `remove-from-wishlist` shows
  `removing`, then after 3 seconds removes the product and reloads the mini wishlist; `undo-remove-from-wishlist`
  cancels. As for cart lines: items still waiting on `pagehide` are removed with a `keepalive` request, and a
  reload during the wait shows them as `removing` again (`MutationObserver`).
- Cart line quantity: the cart templates (cart wrapper, mini cart, floating cart) use the `quantity-stepper`
  instance. With `kirki_ecommerce_cart_item`, `QuantityStepperInstance` shows the line quantity, and the
  `information` state with "Out of stock" / "No longer available" (`unavailable_message()`) in its
  `data-ecom-stock-count` text when the line can not be ordered; `CartItem` then caps `data-max-quantity` at the
  line quantity. `scripts/cart/cartLines.js` handles its buttons as for any cart line.
- Cart item (`cart-item` asset, hidden; in the cart wrapper, mini cart and floating cart): states `default`,
  `out-of-stock`, `removing`. With a cart, `CartItemInstance` renders every state per line (lines cut to
  `CartWrapper::line_limit()`), only the active one visible (`out-of-stock` when `unavailable_message()` is set),
  with `data-ecom-state="cart-item"`, `data-ecom-state-value` and `data-ecom-cart-line` (cart item id); without a
  cart it renders as designed. `cartLines.js`: an out-of-stock line only accepts `remove-from-cart`, which shows
  `removing` on every copy of the line and deletes it after 3 seconds unless `undo-remove-from-cart` is clicked
  (no `removing` state: deleted at once). Lines still waiting on `pagehide` are deleted with a `keepalive` request;
  a cart refresh during the wait shows them as `removing` again (`MutationObserver`). "Remove button"
  (`settings.removeButton`, default on) off: the remove button is not rendered.
- Product gallery: the first `product-image` item repeats once per product image (`ProductImageItem`),
  `GalleryMainImageMeta` sets the main image, `GalleryItems` sets `data-ecom-active-image`.
- Variants: `VariantsItems` renders its children in the group's order. A bare `variant-color` / `variant-list`
  instance renders once and holds one selector per product attribute of its type (`VariantInstance`, which sets
  `kirki_ecommerce_attribute`), as in the editor canvas; an item wrapping an instance repeats per attribute. The same
  `VariantInstance` loop runs for an instance placed on its own in a product (e.g. a product card).
  `scripts/ProductDetails/variants.js` reads the selected values of every selector in the product and fires
  the variant change event. Inside the asset `VariantItem` sets `data-attribute-id`, the first `variant-color` / `variant-list` item repeats once
  per value (`VariantValueItem`), and the `variant-*` metas show the name and values.
- Meta override `value(array $options): ?string`; a non-null value replaces `properties.contents`. The current
  collection item is `$options[<item type>]`, e.g. `$options['kirki_ecommerce_category']`.
- `ProductItem` adds the product ID from render context; variant items expose `data-variant-state`
  (`default`, `active`, `disabled`).
- `AddToCartAction` with a library reference (`properties.assetId`, `library`, `sourceId`, `assetVariantId`)
  renders that asset's accepted template via `Traits\RendersLibraryAsset::render_library_asset()`.
- New type: a class extending the kind's `Base\*` class, listed in its factory's const array.
- New kind: a factory with a const array and `make($element)`, its renderers, and a `case` in
  `ElementGenerator::generate()`.

### Product data on the editor canvas

Children of a collection item only get the item's id (`getDynamicContentInfo`), so inside a product collection:

- `EcomMeta` (`src/Elements/EcomMeta/index.js`, `PRODUCT_FIELDS`) loads the product field of its type (`title`,
  `category_title`, prices, `description`) with `kirki.getDynamicContent`, the bound-field path (`find_item()`).
  The sample `contents` show while loading and outside a product collection.
- An `instance` preview sends the item (`collection_type`, `item_id`) and its `element_source`.
  `LibraryAssetService::preview()` then renders one `instance` element with that item through the page generator,
  so `InstanceFactory` picks the renderer as on the frontend (sale or regular price, stock state, wishlisted, ...).
  No per-asset code. Without an item (Library cards, Library Edit) the template renders as designed.

### Related products

The Related Products prebuilt (`prebuilts/product/listing/elements/related-products.json`) is a `kirki-ecom-wrapper`
of type `related-products` (base `EcomWrapper`) holding a heading and a core `collection` of
`kirki_ecommerce_products` with relation Inherit (`inherit: true`) and Product Card items. No ecommerce renderer
is involved in finding the products:

- `TemplateInclude` renders the product details page with `itemType => kirki_ecommerce_product`, so the page acts
  like a product collection item (`HelperFunctions::get_html_using_preview_script()` keeps a caller's `itemType`).
  Core's inherit and related ("Yes") relations then pass `parent_item_type` / `parent_item`, which `CollectionQuery`
  keeps as `parent_type` / `parent_id` (and `related`). Inside a product collection item the same happens.
- `ProductCollection::related_filters()`: with a product parent, it lists published products that share a category
  with it, without the product itself (one extra row is fetched and dropped; the product list has no exclude
  filter). A product without categories gives an empty list. The editor sends no parent type, so there the
  collection shows any products as a preview.
- Right panel (`EcomWrapper/CustomSettings/RelatedProductsSettings.js`): Products (the collection's `items`) and
  Current product (its `inherit`). Sort, filters and relation stay in the collection's own options popover.

### Category, brand and collection pages

Pages > Ecommerce has three more page types next to Products and Cart: Category, Brand and Collection. Each is a `kirki_template`
with a `single` condition on `kirki_ecommerce_categories`, `kirki_ecommerce_brands` or
`kirki_ecommerce_store_collections`, like Product details, so the editor has the item selector and SEO from the item.
Each has a starter template (`assets/pages/products/<category|brand|collection>/standard/package.zip`, made from the Storefront page): the item's name and description, a search box, a sort, the filters and a Products collection with relation Inherit. The brand page leaves out the brand filter; the mobile filter drawer is not part of the starters. The thumbnails are copies of the Storefront thumbnail for now.

- **URLs** are served by the module, the plugin is not changed: `/categories/{slug}`, `/brands/{slug}` and
  `/collections/{slug}`. `ItemPageUrls::intercept_request()` (`parse_request`, priority 5) matches the path and
  replaces the query vars with `kirki_ecommerce_item_page` (the condition type) and `kirki_ecommerce_p_slug`, as the
  plugin's router does for its own routes. No rewrite rule is added, so there is nothing to flush; pretty permalinks are
  needed. The module takes the URL only when a template for the type is published and an active item has the slug. In
  every other case it does nothing and WordPress answers as before: a 404 for an unknown or inactive slug or a store
  without a template, and a published WordPress page with the slug `categories`, `brands` or `collections` is shown.
- `TemplateInclude::ITEM_PAGES` maps a condition type to its collection source and its URL prefix (a product page keeps
  the plugin's view). On `template_include` the module renders the published template of that condition type
  (`find_template($type)`) for the item found by the URL slug (`find_item($slug, 'slug')`, active items only), with
  `itemType` and the item as render options, as for a product.
- Inherit: a Products collection with relation Inherit inside the page lists the item's products
  (`ProductCollection::items()`): a category page lists the products of the category only (not its child categories'; the
  category filter, which lists every category that has products, leads to the others), a brand page the products of the brand, a collection page the products of the collection. Visitor filters
  (`filter[category]`, `filter[brand]`) narrow that list, they do not widen it. An item with no products is still a
  page: the Products collection shows its own empty state.
- Editor: the Category page's item selector lists the active categories that have a published product of their own,
  through `CategoryResource::with_products()`. A child shows its parent's name when the parent is listed too
  ("Man / Jacket"). A parent with products only in its sub categories is not listed and not shown before a child. The first one is also the default preview. The shop's category filter is separate: it builds its tree from
  `CategoryResource::all()` (`FilterCategoryItems`).
- SEO: the template's SEO title and description are dynamic values of the item (`seoSettings` in `src/main.js`). A
  template with a cleared SEO title gets the item's SEO title, else its title (`default_document_title()`).
- Where this differs from the product page: the URLs are the module's, not the plugin's (when the plugin ships its own
  category, brand and collection pages, one side must give way: the code is `ItemPageUrls.php` and blocks marked `MODULE URLS`; its header lists the steps to switch to the plugin's URLs, and `ITEM_PAGES` has the `PLUGIN URLS` lines ready to uncomment). No nested
  category URLs (`/categories/man/shirts`), no editable prefixes and no index pages (`/categories`).

### Filters and sorts

`ProductCollection::filters()` lists `category`, `brand`, `price`, one entry per product attribute (slug as id;
`color` type attributes => `filter-color`, others => `filter-list`) and `stock`; `sorts()` lists `sort`. Each entry
carries the URL of its preset in `assets/presets/templates/collection-filters/` (registered in `assets/presets/index.json` as hidden assets `collection-<type>`). Core's "Filter & sort" drops the preset and sets
`collectionFilter` on its root (see [`kirki-core.md`](kirki-core.md#filter-and-sort)).

```text
kirki-ecom-wrapper   type: filter-category      properties.collectionFilter = { collectionId, type, key,
├─ text (heading)                                  overflow, limit, limitEnabled, accordion, single }
├─ kirki-ecom-items  type: filter-category      one page of options
│  └─ instance       assetId: filter-category-item   rendered once per option, inside a
│                                                    kirki-ecom-item type filter-category (FilterItem)
│       states ─ kirki-ecom-item type category (state default | checked | disabled)
│                ├─ kirki-ecom-action  type: filter         the checkbox
│                ├─ kirki-ecom-meta    category-title / filter-count
│                ├─ text with attribute data-filter-toggle  accordion toggle
│                └─ kirki-ecom-items   type: filter-children   sub options go here
└─ kirki-ecom-action type: filter-load-more     shown by load_more overflow while more pages exist
```

The items inside an asset never share a type with the item that renders the asset (`filter-category` renders
the asset, its state children are `category`; likewise `brand`, `color`, `list`, `price`, `sort-option`). Reusing the
type would make `FilterItem` render the asset again from inside itself. The inner types are plain items, reusable
in any template.

The price filter has the same structure with a single option (`FilterPriceItems`: `min`, `max` and the picked
`value` range). Its asset `filter-price-item` holds a `kirki-ecom-item` of type `price` with the slider
(`kirki-ecom-action` type `price-range`, the track) and the `price-min` / `price-max` metas. The track holds a fill,
two handles and two `kirki-ecom-action` inputs of type `price-min` / `price-max` (`PriceHandleAction`, which makes them
range inputs). All of the slider's styles live in the asset's JSON: the inputs are invisible and the fill and handles are
positioned with `--kirki-price-from` / `--kirki-price-to` (0..1), which `PriceRangeAction` sets on the track and
`filter.js` updates. Dragging the track moves the nearest input; the keyboard moves the focused one natively;
the asset has only a `default` state (no checked state for a picked range). The sort wrapper uses `sort-item` (states `default`,
`active`) with radio inputs.

Rendering (all through the existing factories):

- `FilterWrapper` builds the filter context (`FilterItems::context()`: type, key, selected ids from `?filter[key]`,
  accordion, per page, overflow), passes it to its children as the `ecom_filter` render option, and adds the
  data attributes the frontend script reads.
- `Items/Base/FilterItems` (subclasses `FilterCategoryItems`, `FilterBrandItems`, `FilterColorItems`,
  `FilterListItems`, `FilterPriceItems`, `SortItems` implement `options()`; price also `is_selected()`) renders the item asset once per option through
  `RendersLibraryAsset` with `assetState`, `ecom_filter_option` and the option under `item_type()`
  (`kirki_ecommerce_category`, `kirki_ecommerce_brand`) so the title metas work. Sub options are rendered into the
  item's `filter-children` slot (`FilterChildrenItems` leaves a marker), and toggles are hidden unless accordion is
  on and the option has sub options.
- Options without products: left out on the frontend (a filter with none is not rendered at all); the editor
  canvas shows them in their `disabled` state so they can be designed (`show_empty`: the canvas option list asks with
  `showEmpty`, filters inside a library instance get it from `Asset::is_library_preview()`). The rating filter
  (`FilterRatingItems`) always keeps its 5 rows, so a star value without reviews shows a 0% bar in its `disabled` state.
  On the product details template the canvas option list sends the product picked in the item selector as `parentId`,
  as the frontend sends the page's product, so a review filter shows that product's counts.
- `FilterAction` sets `type` (checkbox / radio), `name="<key>"`, `value="<option id>"`, `checked` and `disabled`.
- Color and list filters are separate: `FilterColorItems` (asset `filter-color-item`, options with `color`) and
  `FilterListItems` (asset `filter-list-item`, attribute values or the stock options) share only the attribute
  values (`Resource/AttributeResource::values()`). `Item/ColorItem` puts the option's color on the `color` item as
  `--kirki-filter-color`; the swatch inside styles itself with `var(--kirki-filter-color)`.
- `ProductCollection::visitor_filters()` maps the picked values to the product list: `category_ids`, `brand_ids`,
  `attribute_value_ids`, `availability_status`, `min_price` / `max_price`, and `sort_by` from `ProductCollection::SORTS`.
- Other sources: any collection source can list filters and sorts (the review collection does, see "Reviews"). Kirki
  passes a source only the keys it lists, so keys must be unique across sources (`review_rating`, `review_sort`).
  `SortItems` takes its options from the source that lists the sort's key with an `options` entry
  (`CollectionRegistry::sort_options()`), else the product sorts. `SortLabelMeta` reads the same list.
- Single choice: the options of the wrapper types in `FilterItems::SINGLE_CHOICE_TYPES` (`sort`, `filter-rating`) are
  radios (`FilterItems::context()` `single`, `FilterAction`), so one value is picked at a time.
- "Single choice" setting (`collectionFilter.single`, off by default; category, brand, color and list
  filters): the options stay checkboxes, so a second click clears the pick. `FilterWrapper` adds
  `data-single="true"` and `events/handleChange.js` unticks the other options.
- Parent item: on the product page `FilterWrapper` puts the product's id in the context (`parent_id`) and in
  `data-parent-id`; the script sends it back as `parentId` to `/filters/render`, so a filter of the product's reviews
  can count them.

API: `GET /wp-json/kirki/ecommerce/v1/filters/render` (`FilterController`) renders one page of a filter's options
from settings and the item asset reference only (no page blocks), so it is public. The editor canvas
(`EcomItems` FilterOptions) and the frontend script both use it via `src/utils/filterApi.js`, which batches:
`renderFilterOptions()` calls made within 20ms (every filter and sort on the canvas, every page of a list being
re-rendered) go in one `POST /filters/render-batch` (`{items: [{id, ...params}]}` => `[{id, data}]`, `data` null for an
item that fails; at most 20 per request from the script, 50 accepted by the server).

Editor: the wrapper's right-panel settings (`EcomWrapper/CustomSettings/FilterSettings.js`) are By, Overflow, Limit,
Single choice and Accordion (categories only). Changing By between option filters switches the wrapper type, its items type and
the instance's asset together.

Frontend (`src/preview/scripts/filter/filter.js`): a filter works wherever it is on the page.

- A filter applies to the collection it links (`data-collection-id`, from `collectionFilter.collectionId`), of any
  source, or to every product collection of the page when it has no link or the link is not on the page (e.g. a
  filter inside a library asset): `collections.js` `getTargetCollections()`.
- A slider in dynamic mode with products is a product collection too: a filter can link it, and an unlinked filter
  applies to it. `swapCollection()` restarts it after a re-render (`src/preview/kirki.js` `restartSlider()`). The
  product search skips sliders, which have no empty state.
- The picked values live in `store.js`, per collection; it is the source of the URL and the collections'
  `externalFilters`. On change: store, every copy of the filter (same key and collections, anywhere on the page,
  `sync.js`), URL, collection re-render, and the options of the filter and its copies.
- A re-rendered collection carries its own `<style>` tags (`collections.js` `swapCollection()`): the page only has CSS
  for what it first rendered, so not for the empty state when it loaded with items.
- Filters inserted after load (an overlay, a popover) are set up by a MutationObserver and take the store's values.
- It also handles load more, infinite scroll, the price slider (debounced) and the accordion toggle.
- `filters-section` wrappers (the storefront's sidebar and mobile drawer) are only layout now; copies sync without them.

On a page load the server applies each `?filter[key]` with the same rule (Kirki core `app/ExternalCollections/UrlFilterTargets.php`,
used by `get_html_using_preview_script()` and `Preview/Utils::get_common_args()`).

#### Product search

The Product Search prebuilt (also in the Shop Page, left of the sort) searches product collections by `?q=`, like the
search of the plugin's shop page (`resources/views/site/shop/parts/meta.php`, which uses `?search=`):

```text
kirki-ecom-action  type: product-search          the box, ProductSearchAction: data-collection-id
│                  properties.collectionFilter = { collectionId, type: 'search', key: 'q' }
│                  properties.dynamicContent   = { related: true, relatedCollection: <collectionId> }
├─ svg                                            search icon
├─ kirki-ecom-action  type: product-search-input  <input type="search" name="q" value="<?q>">
└─ kirki-ecom-action  type: product-search-clear  X button, data-element_hide while ?q= is empty
```

- Right panel "Collection" (`EcomAction/CustomSettings/ProductSearchSettings.js`): the product collection that the
  server searches on a page load, or none ("All product collections"). The search itself is for the whole page (see
  Frontend).
- Server: `ProductCollection` gets `?q=` as `CollectionQuery::$search`. On a page load Kirki core keeps `q` only for a
  collection that some block names in `dynamicContent.relatedCollection` with `related: true`
  (`HelperFunctions::collect_search_related_collection_ids()`, `Preview/Utils::get_common_args()`). The box stores
  that link, equal to `collectionFilter.collectionId`. `syncSearchLink()` writes it only when the user changes the
  Collection setting, so opening the editor never changes the page. The Shop Page prebuilt has the link in its JSON.
  On copy Kirki relinks `collectionFilter` but not `relatedCollection`, so a copied box can keep the old id until its
  Collection is set again; `initSearch()` (below) keeps the results correct.
- Frontend (`src/preview/scripts/filter/search.js`): `?q=` is one value for the whole page, because Kirki's
  `handleCollectionApiCall()` sends it with every re-render (page, load more, filter) of every collection. So Enter
  sets or removes `q`, removes `page` (`replaceState`), re-renders every product collection of the page
  (`getProductCollections()`, `reloadCollection()`), refreshes chips and counts (they read `?q=`) and puts the text in
  every search box of the page. The X button clears the search; Escape leaves the input. Clear all keeps `q`.
- Known limit: on a page opened with `?q=` the server searches only the collection that a box links. `initSearch()`
  re-renders every other product collection of the page (`isSearchableCollection` false), so their unsearched
  products show for a moment.

#### Filter panels, chips and counts

Pieces designed with Kirki elements (Insert panel "Filter Panel"; the panel's toggle and tabs are the designer's):

- `kirki-ecom-wrapper` type `filter-panel` (`FilterPanelWrapper`, no settings): groups filters.
- `kirki-ecom-action` `filter-apply` (`FilterApplyAction`): `settings.applyOn` (right panel "Show on",
  `FilterApplySettings.js`, like the navigation's hamburger "Show on") picks from which viewport the button shows:
  a viewport id ("Tablet and below"), `md` for every device, `''` never (`data-apply-on`). Apply, Clear all, chips and
  counts work on a scope (`panel.js` `getScope()`): their filter panel, or outside a panel the whole page. While an
  Apply button shows, the filters of its scope wait for it (panel or not): changes are a draft (`changeFilters()`,
  copies in the scope follow) until Apply. Its content is designed per state, like a collection's Items / Empty /
  Loading: one child `kirki-ecom-item` type `filter-apply-state` per state (`properties.state` `default` /
  `disabled`, `FilterApplyStateItem`); the right panel's "State" (`settings.state`) only picks the one the canvas
  shows. On the page every state renders with `data-filter-apply-state`, the unused one with `data-element_hide`:
  `disabled` (and the button `disabled`) while its scope has nothing picked, applied or draft. The server renders
  the URL's state (`FilterApplyAction::page_state()`), so nothing flashes, and keeps a button not set to `md` hidden
  until panel.js shows it; `refreshApplyButtons()` (summary.js) keeps it up to date.
  URL filter keys with no filter on the page go to the store for every product collection at startup
  (`seedUrlOnlyFilters()`, filter.js), so chips and Clear all can remove them.
- `kirki-ecom-action` `filter-button` (`FilterButtonAction`, `drawer.js`) opens the filters in a drawer, full width on
  mobile landscape and below. "Show on" (`settings.drawerBreakpoint`) hides the button above that viewport; where it
  shows, it keeps its own styles, so a template must not hide it with `display:none`. "Close button" off hides
  `[data-ecom-close]` only while a click outside can close the drawer: at full width, or with "Close when click
  outside" off, it still shows. A panel without a close button gets one while the drawer is open.
  The button finds its panel by itself, on the page and the canvas (`resolveDrawerPanel()`, panel.js): the one drawer
  panel, else filter panel, else `filters-section` of its section. With two of the same kind it opens nothing.
  A panel designed as the drawer (`data-filter-drawer-panel`, the shop template's) keeps its own width above mobile
  landscape; any other panel opens 340px wide. Both keep their own background.
  It opens, closes and locks the scroll like a global asset, with content already on the page
  (`openMountedAsset()`, globalAssets.js).
  "Drawer" Show / Hide only previews it on the canvas: `filterDrawerCanvas.js` sets temporary inline styles on the
  canvas nodes, never saved to the elements.
- `kirki-ecom-action` `filter-clear` (the panel's filters, outside a panel every filter of the page; never the sort;
  always at once, never waiting for Apply; `FilterClearAction` and `summary.js` hide it on the page while its scope has
  nothing picked, like the chips),
  `filter-chip-remove`.
- `kirki-ecom-items` `filter-chips` (`FilterChipsItems`): one `filter-chip-item` asset per picked value, option id
  `<key>:<value>`, title from the filter's options (price: `$10 – $50`). A list whose instance was moved out uses the
  default `filter-chip-item`; on the canvas the instance is not picked on its own, so dragging a chip moves the list.
- `kirki-ecom-wrapper` `filter-selected-group` (`FilterSelectedGroupWrapper`): holds the filter key in
  `properties.filterKey` and passes it to the `filter-selected-count` meta through `ecom_filter`, preserving
  the enclosing filter's context when present. Selecting a different filter in `FilterSelectedGroupSettings.js`
  also updates the saved text label in the canvas and on the frontend.
- `kirki-ecom-meta` (`FilterSummaryMeta`): `filter-active-count` ("Filters (3)"), `filter-selected-count` (one
  filter's picks, using the wrapper's filter context),
  `filter-result-count` ("Show 24 results", `ProductCollection::count()`, with the scope's draft).

The server renders chips and counts from the URL. `summary.js` refreshes them after every change, with the draft:
inside a panel the panel's filters, elsewhere every filter (`getDraftPicked()` over `store.js` `getPicked()`). Result counts use
`GET /filters/count?filter[color]=2&q=` (public, counts published products only); chips re-render through
`/filters/render-batch` with `type=filter-chips` and `picked` (JSON).

The link follows the collection in the builder: duplicate, copy/paste and template insert remap
`collectionFilter.collectionId` when the collection is copied along (`preview/DataAndStyleChanger.js`; multi-select
duplicate/paste through `relinkClonedCollectionFilters()` in `lib/elementHelper.js`).

Routes live in `routes/api.php` and use the plugin's router (`Kirki\Ecommerce\Framework\Route`,
`Route::get('/path', [Controller::class, 'method'])`, path parameters as `{name}`). `bootstrap/app.php` loads the
file after the plugin's own `routes/api.php`, so the routes share its `kirki/ecommerce/v1` namespace. It adds the
file only when Kirki is active (`Extension::is_active('kirki/kirki.php')`). Each controller method takes exactly one
`Kirki\Ecommerce\Framework\Http\Request` (the router requires it, even when unused): read input with
`$request->get('key')` or `$request->all()`, path parameters with `$request->route('name')`, headers with
`$request->header('name')`. Return an array, a `WP_REST_Response` or a `WP_Error`. The routes are public (no
middleware).

### Reviews

Data: `core/Resource/ReviewResource.php` calls the plugin's `ReviewService` (page, summary, find) and
`ReviewEligibilityService` (what the visitor may do). It returns plain arrays in the shape of the public review
API, plus `time_ago`, `is_mine`, `status`, `is_pending`, `has_reply`, `reply_content`, `reply_author`, `reply_created_at` and `reply_time_ago`.

```
Product page (template, itemType kirki_ecommerce_product)
├─ instance rating                          RatingInstance: state default or no-review (0 reviews)
│  └─ kirki-ecom-wrapper rating             toggles stars / count; holds rating-average "3.8", a rating-stars
│                                           instance (the average), "Based on" + rating-count "12" + count-label
│                                           "reviews" ("review" for 1)
├─ kirki-ecom-wrapper type: filter-rating   key review_rating: the breakdown, one row per star value
│  └─ item asset filter-rating-item         kirki-ecom-item rating-option: data-rating, --kecom-rating-percent;
│     │                                     settings.countFormat numbers (default) | percentage: the "Rating
│     │                                     breakdown" panel's Type, written to all 3 state rows. It also switches
│     │                                     their count metas: filter-count "3" <=> rating-percent "40%" (designed
│     │                                     text "12" <=> "12%")
│     ├─ kirki-ecom-meta filter-title "4" + count-label "stars" ("star" for 1)
│     ├─ kirki-ecom-meta filter-count or rating-percent; bar fill width:
│     │                                     var(--kecom-rating-percent, 50%)
│     └─ kirki-ecom-action filter            radio, visually hidden: a click on the row (label) picks it;
│                                           review.js then scrolls to the review list
├─ kirki-ecom-wrapper type: filter-list     key review_filter: All, Verified, 5 stars, Critical
├─ kirki-ecom-wrapper type: sort            key review_sort: newest, oldest, highest, lowest
├─ kirki-ecom-action type: submit-review     states write / login / blocked (action-state children);
│  │                                         settings.popup: review-form-popup (opens the review form)
│  └─ blocked state: kirki-ecom-meta review-notice   the plugin's text of the reason
├─ div Open order notice (has_open_order): icon, text, kirki-ecom-action review-order-link (a) > meta review-order
├─ collection kirki_ecommerce_reviews       relation "Inherit": the page's product
│  └─ item: Kirki text bound to the review fields; instance rating-stars (the review's rating);
│     row "Review actions" (condition is_mine): kirki-ecom-action edit-review ("Change your review",
│     settings.popup review-form-popup: its inline variant renders hidden after it),
│     kirki-ecom-action delete-review       opens the delete-review popup (settings.popup)
└─ (no review form on the page: it is in the review-form-popup global asset)

global asset review-form-popup (assets/presets/templates/review-form-popup/, ReviewFormPopupWrapper)
└─ states → kirki-ecom-wrapper review-form-popup   state: default   settings position, overlayBackground, overlayCloseBtn, closeOnOutsideClick
   ├─ kirki-ecom-meta overlay
   └─ kirki-ecom-form type: review   the popup box (z-index 1, above the overlay)   condition can_review OR has_own_review
      ├─ close button (data-ecom-close)
      ├─ heading "Write a review"   data-form-show="default submitting" (hidden in success and fail)
      └─ instance review-form   the states (below)

variant inline ("Inline edit", templates/review-form-popup/inline.json): no wrapper, overlay or close button
└─ states → kirki-ecom-form type: review   state: default
   └─ instance review-form

library asset review-form (templates/review-form/base.json, hidden; FormInstance): the states of both variants
└─ states
   ├─ div   state: default      the fields (field states) and the Buttons row: form-cancel, form-submit
   ├─ div   state: submitting   a copy of the fields, one input per field, and a "Submitting…" bar
   ├─ div   state: success      the success design and a form-cancel "Done"
   └─ div   state: fail         the error design and a form-retry "Try again"
```

Prebuilts (Insert panel > Product > "Rating & Review", `assets/prebuilts/product/reviews/elements/`, generated as
plain Kirki blocks, not library assets): `reviews-section` (all parts below, the filters and the sort linked to
its list by `collectionFilter.collectionId`), `review-summary` (average, stars, count, rating breakdown),
`review-list`, `review-toolbar` (review filter, sort), `write-review-button`. The review form is not a prebuilt: it
is the `review-form-popup` global asset (below), so it is not in the Insert panel (`review-form.json` stays as a
file, unlisted). The parts dropped
alone have no collection link; link them in the right panel. The Product Details prebuilt holds the whole
section under its product row. The rating filter rows stay the library assets `filter-rating-item` and
`collection-filter-rating`, as for every filter (the filter endpoint renders option rows from an asset id).

- `ReviewCollection` (`kirki_ecommerce_reviews`, item type `kirki_ecommerce_review`) lists the approved reviews
  of its parent product (relation "Inherit" on the product page, or inside a product item). Without a product
  it is empty; the editor then shows `ReviewCollection::samples()`. Fields: rating, title, content,
  author_name, time_ago, created_at, reply_content, reply_author, reply_created_at, reply_time_ago.
- The rating metas read the review inside a review item (`kirki_ecommerce_review` render option), else the
  product (`ProductResource` `review_count`, `rating_average`). On the canvas they keep the designed text.
- Count label (`kirki-ecom-meta` type `count-label`, `CountLabelMeta`): a plain span for the word after a count. It
  reads the count first, then renders the translated singular or plural (`_n()`): in a rating filter row the row's
  star value ("1 star", "4 stars"), else the product's `review_count` ("1 review", "12 reviews"). Without a count
  (Edit Component, Library cards) the designed text stays, the plural by default.
- Rating instance (`RatingInstance`): renders the asset's `no-review` state when the product's `review_count` is
  0, else `default`. Its root gets `kirki-ecom-instance="rating"`, so `review.js` replaces it whole and the state
  can change after a review. The `rating-stars` instance uses the same renderer for that marker; it has no states.
- Rating wrapper (`kirki-ecom-wrapper` type `rating`, `RatingWrapper`): its toggles (default on) hide what is
  inside it. PHP passes them as `kirki_ecommerce_rating_settings`.
  - Rating count (`ratingCount`): hides the count line, a `kirki-ecom-wrapper` type `rating-count`
    (`RatingCountWrapper`) holding the texts "Based on" / "reviews" and the `rating-count` meta (only the number).
    A `rating-count` meta placed without that wrapper hides too (`RatingCountMeta`). It swaps the number in its
    designed text, and the word "review(s)" right after it: "(214 reviews)" becomes "(1 review)".
    The canvas reads it with `getRatingSettings()`.
  - Stars (`stars`): hides the `rating-star-group` items (`RatingStarGroupItems`) of the rating-stars asset. On
    the canvas the group is in an instance's server preview, so the wrapper sets `data-ecom-stars="false"` and
    a `<style>` hides it.
- Rating star (`kirki-ecom-item` type `rating-star`): Replace icon loads the picked SVG file and puts
  it inline in the star's `svg` child (`svgOuterHtml`). Kirki cleans SVG files on upload
  (`Media::sanitize_svg_file()`), so it is not cleaned again here. A file that does not load or is not an SVG changes nothing and shows an error toast.
- Rating stars group (`kirki-ecom-items` type `rating-star-group`, `RatingStarGroupItems`): holds one designed
  `rating-star` per state (active, preview, inactive). Like the rating metas it reads `RatingMeta::rating_from()`:
  the review's rating in a review item, else the product's average, so a rating-stars instance works anywhere on
  the product page or in a review item, not only inside the `rating` instance. With a rating it renders 5 stars,
  active up to round(rating), then inactive; no reviews gives 5 inactive. Without a product or review (Edit
  Component, Library Edit, Library cards) it renders the template's 3 designed stars.
- In the editor, a `rating` instance with a product (the product details template's item selector, or a product
  collection item) is previewed with that product (Kirki's `LibraryAssetService::preview()` with `item_id`):
  `RatingInstance` picks `default` or `no-review`, and the stars, average and count are the product's.
- Filters and sort: see "Filters and sorts". The review filter (`review_filter`) has the fixed options of the plugin's
  own review section, All, Verified, 5 stars and Critical (1 or 2 stars), from `ReviewResource::filter_options()`;
  only the counts change. They are of the page's product (`parent_id`), on the canvas of the product picked there,
  and come from `ReviewService::summary()`. An option with no reviews is left out on the page.
- The review filter and the rating breakdown set one value, as in the plugin: both use the URL key `review_rating`
  (`FilterItems::url_key()`), e.g. `?filter[review_rating]=critical` or `=4`. The scripts treat them as copies
  (`filter/sync.js`), so a pick in one replaces the pick in the other. All is the picked option while nothing is
  picked; it is never in the URL. Both are radios.
- Visibility conditions (`core/VisibilityConditions.php`, source `kirki-ecommerce`): in a review item
  `is_verified`, `has_reply`, `is_mine`, `is_pending`; on the product page and in a review item `reviews_enabled`,
  `can_review`,
  `has_own_review`, `login_required`, `has_open_order`. All are true / false.
- The visitor's own review comes first on page 1 of the list, at any status, as in the plugin's review section
  (`ReviewResource::own_item()`, added by `ReviewCollection::items()`). The list leaves it out, so "Show more
  reviews" never repeats it. When it is the only review, the total is 1, so that
  button does not show. It has `is_mine` (edit and delete buttons) and, while the store has not approved it (setting
  "review before publishing"), `is_pending`: the review item holds a "Waiting for approval" badge with that condition.
- Open order notice: its own element in the reviews section (under the header), not part of the button, so the
  design is edited in Library Edit. Condition `has_open_order` (the visitor bought the product but the order is
  not delivered yet, `eligibility()['open_order']`): an icon, the text "You can review this once your order is
  delivered." and a `review-order-link` action (tag a, `ReviewOrderLinkAction`, href to the account order)
  holding a `review-order` meta (`ReviewOrderMeta`, "Track order #000003"). Blocks of these types need the source
  `KirkiEcommerce`.
- Reviews off (`product.is_enabled_reviews`): the collection is not offered (`is_available()`), the list is
  empty and the summary is zero.
- Write button (`SubmitReviewAction`): `write` when they can review, `login` when the reason is `login_required`,
  `blocked` for other reasons (`review-notice`, inside the blocked state, shows the plugin's translated text, e.g.
  "Only customers who received this product can review it."). Reviews off, no product, the visitor already has a
  review, or an order not delivered yet (the open order notice explains): nothing.
  A click (`src/preview/scripts/review/review.js`): write opens the global asset of `settings.popup`
  (`data-ecom-popup`, `OpensGlobalAssets`, with `data-product-id`); login goes to `loginUrl`. The right panel
  picks the popup and links to Library Edit (`ReviewPopupSettings.js`). A button without a popup scrolls to a
  review form on the page, as on pages built before the popup.
- Change your review (`EditReviewAction`, type `edit-review`): a button inside each review item, beside Delete,
  in a row with the condition `is_mine`. It does not open the popup: it renders the `inline` variant of the asset in `settings.popup`
  (`EditReviewAction::INLINE_VARIANT`; the write button opens the base variant) hidden right after itself, in a
  `data-ecom-inline-form` container, as any library asset variant renders (`FormInstance`, all states, the saved
  review filled in), and prints no `data-ecom-popup`. A click hides the review item's parts and shows the form in
  the item (`review.js`); Cancel and Done hide it and show the review again. After a save the success state shows
  for `SUCCESS_CLOSE_DELAY`, then the reviews reload, which replaces the item with the updated review and a new
  hidden form. Its Edit response component button opens the `inline` variant in Library Edit. There is no
  setting for this.
- Review form popup (`review-form-popup`, a global asset like `quick-view-popup`; `GlobalAssetReadme.md`): the footer
  holds the hidden copy, `openGlobalAsset()` loads it with `GET /global-assets/review-form-popup?product_id=`, and
  `GlobalAssetController` passes the product, so the form sets its endpoint and the saved review itself. Settings in
  Library Edit: position, overlay background, close button, close on outside click (`QuickViewOverlaySettings`). With the close button off, the page hides it
  (`data-close-button="false"`, as for every global asset) and so does the canvas (`EcomWrapper`, the same rule). It closes on its close button, Cancel (`form-cancel`), Escape and, when set, an
  outside click. After a save the success state shows for 2.5 seconds (`SUCCESS_CLOSE_DELAY`), then the popup
  closes and the reviews reload (also when the shopper closes it first). Each open loads it again, so a later
  edit shows the new values. A fail keeps it open with "Try again".
  One popup, one overlay and one form (the popup box, `overlayContentPosition.contentId`): only the form's content
  changes per state. The states are an instance of the hidden `review-form` asset inside the form, shared by both
  variants: `FormInstance` renders it once per state (`data-form-state`, all but `default` hidden, their inputs
  disabled), and `scripts/form/form.js` shows the state of the answer inside the form. `submitting` holds a copy of
  the fields: before it shows, `fillSubmittingForm()` puts the typed values in it and disables it; the fields of
  `default` are the ones that are sent. Library Edit of `review-form` shows the 4 states; the popup's own Library
  Edit shows its frame with the `default` state. The heading is in the popup's form, not in the states, so the inline
  variant has none; `data-form-show="default submitting"` makes `setState()` hide it in success and fail. Any element
  of a form outside its states can use `data-form-show` with a list of states.
- Review form: `ReviewForm` sends a new review to `reviews.store`
  (`POST account/reviews`), or the visitor's own review (prefilled) to `reviews.update`. Only logged-in visitors
  review, so the form has no name or email field. A new review is sent as `{reviews: [{product_id, rating, title,
  content}], website}`: the form has `data-body` (`EcomForm::body()`) and the form script wraps the fields with it;
  `website` is the honeypot.
- Delete (`DeleteReviewAction`, `data-review-id`) registers the popup named by `settings.popup` (default `delete-review`).
  Select the Delete review button and choose **Review delete popup** under **Popup**. The edit icon beside the selection opens the asset in Library Edit.
  The preview reads `data-ecom-popup` and opens the accepted wrapper asset from the footer without a separate request.
  When a review refresh, filter, sort or Load more first brings in the Delete button, the preview also mounts
  its missing footer asset from the same page response.
  In Library Edit, select the wrapper to change its settings. **Close when click outside** controls backdrop clicks.
  **Close button** shows the header close icon. **Overlay background** adds or removes the editable overlay meta.
  Select **Popup error** to style the failure message.
  Cancel and Escape dismiss the idle popup. Only `data-ecom-confirm` sends `reviews.delete`. The popup
  stays open on failure and enables Delete for retry. The default popup shows the error below the confirmation text. If the asset is unavailable, the action sends no delete request.
- A review collection is reloaded from the page, not from Kirki's collection endpoint: a product page has no Kirki
  context (`context: []`), so that endpoint answers 403. `reloadCollection()` (`filter/collections.js`) fetches the
  page, whose server render reads the URL's `filter[...]`, and swaps the collection element by its Kirki id. The URL
  must already hold the new filter, so `applyFilters.js` calls `updateUrl()` before it reloads. Show more reviews
  does the same: `review.js` catches the click on the `load_more` button of a review collection (before Kirki's
  handler), fetches the page with `?review_page=N` (`ReviewCollection::PAGE_PARAM`, read in
  `ReviewCollection::items()`) and appends that page's reviews.
- After a review is sent (`kirki:ecom-form-submitted`, type `review`) or deleted, `review.js` reloads the review
  collections and replaces the write button, the rating instances and metas and the review filters with the page's fresh
  HTML (matched by Kirki id, and by position when the id repeats, as in product cards; elements inside review items come from the collection reload). The form gets the
  fresh `data-endpoint`, `data-method` and `data-body` (removed when the fresh form has none), so after a new
  review the form edits it (flat body), and after a delete it sends a new review again (wrapped body). The
  write button (`SubmitReviewAction`) and a review filter with no reviews (`FilterWrapper`, key `review_*`) are
  rendered hidden (`data-element_hide`), never left out, so the replace can show them after a delete or a
  first review. `RatingInput` sets `data-initial-rating`; Cancel (`form.reset()`) puts that rating back on the
  stars. With `manual` moderation the
  success state shows the server's message and the list does not change until a store admin approves.
- Stateful actions (`Actions/Base/StatefulAction.php`): the action picks its state and passes it down as the
  `ecom_action` render option; each `kirki-ecom-item` type `action-state` child (`ActionStateItem`) hides
  unless it is that state. The canvas shows the state picked in the action's settings (`settings.state`,
  `src/Elements/EcomAction/actionStates.js`). New stateful action: extend `StatefulAction` and list its states
  in `actionStates.js`.
- Store settings (Settings > Product) the module follows: reviews on/off (`is_enabled_reviews`: no collection, empty
  list, no write button), who may review (`review_permission`: the write button state), moderation
  (`review_moderation`: what the form's success message says). Star ratings follow `is_enabled_reviews`
  (`ReviewResource::shows_stars()`; the admin has no separate star ratings setting, and the stored
  `is_enabled_star_ratings` is not read): with reviews off the `rating` instance, the `rating`, `rating-average` and
  `rating-count` metas and the `rating-star-group` items render nothing; the library preview still shows them;
  the rating input of the form stays, because the plugin requires a rating.
- Stars: `src/preview/scripts/review/styles/rating.scss` dims a star without `data-rating-active` inside a rating
  meta with a real rating and inside the rating input; the canvas keeps the designed colors.

Where this differs from the plugin's own product page (`resources/views/site/shop/`):

- No review photos (the backend has none).
- No "Helpful" votes and no report link (the backend has none).
- After a change the page parts are replaced from a fresh page load, not from a JSON answer; elements hidden by a
  visibility condition at page load (for example the form after a delete) show only after a page reload.
- Numbered pages and infinite scroll of a review collection use Kirki's collection endpoint; only `load_more` loads
  the page (see "Reviews"). They need a Kirki version with the `kirki_current_page_context` filter; an older Kirki
  answers 403 "Unsupported context type." on a product page.
- No "Showing 5 of 12" text: `rating-count` gives the total; Kirki's collection pagination gives the pages.
- The rating filter has one value at a time; the verified filter is a single checkbox.
- The browser checks of the review form repeat the backend rules by hand (`ReviewForm::fields()`). Keep them
  equal to `ReviewsCreateRequest` and `ReviewUpdateRequest`.

### Forms

A form that the frontend sends to this plugin's REST API. The form element knows only its type; the PHP class
of the type knows the fields, their rules and the endpoint. The inputs, messages, buttons and states are
separate elements, so the designer places and styles each one.

```
kirki-ecom-form       type: review          <form kirki-ecom-form="review" novalidate data-endpoint data-method>
├─ div (Kirki)                              a field group
│  ├─ label (Kirki)
│  ├─ kirki-ecom-item   type: field-state   state: default   (side by side in the group)
│  │  ├─ kirki-ecom-input  type: textarea  properties.field: content (name, value, minlength, maxlength)
│  │  └─ kirki-ecom-meta   type: field-count  properties.field: content ("42 / 1500")
│  └─ kirki-ecom-item   type: field-state   state: error
│     ├─ kirki-ecom-input  type: textarea  properties.field: content (the input as designed for errors)
│     ├─ kirki-ecom-meta   type: field-error  properties.field: content (hidden while empty, role alert)
│     └─ kirki-ecom-meta   type: field-count  properties.field: content
├─ div (Kirki)                              the rating field: field-state default (rating input + rating-label) and error
│                                           (its own rating input + label + field-error), as above
├─ kirki-ecom-meta      type: form-message  the server's message after a submit (aria-live)
└─ Buttons row (the review form) or an instance of the `form` asset (other forms, below)
   ├─ kirki-ecom-action  type: form-cancel   resets the form, closes the global asset it is in
   │  └─ kirki-ecom-meta type: form-button-label   the button's word (cancel)
   └─ kirki-ecom-action  type: form-submit   <button type="submit">
      └─ kirki-ecom-meta type: form-button-label   the button's word (submit)
```

The review form has no `form` instance: its states are an instance of the `review-form` asset (see Review form
popup), whose `default` holds the fields too. Other forms show their states through an `instance` of the `form` asset: a `states` root with
`default` (Cancel and Submit), `submitting`, `success` (form-cancel "Done") and `fail` (form-retry "Try again").

- PHP: `FormFactory` picks the class by `properties.type` (`Renderers/Form/`). `EcomForm::context()` gives the
  children the `ecom_form` render option: `fields` (field => rules: `required`, `minlength`, `maxlength`, `min`,
  `max`), `values`, `endpoint`, `method`, `labels` (the button words). `EcomInput` (`Renderers/Input/`) sets `name`, `id`, `type`, `value` and
  the rules from it. `FieldMeta` fills `field-error`, `field-count`, `rating-label` and `form-message`.
  The form states are an instance of the `form` library asset (`templates/form/base.json`), like
  add to cart: the right panel of the form has no "State" setting. Edit the messages in Library Edit, where Kirki
  shows every state of the `states` root one under the other. `FormInstance` renders every state on the page as
  `data-form-state`, hides all but `default` (`data-element_hide`), and `form.js` switches them. The metas inside
  (`form-message`) read the form from the `ecom_form` render option. A form with a honeypot (`EcomForm::honeypot()`)
  gets a hidden text input that people leave empty.
  The form's Cancel and Submit are in the `default` state of the `form` asset, not in the form, so the other
  states replace them: while it submits, and after a success or a fail, the buttons are hidden. They still sit
  inside the `<form>`, so Submit submits it to the form's own endpoint. Their words come from the form class:
  `EcomForm::labels()` (key => text, e.g. `ReviewForm`: `submit` "Submit review", or "Update review" with an own
  review; `cancel` "Cancel"), shown by the `kirki-ecom-meta` type `form-button-label` (`FormButtonLabelMeta`). The meta has no setting: it
  shows the word of the button it sits in, because `FormButtonAction` passes its key (`form-submit` → `submit`,
  `form-cancel` → `cancel`, `form-retry` → `retry`) as the `ecom_form_button` render option. A key the form class
  does not list, or a meta outside a form button, keeps the designed text, as on the canvas and in Library Edit.
  The meta changes only the text: the role comes from the button's type, the request from the form class.
  The `form` template follows the Figma states: `submitting` (a blue "Submitting…" bar), `success` (a box with the
  server message and a `form-cancel` "Done" button) and `fail` (a box with the server message and a `form-retry`
  "Try again" button).
- Field states: a field has one `kirki-ecom-item` type `field-state` (`FieldStateItem`, `properties.state` default |
  error) per state, side by side in its group, each with its own blocks, like a collection's Items / Empty /
  Loading. This covers the text fields and the rating. The right panel of the `kirki-ecom-input` inside a state item
  has State (`settings.preview` on the state items, `EcomInput/index.js`): it sets the preview on all state items of
  the group, and the canvas shows only the previewed state's blocks. On the page the server renders every state (`data-field-state`), hides
  all but `default` (`data-element_hide`) and disables their inputs. `form.js` (`setFieldState`) shows the error
  blocks while the field is invalid and disables the default ones, moves the typed value, the picked rating
  and the focus to the input that shows, and goes back when the field passes. Only the shown state's input is
  sent, and only shown inputs are checked. A `field-error` meta outside a field state still works (`setError`
  shows it). The review form (`review-form-popup` asset, and the unlisted `review-form.json`) ships every field this way.
- Script (`src/preview/scripts/form/form.js`): on submit it checks the same rules in the browser, sends the
  form as JSON to `data-endpoint` (a full URL from `UrlHelper`) with `X-WP-Nonce`, shows the states, and puts the first message of
  each field of a 422 answer (`errors`) in its `field-error` meta. On success it dispatches
  `kirki:ecom-form-submitted` (`FORM_EVENTS.SUBMITTED`, detail `{ type, data }`) from the form.
  `rating.js` handles the stars: click, arrow keys, Space and Enter; `data-rating-active` marks the stars up to
  the value, so the style can fill them.
- Editor: `src/Elements/EcomForm/` (form type, canvas state) and `src/Elements/EcomInput/` (input type, field).
  `EcomForm/forms.js` lists the fields of each form type for the field picker.
- New form type: add a class that extends `EcomForm` with `fields()`, `endpoint()` and `method()` (and
  `values()` to fill an edit form, `labels()` for the button words), list it in `FormFactory::FORMS`, and add its fields to `forms.js`. Keep the
  rules equal to the plugin's request class: the server stays the authority.

### Global assets

Toasts, banners, carts and panels that an action opens after a click (`core/GlobalAssets/`):

1. `GlobalAssetRegistry::ASSETS` lists which asset ids are global. A button that may open one names it in
   its custom settings; its renderer prints it as `data-ecom-<setting key>` and registers it
   (`Traits/OpensGlobalAssets`).
2. `GlobalAssetRenderer::print_footer()` (on `wp_footer`, not in the editor) renders each used asset once,
   hidden, in its `loading` state when it has one: `<div kirki-ecom-global-asset="floating-cart" hidden>`.
3. After the click, the preview script shows that copy, calls `GET /global-assets/{asset}?product_id=`
   and puts the returned `html` in the container (`globalAssets.js`: `openGlobalAsset()`).

`GlobalAssetController` gives every asset the same data (`Resource/CartResource`, `WishlistResource` and
`ProductResource`); each asset shows what its elements read:

| Option                                                             | Read by                                                                                                                    |
| ------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------- |
| `kirki_ecommerce_cart`                                             | `CartItem` (first cart item repeats per line), cart price / subtotal / total metas                                         |
| `kirki_ecommerce_wishlist` (logged in only)                        | `wishlist-count` meta. The mini wishlist's products come from its collection (`WishlistCollection`), not from this option. |
| `kirki_ecommerce_product` (`product_id`)                           | product item and metas (title, regular / sale price, `category_title`, `description`, `product-image`)                     |
| `kirki_ecommerce_cart_item` (`variant_id`, the variant just added) | `cart-item-variant`, `cart-item-quantity` in the cart toast                                                                |
| `assetState`                                                       | `empty` for an empty cart, `added` with `variant_id`, else `default` (an asset without that state shows its first); mini wishlist: from the wishlist |

Data metas used by the global assets: `cart-count`, `cart-subtotal`, `cart-total`, `cart-item-price`,
`cart-item-quantity`, `cart-item-variant` (attribute values joined with " | "), `wishlist-count`,
`product-title`, `regular-price`, `sale-price` (empty when not on sale), `category-title`, `description`
(short description) and `product-image` (tag `img`, sets `src` / `alt`; the editor renders it as a void tag).
Store links are `kirki-ecom-action` with tag `a` (`LinkAction` sets `href`): `view-cart-link`, `checkout`,
`continue-shopping`, `view-wishlist`, `login` (back to the current page, or the calling page in the API).
`view-cart` (in the `view-cart` instance, which the View Cart prebuilt drops) is not a plain link: it carries
`data-ecom-show` (ViewCartSettings, default `floating-cart`) and opens that asset; its href (the cart page) is the fallback.
`ViewCartInstance` renders both states, `default` (empty cart) and `added` (with the `cart-count` meta), and hides the inactive one.
Each cart line (`CartItem`) carries `data-cart-item-id`, `data-variant-id`, `data-quantity` and
`data-max-quantity` (empty when unlimited) for the quantity and remove buttons inside it.

Without that data (editor, footer copy, guests) the elements render as designed. Responses are `no-store`;
logged-in visitors are recognised through `X-WP-Nonce`.

How an asset closes comes from its wrapper's custom settings, printed by `EcomWrapper` as
`data-ecom-settings`: `dismiss` (`after-3-seconds`, ...) and `closeOnClickOutside`. `[data-ecom-close]`
and Escape close it too.

#### Contract for the preview scripts

`window.wp_kirki_ecommerce`: `routes` (see "Data from the kirki-ecommerce plugin", read with `apiRoute()`), `nonce`,
`isLoggedIn`, `loginUrl`.

| Button                                       | Attributes                                                                                                                                                                                                              | Action (plugin API)                                                   | Then open                                                                                          |
| -------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `[kirki-ecom-action="add-to-cart"]`          | `data-ecom-success`, `data-ecom-fail`, `data-product-id`, `data-variant-id`                                                                                                                                             | `POST cart/items {variant_id, quantity}`                              | success or fail asset. Done: `addToCart/addToCart.js`                                              |
| `[kirki-ecom-action="add-to-wishlist"]`      | `data-ecom-success` (toast, banner, `mini-wishlist`), `data-ecom-fail` (toast, banner, `login-prompt-overlay`), `data-product-id`, `data-variant-id`                                                                    | `POST account/wishlist {variant_id}`; logged in only (guests get 401) | success or fail asset                                                                              |
| `[kirki-ecom-action="remove-from-wishlist"]` | same as add                                                                                                                                                                                                             | `DELETE account/wishlist/{variant_id}`                                | success or fail asset                                                                              |
| `[kirki-ecom-action="quick-view"]`           | `data-ecom-overlay` (`quick-view-side-panel`, `-popup`, `-bottom-drawer`, `-card-overlay`), `data-product-id`, `data-ecom-settings` (`overlayAnimation`, `overlayBackground`, `overlayCloseBtn`, `closeOnOutsideClick`) | none                                                                  | the overlay, with `productId`. The card overlay is meant to be moved into the clicked product card |

- The add-to-wishlist instance renders its `remove-from-wishlist` state when the product's variant is
  already wishlisted (`AddToWishlistInstance`). After a toggle the script swaps the states itself. It uses
  `assetState` only when it names one of its own states; an outer asset's state is ignored.
- Login prompt: Sign in is a `login` link; Continue browsing has `data-ecom-close`.
- `view-cart`: open the asset in `data-ecom-show` unless the button is inside that asset; then follow the href.
  After `kirki:ecom-cart-update` or the store's `kecom:cart-updated`, `viewCart.js` loads `GET cart` and updates the
  count and state of every `view-cart` instance. `view-cart-link` is a plain cart page link, no script.
- Pass `variant_id` (the variant just added) with `product_id` when opening a cart asset after add to cart.
- Inside a quick view, the add-to-cart button gets the product from the API render, so `addToCart.js` handles it.
- Events follow the `kirki:ecom-<thing>-<change>` naming of `kirki:ecom-variant-change`, are dispatched
  from the element involved and bubble: `kirki:ecom-cart-update` (add-to-cart button, detail
  `{productId, variantId}`), `kirki:ecom-global-asset-open` / `-close` (the container, detail `{assetId}`).
  `kirki:ecom-wishlist-update` (detail `{productId, variantId, wishlisted}`): fired after each wishlist change;
  every add-to-wishlist instance with that `data-product-id` switches to the new state.

## Instances and Library Edit

An ecommerce `instance` stores a flat library reference, never a copy of the template markup:

```js
{
  library: 'ecommerce',
  sourceId: 'kirki-ecommerce',
  assetId: 'add-to-cart',
  assetVariantId: 'base',
}
```

There is no `ecommerceAsset` wrapper or persisted HTML snapshot; the accepted template is always the source.
`ElementGenerator` renders instances through `Renderers/Instance/InstanceFactory.php` (by `assetId`), which renders the
accepted template with `Renderers/Traits/RendersLibraryAsset.php`. The template is never rewritten before rendering:
its ecom elements fill in the data from the render options, as on a page. For example, inside a product the first
`product-image` item repeats once per product image, the first `variant-color` / `variant-list` item once per attribute
value (with `kirki_ecommerce_attribute` from `VariantsItems`), and `variant-name` / `variant-selected-value` /
`variant-value` metas show the attribute's text. Assets whose states the preview scripts switch (Add to cart, Quantity
stepper) have an Instance renderer that renders every state with `data-ecom-state` attributes. `src/utils/libraryAssetEdit.js`
calls `window.kirki.editEcommerceLibraryAsset()` to open an asset in nested Library Edit. Core owns the generic
instance control and Library UI under Kirki core `builder/src/ElementLibrary/` and `builder/src/Components/Library/`.

## Adding or changing a preset

1. Follow `assets/presets/templates/create.md` and edit the template JSON.
2. Add or update its entry in `assets/presets/index.json`.
3. Increase the asset `version` when the provider should offer an update. Keep existing asset and variant IDs so
   accepted assets update in place.
4. Sync and apply the library update in Kirki to see a changed accepted template.
