<?php

/** Number of products of a filter option. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/**
 * Options without a count (stock, sort) render an empty text. In a rating breakdown row set to percentage
 * (ecom_rating_option, RatingOptionItem) it shows the option's percent, e.g. "40%"; without an option (Library
 * Edit, the library preview) the designed text with "%".
 */
class FilterCountMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $option = $options['ecom_filter_option'] ?? null;
        if ('percentage' === ($options['ecom_rating_option']['count_format'] ?? '')) {
            return is_array($option) ? (int) ($option['percent'] ?? 0) . '%' : $this->designed_percent();
        }

        if (!is_array($option)) {
            return null;
        }

        return isset($option['count']) ? (string) (int) $option['count'] : '';
    }

    /** The designed text with "%" ("12" becomes "12%"), null for no designed text. */
    protected function designed_percent(): ?string
    {
        $text = implode('', array_filter((array) ($this->element['properties']['contents'] ?? []), 'is_string'));

        return '' === $text ? null : rtrim($text, '%') . '%';
    }
}
