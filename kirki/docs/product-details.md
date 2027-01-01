# Product details prebuilt: canvas and frontend rendering

This guide follows `assets/prebuilts/product/listing/elements/product-details.json` through the Builder canvas, the PHP preview renderer, and the public-page scripts. It covers every ecommerce node and every library Instance referenced by that JSON, including the ecommerce nodes inside those Instances' accepted templates. Read it alongside `../README.md` for the module directory map.

The names below matter. `kirki-ecom-item`, `kirki-ecom-items`, `kirki-ecom-meta`, and `kirki-ecom-action` select an element **kind**. `properties.type` selects the behavior within that kind. `source: "KirkiEcommerce"` sends a node to the ecommerce PHP generator. An `instance` stores a library reference; it does not embed its referenced template in `product-details.json`.

## Locate the prebuilt and understand its data boundary

`assets/prebuilts/product/all.json` advertises Product Details in the Insert panel and points `elementUrl` to `/listing/elements/product-details.json`. The file contains `blocks`, `styles`, `root`, and `customFonts`. The root is `k-2rbh6duo`, a `kirki-ecom-item` with `properties.type: "product"`. Its `children` IDs form this tree:

```text
product item (k-2rbh6duo)                     a column: the product row, then the reviews
├─ ordinary div: Product main                 the row (column on tablet): gallery and information
│  ├─ product-gallery instance
│  └─ ordinary div: Product information
│     ├─ product-ribon instance (asset ID really is spelled "ribon")
│     ├─ product-title meta
│     ├─ ordinary div: Rating and reviews
│     │  ├─ rating meta, with five SVG star children
│     │  ├─ rating-average meta
│     │  └─ rating-count meta
│     ├─ ordinary div: Price and tax
│     │  ├─ product-price instance
│     │  └─ ordinary text: "Incl. VAT"
│     ├─ ordinary divider
│     ├─ description meta
│     ├─ variants item group
│     │  ├─ variant-color instance
│     │  └─ variant-list instance
│     ├─ ordinary div: Quantity section
│     │  ├─ ordinary text: "Quantity"
│     │  └─ quantity-stepper instance
│     ├─ ordinary div: Purchase actions
│     │  ├─ add-to-cart instance
│     │  └─ add-to-wishlist instance
│     └─ ordinary div: Purchase benefits, with SVGs and static text
└─ ordinary div: Ratings & reviews           the review section, see "Ratings & reviews" below
```

The eight Instances are `product-gallery`, `product-ribon`, `product-price`, `variant-color`, `variant-list`, `quantity-stepper`, `add-to-cart`, and `add-to-wishlist`, all with `assetVariantId: "base"`. The other `div`, `text`, and `svg` nodes are ordinary Kirki layout or static content. For example, "Incl. VAT", the Quantity heading, and the purchase benefits are literal preset content; no ecommerce renderer fills them.

**The prebuilt does not contain a product ID or a product record.** Its sample title, description, rating, and image URLs are fallbacks for design and contexts without a product. The frontend behavior described below requires the containing render to supply `$options['kirki_ecommerce_product']`. A page or collection that supplies this option gets real product data; merely dropping the prebuilt does not itself perform a product lookup. Do not confuse this prebuilt with an accepted library asset: the prebuilt inserts a block tree into a page, while each Instance in that tree refers to a separate accepted asset.

`core/Collections/ProductCollection.php` is the ecommerce collection source. `item_type()` returns `kirki_ecommerce_product`; `items()` obtains published products through `ProductService::paginate_with_variants()`, and `find_item()` obtains one published product. `find_item()` and `items()` get them from `core/Resource/ProductResource.php`, whose `to_array()` flattens the service result into the array used by the renderers: `id`, `title`, `description`, `short_description`, `ribbon`, `ribbon_color`, formatted `display_price` and `display_sale_price`, `media`, `attributes`, `variants`, `selected_variant_id`, and `selected_variant_status`. It selects the default variant, or the first variant when none is marked default. `selector_attributes()` adds each attribute's `type` and `selected_value_id` from that variant. This product array is the shared data contract for the rest of this document.

For orientation, an abbreviated render-options bag might be:

