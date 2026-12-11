<?php

/** The gallery's thumbnail strip: kirki-ecom-items with type "product-images". */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\EcomItems;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * A Strip type of 'none' leaves the gallery with just its main image. The strip still renders,
 * hidden, because each thumbnail inside it carries its own image url (ProductImageItem) and
 * scripts/ProductDetails/gallery.js reads them from there to move the main image along.
 */
class ProductImagesItems extends EcomItems
{
    protected const NONE = 'none';

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $settings = $options['kirki_ecommerce_gallery'] ?? [];

        if (static::NONE === ($settings['stripType'] ?? '')) {
            $tags->set_attribute('data-element_hide', 'true');
        }
    }
}
