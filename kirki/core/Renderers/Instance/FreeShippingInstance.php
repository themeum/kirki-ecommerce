<?php

/** Free shipping instance: the pending or reached state, from the cart's free shipping progress. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

/**
 * The free-shipping asset has the states pending ("You are $10.00 away from free shipping" and a
 * progress bar) and reached, each a kirki-ecom-wrapper. The cart comes from above in
 * kirki_ecommerce_cart (the floating cart's GlobalAssetController render, CartWrapperInstance on
 * a page), with free_shipping from CartResource. Inside, the free-shipping-* metas show the
 * amounts and the progress bar's width.
 */
class FreeShippingInstance extends EcomInstance
{
    protected function asset_html(array $options): string
    {
        unset($options['assetState']);

        if (!isset($options['kirki_ecommerce_cart'])) {
            return parent::asset_html($options);
        }

        $free_shipping = $options['kirki_ecommerce_cart']['free_shipping'] ?? null;
        if (empty($free_shipping)) {
            return '';
        }

        $active = empty($free_shipping['is_reached']) ? 'pending' : 'reached';

        return $this->render_states(
            $options,
            [
                $active => [
                    'data-ecom-state'       => 'free-shipping',
                    'data-ecom-state-value' => $active,
                ],
            ]
        );
    }
}
