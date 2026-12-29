# Ecommerce

`kirki/` is the Kirki builder module of Kirki eCommerce. It registers Builder elements and Insert-panel content, supplies product/category/brand collections, provides editable ecommerce library assets, and renders those elements on the frontend. `kirki-ecommerce.php` calls `KirkiCore::bootstrap()` (`kirki/core/KirkiCore.php`) on `plugins_loaded` when Kirki is active; it defines the module constants and registers every hook. The REST routes (`kirki/routes/api.php`) use the plugin's router and are loaded by `bootstrap/app.php`; `Kirki\EcommerceElements\` classes load through this plugin's Composer autoloader (PSR-4 `kirki/core/`).

For a code-level walkthrough of every ecommerce node and library Instance in the Product Details prebuilt, including canvas rendering, PHP data filling, and browser interactions, see [`docs/product-details.md`](docs/product-details.md).

## Directory map

```text
kirki/
  routes/api.php                    REST routes (kirki/ecommerce/v1), loaded by the plugin's router
  conf.js                           Insert-panel asset URL: local (localized PHP data), or S3 in production builds once set
  package.json, vite.config.js      Build: `npm install && npm run build` here (or `npm run dev:kirki` from the
                                    plugin root). Writes ../assets/js/kirki-{editor,preview}.min.js and
                                    ../assets/css/kirki-preview.min.css. node_modules/ is gitignored and not shipped.
  docs/ecommerce-module.md          How the module works (agent and developer reference)
  docs/kirki-core.md                What the module uses from Kirki core
  docs/product-details.md           Product Details prebuilt code walkthrough
  assets/
    prebuilts/
      index.js                      Product Insert-panel source configuration
      product/all.json              Listing and Rating & Review groups
      product/listing/elements/     Insertable JSON and WebP thumbnails
      product/reviews/elements/     Rating & Review prebuilts (section, summary, list, filter & sort, write button, form)
      filters/all.json              Search, filter & sorting groups: Shop Page, Product Search, Filter Panel
      filters/search/elements/      Product Search prebuilt and its WebP thumbnail
    presets/
      index.json                    Library provider catalog and variants
      templates/create.md          Instructions for authoring template JSON
      templates/                    Editable Builder templates by asset
  core/
    KirkiCore.php                   bootstrap(): module constants and every add_action / add_filter
    Asset.php                       Editor and preview scripts (wp_kirki_ecommerce), is_editor()
    LibraryProvider.php             Registers the kirki-ecommerce library source
    TemplateInclude.php             Store pages render their utility page; page type constants
    Http/Controllers/               CurrencyController, FilterController, GlobalAssetController, LibraryAssetController
    GlobalAssets/                   Global asset registry and renderer
    ElementGenerator.php            Dispatches ecommerce source elements
    Helpers/                        namespace Kirki\EcommerceElements\Helpers
      HelperFunctions.php           Small shared helpers (user_has_post_edit_access)
      UrlHelper.php                 REST routes the module calls, by API version (api(), method(), routes())
    Resource/                       namespace Kirki\EcommerceElements\Resource: the ONLY code that calls the
                                    kirki-ecommerce plugin's models, DTOs, resources and services. Each class
                                    documents the array shape it returns.
      ProductResource.php           Products (paginate, find by id or column, category_ids, count, price_bounds)
      AttributeResource.php         Attributes and their values with product counts
      CategoryResource.php          Categories
      BrandResource.php             Brands
      CartResource.php              The visitor's cart
      WishlistResource.php          The visitor's wishlist
      CurrencyResource.php          Active store currencies and the visitor's display currency
      ReviewResource.php            Approved reviews of a product, its rating summary, the visitor's eligibility
    Collections/                    namespace Kirki\EcommerceElements\Collections
      CollectionRegistry.php        Registers the collection sources (kirki_collection_sources)
      {Product,Category,Brand,Wishlist,Review}Collection.php
    VisibilityConditions.php        Visibility conditions on review data (source kirki-ecommerce)
    Renderers/
      Actions/                      ActionFactory and action renderers; Base/StatefulAction (submit-review), edit-review, delete-review
      Form/                         FormFactory; kirki-ecom-form (Base/EcomForm, ReviewForm)
      Input/                        InputFactory; kirki-ecom-input (Base/EcomInput, RatingInput)
      Instance/                     InstanceFactory; ecommerce library instances by assetId
      Item/                         ItemFactory; product, product image, and variant items
      Items/                        ItemsFactory; variant group, gallery
      Meta/                         MetaFactory; product, gallery, and variant metadata
      Modal/                        ModalFactory; kirki-ecom-modal (Base/EcomModal)
      Wrapper/                      WrapperFactory; cart, wishlist, quick-view assets
      Traits/RendersLibraryAsset.php
  src/
    main.js                         Registers Builder elements
    InsertPanel/                    eCommerce category, icons, and subcategories
    Elements/
      EcomAction/                   kirki-ecom-action and type-based settings
      EcomItem/                     kirki-ecom-item and variant item settings
      EcomItems/                    kirki-ecom-items and variant group settings
      EcomMeta/                     kirki-ecom-meta
      EcomModal/                    kirki-ecom-modal and dialog controls
      EcomWrapper/                  kirki-ecom-wrapper and type-based settings
      EcomForm/                     kirki-ecom-form and the form types' fields (forms.js)
      EcomInput/                    kirki-ecom-input
    utils/apiRoute.js               URL and method of a REST route by name (wp_kirki_ecommerce.routes)
    utils/currencyCanvas.js         Currency values for the Builder canvas
    utils/libraryAssetEdit.js       Opens an ecommerce asset in nested Library Edit
    preview/                        Frontend bundle and scripts
      scripts/currencyDropdown/     Currency selection
      scripts/dropdown/             Open and close of the sort and currency dropdowns
      scripts/form/                 Sends kirki-ecom-form elements; star rating input
      scripts/modal/                Open a dialog and handle dismissal
      scripts/review/               Write button, delete with confirm, reload after a review change; star styles
```

