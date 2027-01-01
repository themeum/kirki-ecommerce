<?php

/** Number of products in the logged-in visitor's wishlist. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** Reads kirki_ecommerce_wishlist (WishlistResource::current()). */
class WishlistCountMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        if (!isset($options['kirki_ecommerce_wishlist'])) {
            return null;
        }

        return (string) count($options['kirki_ecommerce_wishlist']);
    }
}
