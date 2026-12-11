<?php

/** Number of products of a filter option. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** Options without a count (stock, sort) render an empty text. */
class FilterCountMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $option = $options['ecom_filter_option'] ?? null;
        if (!is_array($option)) {
            return null;
        }

        return isset($option['count']) ? (string) (int) $option['count'] : '';
    }
}