The Builder bundles `src/main.js` to `assets/js/editor.min.js` and `src/preview/index.js` to `assets/js/preview.min.js`. The frontend bundle handles collection filtering, currency switching, and product variation preview state. The editor bundle is loaded on the Builder page, while the preview bundle is loaded on public pages.

## Insert panel and collections

`src/InsertPanel/index.js` calls `window.kirki.addEcommerceCategory()`. The eCommerce section has **Product**, **Search, filter & sorting**, and **Cart & Checkout**. Each reads the `all.json` of its folder in `assets/prebuilts/`: Product (`product/`: Product Card, Product Details, Related Products, Currency, and the "Rating & Review" group: Ratings & Reviews, Rating Summary, Review List, Review Filter & Sort, Write a Review Button, Review Form), Search, filter & sorting (`filters/`: Shop Page, Product Search, Filter Panel) and Cart & Checkout (`cart/`: Cart Page). The Shop Page is a product collection (Product Card items, numeric pagination) with a product search (`?q=`), a sort dropdown and the category, price, list, color and brand filters, all linked to it by `collectionFilter.collectionId`. A filter's heading (`data-filter-collapse`) folds it and the sort button (`data-filter-dropdown`) opens its option list, both in `filter.js` (plain divs, so the editor shows the real options); a color or list filter without a key uses the store's first attribute of that kind (`FilterWrapper::default_key()`), and its heading is the `filter-name` meta. The sort button shows the `sort-label` meta. The single filter and sort presets that core's collection "Filter & sort" inserts live in `assets/presets/templates/collection-filters/` (registered in `assets/presets/index.json` as hidden assets `collection-<type>`). `core/Asset.php` exposes the prebuilt base URL to the editor as `window.wp_kirki_ecommerce.ecommerceAssetBaseUrl/prebuilts`.

These Insert-panel prebuilts are separate from the accepted library assets in `assets/presets/`. Product, category, and brand collection sources are registered through `kirki_collection_sources`. Product collections support category and brand filters; the filter script updates the linked collection and URL when a checkbox changes.

### Currency dropdown