```php
$options = [
    'kirki_ecommerce_product' => [
        'id' => 42,
        'title' => 'Water bottle',
        'description' => 'Keeps drinks cold.',
        'display_price' => '$80.00',
        'display_sale_price' => '$68.00',
        'selected_variant_id' => 102,
        'selected_variant_status' => 'in_stock',
        'attributes' => [
            [
                'id' => 7,
                'name' => 'Size',
                'type' => 'list',
                'selected_value_id' => 22,
                'values' => [
                    ['id' => 21, 'value' => 'Standard'],
                    ['id' => 22, 'value' => 'Large'],
                ],
            ],
        ],
        'variants' => [/* variant ID, value IDs, inventory, status, media */],
    ],
];
```

This is an explanatory shape, not a literal record from the JSON. The actual collection constructs it in `ProductResource::to_array()`.

## Two rendering pipelines

### Builder canvas

`src/main.js` registers the React definitions for `EcomItem`, `EcomItems`, `EcomMeta`, and `EcomAction`. The canvas renders the inserted page blocks using those components. `src/Elements/EcomItem/index.js` renders the product root as its configured tag and calls `renderChildren()`. `EcomItems/index.js` renders the `variants` group as a normal container in this case. `EcomMeta/index.js` reads `properties.contents` (or a Builder dynamic-content result) and renders its children or text. These canvas components do not run `ProductResource::to_array()` or the PHP renderer for each page block.

Each Instance is handled by `builder/src/ElementLibrary/Instance/index.js`. It reads the four reference properties (`library`, `sourceId`, `assetId`, `assetVariantId`), calls `loadLibraryAssetPreview()`, and puts the returned accepted-template HTML inside its selectable wrapper. The inner preview has `pointer-events: none`: clicking it selects the Instance, not a node inside its asset. **Edit Component** loads the accepted template into Library Edit, where its ecommerce blocks are individually editable. This means the canvas can mix React page blocks with server-rendered Instance previews. A preview request without product context can display the asset's design samples rather than the final product-specific result.

For the variant assets in Library Edit, `EcomItem/index.js` hides a saved `disabled` sample if the outer variant's `hideUnavailable` toggle is on; `EcomMeta/index.js` hides the inner `variant-value` text when `variantName` is off and the `variant-name`/`variant-selected-value` heading when `currentVariantLabel` is off. `src/Elements/utils.js::getVariantSettings()` walks up to the outer variant to read its settings. These React returns of `null` affect the **canvas display**. They do not delete preset blocks or decide whether a real product value has stock.

### Public-page PHP

Kirki's `includes/Frontend/Preview/Preview.php::recGenHTML()` visits the saved blocks. For a block with `source: "KirkiEcommerce"`, it calls the filter registered in `kirki/core/KirkiCore.php`, which reaches `core/ElementGenerator.php`. That generator dispatches by the block's `name`:

```text
kirki-ecom-item    → ItemFactory    → class selected by properties.type
kirki-ecom-items   → ItemsFactory   → class selected by properties.type
kirki-ecom-meta    → MetaFactory    → class selected by properties.type
kirki-ecom-action  → ActionFactory  → class selected by properties.type
instance           → InstanceFactory when library=ecommerce and assetId exists
```

The base renderers call Kirki's supplied `generate_element` callback for the editable markup and classes. Item, item-group, and action renderers then add `kirki-ecom-item`, `kirki-ecom-items`, or `kirki-ecom-action` attributes so browser scripts can find the result. A meta's base renderer first calls its subclass's `value($options)`. If the result is **not `null`**, it replaces `properties.contents` on a local copy of the block, clears its dynamic-content binding, calls `generate_element` on that copy, and adds `kirki-ecom-meta="<type>"`. The saved block and accepted template are not rewritten. If `value()` returns `null`, the sample `contents` remain; an empty string is different from `null` and replaces the sample with empty text.

The frontend Instance path is `ElementGenerator` → `InstanceFactory::make()` → an Instance renderer → `RendersLibraryAsset::render_library_asset()`. The trait obtains the **accepted** template through `LibraryAssetService::template()`, selects `assetVariantId`, and renders that template with the current `$options`. `EcomInstance` also keeps the original Instance wrapper so its own page-level classes and layout apply. Four assets here have specialized Instance renderers because their whole template must be rendered in multiple states. The others use `EcomInstance`.

