<?php

/** Wishlist actions: kirki-ecom-action with type "add-to-wishlist" or "remove-from-wishlist". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\EcommerceElements\Renderers\Traits\OpensGlobalAssets;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The add-to-wishlist asset has the states add-to-wishlist, remove-from-wishlist and loading.
 * AddToWishlistInstance picks remove-from-wishlist when the product is already in the wishlist.
 *
 * The button's settings (AddToWishlistSettings) name the global assets to open: settings.success
 * (toast, banner or mini wishlist) and settings.fail (toast, banner or the login prompt). They are
 * printed as data-ecom-success / data-ecom-fail with data-product-id and data-variant-id
 * (OpensGlobalAssets). The wishlist works with variants: POST /account/wishlist {variant_id}
 * and DELETE /account/wishlist/{variant_id}, for logged-in shoppers only.
 */
class AddToWishlistAction extends EcomAction
{
    use OpensGlobalAssets;

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        if (!$tags->get_attribute('aria-label')) {
            $label = 'remove-from-wishlist' === $this->type ? __('Remove from wishlist', 'kirki-ecommerce') : __('Add to wishlist', 'kirki-ecommerce');
            $tags->set_attribute('aria-label', $label);
        }

        $this->add_global_assets($tags, ['success', 'fail']);
        $this->add_product_attributes($tags, $options);
    }
}
