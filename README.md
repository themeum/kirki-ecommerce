# Ecommerce

`Ecommerce/` is the single ecommerce module. It owns both sides of the
feature:

- registered ecommerce elements for the Builder Insert panel;
- product, category, and brand collection sources for the Builder;
- the development ecommerce library provider and its preset templates;
- PHP renderers and frontend scripts for ecommerce elements.

Do not create a second `EcommerceLibrary/` or `EcommerceElements/` module.
`Ecommerce/index.php` is the only PHP entry point for this feature.

## Layout

```text
Ecommerce/
  conf.js                           Insert-panel prebuilt asset URL
  index.php                         Element registration and library provider
  assets/
    js/editor.min.js                Built editor bundle
    js/preview.min.js               Frontend preview bundle
    prebuilts/
      index.js                      Insert-panel source configuration
      product/all.json              Product groups and card metadata
      product/listing/elements/     Insertable JSON and preview thumbnails
    presets/
      index.json                    Provider catalog
      templates/                    Exported Builder templates
  controller/
    ElementGenerator.php            Dispatches ecommerce elements to their renderers
    ProductCollection.php           Product collection source
    CategoryCollection.php          Category collection and filter source
    BrandCollection.php             Brand collection and filter source
    Renderers/
      Actions/                      ActionFactory, FilterAction, AddToCartAction
        Base/EcomAction.php         Base action renderer
      Traits/RendersLibraryAsset.php  Accepted library asset rendering
  src/
    main.js                         Registers Builder elements
    InsertPanel/                    Registers ecommerce Insert-panel categories and icons
    Elements/
      AddToCart/
      EcomAction/
      TestElement/
    preview/
      index.js                      Preview bundle entry
      scripts/index.js              Loads ecommerce frontend scripts
      scripts/filter/filter.js        Product collection filtering
      scripts/addToCart/addToCart.js  Add to cart runtime placeholder
```

`assets/prebuilts/` follows the Insert panel's prebuilt format. The Product
manifest groups entries under **Listing** and points to an insertable JSON file
and a thumbnail. These prebuilts are separate from the accepted library assets
in `assets/presets/`.

The Builder webpack configuration uses `Ecommerce/src/main.js` for
`Ecommerce/assets/js/editor.min.js` and `Ecommerce/src/preview/index.js` for
`Ecommerce/assets/js/preview.min.js`. The preview entry loads the filter script;
the Add to cart runtime file is currently empty. `dev-scripts/gulpfile.js`
removes `Ecommerce/src/` from release packages and excludes `Ecommerce/` from
the Pro-only package.

## PHP entry point and provider

