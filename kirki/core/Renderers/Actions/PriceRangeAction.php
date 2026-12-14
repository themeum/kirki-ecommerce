<?php

/** Track of the price filter slider. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\EcommerceElements\Renderers\Items\FilterPriceItems;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The slider of the price item asset (kirki-ecom-action type price-range). Everything inside it
 * is part of the asset and styled there: the fill, the two handles and the two range inputs
 * (PriceHandleAction, types price-min and price-max).
 *
 * This class only sets --kirki-price-from and --kirki-price-to (0..1) on the track, the picked
 * range as a share of the full range. The asset styles position the fill and the handles with
 * them. filter.js updates both variables while the slider moves.
 */
class PriceRangeAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $range = static::range($options);
        $span  = max(1, $range['max'] - $range['min']);

        $fill = sprintf(
            '--kirki-price-from:%s;--kirki-price-to:%s;',
            round(($range['value'][0] - $range['min']) / $span, 4),
            round(($range['value'][1] - $range['min']) / $span, 4)
        );
        $tags->set_attribute('style', $fill . $tags->get_attribute('style'));
    }

    /**
     * The price option of the item being rendered, or the store range outside a price filter.
     *
     * @return array ['min' => 32, 'max' => 89, 'value' => [40, 60]]
     */
    public static function range(array $options): array
    {
        $option = $options['ecom_filter_option'] ?? [];

        return isset($option['min'], $option['max'], $option['value']) ? $option : FilterPriceItems::range([]);
    }
}
