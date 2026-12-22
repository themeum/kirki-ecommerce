<?php

/** Rating instance: the product's rating, or its no-review state. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;
use Kirki\EcommerceElements\Renderers\Meta\RatingMeta;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The rating asset has the states default (average, stars, count) and no-review. The instance renders
 * no-review when the product has no approved reviews, else default, and passes the rating to the stars inside
 * as the kirki_ecommerce_rating render option. The root gets
 * kirki-ecom-instance="rating", so scripts/review/review.js replaces the whole instance after a review
 * is sent or deleted, and the state can change.
 */
class RatingInstance extends EcomInstance
{
    protected const DEFAULT   = 'default';
    protected const NO_REVIEW = 'no-review';

    public function render(array $props): string
    {
        $tags = new WP_HTML_Tag_Processor(parent::render($props));
        if ($tags->next_tag()) {
            $tags->set_attribute('kirki-ecom-instance', 'rating');
        }

        return $tags->get_updated_html();
    }

    protected function asset_html(array $options): string
    {
        $product = $options['kirki_ecommerce_product'] ?? null;
        if (!is_array($product) || !isset($product['review_count'])) {
            return parent::asset_html($options);
        }

        // The stars inside read it (RatingStarGroupItems), like a variant selector reads kirki_ecommerce_attribute.
        $options['kirki_ecommerce_rating'] = RatingMeta::rating_from($options);
        if (in_array($options['assetState'] ?? '', $this->asset_states(), true)) {
            return parent::asset_html($options);
        }

        $state = (int) $product['review_count'] > 0 ? static::DEFAULT : static::NO_REVIEW;
        if (in_array($state, $this->asset_states(), true)) {
            $options['assetState'] = $state;
        }

        return parent::asset_html($options);
    }
}