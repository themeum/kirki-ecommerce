<?php

/** Product link action: kirki-ecom-action with type "product-link". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\Ecommerce\App\Supports\Url;
use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Used with tag a inside a product item. Sets href to the product page from the product's slug
 * (the product collection item). The product card wraps its image and its title with it, like the
 * kirki-ecommerce card. Keep buttons (add to cart, wishlist, quick view) outside it: a button
 * inside a link is invalid HTML.
 */
class ProductLinkAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $slug = (string) ($options['kirki_ecommerce_product']['slug'] ?? '');
        if ('' === $slug || !class_exists(Url::class)) {
            return;
        }

        $tags->set_attribute('href', esc_url(Url::get_product_url($slug)));
    }
}
