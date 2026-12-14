<?php

/** Shared markup of the buttons that open global assets (add to cart, wishlist, quick view). */

namespace Kirki\EcommerceElements\Renderers\Traits;

use Kirki\EcommerceElements\GlobalAssets\GlobalAssetRegistry;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The button's settings name the global assets it opens. For each one, the button gets a
 * data-ecom-<key> attribute and the asset is registered, so the page footer has it
 * (GlobalAssetRenderer). The preview scripts read the attributes:
 *
 *   data-ecom-success="floating-cart"   data-product-id="3"   data-variant-id="5"
 */
trait OpensGlobalAssets
{
    /**
     * @param string[] $keys Setting keys holding asset ids, e.g. ['success', 'fail'] or ['overlay'].
     */
    protected function add_global_assets(WP_HTML_Tag_Processor $tags, array $keys)
    {
        $settings = $this->element['properties']['settings'] ?? [];

        foreach ($keys as $key) {
            $asset_id = (string) ($settings[$key] ?? '');
            if (!GlobalAssetRegistry::has($asset_id)) {
                continue;
            }

            GlobalAssetRegistry::use($asset_id);
            $tags->set_attribute('data-ecom-' . $key, $asset_id);
        }
    }

    /** The product the button is about (from the product collection item) and the variant it adds. */
    protected function add_product_attributes(WP_HTML_Tag_Processor $tags, array $options)
    {
        $product = $options['kirki_ecommerce_product'] ?? [];

        if (!empty($product['id'])) {
            $tags->set_attribute('data-product-id', (string) $product['id']);
        }

        if (!empty($product['default_variant_id'])) {
            $tags->set_attribute('data-variant-id', (string) $product['default_variant_id']);
        }
    }
}
