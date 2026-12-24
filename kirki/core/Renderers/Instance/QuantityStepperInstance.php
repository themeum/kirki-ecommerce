<?php

/** Quantity stepper instance: renders the default and information states for a product or a cart line. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

/**
 * Inside a product both states render, information hidden, sharing data-ecom-instance-id so
 * scripts/ProductDetails/quantityStepper.js keeps them in sync and shows information when the
 * quantity passes the stock.
 *
 * Inside a cart line (CartItem) it shows the line's quantity, and the information state with
 * "Out of stock" or "No longer available" when the line can not be ordered. The buttons are
 * handled by scripts/cart/cartLines.js, which renders the cart again after a change.
 */
class QuantityStepperInstance extends EcomInstance
{
    protected function asset_html(array $options): string
    {
        $line = $options['kirki_ecommerce_cart_item'] ?? [];
        if (!empty($line['id'])) {
            return $this->cart_line_html($options, $line);
        }

        $product = $options['kirki_ecommerce_product'] ?? null;
        if (empty($product) || !is_array($product)) {
            return parent::asset_html($options);
        }

        $instance_id = wp_unique_id('ecom-quantity-');
        $attributes  = [];
        foreach ($this->asset_states() as $state) {
            $attributes[$state] = [
                'data-ecom-state'          => 'quantity-stepper',
                'data-ecom-state-value'    => $state,
                'data-ecom-instance-id'    => $instance_id,
                'data-selected-variant-id' => (string) (int) ($product['selected_variant_id'] ?? 0),
                'data-quantity'            => '1',
                'data-element_hide'        => 'default' === $state ? null : 'true',
            ];
        }

        return $this->render_states($options, $attributes);
    }

    protected function cart_line_html(array $options, array $line): string
    {
        $message = static::unavailable_message($line['product'] ?? []);

        $options['assetState'] = '' === $message ? 'default' : 'information';
        $html                  = parent::asset_html($options);
        $html                  = $this->set_text($html, 'data-ecom-quantity-value', (string) (int) ($line['quantity'] ?? 1));

        return '' === $message ? $html : $this->set_text($html, 'data-ecom-stock-count', $message);
    }

    /** Why a cart line's product can not be ordered, '' when it can. */
    public static function unavailable_message(array $product): string
    {
        if (isset($product['is_available']) && !$product['is_available']) {
            return __('No longer available', 'kirki-ecommerce');
        }

        if (isset($product['in_stock']) && !$product['in_stock']) {
            return __('Out of stock', 'kirki-ecommerce');
        }

        return '';
    }

    /** Replace the text of the template elements marked with $attribute (set on text elements in the asset). */
    protected function set_text(string $html, string $attribute, string $text): string
    {
        return (string) preg_replace_callback(
            '/(<[^>]*\s' . preg_quote($attribute, '/') . '(?:=["\'][^"\']*["\'])?[^>]*>)[^<]*/',
            function ($match) use ($text) {
                return $match[1] . esc_html($text);
            },
            $html
        );
    }
}
