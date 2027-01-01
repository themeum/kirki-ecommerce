<?php

namespace Kirki\Ecommerce\App\Http\Requests\Site;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\ListingTypes;

/**
 * Validates the shop product list input of the API, which can name a category, brand or collection.
 *
 * @since 1.2.0
 */
class ShopProductsRequest extends ShopPageFilterRequest
{
    /**
     * @inheritDoc
     *
     * @since 1.2.0
     */
    public function rules()
    {
        return array_merge(parent::rules(), [
            'listing' => 'nullable|string|in:' . ListingTypes::join(),
            'listing_slug' => 'nullable|string|max:255',
        ]);
    }
}
