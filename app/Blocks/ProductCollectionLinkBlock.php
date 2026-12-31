<?php

/**
 * Product Collection Link Block
 *
 * @package Kirki\Ecommerce\App\Blocks
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.2.0
 */

namespace Kirki\Ecommerce\App\Blocks;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\ListingTypes;

/**
 * Registers the kirki-ecommerce/product-collection-link block.
 *
 * @since 1.2.0
 */
class ProductCollectionLinkBlock extends ListingLinkBlock
{
    /**
     * @inheritDoc
     *
     * @since 1.2.0
     */
    protected function get_type(): string
    {
        return ListingTypes::COLLECTIONS;
    }

    /**
     * @inheritDoc
     *
     * @since 1.2.0
     */
    protected function get_name(): string
    {
        return 'kirki-ecommerce/product-collection-link';
    }

    /**
     * @inheritDoc
     *
     * @since 1.2.0
     */
    protected function get_labels(): array
    {
        return [
            'title' => __('Collection Link', 'kirki-ecommerce'),
            'description' => __('Add a link to a product collection to your navigation.', 'kirki-ecommerce'),
        ];
    }
}
