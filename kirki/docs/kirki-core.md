# Kirki core: what the module uses

The `kirki/` module plugs into **Kirki**, the visual site builder. Kirki is a different plugin, in its own repo.
On a dev machine it sits next to this plugin at `../kirki` (`wp-content/plugins/kirki`).

This page lists only the parts of Kirki that the module calls or depends on. Every path below that does not
start with `kirki/` is in the Kirki repo, not here. For more detail, read Kirki's agent docs in
`../kirki/.agents/docs/` (named in each section).

Do not edit Kirki from a task in this repo unless the user asks. If the module needs something new from Kirki,
say what and where.

## Contents

1. [Kirki in one screen](#1-kirki-in-one-screen)
2. [Page data and frontend rendering](#2-page-data-and-frontend-rendering)
3. [Editor API (`window.kirki`)](#3-editor-api-windowkirki)
4. [Preview API (`window.kirkiPreview`)](#4-preview-api-windowkirkipreview)
5. [External collections](#external-collections)
6. [Filter and sort](#filter-and-sort)
7. [Library assets](#library-assets)
8. [Templates, store pages and SEO](#8-templates-store-pages-and-seo)
9. [Hooks the module registers](#9-hooks-the-module-registers)
10. [Build and local checks](#10-build-and-local-checks)

## 1. Kirki in one screen

- Kirki has two PHP layers: legacy `includes/` (namespace `Kirki\`) and the framework layer `app/`
  (namespace `Kirki\App\`, REST namespace `kirki/v1`, routes in `routes/api.php`).
- The editor is React: `builder/src/` bundled to `assets/js/kirki-editor.min.js`.
- The public-page runtime is `builder/src/preview/` bundled to `assets/js/kirki.min.js`.
- Kirki is a rebrand of Droip. You will see `Droip` aliases and `class_exists('Droip')` guards.

Editor URLs: `<permalink>?action=kirki` (editor), `<permalink>?action=kirki&load_for=kirki-iframe&post_id=ID`
(canvas iframe only).

Detail: `../kirki/AGENTS.md`.

## 2. Page data and frontend rendering

- A Kirki page is a WP post. Its blocks live in post meta `kirki` as a flat map: element id to element node.
  Styles live in `kirki_global_style_block_random`. Keys: `app/Constants/PageMetaKeys.php`.
- On the public site `includes/Frontend/Preview/Preview.php` (`recGenHTML()`) walks the blocks and prints HTML.
- A block with `source: "KirkiEcommerce"` goes to the filter `kirki_element_generator_KirkiEcommerce`.
  The module answers it in `kirki/core/KirkiCore.php` with `ElementGenerator`. A block with `source: "kirki"` never
  reaches the module.
- Bound text and images resolve through the filter `kirki_dynamic_content`. For an external collection item,
  the frontend passes the item in `options[<itemType>]` (for example `options['kirki_ecommerce_product']`).

Detail: `../kirki/.agents/docs/legacy-backend.md`, `data-model.md`.

## 3. Editor API (`window.kirki`)

Kirki's editor exposes `window.kirki` (`builder/src/lib/ExternalAccessVariables.js`). The module uses:

| Key | Used for |
|---|---|
| `RegisterElement` | Registers the `kirki-ecom-*` elements (`kirki/src/main.js`). |
| `addEcommerceCategory` | The eCommerce section of the Insert panel (`kirki/src/InsertPanel/`). |
| `addNewCustomPageType` | Pages > Ecommerce store page types, with their template conditions and `seoSettings`. |
| `editEcommerceLibraryAsset` | Opens an asset in nested Library Edit (`kirki/src/utils/libraryAssetEdit.js`). |
| `getSelectedElementId`, `getCanvasElement` | Read the selected element and the canvas node. |
| `molecules`, `icons` | Kirki's UI components and icons for custom settings. |

Module JS must not import Kirki's source. Use only `window.kirki`. Treat its keys as a public contract in Kirki:
add, never rename or remove.

## 4. Preview API (`window.kirkiPreview`)

`kirki.min.js` sets `window.kirkiPreview` (`builder/src/preview/scripts/externalPreviewAccessVariables.js`)
before the module's preview bundle runs. The module reads it only through `kirki/src/preview/kirki.js`. That
file's `@typedef` documents every key (`getOwnElementConfig`, `getHTMLElementByID`, `initPreviewScripts`,
`handleCollectionApiCall`, `maybeInitiateCollectionPagination`, `DATA_ATTRIBUTE_FOR_ELEMENT_ID`).

## External collections

Kirki code: `app/ExternalCollections/` (namespace `Kirki\App\ExternalCollections`).
Module code: `kirki/core/Collections/` (`ProductCollection`, `CategoryCollection`, `BrandCollection`,
`WishlistCollection`), registered by `CollectionRegistry` on the filter `kirki_collection_sources`.

| Kirki class | Role |
|---|---|
| `CollectionSource` | Base class. Required: `collection_type()`, `title()`, `fields()`, `items()`, `find_item()`. Optional: `group()`, `item_type()`, `is_available()`, `is_listed()`, `field_value()`, `filter_value()`, `field_options()`, `filters()`, `sorts()`. |
| `CollectionQuery` | The request: `page`, `per_page`, `offset`, `search`, `sort_by`, `sort_order`, `editor_filters`, `visitor_filters`, `context`. |
| `CollectionResult` | `new CollectionResult($items, $total)`. |
| `CollectionSourceFactory` | Finds sources by collection type or item type (`make_for_item_type()`). |
| `CollectionSourceBridge` | Connects every source to Kirki's existing collection filters. |

Rules:

- Every item is an array with an `id` key and plain field values (they go to the editor as JSON).
- `fields()` uses Content Manager field types. The type decides which elements can bind the field: text-like
  types to text, `image` to image, `gallery` to gallery, `url`/`email`/`phone`/`option`/`file` to links.
- A field's `filter_type` (number, date, list, ...) picks the conditions of its field filter when it differs from
  `type`; `field_options()` turns the filter's value into a select; `filter_value()` returns the compared value.
- An image field value can be a URL or `['url' => ...]`.
- Source items are escaped as plain text.
- A source used only inside a library asset returns `false` from `is_listed()` (example: `WishlistCollection`).

Detail: `../kirki/.agents/docs/external-collections.md`.

## Filter and sort

- `filters()` and `sorts()` return `[['id' => 'category', 'title' => 'Category', 'preset' => '<JSON url>']]`.
  The presets are in `kirki/assets/presets/templates/collection-filters/`.
- When the user adds one, Kirki drops the preset before the collection and sets on its root:
  `collectionFilter = { collectionId, type: 'filter' | 'sort', key, ...presetDefaults }`.
- The module's preview script stores picked values on `kirkiCollections[collectionId].externalFilters`, writes
  `?filter[key]=a,b` to the URL and re-renders the collection with `handleCollectionApiCall`.
- On page load Kirki reads `$_GET['filter']` and passes it to the source as `CollectionQuery::$visitor_filters`,
  only for the collections that a filter element links (`app/ExternalCollections/UrlFilterTargets.php`).
- A dynamic slider works as a collection here: Kirki lists it in `kirkiCollections` and offers "Filter & sort" on it.
  Its settings are in `kirkiSliders`, and `window.loadSliderUsingElementID()` restarts it after a re-render.
- Kirki owns nothing else: the module owns the presets, rendering, scripts and settings.

## Library assets

Kirki code: `app/LibraryAssets/` (server), `builder/src/Components/Library/` (Library cards),
`builder/src/ElementLibrary/Instance/` (the `instance` element).
Module code: `kirki/core/LibraryProvider.php` (filter `kirki_library_asset_sources`) and the catalog
`kirki/assets/presets/index.json` with templates in `kirki/assets/presets/templates/`.

Flow:

1. Kirki fetches the provider catalog (in process for a local provider), validates it (`AssetValidator`) and
   caches it (`ProviderCatalogCache`, global data `kirki_library_assets_sync_state`). It fetches again when the
   Library opens and the last sync is at least 8 hours old.
2. Kirki stores one **accepted** row per variant in the table `wp_kirki_library_assets` (`AssetRepository`).
   The Builder, previews, instances and the frontend use the accepted row, not the provider file.
3. A page stores only a reference, never a copy of the template:
   `{ library: 'ecommerce', sourceId: 'kirki-ecommerce', assetId, assetVariantId }`.
4. Library Edit saves the user's changes to the accepted row.
5. A newer provider version does not change the accepted row by itself. The user clicks **Update**
   (three-way merge in `LibraryAssetTemplateMerger`) or **Reset** (replace with the provider version).

What this means for module work:

- When you change a template in `kirki/assets/presets/templates/`, bump that asset's version in `index.json`.
  Without the bump Kirki does not offer the update.
- Sites keep the old accepted row until the user updates or resets the asset in the Library. To check what a
  site has, read the row (see section 10).
- Do not write code that depends on block positions or ids inside a template. Users edit templates.
- `RendersLibraryAsset` gives each rendered template new element ids through Kirki's filter
  `kirki_regenerate_element_ids` (`['blocks', 'styles', 'root']` in, same shape out), so the same asset can
  appear more than once on a page. Without that filter the template keeps its stored ids.

REST routes (`kirki/v1`): `GET /library-assets`, `POST /library-assets/sync`, `GET|POST /library-assets/template`,
`GET /library-assets/preview`, `POST /library-assets/preview-batch`, `POST /library-assets/apply-update`,
`POST /library-assets/apply-all-updates`, `POST /library-assets/reset`.

Detail: `../kirki/.agents/docs/library-assets.md`.

## 8. Templates, store pages and SEO

- Store pages (shop, product details, category, brand, collection, cart, ...) are `kirki_template` posts with
  conditions, for example `{ type: 'kirki_ecommerce_products', where: 'single' }` (also `kirki_ecommerce_categories`,
  `kirki_ecommerce_brands`, `kirki_ecommerce_store_collections`; `TemplateInclude::ITEM_PAGES`). The module adds its condition items
  (`kirki_template_condition_items`) and page type constants (`kirki_utility_page_type_constant`), and swaps
  the template on the frontend (`template_include`, priority 9990). Code: `kirki/core/TemplateInclude.php`.
- Page types come from `addNewCustomPageType` in `kirki/src/main.js`. A type's `seoSettings` is saved as the new
  template's post meta `kirki_page_seo_settings` when the page is created. It uses Kirki's stored shape:

  ```js
  {
  	seoSettings: { seoTitleTag: { value }, seoMetaDesc: { value } },
  	openGraph: {
  		openGraphImage: { value },
  		openGraphImageType: { value },
  		openGraphTitle: { sameAsSeoTitle, value },
  		openGraphDesc: { sameAsSeoMeta, value },
  	},
  }
  ```

  A dynamic `value` is `[{ type: 'kirki_ecommerce_product', value: '<field>' }]`. Kirki resolves it in
  `Preview::getSeoValue()` with the collection item. The product fields `seo_title`, `seo_description`,
  `seo_keywords`, `og_title`, `og_description`, `og_image` come from `ProductResource::seo()`.
- `kirki_template_seo_post_data` gives the editor's SEO panel a sample item (product, category, brand or
  collection). `document_title_parts` (priority 11) sets the item page title.

## 9. Hooks the module registers

`kirki-ecommerce.php` calls `KirkiCore::bootstrap()` on `plugins_loaded` only when Kirki is active
(`Extension::is_active('kirki/kirki.php')`, WordPress's `is_plugin_active()`). `bootstrap/app.php` adds the module
routes with the same check. Kirki core does not load the module.

All in `kirki/core/KirkiCore.php`:

| Hook | Purpose |
|---|---|
| `wp_enqueue_scripts` (20) | Editor and preview bundles (`kirki/core/Asset.php`). |
| `parse_request` (5) | Category, brand and collection page URLs. |
| `template_include` (9990) | Store pages render their template. |
| `kirki_utility_page_type_constant` | Store page type constants. |
| `kirki_template_condition_items` | Template conditions for store pages. |
| `kirki_template_seo_post_data` | Sample item data for the SEO panel. |
| `document_title_parts` (11) | Item page title (product, category, brand, collection). |
| `kirki_page_preview_url` | Preview URL of a store template. |
| `kirki_current_page_context` | The page's item (product, category, brand or store collection) as the page context, for collection requests (`TemplateInclude::page_context()`). A new item page adds its item type to `PAGE_ITEM_TYPES`. |
| `kirki_library_asset_sources` | Registers the `kirki-ecommerce` library provider. |
| `kirki_collection_sources` | Registers the product, category, brand and wishlist collections. |
| `kirki_element_generator_KirkiEcommerce` | Renders every `source: "KirkiEcommerce"` block. |

The module's REST routes (`kirki/routes/api.php`) use this plugin's router and its namespace `kirki/ecommerce/v1`.

## 10. Build and local checks

- Do not run build commands or JS linters for the module. The developer builds.
- Local site: `https://wp-test.test` (Laravel Herd). Change WordPress data only with `wp` CLI. Delete any
  test rows or posts you create.

```bash
wp post list --post_type=kirki_template --fields=ID,post_title
wp post meta get <ID> kirki --format=json                    # template blocks
wp post meta get <ID> kirki_page_seo_settings --format=json  # SEO settings
wp db query "SELECT asset_id, asset_variant_id, asset_version, status FROM wp_kirki_library_assets"
wp eval 'var_dump(\Kirki\EcommerceElements\Resource\ProductResource::paginate([]));'
```

Detail: `../kirki/.agents/docs/testing.md`. Note: this repo's `CLAUDE.md` section 0 forbids browser checks, so
skip the Playwright part of that doc.
