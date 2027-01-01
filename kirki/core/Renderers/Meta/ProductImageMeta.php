<?php

/** Product image (kirki-ecom-meta type product-image, tag img). */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Sets src and alt of the image. A cart line's own image (its variant's, else its product's)
 * wins over the product image. Without an image the designed placeholder stays.
 */
class ProductImageMeta extends EcomMeta
{
    public function render(array $props): string
    {
        $html    = parent::render($props);
        $options = $props['options'] ?? [];

        $url = $this->image_url($options);
        if ('' === $url) {
            return $html;
        }

        $tags = new WP_HTML_Tag_Processor($html);
        if (!$tags->next_tag()) {
            return $html;
        }

        $tags->set_attribute('src', esc_url($url));
        $tags->set_attribute('alt', (string) ($this->product($options)['title'] ?? ''));

        return $tags->get_updated_html();
    }

    /** An image has no text. */
    protected function value(array $options): ?string
    {
        return null;
    }

    protected function image_url(array $options): string
    {
        $product      = $this->product($options);
        $line_product = $options['kirki_ecommerce_cart_item']['product'] ?? [];
        $line_media   = $line_product['media'] ?? null;

        $is_line_product = empty($product['id']) || (int) ($line_product['id'] ?? 0) === (int) $product['id'];
        if ($is_line_product && is_array($line_media) && !empty($line_media['url'])) {
            return (string) $line_media['url'];
        }

        return (string) ($product['image'] ?? '');
    }
}
