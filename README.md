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
  index.php                         Element registration and library provider
  assets/
    js/editor.min.js                Built editor bundle
    presets/
      index.json                    Provider catalog
      templates/                    Exported Builder templates
  controller/ElementGenerator.php   Preview/frontend element rendering
  src/
    main.js                         Registers Builder elements
    Elements/
      AddToCart/
      TestElement/
```

The Builder webpack configuration uses `Ecommerce/src/main.js` as the editor
entry and writes the result to `Ecommerce/assets/js/editor.min.js`.

## PHP entry point and provider

`index.php` constructs two classes:

- `EcommerceElements` registers the `KirkiEcommerce` renderer and enqueues the
  editor bundle in the Builder iframe.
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

The Add to cart library templates use `kirki-add-to-cart` as their root block
name. That makes Library Edit load the same custom element definition, while
the template's children remain ordinary editable text or icon blocks. Do not
turn that template root into an `instance`.

### Test element

`src/Elements/TestElement/` is a small custom-settings development surface for implementing future element settings. It registers as **Test element** and currently renders `Hello world`; its prop-less
`CustomSettings/index.js` is intentionally a placeholder.

### Preview and frontend rendering

`controller/ElementGenerator.php` is registered under
`kirki_element_generator_KirkiEcommerce`. It resolves an ecommerce library
instance from its flat properties and renders the accepted library template.

The flat instance reference is:

```js
{
  library: 'ecommerce',
  sourceId: 'kirki-ecommerce',
  assetId: 'add-to-cart',
  assetVariantId: 'base',
}
```

There is no `ecommerceAsset` wrapper or persisted HTML/presentation snapshot.
The accepted template is always the source of the rendered result.

## Adding or changing a preset

1. Add or update a template below `assets/presets/templates/`.
2. Add its variant declaration to `assets/presets/index.json`.
3. Give the asset a higher `version` when it should be detected as a provider
   update.
4. Keep the existing `id` and variant `id` for an update to an existing asset.
5. Rebuild the editor bundle only if files in `Ecommerce/src/` changed.

The catalog and templates are provider data. Builder UI state, catalog metadata
cache, component edit, and generic instance controls belong under
`builder/src/Components/Library/` and `builder/src/ElementLibrary/`, not here.
