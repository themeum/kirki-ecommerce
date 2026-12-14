<?php

/** Product category title renderer. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class CategoryTitleMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        // Inside a product item the collection item is the product: show its category, not its title.
        $in_product = 'kirki_ecommerce_product' === ($options['itemType'] ?? '');
        if ($in_product && empty($options['kirki_ecommerce_category']) && empty($options['ecom_filter_option'])) {
            return (string) ($this->product($options)['category_title'] ?? '');
        }

        // 1. Category item from the current render context (filter item, collection item, or term).
        $category = static::resolve_item($options, 'kirki_ecommerce_category', 'ecom_filter_option');
        $name     = static::get_name_from($category);
        if (null !== $name) {
            return $name;
        }

        // 2. Product's category (when inside a product card / item).
        $product = $this->product($options);
        if (!empty($product['category_title'])) {
            return (string) $product['category_title'];
        }
        $first_cat = !empty($product['categories']) ? reset($product['categories']) : null;
        $name      = static::get_name_from($first_cat);
        if (null !== $name) {
            return $name;
        }

        // 3. Fallback: query WP post taxonomy when a WP_Post is in context.
        $post = $options['post'] ?? null;
        if (!$post instanceof \WP_Post) {
            return null;
        }

        foreach (['kirki_ecommerce_category', 'product_cat'] as $taxonomy) {
            $terms = get_the_terms($post->ID, $taxonomy);
            if (!empty($terms) && !is_wp_error($terms)) {
                return reset($terms)->name ?? null;
            }
        }

        $cats = get_the_category($post->ID);

        return !empty($cats) ? (reset($cats)->name ?? null) : null;
    }
}
