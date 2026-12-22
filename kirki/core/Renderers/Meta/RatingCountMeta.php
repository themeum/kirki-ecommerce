<?php

/** Number of a product's approved reviews: kirki-ecom-meta type "rating-count". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** e.g. "(12 reviews)". The designed text without a product (canvas). */
class RatingCountMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $product = $this->product($options);
        if (!isset($product['review_count'])) {
            return null;
        }

        $count = (int) $product['review_count'];

        /* translators: %s: number of reviews */
        return sprintf(_n('(%s review)', '(%s reviews)', $count, 'kirki-ecommerce'), number_format_i18n($count));
    }
}
