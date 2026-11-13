# Ecommerce

`Ecommerce/` is the ecommerce module. It registers Builder elements and Insert-panel content, supplies product/category/brand collections, provides editable ecommerce library assets, and renders those elements on the frontend. `index.php` is its PHP entry point; the module uses its own `Kirki\EcommerceElements\` autoloader because it can ship outside Kirki.

## Directory map

```text
Ecommerce/
  index.php                         Element hooks, collections, assets, library provider
  conf.js                           Insert-panel prebuilt URL from localized PHP data
  assets/
    prebuilts/
      index.js                      Product Insert-panel source configuration
      product/all.json              Listing group and insertable card entries
      product/listing/elements/     Insertable JSON and WebP thumbnails
    presets/
      index.json                    Library provider catalog and variants
      templates/create.md          Instructions for authoring template JSON
      templates/                    Editable Builder templates by asset
    js/editor.min.js                Built editor bundle
    js/preview.min.js               Built frontend bundle
  controller/
    ElementGenerator.php            Dispatches ecommerce source elements
    {Product,Category,Brand}Collection.php
    TemplatePopulators/             Fill accepted templates with collection data
    Renderers/
      Actions/                      ActionFactory and action renderers
      Item/                         ItemFactory; product and variant items
      Items/                        ItemsFactory; variant group
      Meta/                         MetaFactory; product metadata
      Wrapper/                      WrapperFactory; cart, wishlist, quick-view assets
      ProductDetails/               Product state renderers and state markup helper
      Traits/RendersLibraryAsset.php
  src/
    main.js                         Registers Builder elements
    InsertPanel/                    eCommerce category, icons, and subcategories
    Elements/
      AddToCart/                    Legacy add-to-cart element
      EcomAction/                   kirki-ecom-action and type-based settings
      EcomItem/                     kirki-ecom-item and variant item settings
      EcomItems/                    kirki-ecom-items and variant group settings
      EcomMeta/                     kirki-ecom-meta
      EcomWrapper/                  kirki-ecom-wrapper and type-based settings
      TestElement/                  Custom-settings development surface
    utils/libraryAssetEdit.js       Opens an ecommerce asset in nested Library Edit
    preview/                        Frontend bundle and scripts
```

The Builder bundles `src/main.js` to `assets/js/editor.min.js` and `src/preview/index.js` to `assets/js/preview.min.js`. The frontend bundle handles collection filtering and product variation preview state. The editor bundle is loaded on the Builder page, while the preview bundle is loaded on public pages.

## Insert panel and collections

`src/InsertPanel/index.js` calls `window.kirki.addEcommerceCategory()`. The eCommerce section has **Product**, **Search, filter & sorting**, and **Cart & Checkout**. Product reads `assets/prebuilts/product/all.json`; its Listing group currently includes Product Card and Product List. The other two subcategories are local placeholders. `index.php` exposes the prebuilt base URL to the editor as `window.wp_kirki_ecommerce.ecommerceAssetBaseUrl/prebuilts`.

These Insert-panel prebuilts are separate from the accepted library assets in `assets/presets/`. Product, category, and brand collection sources are registered through `kirki_collection_sources`. Product collections support category and brand filters; the filter script updates the linked collection and URL when a checkbox changes.

## Library provider and preset catalog

`Provider` in `index.php` registers source `kirki-ecommerce` for library `ecommerce` and serves `GET /wp-json/kirki/ecommerce/v1/builder-assets`. It reads `assets/presets/index.json` and returns one record per variant. Kirki groups those records into assets, stores accepted versions, and supplies their templates to instances and Library Edit.

The catalog is organized as follows. Names in parentheses describe template files; stable variant IDs can differ. Each asset has a `base.json` template unless another file is shown.

| Category     | Asset IDs and variants                                                                                                                                                                                                                  |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Product list | `product-grid-01` (base, secondary), `quick-view` (base, icon), `quick-view-side-panel`, `quick-view-popup`, `quick-view-bottom-drawer`, `quick-view-card-overlay`, `variant-color` (base, secondary), `variant-list` (base, secondary) |
| Cart         | `add-to-cart` (base, small), `floating-cart`, `mini-cart-overlay`, `cart-success-toast` (base, small), `cart-fail-toast` (base, small), `cart-success-banner`, `cart-fail-banner`                                                       |
| Wishlist     | `add-to-wishlist` (base, icon), `wishlist-success-banner`, `wishlist-fail-banner`, `wishlist-success-toast`, `wishlist-fail-toast`, `mini-wishlist`, `login-prompt-overlay`                                                             |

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

## Builder elements and PHP renderers

`src/main.js` calls `window.kirki.RegisterElement()` for AddToCart, TestElement, EcomAction, EcomItem, EcomItems, EcomMeta, and EcomWrapper. Ecommerce nodes use source `KirkiEcommerce`. `controller/ElementGenerator.php` handles that source and dispatches each element kind to its PHP factory.

| Element name         | Role                        | PHP selection                                                                                                                                         |
| -------------------- | --------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| `kirki-ecom-action`  | Buttons and filter controls | `Actions/ActionFactory.php` by `properties.type`: `filter`, `add-to-cart`, `add-to-wishlist`, `quick-view`; other types use the base action renderer. |
| `kirki-ecom-item`    | One product or variant item | `Item/ItemFactory.php` by `properties.type`: `product`, `variant-color`, `variant-list`.                                                              |
| `kirki-ecom-items`   | A group of items            | `Items/ItemsFactory.php`: `variant-group` holds color or list variant items.                                                                          |
| `kirki-ecom-meta`    | Product/category/price text | `Meta/MetaFactory.php`: `category-title`, `product-title`, `regular-price`, `sale-price`.                                                             |
| `kirki-ecom-wrapper` | Response or overlay asset   | `Wrapper/WrapperFactory.php` selects by `properties.assetId`, falling back to `properties.type`. It includes cart, wishlist, and quick-view wrappers. |

The base renderers preserve Kirki's generated markup and add the corresponding `kirki-ecom-*` attribute. `ProductItem` can add a product ID from render context. Variant item renderers expose `default`, `active`, or `disabled` as `data-variant-state`. The custom settings for actions, items, item groups, and wrappers dispatch from the selected element's `properties.type`. The wrapper settings currently cover the cart response types; additional registered wrappers can render without a custom settings panel.

The `kirki-add-to-cart` element and `TestElement` remain registered. TestElement is a development surface for settings. The Add to cart default preset uses `kirki-ecom-action` state children, while its small variant still uses the older `kirki-add-to-cart` element.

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

The reference selects an accepted template; it does not store a copy of the template markup. `ElementGenerator` renders ecommerce instances through `Renderers/Traits/RendersLibraryAsset.php`. The editor helper `src/utils/libraryAssetEdit.js` calls `window.kirki.editEcommerceLibraryAsset()` to open a selected ecommerce asset in nested Library Edit. Core Kirki owns the generic instance control and Library UI under `builder/src/ElementLibrary/` and `builder/src/Components/Library/`.

## Updating a preset

1. Follow `assets/presets/templates/create.md` and edit the appropriate template JSON.
2. Add or update its entry in `assets/presets/index.json`.
3. Increase the asset `version` when the provider should offer an update. Preserve existing asset and variant IDs so accepted assets update in place.
4. Rebuild the corresponding editor or preview bundle only when its source files change. Then sync and apply the library update in Kirki to see a changed accepted template.
