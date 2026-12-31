<?php

namespace Kirki\Ecommerce\App\Constants;

use Kirki\Ecommerce\Framework\Concerns\HasConstants;

defined('ABSPATH') || exit;

/**
 * Types of storefront listing pages. Each value is also the address prefix of its pages.
 *
 * @since 1.2.0
 */
class ListingTypes
{
    use HasConstants;

    public const CATEGORIES = 'categories';
    public const BRANDS = 'brands';
    public const COLLECTIONS = 'collections';

    /**
     * Get the translated names of the listing types, as the admin shows them.
     *
     * @since 1.2.0
     *
     * @return array<string, string> Labels keyed by type.
     */
    public static function get_list()
    {
        return [
            static::CATEGORIES => __('Product categories', 'kirki-ecommerce'),
            static::BRANDS => __('Product brands', 'kirki-ecommerce'),
            static::COLLECTIONS => __('Product collections', 'kirki-ecommerce'),
        ];
    }
}