The `states` root inside an accepted template is not the same as an option's active/default/disabled setting. Kirki's `states_element()` normally renders the direct child matching `$options['assetState']`, or falls back to the first child. Specialized Instance renderers call `render_states()` repeatedly with different `assetState` values and mark each copy with `data-ecom-state`, `data-ecom-state-value`, and `data-element_hide`. Browser scripts can then show one already-rendered copy without a new server request.

### Trace the callbacks, not just the element names

The render-options array travels **down the child tree**. For the product title, the relevant call chain is:

```text
Preview::recGenHTML(product root, options with kirki_ecommerce_product)
  → ElementGenerator::generate(product root)
  → ItemFactory::make(product root) → ProductItem::render()
  → EcomItem::render() → Preview::generateSingleElement(product root, options)
  → Preview renders child IDs with those options
  → Preview::recGenHTML(product-title meta, options)
  → ElementGenerator::generate(product-title meta)
  → MetaFactory::make() → ProductTitleMeta::render()
  → Base/EcomMeta::render() → ProductTitleMeta::value(options)
```

`Preview::get_child_content_or_childrens()` passes the options onward when it calls `recGenHTML()` for each saved child ID. The meta's base class makes a **local** element copy and changes that copy before generating HTML:

```php
$element = $this->element;       // saved title meta block
$value   = $this->value($options); // ProductTitleMeta reads product['title']
if (null !== $value) {
    $element['properties']['contents'] = [$value];
    unset($element['properties']['dynamicContent']);
}
$html = call_user_func($props['generate_element'], $element, $options);
```

This explains why the JSON's sample title remains unchanged even after a real product title appears on the public page. It also explains why fallback content appears when a renderer has no value: `null` means “leave the sample contents,” whereas `''` means “replace them with empty text.” The same base path is used by description, price, ribbon, and variant text metas; each subclass's `value()` chooses a different key from the same options bag.

For an Instance, the callback path adds another template boundary:

```text
Preview::recGenHTML(instance, product options)
  → ElementGenerator::generate()
  → InstanceFactory::make(instance)
  → EcomInstance::render() or specialized asset_html()
  → RendersLibraryAsset::render_library_asset(reference, product options)
  → LibraryAssetService::template() → accepted asset template
  → HelperFunctions::get_html_using_preview_script(template blocks, template styles, product options)
  → Preview::recGenHTML(template root and its children, product options)
```

The Instance's four reference fields decide **which design** to load. `$options['kirki_ecommerce_product']` decides **which product data** fills that design. Those are separate inputs. An Instance's `assetVariantId: "base"` is also different from a product variant ID: the former selects a library design; the latter identifies a purchasable product combination.

## The direct ecommerce blocks in `product-details.json`

### Product item: `k-2rbh6duo`

This `kirki-ecom-item` has `type: "product"` and wraps every other node. `ItemFactory` selects `ProductItem`. Its base `EcomItem::render()` generates the wrapper and children with the current options. `ProductItem::decorate()` reads `$options['kirki_ecommerce_product']`; when it has a positive `id`, it adds `data-product-id`, JSON-encoded `data-product-variants`, and `data-selected-variant-id`. The browser's variant and quantity scripts use those attributes. If no product is supplied, the wrapper remains, but these product-specific data attributes are absent. In the canvas, the same root is simply an `EcomItem` React container; its Product settings panel chooses the content type, while the child blocks retain their own sample content.

### Product title: `k-t9uys5jj`

This `kirki-ecom-meta` has `type: "product-title"` and sample `contents` containing the water-bottle title. `MetaFactory` selects `ProductTitleMeta`. `value()` returns the product's `title` when present, so `Base/EcomMeta::render()` replaces the sample text in the generated HTML. Without `title`, `value()` returns `null` and the sample title remains. In the canvas, `EcomMeta` shows the saved `contents` unless the Builder's dynamic-content hook supplies a value; the PHP `ProductTitleMeta` is the public-page source of the replacement.

### Rating and reviews: `k-mchucm43`, `k-x3ux5h9k`, `k-dwwae5t3`

