<?php

/** One of the two range inputs of the price filter slider. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * kirki-ecom-action type price-min or price-max, an input inside the price-range track.
 * Turns it into a range input holding the picked minimum or maximum (data-price-handle).
 * The asset styles keep it invisible over the track, filter.js moves it with the pointer, and
 * the keyboard moves it natively.
 */
class PriceHandleAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $range  = PriceRangeAction::range($options);
        $is_min = 'price-min' === $this->type;

        $tags->set_attribute('type', 'range');
        $tags->set_attribute('data-price-handle', $is_min ? 'min' : 'max');
        $tags->set_attribute('min', (string) $range['min']);
        $tags->set_attribute('max', (string) $range['max']);
        $tags->set_attribute('step', '1');
        $tags->set_attribute('value', (string) $range['value'][$is_min ? 0 : 1]);
        $tags->set_attribute('aria-label', $is_min ? __('Minimum price', 'kirki-ecommerce') : __('Maximum price', 'kirki-ecommerce'));
    }
}
