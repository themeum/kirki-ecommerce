<?php

/** A currency's code (USD), symbol ($), name (US Dollar), flag or "(USD $)" label. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/**
 * Types currency-code, currency-symbol, currency-name, currency-flag, currency-sublabel and
 * cart-currency (the older cart-only name of currency-code). The currency is, first found:
 * - the Currency dropdown's currency (render option kirki_ecommerce_currency, CurrencyResource):
 *   the visitor's in the trigger, each option's own in the options,
 * - else, for the code and symbol, the one the prices around it are in (the kirki-ecommerce
 *   resources convert prices to the visitor's currency, the kecom_currency cookie): a product
 *   (ProductResource / WishlistResource `currency`, `currency_symbol`), a cart line's product (the
 *   plugin's display_price_money_object), the cart (its total's money object).
 * Without any of them (editor, Library Edit) the element keeps its designed text.
 */
class CurrencyMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $currency = $options['kirki_ecommerce_currency'] ?? null;
        if (is_array($currency)) {
            return $this->from_currency($currency);
        }
        if (!in_array($this->type, ['currency-code', 'cart-currency', 'currency-symbol'], true)) {
            return null;
        }

        $is_symbol  = 'currency-symbol' === $this->type;
        $price_type = $this->element['properties']['priceType'] ?? '';
        if ($is_symbol && $price_type) {
            if ('price-range' === $price_type) {
                return isset($options['ecom_filter_option']) ? PriceRangeMeta::symbol() : null;
            }

            $money = CartPriceAmountMeta::money($options, $price_type);
            if (isset($options['kirki_ecommerce_cart']) || isset($options['kirki_ecommerce_cart_item'])) {
                return (string) ($money['currency']['symbol'] ?? '');
            }

            return null;
        }
        $key        = $is_symbol ? 'symbol' : 'code';
        $product    = $this->product($options);
        $candidates = [
            $product[$is_symbol ? 'currency_symbol' : 'currency'] ?? '',
            $product['display_price_money_object']['currency'][$key] ?? '',
            $options['kirki_ecommerce_cart']['pricing']['display_total_money_object']['currency'][$key] ?? '',
        ];

        foreach ($candidates as $value) {
            if (is_string($value) && '' !== $value) {
                return $value;
            }
        }

        return null;
    }

    /** @param array $currency A CurrencyResource currency. */
    protected function from_currency(array $currency): string
    {
        switch ($this->type) {
            case 'currency-symbol':
                return $currency['symbol'];
            case 'currency-name':
                return $currency['name'];
            case 'currency-flag':
                return $currency['flag'];
            case 'currency-sublabel':
                // As the shortcode shows it, e.g. '(BDT ৳)'.
                return '(' . trim($currency['code'] . ' ' . $currency['symbol']) . ')';
            default:
                return $currency['code'];
        }
    }
}