These are `rating`, `rating-average`, and `rating-count` metas. `MetaFactory` maps them to `RatingMeta`, `RatingAverageMeta`, and `RatingCountMeta`. They read `rating_average` and `review_count` from `$options['kirki_ecommerce_product']`, which `ProductResource::to_array()` fills. `RatingMeta` marks the stars up to the rounded average with `data-rating-active`, `RatingAverageMeta` replaces the sample `4.9`, and `RatingCountMeta` turns `(182 reviews)` into the real count, e.g. `(1 review)`. Without a product the sample stars and texts remain. With reviews switched off in the store settings all three render nothing. In the canvas, the `rating` meta renders its five SVG children, `rating-average` shows the picked product's average when it has one, and `rating-count` shows its sample contents.

### Product description: `k-2d3eqvjq`

`DescriptionMeta::value()` reads `$options['kirki_ecommerce_product']['description']`, which `ProductResource::to_array()` builds from the product model and strips of HTML. The base meta renderer substitutes that string for the preset's long sample paragraph. If the product key is missing, it leaves the sample paragraph. The canvas component renders the saved text or its Builder dynamic-content result. No browser script changes this text after the initial PHP render.

### Variants group: `k-f0r6d9t1`

This `kirki-ecom-items` has `type: "variants"` and contains two Instance references, one color and one list. `ItemsFactory` chooses `VariantsItems`. With no product attributes, it leaves the child design in place when there is no product, or returns an empty string when a product exists but has no attributes. With attributes, it renders its children in the group's order, one per asset (`variant-color` for `type: "color"` attributes, `variant-list` for the others). A bare Instance child is rendered once with the product, and `VariantInstance::asset_html()` puts one selector per attribute of its type inside that Instance's wrapper, in the product's order, passing each attribute as `$options['kirki_ecommerce_attribute']`. A child item wrapping an Instance is instead repeated once per attribute of its type. The group therefore can produce more than two selectors if the product has more attributes; the two saved Instances are _asset choices_, not a fixed pair of product attributes. All color selectors come before all list selectors (the group's order), even if the product orders its attributes differently. The page canvas shows the same structure: each Instance preview holds every attribute of its type.

## Instance-by-instance flow

### Product gallery: `k-pdg-b80953d54`

The Instance references `templates/product-gallery/base.json` and uses the base `EcomInstance`. Inside the accepted template, `kirki-ecom-items type="gallery"` contains a `product-images` group with one `kirki-ecom-item type="product-image"` sample, plus a `gallery-main-product-image` meta and previous/next image actions. `GalleryItems::decorate()` gets an initial image index from `ProductImageItem::selected_index()` and sets `data-ecom-active-image`.

`ProductImageItem::images()` merges the product's media with each variant's media and removes duplicates by media ID. The **first** `product-image` item repeats itself once for each resulting image; each copy receives `ecom_product_image` in the options. Its `decorate()` sets the thumbnail `src` and `alt`, `data-ecom-media-id`, `data-ecom-image-url`, `aria-pressed`, `role="button"`, and `tabindex="0"`. `GalleryMainImageMeta::render()` uses that same images helper and selected index to set the main `<img>` `src`, `alt`, and `data-ecom-main-image`. If no product images exist, the sample images in the template remain.

On the public page, `src/preview/scripts/ProductDetails/gallery.js` handles thumbnail clicks, Enter/Space, and previous/next action clicks. `showImage()` changes the main image and selected-thumbnail state. On `DOMContentLoaded` it shows `data-ecom-active-image`; on a variant-change event it finds that variant's media or falls back to the first thumbnail. In the page canvas, the gallery is an Instance preview. In Library Edit, its internal `EcomItems`, `EcomItem`, `EcomMeta`, and `EcomAction` React components display the editable sample structure; their public image repetition is done by PHP.

### Product ribbon: `k-tgcpybyq`

The ID is deliberately `product-ribon`, including the missing second `b`; the catalog path is `templates/product-ribon/base.json`. `InstanceFactory` selects `ProductRibbonInstance`. With a product, it checks **all** variants using `has_stock()`: tracked inventory counts when at least one unit is available or backorders are allowed; untracked inventory counts when `in_stock` is set. If no variant has stock, the out-of-stock state is active. Otherwise the default state is active when the product has a nonempty `ribbon`; if the product has stock but no ribbon, the Instance returns an empty string.

