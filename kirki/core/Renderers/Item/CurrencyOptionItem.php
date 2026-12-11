<?php

/** One option of the Currency dropdown: kirki-ecom-item with type "currency-option". */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Inside CurrencyDropdownWrapper the first option is the design: it renders once per store
 * currency (render option kirki_ecommerce_currency, read by its metas) and the sample options
 * after it are left out. Without the currencies (editor) it renders as designed.
 */
class CurrencyOptionItem extends EcomItem
{
    protected const IN_OPTION = 'ecom_currency_option';

    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        if (!isset($options['kirki_ecommerce_currencies']) || !empty($options[static::IN_OPTION])) {
            return parent::render($props);
        }
        if (!$this->is_first_of_type($props)) {
            return '';
        }

        $html = '';
        foreach ($options['kirki_ecommerce_currencies'] as $currency) {
            $option_options                             = $options;
            $option_options['kirki_ecommerce_currency'] = $currency;
            $option_options[static::IN_OPTION]          = true;
            $props['options']                           = $option_options;
            $html                                      .= parent::render($props);
        }

        return $html;
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        if (empty($options[static::IN_OPTION])) {
            return;
        }

        $code = (string) $options['kirki_ecommerce_currency']['code'];
        $tags->set_attribute('data-currency-option', $code);
        $tags->set_attribute('aria-pressed', $code === ($options['kirki_ecommerce_currency_selected'] ?? '') ? 'true' : 'false');
    }
}