The **Currency** prebuilt lives at `assets/prebuilts/product/listing/elements/currency.json`. Its `currency-dropdown` wrapper shows the visitor's currency in the toggle and repeats the `currency-option` item for each active store currency. The storefront hides the dropdown when fewer than two currencies are active. The Builder canvas loads the currency list, current currency code and symbol position from `GET /builder-currencies` through `src/utils/currencyCanvas.js`.

On the storefront, selecting a currency sets the `kecom_currency` cookie and reloads the page so the shop plugin can display prices in that currency. When switching currencies with an active price range, the script clears `filter[price]` and the `page` parameter so the old range is never applied in the new currency. An outside click or Escape closes the dropdown. Escape also clears focus from the toggle or a focused option inside it.

## Library provider and preset catalog

`core/LibraryProvider.php` registers source `kirki-ecommerce` for library `ecommerce`; `LibraryAssetController` serves `GET /wp-json/kirki/ecommerce/v1/builder-assets`. It reads `assets/presets/index.json` and returns one record per variant. Kirki groups those records into assets, stores accepted versions, and supplies their templates to instances and Library Edit.

The catalog is organized as follows. Names in parentheses describe template files; stable variant IDs can differ. Each asset has a `base.json` template unless another file is shown.

| Category     | Asset IDs and variants                                                                                                                                                                                                                                                                          |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Product list | `product-grid-01` (base, secondary), `product-gallery`, `product-price`, `quantity-stepper`, `quick-view` (base, icon), `quick-view-side-panel`, `quick-view-popup`, `quick-view-bottom-drawer`, `quick-view-card-overlay`, `delete-review` (Review delete popup), `variant-color` (base, secondary), `variant-list` (base, secondary) |
| Cart         | `add-to-cart` (base, small), `cart-wrapper`, `floating-cart`, `mini-cart-overlay`, `cart-success-toast` (base, small), `cart-fail-toast` (base, small), `cart-success-banner`, `cart-fail-banner`                                                                                                               |
| Wishlist     | `add-to-wishlist` (base, icon), `wishlist-success-banner`, `wishlist-fail-banner`, `wishlist-success-toast`, `wishlist-fail-toast`, `mini-wishlist`, `login-prompt-overlay`                                                                                                                     |

The catalog stores the exact template path for each variant. Some folder names differ from their asset IDs: `product-grid-01` uses `templates/product-card/`, `mini-cart-overlay` uses `templates/mini-cart/`, and `mini-wishlist` uses `templates/wishlist-mini/`. Cart banners and toasts use `banner-cart-*` and `toast-cart-*` folders. The visible Product card title and `secondary.json` filename replaced the old Review card/Green names; the existing `product-grid-01` asset ID and `product-grid-01-green` variant ID remain stable for provider updates. Its secondary template retains its older three-state structure and nested Add to cart instance.

### Template structure

`assets/presets/templates/create.md` is the authoring guide. New templates normally have `blocks`, `styles`, `root`, and `customFonts`. A `states` root records `library: "ecommerce"`, `sourceId: "kirki-ecommerce"`, and the catalog `assetId`. Each direct state child has its own `properties.state`; ecommerce children use `source: "KirkiEcommerce"`, a registered element `name`, and a relevant `properties.type`. A variant is a separate JSON file; states are conditions inside that file.

The exact `name`, `source`, and `properties.type` values determine which editor element, PHP renderer, and custom settings load. For example, an Add to wishlist state child has these fields (other exported block fields are omitted):

```json
{
	"name": "kirki-ecom-action",
	"source": "KirkiEcommerce",
	"properties": {
		"tag": "button",
		"type": "add-to-wishlist",
		"state": "add-to-wishlist"
	}
}
```

- `name` selects the registered Builder element and the element-kind case in `ElementGenerator.php`; it is not the action type.
- `source` routes frontend rendering to the ecommerce generator. Ordinary layout and text nodes use `"kirki"`; ecommerce nodes use `"KirkiEcommerce"`.
- `properties.type` selects the renderer within that element kind and its custom settings. Here it selects `AddToWishlistAction`; `kirki-ecom-item` uses types such as `variant-color` and `variant-list`, while their parent `kirki-ecom-items` uses `variant-group`.
- `properties.state` identifies the condition represented by a direct child of `states`. It does not replace `type`. The `states` root instead identifies the library asset through `library`, `sourceId`, and `assetId`.

