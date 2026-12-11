<?php

/** Add-to-cart action: kirki-ecom-action with type "add-to-cart". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\EcommerceElements\Renderers\Traits\OpensGlobalAssets;
use Kirki\EcommerceElements\Renderers\Traits\RendersLibraryAsset;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Pointing to a library asset (properties: library, sourceId, assetId, assetVariantId), it renders
 * that asset's accepted template, with the parent's `state` (in-stock, out-of-stock, ...) passed on.
 * Otherwise it is the add-to-cart button itself (EcomAction). Its settings (AddToCartCustomSettings)
 * name the global assets to open: settings.success and settings.fail, e.g. 'floating-cart'.
 * The button carries them as data-ecom-success / data-ecom-fail, plus the product and the variant
 * to add (OpensGlobalAssets). addToCart.js does the rest.
 */
class AddToCartAction extends EcomAction
{
    use OpensGlobalAssets;
    use RendersLibraryAsset;

    public function render(array $props): string
    {
        $reference = $this->element['properties'] ?? [];

        if (empty($reference['assetId'])) {
            return parent::render($props);
        }

        $parent_id    = $this->element['parentId'] ?? '';
        $parent_state = $props['elements'][$parent_id]['properties']['state'] ?? '';
        $options      = $props['options'] ?? [];

        if (is_string($parent_state) && '' !== $parent_state) {
            $options['state'] = $parent_state;
        }

        return $this->render_library_asset($reference, $options);
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $this->add_global_assets($tags, ['success', 'fail']);
        $this->add_product_attributes($tags, $options);
    }
}
