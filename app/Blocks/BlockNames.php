<?php

/**
 * Block Names
 *
 * @package Kirki\Ecommerce\App\Blocks
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.2.0
 */

namespace Kirki\Ecommerce\App\Blocks;

defined('ABSPATH') || exit;

/**
 * Names of the plugin's blocks. Saved in the content, so a name cannot change after a release.
 *
 * @since 1.2.0
 */
final class BlockNames
{
    public const MINI_CART = 'kirki-ecommerce/mini-cart';
    public const PRODUCT_CATEGORY_LINK = 'kirki-ecommerce/product-category-link';
    public const PRODUCT_BRAND_LINK = 'kirki-ecommerce/product-brand-link';
    public const PRODUCT_COLLECTION_LINK = 'kirki-ecommerce/product-collection-link';
}