Use these values exactly as registered. An unrecognized type may fall back to a base renderer and have no matching settings; a wrong `name` or `source` bypasses the intended ecommerce element path.

Use ordinary Kirki nodes for editable layout and static text. Use ecommerce nodes where their behavior applies. Keep block/style IDs and parent/child references valid, and do not put `libraryNodeId` in source JSON. Leaf text nodes that use `properties.contents` must omit `children: []`, or the PHP preview renderer skips their text. A few older templates, including `add-to-cart/small.json` and `mini-cart/base.json`, retain their existing exported structures.

## Rendering rules

All ecommerce frontend rendering goes through `core/ElementGenerator.php` and the ecommerce elements. When you add or change rendering:

- Make the data-bound parts of a template ecommerce elements: `kirki-ecom-item`, `kirki-ecom-items`, `kirki-ecom-meta`, `kirki-ecom-action`, `kirki-ecom-wrapper`, or `kirki-ecom-modal`, with `source: "KirkiEcommerce"`. Use ordinary Kirki nodes only for layout and static text.
- Fill in data inside the element's renderer, from the render options. If no element type fits, add one: a renderer class extending the kind's `Base\*` class, listed in its factory.
- When child renderers need context from a containing ecommerce element, put it in `$props['options']` in the parent's `render()` before calling `parent::render()`. The render options then reach its children, as `CartItem` passes `kirki_ecommerce_product` to each cart line. Gallery children should read settings from `$options['kirki_ecommerce_gallery']`, supplied by `GalleryItems`, rather than walking `parentId` to find the gallery. A nested gallery supplies its own settings to its children. Editor components may still look up ancestors in the canvas store because they do not receive PHP render options.
- Before reading a product field or deriving a value in another renderer, check whether an existing renderer already exposes it. Reuse its public data helper so both renderers follow the same source and fallback rules. `GalleryItems` calls `ProductImageItem::images()` and `selected_index()`; `ProductPriceInstance` calls `SalePriceMeta::sale_price()`, and `DiscountAmountMeta` calls both `RegularPriceMeta::regular_price()` and `SalePriceMeta::sale_price()`. Keep calculations in the renderer that owns the derived value; do not add fields to `ProductCollection` just for that calculation.
- To repeat an element per entry (images, variant values, cart lines), let the first item of that type loop with the entry in the options and drop the sample siblings (`EcomItem::is_first_of_type()`).
- Do not rewrite template blocks before rendering, and do not special-case asset IDs in `RendersLibraryAsset`. Users edit templates in Library Edit, so code that depends on their block layout breaks.
- Add an entry to `Renderers/Instance/InstanceFactory.php` only when an asset's template must render more than once, as Add to cart, Quantity stepper, Product price and Form states do for their states, or when it picks its state from the visitor's data, as Add to wishlist (already wishlisted) and Cart wrapper (added / empty, with a hidden loading copy) do.

## Builder elements and PHP renderers

`src/main.js` calls `window.kirki.RegisterElement()` for EcomAction, EcomItem, EcomItems, EcomMeta, EcomWrapper, EcomModal, EcomForm, and EcomInput. Each sets `visibility: false`, so Kirki's Insert panel leaves them out of Base Elements; they reach the canvas through presets and prebuilts. Ecommerce nodes use source `KirkiEcommerce`. `core/ElementGenerator.php` handles that source and dispatches each element kind to its PHP factory.

