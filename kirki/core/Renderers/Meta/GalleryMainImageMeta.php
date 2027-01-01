<?php

/** Product gallery main image: kirki-ecom-meta with type "gallery-main-product-image". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Item\ProductImageItem;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Shows the selected variant's image (or the product's first image) in the first image inside,
 * marked data-ecom-main-image for scripts/ProductDetails/gallery.js to swap on thumbnail clicks.
 * Without product images the designed image stays.
 */
class GalleryMainImageMeta extends EcomMeta
{
    public function render(array $props): string
    {
        $html    = parent::render($props);
        $product = $this->product($props['options'] ?? []);
        $images  = $product ? ProductImageItem::images($product) : [];
        if (!$images) {
            return $html;
        }

        $tags = new WP_HTML_Tag_Processor($html);
        if (!$tags->next_tag('img')) {
            return $html;
        }

        $image = $images[ProductImageItem::selected_index($product, $images)];
        // Kirki's image can print src twice; removing it drops every copy.
        $tags->remove_attribute('src');
        $tags->set_attribute('src', esc_url_raw((string) $image['url']));
        $tags->set_attribute('alt', ProductImageItem::alt($image, $product));
        $tags->set_attribute('data-ecom-main-image', true);

        return $tags->get_updated_html();
    }
}
