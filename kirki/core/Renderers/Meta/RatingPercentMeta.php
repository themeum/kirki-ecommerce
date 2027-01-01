<?php

/** Share of a rating among a product's reviews: kirki-ecom-meta type "rating-percent". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** Inside a rating filter option (FilterRatingItems), e.g. "40%". The designed text elsewhere. */
class RatingPercentMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $option = $options['ecom_filter_option'] ?? null;

        return is_array($option) && isset($option['percent']) ? (int) $option['percent'] . '%' : null;
    }
}