The renderer calls `render_states()` for `default` and `out-of-stock`. The default child is `kirki-ecom-meta type="ribbon"`; `RibbonMeta::value()` fills its text from `$product['ribbon']`, and `render()` appends a sanitized `ribbon_color` as inline `background-color`. The out-of-stock child is ordinary static text, "Out of Stock". Each rendered copy is marked `data-ecom-state="product-ribon"` and the inactive one gets `data-element_hide="true"`. This decision is made on the server; the current ProductDetails preview scripts do not switch the ribbon when a customer changes the selected variant. The page canvas shows the accepted asset preview, and Library Edit shows its default and out-of-stock designs.

### Product price: `k-rpl2a7ug`

The Instance references `templates/product-price/base.json`. `ProductPriceInstance` reads the product and decides which whole state is visible: `sale` when `SalePriceMeta::sale_price($product)` is nonempty, otherwise `regular`. It renders **both** states with `render_states()`, marks them `data-ecom-state="product-price"` with `data-ecom-state-value`, and hides the inactive copy.

The regular state has a `regular-price` meta. The sale state has `sale-price`, another `regular-price`, ordinary `SAVE` text, and `discount-amount` meta. `RegularPriceMeta` reads formatted `display_price`; `SalePriceMeta` reads formatted `display_sale_price`. `DiscountAmountMeta` calls those same helpers, strips non-numeric characters, computes `round(($regular - $sale) / $regular * 100)`, and returns a percent string; it returns empty text when the prices do not support a valid discount. The prebuilt's sibling "Incl. VAT" text is outside this asset and stays static. The page canvas shows the Instance preview; Library Edit exposes both state designs. The current `variants.js` event does not recalculate product price when a variant changes: these values come from the product-level fields at PHP render time.

### Color and list selectors: `k-s43r5mbm`, `k-1cd3px8m`

These reference `templates/variant-color/base.json` and `templates/variant-list/base.json`. `InstanceFactory` uses the base `EcomInstance`, while `VariantInstance` supplies each product attribute of the Instance's type. Their accepted templates have a `states` root and an outer `kirki-ecom-item type="variant"`. `VariantItem` receives `kirki_ecommerce_attribute` and passes its `currentVariantLabel` and `hideUnavailable` settings down in `kirki_ecommerce_variant_settings`; it adds `data-attribute-id` to the selector. Without an attribute option, a standalone selector tries to choose a matching product attribute by type and position.

**Gap between selectors of one type.** In the canvas an Instance is previewed on its own, with no attribute, so `VariantInstance::asset_html()` puts one copy of the template per matching attribute (e.g. Size and Material) inside the **same** Instance wrapper. The group's gap only separates the group's children (the color Instance and the list Instance). That is why the Instance wrappers are `display:flex; flex-direction:column; row-gap:24px` (`28px` on mobile, matching the group), and not `display:block`. The frontend renders the same way (`VariantsItems` renders a bare Instance once), so the Instance's gap spaces selectors of one type and the group's gap spaces the color Instance from the list Instance, in the canvas and on the page alike. Set this spacing on the Instance, not in the variant templates. A gap inside a template only spaces the parts of one copy.

Inside each selector, a `variant-group` has three `kirki-ecom-item` samples of the same type, marked by `properties.settings.state: active/default/disabled`. `VariantValueItem` lets only the first sample drive the product-value loop. It locates the three sibling samples, records their rendered class names in `data-variant-classes-*`, and iterates the actual attribute `values`. For each value, it tests whether any containing product variant is purchasable. If `hideUnavailable` is true and the value fails that test, the value is skipped. Otherwise, **unavailable chooses disabled**, **available and selected chooses active**, and **available and unselected chooses default**. The selected value is the attribute's `selected_value_id`, falling back to the first value.

