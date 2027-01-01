<?php

/** Orders the editable currency symbol and amount. */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use Kirki\EcommerceElements\Resource\CurrencyResource;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class PriceWithCurrencyWrapper extends EcomWrapper
{
    public function render(array $props): string
    {
        $html = parent::render($props);
        if (!$this->should_reverse_price_children($props['elements'] ?? [])) {
            return $html;
        }

        // Match the editor while preserving the saved child order.
        $tags = new WP_HTML_Tag_Processor($html);
        if ($tags->next_tag()) {
            $style = trim((string) $tags->get_attribute('style'), '; ');
            if ('' !== $style) {
                $style .= ';';
            }

            $tags->set_attribute('style', $style . 'flex-direction:row-reverse;');
        }

        return $tags->get_updated_html();
    }

    protected function should_reverse_price_children(array $elements): bool
    {
        $children = array_values($this->element['children'] ?? []);
        if (2 !== count($children)) {
            return false;
        }

        $first  = $elements[$children[0]]['properties']['type'] ?? '';
        $second = $elements[$children[1]]['properties']['type'] ?? '';

        return 'after' === CurrencyResource::symbol_position()
            ? 'currency-symbol' === $first
            : 'currency-symbol' === $second;
    }

    protected function asset_id(): string
    {
        return 'price-with-currency';
    }
}
