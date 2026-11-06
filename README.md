# Ecommerce

`Ecommerce/` is the single ecommerce module. It owns both sides of the
feature:

- registered ecommerce elements for the Builder Insert panel;
- the development ecommerce library provider and its preset templates;
- PHP rendering for ecommerce elements on the preview/frontend.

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
  controller/ElementGenerator.php   Preview/frontend element rendering
  src/
    main.js                         Registers Builder elements
    InsertPanel/                    Registers ecommerce Insert-panel categories and icons
    Elements/
      AddToCart/
      EcomAction/
      TestElement/
    preview/
      index.js                      Preview bundle entry
      scripts/index.js              Add to cart runtime script entry
```

`assets/prebuilts/` follows the Insert panel's prebuilt format. The Product
manifest groups entries under **Listing** and points to an insertable JSON file
and a thumbnail. These prebuilts are separate from the accepted library assets
in `assets/presets/`.

The Builder webpack configuration uses `Ecommerce/src/main.js` for
`Ecommerce/assets/js/editor.min.js` and `Ecommerce/src/preview/index.js` for
`Ecommerce/assets/js/preview.min.js`. The latter entry currently only logs a
message; it does not yet import `preview/scripts/index.js`. That scripts file
imports `IFRAME_ID` from `builder/conf` and loads the Add to cart script, which
is currently empty. `dev-scripts/gulpfile.js` removes `Ecommerce/src/` from
release packages and excludes `Ecommerce/` from the Pro-only package.

## PHP entry point and provider

`index.php` constructs two classes:

- `EcommerceElements` registers the `KirkiEcommerce` renderer, enqueues the
  editor bundle in the Builder, and enqueues the preview bundle on public pages.
- `Provider` registers the `kirki-ecommerce` source for library `ecommerce`
  and exposes `GET /wp-json/kirki/ecommerce/v1/builder-assets`.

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
`KirkiEcommerce`. It renders its children inside a button and uses Hello world
when it has no children. Its custom settings currently display a Hello world
placeholder.

### Test element

`src/Elements/TestElement/` is a small custom-settings development surface for implementing future element settings. It registers as **Test element** and currently renders `Hello world`; its prop-less
`CustomSettings/index.js` is intentionally a placeholder.

### Preview and frontend rendering

`controller/ElementGenerator.php` is registered under
`kirki_element_generator_KirkiEcommerce`. For referenced ecommerce `instance`
and `states` elements, it loads the accepted library template and renders the
selected variant. It passes a parent element's `properties.state` into the
render options. The core `states_element()` renderer selects the matching
child state, falling back to the first child.

The flat instance reference is:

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
