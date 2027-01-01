<?php

/** Rating wrapper: kirki-ecom-wrapper type "rating" (average, stars and count). */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

defined('ABSPATH') || exit;

/** Passes its settings to the elements inside as the kirki_ecommerce_rating_settings render option. */
class RatingWrapper extends EcomWrapper
{
    public function render(array $props): string
    {
        $settings = $this->element['properties']['settings'] ?? [];
        $props['options']['kirki_ecommerce_rating_settings'] = [
            'ratingCount' => (bool) ($settings['ratingCount'] ?? true),
            'stars'       => (bool) ($settings['stars'] ?? true),
        ];

        return parent::render($props);
    }
}
