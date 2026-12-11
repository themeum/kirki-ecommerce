<?php

/** Product gallery thumbnail: kirki-ecom-item with type "product-image". */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Without a product, or a product without images, the item renders as designed.
 *
 * With kirki_ecommerce_product, the first product image item is the design of a thumbnail: it
 * renders once per product image (the product's media, then its variants' media), and the sample
 * items after it are left out. scripts/ProductDetails/gallery.js reads data-ecom-media-id and
 * data-ecom-image-url to show the image in the main image (GalleryMainImageMeta).
 */
class ProductImageItem extends EcomItem
{
    /** Render option: the image of the thumbnail being rendered, with its index and whether it is selected. */
    protected const IMAGE = 'ecom_product_image';

    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $product = $options['kirki_ecommerce_product'] ?? null;
        if (!is_array($product) || isset($options[static::IMAGE])) {
            return parent::render($props);
        }

        $images = static::images($product);
        if (!$images) {
            return parent::render($props);
        }

        if (!$this->is_first_of_type($props)) {
            return '';
        }

        $selected = static::selected_index($product, $images);
        $html     = '';
        foreach ($images as $index => $image) {
            $props['options']                = $options;
            $props['options'][static::IMAGE] = [
                'image'    => $image,
                'index'    => $index,
                'selected' => $index === $selected,
            ];
            $html .= parent::render($props);
        }

        return $html;
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        if (empty($options[static::IMAGE])) {
            return;
        }

        $image = $options[static::IMAGE]['image'];
        $index = $options[static::IMAGE]['index'];
        $tags->set_attribute('role', 'button');
        $tags->set_attribute('tabindex', '0');
        /* translators: %d: position of the image in the product gallery. */
        $tags->set_attribute('aria-label', sprintf(__('Show product image %d', 'kirki-ecommerce'), $index + 1));
        $tags->set_attribute('aria-pressed', $options[static::IMAGE]['selected'] ? 'true' : 'false');
        $tags->set_attribute('data-ecom-media-id', (string) $image['id']);
        $tags->set_attribute('data-ecom-image-url', esc_url_raw((string) $image['url']));

        if ($tags->next_tag('img')) {
            // Kirki's image can print src twice; removing it drops every copy.
            $tags->remove_attribute('src');
            $tags->set_attribute('src', esc_url_raw((string) ($image['thumb'] ?? $image['url'])));
            $tags->set_attribute('alt', static::alt($image, $options['kirki_ecommerce_product']));
        }
    }

    /**
     * The product's images, then its variants' images, each image once.
     *
     * @return array[] Each with id, url, and optional thumb and alt.
     */
    public static function images(array $product): array
    {
        $media = $product['media'] ?? [];
        foreach ($product['variants'] ?? [] as $variant) {
            $media[] = $variant['media'] ?? null;
        }

        $images = [];
        foreach ($media as $image) {
            if (!empty($image['id']) && !empty($image['url']) && !isset($images[(int) $image['id']])) {
                $images[(int) $image['id']] = $image;
            }
        }

        return array_values($images);
    }

    /** Index of the selected variant's image in $images, 0 when it has none. */
    public static function selected_index(array $product, array $images): int
    {
        $media_id = 0;
        foreach ($product['variants'] ?? [] as $variant) {
            if ((int) ($variant['id'] ?? 0) === (int) ($product['selected_variant_id'] ?? 0)) {
                $media_id = (int) ($variant['media']['id'] ?? 0);
                break;
            }
        }

        foreach ($images as $index => $image) {
            if ((int) $image['id'] === $media_id) {
                return $index;
            }
        }

        return 0;
    }

    /** The image's alt text, or the product title when it has none. */
    public static function alt(array $image, array $product): string
    {
        return !empty($image['alt']) ? (string) $image['alt'] : (string) ($product['title'] ?? '');
    }
}
