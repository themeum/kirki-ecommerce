<?php

/** Title of a filter or sort option (attribute value, stock, sort method). */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class FilterTitleMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $option = static::resolve_item($options, 'ecom_filter_option');

        return static::get_name_from($option);
    }
}