| Element name         | Role                        | PHP selection                                                                                                                                                                                             |
| -------------------- | --------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `kirki-ecom-action`  | Buttons and filter controls | `Actions/ActionFactory.php` by `properties.type`: `filter`, `filter-button`, `add-to-cart`, `add-to-wishlist`, `quick-view`, `product-search*`; other types use the base action renderer.                                                     |
| `kirki-ecom-item`    | One product or variant item | `Item/ItemFactory.php` by `properties.type`: `product`, `product-image`, `variant`, `variant-color`, `variant-list`.                                                                                      |
| `kirki-ecom-items`   | A group of items            | `Items/ItemsFactory.php`: `gallery`, `variants`, and `variant-group`, which holds color or list variant items.                                                                                            |
| `kirki-ecom-meta`    | Product, price, and currency data | `Meta/MetaFactory.php`: `category-title`, `product-title`, `regular-price`, `sale-price`, `discount-amount`, `currency-code`, `currency-symbol`, `gallery-main-product-image`, `variant-name`, `variant-selected-value`, `variant-value`. |
| `kirki-ecom-modal` | Dialog | `Modal/ModalFactory.php` returns `Modal/Base/EcomModal.php`, which uses `properties.assetId` for the modal attribute. |
| `kirki-ecom-wrapper` | Response or overlay asset   | `Wrapper/WrapperFactory.php` selects by `properties.assetId`, falling back to `properties.type`. It includes cart, wishlist, quick-view, and currency dropdown wrappers.                                                     |

Give each `kirki-ecom-modal` a `properties.assetId` and an accessible name in `properties.attributes` (`aria-label` or `aria-labelledby`). The canvas shows the editable children inside an open dialog. PHP renders a native `dialog` on the storefront.

For a **Shipping details** popup on a product page, give the modal `assetId: "shipping-details"` and the Shipping details button `data-ecom-modal-open="shipping-details"`. Put the shipping information inside the modal and add `data-ecom-close="true"` to its Close button. The preview script opens the matching modal by asset ID. For custom behavior, call `openModal(trigger, 'shipping-details')` from `src/preview/scripts/modal/modal.js` to get the opened dialog or `null` if none exists.

Style the modal and its children in the builder using their own `styleIds` and `styles` entries, just like the Submit review button. The storefront uses the saved styles. `src/preview/scripts/globalAssets/styles/globalAssets.scss` handles the closed state, positioning and backdrop.

The library offers `delete-review` as an editable modal asset with one default state. The Delete action uses `OpensGlobalAssets` to register `settings.popup` (default `delete-review`) and print `data-ecom-popup` beside `data-review-id`. Kirki renders the accepted template once in the footer. The modal uses `data-ecom-close` for the header close button, `data-ecom-cancel` for Cancel, `data-ecom-confirm` for Delete and `role="alert"` for the error message. Sync and accept the asset before using review deletion.

In Library Edit, select the modal to set **Close when click outside**, **Close button** and **Overlay background**. The modal saves the three values in `properties.settings` and PHP prints them as `data-ecom-settings`. The overlay toggle adds or removes a `kirki-ecom-meta` of type `overlay` before the positioned panel. The close button toggle controls the header icon. Cancel and Escape remain available while the dialog is idle.

The base renderers preserve Kirki's generated markup and add the corresponding `kirki-ecom-*` attribute. `ProductItem` can add a product ID from render context. Variant item renderers expose `default`, `active`, or `disabled` as `data-variant-state`. The custom settings for actions, items, item groups, and wrappers dispatch from the selected element's `properties.type`. The wrapper settings currently cover the cart response types; additional registered wrappers can render without a custom settings panel.

### Currency and price metas

`CurrencyMeta` provides `currency-code`, `currency-symbol`, `currency-name`, `currency-flag`, and `currency-sublabel`. The dropdown passes the currency for the toggle or each option through `kirki_ecommerce_currency`. In product and cart contexts, the code and symbol can also come from the currency used to format the surrounding prices. `cart-currency` remains an alias for the currency code.

The `price-with-currency` wrapper orders separate currency symbol and amount blocks using the shop's currency position setting. Both `product-price` variants, `floating-cart`, `mini-cart-overlay`, and the price filter's minimum and maximum labels use it. The amount metas use values supplied by the shop plugin. The Cart Page uses full-price metas such as `cart-total`, which display the shop plugin's formatted price.

### Instances and Library Edit

An ecommerce `instance` stores a flat library reference:

```js
{
  library: 'ecommerce',
  sourceId: 'kirki-ecommerce',
  assetId: 'add-to-cart',
  assetVariantId: 'base',
}
```

