<?php

/** Product gallery: kirki-ecom-items with type "gallery". */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Item\ProductImageItem;
use Kirki\EcommerceElements\Renderers\Items\Base\EcomItems;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/** The data attributes here are read by scripts/ProductDetails/gallery.js. */
class GalleryItems extends EcomItems
{
    public function render(array $props): string
    {
        $settings = $this->element['properties']['settings'] ?? [];

        $props['options']['kirki_ecommerce_gallery'] = is_array($settings) ? $settings : [];

        return parent::render($props);
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $settings = $this->element['properties']['settings'] ?? [];
        if (!empty($settings['hideArrowsAtEnds'])) {
            $tags->set_attribute('data-ecom-hide-arrows-ends', 'true');
        }

        $product = $options['kirki_ecommerce_product'] ?? null;
        $images  = is_array($product) ? ProductImageItem::images($product) : [];
        if ($images) {
            $tags->set_attribute('data-ecom-active-image', (string) ProductImageItem::selected_index($product, $images));

            $tags->set_attribute('data-ecom-image-count', (string) count($images));
        }
    }
}
