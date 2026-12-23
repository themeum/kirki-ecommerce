<?php

/** One row of a review rating filter or breakdown: kirki-ecom-item type "rating-option". */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Inside the filter-rating-item asset. Puts the row's star value in data-rating and its share of all
 * reviews in the CSS variable --kecom-rating-percent (e.g. 40%), so a bar inside can use
 * width: var(--kecom-rating-percent).
 */
class RatingOptionItem extends EcomItem
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $option = $options['ecom_filter_option'] ?? null;
        if (!is_array($option)) {
            return;
        }

        $style = trim((string) $tags->get_attribute('style'), '; ');
        $tags->set_attribute('data-rating', (string) $option['id']);
        $tags->set_attribute('style', ltrim($style . ';--kecom-rating-percent:' . (int) ($option['percent'] ?? 0) . '%', ';'));
    }
}
