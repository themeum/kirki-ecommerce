<?php

/** The input of a filter or sort option (checkbox or radio). */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Inside a filter item asset (rendered by FilterItems) the input gets
 * name="<filter key>" value="<option id>", checked when the option is picked
 * (?filter[category]=1,2). Sort and other single-choice options (FilterItems::context() single) are radios; their
 * name also has the filter type, so the two review filters of one key are not one radio group. Color swatches are painted by
 * Item\ColorItem, not here. Ecommerce/src/preview/scripts/filter/filter.js
 * applies the picked ones to the product collection.
 *
 * Older filters built as collections have no ecom_filter_option; they keep the collection
 * type as the name.
 */
class FilterAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $filter = $options['ecom_filter'] ?? [];
        $option = $options['ecom_filter_option'] ?? null;

        // Kirki renders a plain <input>; its type comes from here.
        $tags->set_attribute('type', !empty($filter['single']) || 'sort' === ($filter['type'] ?? '') ? 'radio' : 'checkbox');

        // New-style filter items: each item carries an explicit ecom_filter_option.
        if (is_array($option) || is_object($option)) {
            $opt_id = static::get_id_from($option);

            $tags->set_attribute('name', ($filter['key'] ?? '') . (!empty($filter['single']) ? '-' . $filter['type'] : ''));
            $tags->set_attribute('value', $opt_id);
            $tags->set_attribute('checked', in_array($opt_id, $filter['selected'] ?? [], true));
            $tags->set_attribute('disabled', 'disabled' === ($options['assetState'] ?? ''));
            return;
        }

        // Legacy collection-based filters: resolve the item from the collection context.
        $collection_type = $options['relation_type'] ?? '';
        $item_type       = $options['itemType'] ?? '';
        $item            = !empty($item_type) ? ($options[$item_type] ?? null) : ($options['post'] ?? $options['term'] ?? null);
        $item_id         = static::get_id_from($item);

        if ('' === $collection_type || '' === $item_id) {
            return;
        }

        $url_key  = preg_replace('/^kirki_/', '', $collection_type);
        $selected = $_GET['filter'][$url_key] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        $selected = is_string($selected) ? explode(',', sanitize_text_field(wp_unslash($selected))) : [];

        $tags->set_attribute('name', $collection_type);
        $tags->set_attribute('value', $item_id);
        $tags->set_attribute('checked', in_array($item_id, $selected, true));
    }

    /**
     * Extracts a numeric/string ID from an item that may be an array, object, or scalar.
     * Checks ID → term_id → id, in that order. Returns '' when nothing is found.
     *
     * @param mixed $item
     * @return string
     */
    protected static function get_id_from($item): string
    {
        if (is_array($item)) {
            return (string) ($item['ID'] ?? $item['term_id'] ?? $item['id'] ?? '');
        }
        if (is_object($item)) {
            return (string) ($item->ID ?? $item->term_id ?? $item->id ?? '');
        }
        if (is_numeric($item)) {
            return (string) $item;
        }

        return '';
    }
}