The chosen sample supplies the button and child design. The real value goes into `$options['ecom_variant_value']`; `VariantValueMeta` reads that option and replaces the sample child text. The sample's `variantName` setting decides whether that inner text exists. The optional heading uses `VariantNameMeta` for the attribute name plus `:` and `VariantValueMeta` with `type="variant-selected-value"` for the selected value. `currentVariantLabel` decides whether those heading metas exist. `VariantColorItem` adds the real value's sanitized hexadecimal color as inline `background-color`; `VariantListItem` adds no inline style. `VariantValueItem::decorate()` adds the value ID, accessibility name, `aria-pressed`, and `data-variant-state` to each button. Here `disabled` is an unavailable **visual state**: the button is not given HTML `disabled`, so it can still be selected.

For a concrete value such as `['id' => 21, 'value' => 'Standard']`, the important lines in `VariantValueItem::render()` can be read as this handoff:

```php
$state = $unavailable ? 'disabled' : ($is_selected ? 'active' : 'default');
$sample = $samples[$state] ?? $this->element;
$options_for_value[static::VALUE] = $value; // static::VALUE = 'ecom_variant_value'
$options_for_value['kirki_ecommerce_variant_name']
    = (bool) ($sample['properties']['settings']['variantName'] ?? false);
$props['options'] = $options_for_value;
$html .= (new static($sample))->render($props);
```

Kirki then generates that sample button's child IDs with the same `$props['options']`. The child `variant-value` meta reaches `VariantValueMeta::render()`: it returns `''` when `kirki_ecommerce_variant_name` is false. Otherwise its `value()` reads `$options['ecom_variant_value']['value']`, returns `Standard`, and `Base/EcomMeta::render()` substitutes that for the child's sample `contents`. The heading's `variant-selected-value` meta takes the **other branch** in the same `value()` method: it reads `kirki_ecommerce_attribute`, calls `VariantItem::selected_value()`, and returns the selected value's text. This is why option text and heading text can be controlled independently.

On a public-page click, `src/preview/scripts/ProductDetails/variants.js` changes the old and new buttons' sample classes, `aria-pressed`, and the selected-value heading. It collects selected value IDs across selectors, finds the product variant whose `attribute_values` match, writes `data-selected-variant-id` on the product, and emits `VARIANT_CHANGE`. `addToCart.js`, `gallery.js`, and `quantityStepper.js` respond to that event. Color's active indicator is a `box-shadow`; list's is a border. In the current presets, an unavailable selected list option receives both disabled and active classes, whose border/opacity declarations can conflict. This is a current styling limitation, not a separate product-data rule.

The canvas path is different: the three saved option samples appear as authored in Library Edit. `VariantSettings.js` stores `currentVariantLabel` and `hideUnavailable` on the outer variant; `VariantItemSettings.js` stores each sample's `state` and `variantName`. `EcomItem/index.js` conditionally returns `null` for the disabled sample when `hideUnavailable` is on. `EcomMeta/index.js` conditionally returns `null` for the option's inner value text or the outer heading metas. This does **not** perform a stock calculation in React; PHP performs that calculation for real values on the public page. The secondary color/list variants have no heading nodes, so the heading toggle has no visible target there.

The setting components obtain the selected block ID with `kirki.getSelectedElementId()`, read it through `kirki.getCanvasElement()`, and merge the changed field back into `properties.settings` with `kirki.updateElementProperties()`. For example, turning off **Variant name** stores `variantName: false` on that option sample; the canvas meta returns `null`, and the public PHP meta returns `''` for options rendered from that sample. Turning on **Hide when unavailable** stores `hideUnavailable: true` on the outer variant; the canvas hides the disabled _sample_, while the public PHP value loop skips every actual unavailable value. Neither toggle removes saved blocks.

### Quantity stepper: `k-vxk11mas`

The Instance references `templates/quantity-stepper/base.json`. `QuantityStepperInstance` renders its `default` and `information` states, initially showing default. Both contain `quantity-subtract`, `quantity-input`, and `quantity-add` actions. Their action types are recognized by `ActionFactory`, but currently use base `EcomAction`: it generates the editable button/span and adds `kirki-ecom-action="quantity-subtract|quantity-input|quantity-add"`. The numeric `1` is ordinary text with `data-ecom-quantity-value`; it is not calculated by a PHP quantity meta. The information state additionally contains `quantity-info` meta with an icon and ordinary text marked `data-ecom-stock-count`. `QuantityInfoMeta` currently has no `value()` override, so the sample message remains until JavaScript updates that marked text.