`index.php` registers a module-local PSR-4 autoloader. Classes under
`Kirki\EcommerceElements\` resolve to `controller/` (for example,
`Kirki\EcommerceElements\Renderers\Actions\ActionFactory` resolves to
`controller/Renderers/Actions/ActionFactory.php`). This module can ship outside
Kirki, so new controller classes use `use` statements and the module autoloader
rather than adding `require_once` calls.

`index.php` constructs two classes:

- `EcommerceElements` registers the `KirkiEcommerce` renderer and the product,
  category, and brand collection sources. It enqueues the editor bundle in the
  Builder and the preview bundle on public pages.
- `Provider` registers the `kirki-ecommerce` source for library `ecommerce`
  and exposes `GET /wp-json/kirki/ecommerce/v1/builder-assets`.

The collection sources are available when `KIRKI_ECOMMERCE_VERSION` and their
required ecommerce classes are loaded. Products support category and brand
filters, while categories and brands supply the filter options.

The provider reads `assets/presets/index.json`. Every manifest variant points
to a template path relative to `assets/presets/`. Invalid, missing, or unsafe
relative paths are skipped. The provider returns one core library record per
variant; core groups those records back into a single asset for the Builder.

The current development catalog contains only Add to cart and Review card.
Keeping a variant ID stable means a later catalog version updates the same
accepted library variant.

## Elements

`src/main.js` registers each element with:

```js
window.kirki.RegisterElement(ElementDefinition);
```

### Add to cart

`src/Elements/AddToCart/index.js` is the base ecommerce element definition:

- element name: `kirki-add-to-cart`;
- Insert-panel title: **Add to cart**;
- custom settings: `src/Elements/AddToCart/CustomSettings/index.js`;
- custom renderer source: `KirkiEcommerce`.

Its settings are stored on the selected element in
`properties.settings`. The custom-settings component deliberately accepts no
props. It finds the current selection through the Kirki API and updates that
element with `kirki.updateElementProperties()`.

The Add to cart **Small** preset still uses `kirki-add-to-cart` as its root.
The **Default** preset now has a `states` root. Its three fixed children are
`kirki-ecom-action` buttons for `in-stock`, `out-of-stock`, and `view-cart`.
Their text is stored in ordinary `text` children.

### Ecommerce action

`src/Elements/EcomAction/index.js` registers `kirki-ecom-action` with source
`KirkiEcommerce`. The editor component renders the element's configured tag
(normally a button; `filter` uses a label), renders its children, and uses
Hello world when it has no children. Action types can supply editor defaults in
their own files, such as `src/Elements/EcomAction/filter.js`. Its custom
settings currently display a Hello world placeholder.

### Test element

`src/Elements/TestElement/` is a small custom-settings development surface for implementing future element settings. It registers as **Test element** and currently renders `Hello world`; its prop-less
`CustomSettings/index.js` is intentionally a placeholder.

### Preview and frontend rendering

`controller/ElementGenerator.php` handles elements with source
`KirkiEcommerce` through the `kirki_element_generator_KirkiEcommerce` filter.
It dispatches `kirki-ecom-action` to `Renderers\Actions\ActionFactory` and
leaves other element names with Kirki's existing HTML. The factory selects a
renderer from `properties.type`; unlisted types use the base `EcomAction`.

The base renderer preserves Kirki's markup and adds
`kirki-ecom-action="<type>"` for frontend scripts. `FilterAction` sets the
checkbox name, value, and checked state for a filter collection item. The
frontend filter script reads the checked options, updates the URL, and reloads
the linked product collection. `AddToCartAction` renders a plain button unless
its properties reference an accepted library asset. With an asset reference,
it uses `Renderers\Traits\RendersLibraryAsset` to render the selected variant
and passes the parent's `state` to that template.

For a new action type, add a class extending `Renderers\Actions\Base\EcomAction`
and list it in `ActionFactory::ACTIONS`. For a new element kind such as
`kirki-ecom-meta` or `kirki-ecom-item`, add its factory and renderer classes
and a case in `ElementGenerator::generate()`.

Core Kirki handles `instance` and `states` elements. An ecommerce Instance
stores a flat reference such as:

```js
{
  library: 'ecommerce',
  sourceId: 'kirki-ecommerce',
  assetId: 'add-to-cart',
  assetVariantId: 'base',
}
```

There is no `ecommerceAsset` wrapper or persisted HTML/presentation snapshot
on an Instance. The accepted template is the source of its rendered result.
The Builder's States element renders all children in the matching Library Edit
context and one selected child elsewhere. The Review card **Green** preset
uses a States root with an Add to cart Instance inside its `in-stock` child;
the parent's state selects the nested Add to cart preview state.

## Adding or changing a preset

1. Add or update a template below `assets/presets/templates/`.
2. Add its variant declaration to `assets/presets/index.json`.
3. Give the asset a higher `version` when it should be detected as a provider
   update.
4. Keep the existing `id` and variant `id` for an update to an existing asset.
5. Rebuild the editor or preview bundle when its corresponding entry or
   imported files in `Ecommerce/src/` change.

The catalog and templates are provider data. Builder UI state, catalog metadata
cache, component edit, and generic instance controls belong under
`builder/src/Components/Library/` and `builder/src/ElementLibrary/`, not here.
