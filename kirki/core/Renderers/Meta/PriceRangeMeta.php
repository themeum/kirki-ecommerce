<?php

/** Picked minimum (price-min) or maximum (price-max) of the price filter. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Formatted with the visitor's display currency. filter.js updates the text while the slider moves,
 * using data-currency-format ("$%s").
 */
class PriceRangeMeta extends EcomMeta
{
    public function render(array $props): string
    {
        $tags = new WP_HTML_Tag_Processor(parent::render($props));
        $tags->next_tag();
        $tags->set_attribute('data-currency-format', $this->prefix() . '%s');

        return $tags->get_updated_html();
    }

    protected function value(array $options): ?string
    {
        $price = $options['ecom_filter_option'] ?? null;
        if (!is_array($price) || !isset($price['value'])) {
            return null;
        }

        $is_max = in_array($this->type, ['price-max', 'price-max-amount'], true);

        return $this->prefix() . (string) $price['value'][$is_max ? 1 : 0];
    }

    protected function prefix(): string
    {
        return in_array($this->type, ['price-min-amount', 'price-max-amount'], true) ? '' : static::symbol();
    }

    /**
     * An amount with the display currency's symbol, e.g. for a price chip (FilterChipsItems).
     *
     * @param string $amount
     */
    public static function format(string $amount): string
    {
        return static::symbol() . $amount;
    }

    public static function symbol(): string
    {
        if (!class_exists(MoneyManager::class)) {
            return '';
        }

        return MoneyManager::get_currency_symbol(Money::resolve_display_currency());
    }
}
