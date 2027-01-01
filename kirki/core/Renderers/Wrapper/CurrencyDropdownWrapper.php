<?php

/** The Currency dropdown: kirki-ecom-wrapper with type "currency-dropdown". */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use Kirki\EcommerceElements\Resource\CurrencyResource;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Lists the store's active currencies, as the [kecom_currency_switcher] shortcode does, and
 * hides itself like the shortcode when there is only one. Render options for its children:
 * - kirki_ecommerce_currencies: every currency; its currency-option item repeats once per currency
 *   (CurrencyOptionItem),
 * - kirki_ecommerce_currency: the visitor's currency, for the trigger's metas (CurrencyMeta);
 *   each option replaces it with its own,
 * - kirki_ecommerce_currency_selected: the visitor's currency code, for the picked option.
 * Picking an option sets the kecom_currency cookie and reloads (src/preview/scripts/currencyDropdown). It opens and
 * closes as its Show on and Dismiss settings say (EcomWrapper::dropdown()).
 */
class CurrencyDropdownWrapper extends EcomWrapper
{
    public function render(array $props): string
    {
        $currencies = CurrencyResource::all();
        // Without the plugin the dropdown keeps its design.
        if (null === $currencies) {
            return parent::render($props);
        }
        if (count($currencies) < 2) {
            return '';
        }

        $current = $currencies[0];
        $code    = CurrencyResource::current_code();
        foreach ($currencies as $currency) {
            if (strtoupper($currency['code']) === strtoupper($code)) {
                $current = $currency;
                break;
            }
        }

        $props['options']['kirki_ecommerce_currencies']        = $currencies;
        $props['options']['kirki_ecommerce_currency']          = $current;
        $props['options']['kirki_ecommerce_currency_selected'] = $current['code'];

        return parent::render($props);
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $this->dropdown($tags);
    }

    protected function asset_id(): string
    {
        return 'currency-dropdown';
    }
}
