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
 *
 * settings.countFormat (Rating breakdown panel): 'numbers' (default) or 'percentage'. It goes to the elements inside
 * as the ecom_rating_option render option, for FilterCountMeta.
 */
class RatingOptionItem extends EcomItem
{
    public function render(array $props): string
    {
        $format = $this->element['properties']['settings']['countFormat'] ?? '';
        $props['options']['ecom_rating_option'] = ['count_format' => 'percentage' === $format ? 'percentage' : 'numbers'];

        return parent::render($props);
    }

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