The two rendered copies share `data-ecom-instance-id` and start with `data-quantity="1"` and the selected variant ID. `quantityStepper.js` finds both copies by that instance ID. On a button click it reads the variant from the product's `data-product-variants`, clamps the requested quantity to at least one and, when inventory is tracked, to available stock; it writes the quantity into both copies. If requested quantity exceeds stock, it formats "Only N pc(s) available" through `wp.i18n` and shows the information copy, hiding default. A variant-change event updates both copies and their cursors. The cursor is set to `not-allowed` at the lower or upper limit; this visual cue does not change the click handler itself. In the page canvas this is an Instance preview, and Library Edit exposes the editable actions and message layout.

### Add to cart: `k-nen3l00q`

The Instance references `templates/add-to-cart/base.json`; `InstanceFactory` selects `AddToCartInstance`. It uses `selected_variant_status` (or product availability as fallback) to show `in-stock` for `in_stock` or `low_stock`, otherwise `out-of-stock`. It renders both accepted-template states, sets `data-ecom-state="add-to-cart"`, `data-ecom-state-value`, and `data-selected-variant-id`, and hides the inactive one. The in-stock child is an `add-to-cart` ecommerce action with ordinary "Add to cart" text; the out-of-stock child is an `out-of-stock` action with ordinary "Stock out" text. `ActionFactory` selects `AddToCartAction` for the first action. Because this child has no nested `assetId`, it takes the ordinary base-action path and receives `kirki-ecom-action="add-to-cart"`. The out-of-stock action uses the base action renderer. The asset also defines a `view-cart` state, but this Instance renderer asks `render_states()` for only in-stock and out-of-stock, so that third state is not initially rendered by this path.

When the selected variant changes, `addToCart.js` switches the two already-rendered copies based on the variant's availability and updates their selected-variant IDs. That script controls **display state**, not a cart network request; no add-to-cart click request is implemented in the ProductDetails preview scripts traced here. The page canvas shows the Instance preview; Library Edit shows the accepted asset's editable state children.

### Add to wishlist: `k-zca2b5t6`

The Instance references `templates/add-to-wishlist/base.json` and uses base `EcomInstance`, not a specialized Instance renderer. Its `states` root has `add-to-wishlist`, `remove-from-wishlist`, and `loading` children. With no `assetState` option, Kirki's `states_element()` falls back to the first child, `add-to-wishlist`. That child is a `kirki-ecom-action type="add-to-wishlist"`; `AddToWishlistAction` uses base action markup and supplies a translated `aria-label` if the design did not set one. Its SVG and "Add to wishlist" text are ordinary children. The remove and loading children are designs inside the accepted template, not product fields filled by `ProductCollection` in this prebuilt.

The current ProductDetails preview script index imports add-to-cart display, quantity, variants, and gallery scripts; it does **not** import a wishlist state switch or request handler. Thus this code path renders the initial wishlist action, but this guide does not claim a working wishlist mutation from these files alone. The page canvas shows the Instance preview, and Library Edit exposes its three editable states.

## One click, followed across files

Suppose the page initially selects Size **Large**, and the customer clicks **Standard**. `ProductCollection::selector_attributes()` supplied the initial selected Size value. `VariantValueItem` rendered the real Standard button with its value ID, classes, and `aria-pressed="false"`, and rendered Large with `aria-pressed="true"`. The product root carries the JSON list of variants.

1. `variants.js` receives the click on `button[data-variant-value-id]` and finds its nearest `[data-attribute-id]` selector.
2. It finds the currently pressed button, restores that button's default or disabled classes, and marks it unpressed. It applies active classes to Standard; if Standard is unavailable it keeps disabled classes too. It marks Standard pressed and writes "Standard" into the already-rendered `variant-selected-value` heading.
3. It reads the pressed value ID from every selector in the same `variants` group. It finds the variant whose `attribute_values` contain exactly that set of IDs, or produces `null` when no combination matches. It writes the matched ID to `product.dataset.selectedVariantId` and emits `PRODUCT_DETAILS_EVENTS.VARIANT_CHANGE` with that variant in `detail`.
4. `addToCart.js` switches its two state copies; `gallery.js` selects the matching variant image; `quantityStepper.js` clamps or displays the quantity and updates cursor state. The ribbon and product-price Instances do not subscribe to this event in the current scripts.