The reference selects an accepted template; it does not store a copy of the template markup. `ElementGenerator` renders ecommerce instances through `Renderers/Instance/InstanceFactory.php`, which picks a renderer by `assetId` and renders the accepted template with `Renderers/Traits/RendersLibraryAsset.php`. The ecommerce elements inside the template fill in the product data themselves. For example, the gallery's first `product-image` item repeats once per product image, and the first variant option repeats once per attribute value. Add to cart, Quantity stepper, and Product price have instance renderers because each outputs multiple states. `ProductPriceInstance` renders `regular` and `sale`, showing the state selected by `SalePriceMeta::sale_price()`. In the Product price template, `SAVE` is ordinary Kirki text and `discount-amount` is an ecommerce meta calculated from the regular and sale price meta values. The editor helper `src/utils/libraryAssetEdit.js` calls `window.kirki.editEcommerceLibraryAsset()` to open a selected ecommerce asset in nested Library Edit. Core Kirki owns the generic instance control and Library UI under `builder/src/ElementLibrary/` and `builder/src/Components/Library/`.

## Updating a preset

1. Follow `assets/presets/templates/create.md` and edit the appropriate template JSON.
2. Add or update its entry in `assets/presets/index.json`.
3. Increase the asset `version` when the provider should offer an update. Preserve existing asset and variant IDs so accepted assets update in place.
4. Rebuild the corresponding editor or preview bundle only when its source files change. Then sync and apply the library update in Kirki to see a changed accepted template.

## Provider variables

> **Currently off.** The `'variables' => $this->variable_catalog()` line in `core/Http/Controllers/LibraryAssetController.php` is commented out, so the endpoint sends no variables and sync adds none. Variables already on a site stay. Uncomment the line to turn them back on.

The ecommerce variable catalog is `assets/presets/variables/variables.json`. Its `variables` object groups entries under `color`, `size`, `text-style`, and `font-family`. The group sets the type, so an entry has no `type` field. The provider endpoint flattens the groups into one list, and Kirki imports it on source sync.

Each entry needs an `id` starting with `kirki-ecom-`, a `title`, and a `value.default`. The ID is also the CSS name: `kirki-ecom-color-action-primary` is used as `var(--kirki-ecom-color-action-primary)`.

Every variable comes from the design team's Figma exports; add nothing of our own. Colors are the 67 tokens of the color tokens file (`Colors_tokens.Default.tokens.json`), in its order; sizes come from the Sizes collection. There are no text styles or fonts. IDs follow the Figma path (`Texts & Icon/Primary/Primary` => `kirki-ecom-color-text-primary`, `Radius/M` => `kirki-ecom-radius-m`). Titles are the Figma name with a one-word category (`Text Primary`, `Action Primary`, `Border Primary`, `Space 4`, `Radius M`), so no two look the same in the editor's flat list. The alpha surfaces add `Alpha` (`Surface Alpha 2`). Figma aliases are resolved to their final value, because a Kirki variable cannot point at another one. Translucent colors are written as `rgba()`, as the editor saves them.

### Changing the catalog

Sync only looks at IDs: an ID the site does not have is added, an ID it has is never touched.

- **Add:** use a new ID. It appears on a site after the next sync.
- **Change a value or title:** only new sites (and sites where the user deleted it) get the change. Sites that already have the ID keep their value. To ship a new value everywhere, use a new ID.
- **Do not remove or rename an ID.** Templates and pages may use it. A removed ID stays on existing sites with its last value; new sites never get it.
- **Never change the type of an ID.** Sites that already have it keep it in the old type group.

If the file is missing or is not valid JSON, no variables are sent: assets still sync and **no error is shown**. If the file is readable but one entry is invalid (ID, title, type, or value), the whole source sync fails, assets included.

Kirki syncs a source automatically the first time (or when the accepted assets table is empty), and then when the Library opens and the last sync is at least 8 hours old. To get catalog changes sooner, call `POST /kirki/v1/library-assets/sync` with `library=ecommerce`. Reload an open editor to see them.

### User changes

Once a variable is on a site it belongs to the user: edits to its title or values are never overwritten by a sync. If the user deletes it, the next sync adds it back with the catalog value.
