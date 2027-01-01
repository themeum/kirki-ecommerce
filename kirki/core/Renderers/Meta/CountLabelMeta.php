<?php

/** The word after a count: "star" / "stars", "review" / "reviews". kirki-ecom-meta type "count-label". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/**
 * Reads the count first, then renders the singular or the plural (translated, _n()):
 * - in a rating filter row (ecom_filter_option): the row's star value, "1 star", "4 stars";
 * - else the product's review_count, "Based on 1 review".
 * Without a count (Edit Component, Library cards) the designed text stays: the plural by default.
 */
class CountLabelMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $option = $options['ecom_filter_option'] ?? null;
        if (is_array($option) && isset($option['id'])) {
            return _n('star', 'stars', (int) $option['id'], 'kirki-ecommerce');
        }

        $product = $this->product($options);
        if (isset($product['review_count'])) {
            return _n('review', 'reviews', (int) $product['review_count'], 'kirki-ecommerce');
        }

        return null;
    }
}