There is no new PHP render in steps 1–4. PHP populated the initial HTML, option data attributes, and both renderable states earlier; JavaScript changes that existing DOM.

## Ratings & reviews

The last child of the product item is the `reviews-section` prebuilt (`assets/prebuilts/product/reviews/elements/`),
copied in with its own block ids. It sits inside the product item, so every part reads the page's product
(`kirki_ecommerce_product`):

```text
ordinary div: Ratings & reviews (tag section)
├─ ordinary div: Header
│  ├─ ordinary text: "Ratings & reviews" (h2)
│  └─ submit-review action: action-state write / login / blocked (blocked holds a review-notice meta);
│     settings.popup review-form-popup
├─ ordinary div: Open order notice (condition has_open_order): icon, text, review-order-link action (tag a)
│  with a review-order meta
├─ ordinary div: Rating summary
│  ├─ ordinary div: Score: rating-average meta, rating meta (5 SVG stars), rating-count meta
│  └─ filter-rating wrapper (key review_rating) → filter-rating items → filter-rating-item instance
├─ ordinary div: Review toolbar
│  ├─ filter-list wrapper (key review_filter: All, Verified, 5 stars, Critical) → filter-list-item instance
│  └─ sort wrapper (key review_sort) → sort-item instance
├─ collection kirki_ecommerce_reviews (inherit, 5 per page, load more)
│  └─ item: author, verified badge (condition is_verified), pending badge (condition is_pending), date,
│     rating meta, title, text,
│     row with edit-review (settings.popup review-form-popup; its inline variant shows in place of the review)
│     and delete-review (opens the delete-review popup) actions (condition is_mine),
│     store reply (condition has_reply); Kirki text bound to the review fields
└─ (no review form: write opens the review-form-popup global asset; edit shows its inline variant in the item)
```

The three filter wrappers link the collection by `collectionFilter.collectionId`. How each part works: the
"Reviews" and "Forms" sections of `ecommerce-module.md`.

## Code navigation and extension rules

| If you need to change…                                  | Start at…                                                                                     | Why                                                                                                                           |
| ------------------------------------------------------- | --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Which blocks/Instances Product Details inserts          | `assets/prebuilts/product/listing/elements/product-details.json`                              | It is the saved page block tree, including Instance references.                                                               |
| An asset's editable design or state samples             | `assets/presets/templates/<asset>/base.json`                                                  | Accepted templates provide the HTML structure and style classes. Sync and apply provider updates to existing accepted assets. |
| Which product fields and selected IDs renderers receive | `core/Resource/ProductResource.php::to_array()`                                               | It constructs the shared `kirki_ecommerce_product` array.                                                                     |
| PHP dispatch by element kind/type                       | `core/ElementGenerator.php`, then `Renderers/{Item,Items,Meta,Actions,Instance}/*Factory.php` | Factories select the actual renderer.                                                                                         |
| Repeated gallery thumbnails or variant values           | `Renderers/Item/ProductImageItem.php` or `VariantValueItem.php`                               | The first sample performs repetition; sample siblings supply state designs or are omitted.                                    |
| Text replacement                                        | `Renderers/Meta/Base/EcomMeta.php` and the specific meta class                                | `value($options)` determines whether placeholder `contents` are replaced.                                                     |
| Page-canvas appearance of editable nodes                | `src/Elements/EcomItem`, `EcomItems`, `EcomMeta`, `EcomAction`                                | React renders page/Library Edit blocks; Instance previews use the accepted-template preview endpoint.                         |
| Public click behavior                                   | `src/preview/scripts/ProductDetails/`                                                         | Browser scripts update DOM state and dispatch/listen for `VARIANT_CHANGE`.                                                    |

Keep public data filling in renderers driven by `$options`, rather than rewriting specific block IDs from this prebuilt. Keep preset design in accepted templates and static page copy in the prebuilt. This lets a developer change the layout without breaking the product-data path and lets the same assets work in other pages.
