<?php

/**
 * Store Link Block
 *
 * @package Kirki\Ecommerce\App\Blocks
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.2.0
 */

namespace Kirki\Ecommerce\App\Blocks;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\ListingTypes;
use Kirki\Ecommerce\App\Services\ListingService;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;

/**
 * Registers the kirki-ecommerce/store-link block: a link to a category, brand or collection inside the Navigation block.
 *
 * @since 1.2.0
 */
class StoreLinkBlock
{
    /**
     * Listing service used to find the selected item.
     *
     * @var ListingService
     */
    protected $service;

    /**
     * Store the listing service and register the block on init.
     *
     * @since 1.2.0
     *
     * @param ListingService $service Listing service.
     */
    public function __construct(ListingService $service)
    {
        $this->service = $service;
        ActionHook::add('init', [$this, 'register']);
    }

    /**
     * Register the block type. Hooked to init.
     *
     * @since 1.2.0
     *
     * @return void
     */
    public function register()
    {
        register_block_type('kirki-ecommerce/store-link', [
            'api_version' => 3,
            'title' => __('Store Link', 'kirki-ecommerce'),
            'description' => __('Add a link to a product category, brand or collection to your navigation.', 'kirki-ecommerce'),
            'keywords' => [
                __('category', 'kirki-ecommerce'),
                __('brand', 'kirki-ecommerce'),
                __('collection', 'kirki-ecommerce'),
            ],
            'category' => BlockRegister::CATEGORY,
            'icon' => 'store',
            'parent' => ['core/navigation', 'core/navigation-submenu'],
            'attributes' => [
                'listing' => ['type' => 'string', 'enum' => ListingTypes::get_constant_values(), 'default' => ListingTypes::CATEGORIES],
                'id' => ['type' => 'integer', 'default' => 0],
                // WordPress 7.2 permits only blocks with a content attribute in a header template part.
                'label' => ['type' => 'string', 'default' => '', 'role' => 'content'],
            ],
            'supports' => ['html' => false, 'reusable' => false],
            'editor_script_handles' => [BlockRegister::EDITOR_SCRIPT],
            'render_callback' => [$this, 'render'],
        ]);
    }

    /**
     * Print the link with the current address of the selected item.
     *
     * @since 1.2.0
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string Empty when nothing is selected, or when the item is deleted or not active.
     */
    public function render($attributes)
    {
        $type = $attributes['listing'];
        $item = $this->service->find_active_by_id($type, (int) $attributes['id']);

        if ($item === null) {
            return '';
        }

        $listing = $this->service->to_array($type, $item);
        $label = trim($attributes['label']) !== '' ? $attributes['label'] : $listing['name'];

        return sprintf(
            '<li %1$s><a class="wp-block-navigation-item__content" href="%2$s"><span class="wp-block-navigation-item__label">%3$s</span></a></li>',
            get_block_wrapper_attributes(['class' => 'wp-block-navigation-item wp-block-navigation-link']),
            esc_url($listing['url']),
            esc_html($label)
        );
    }
}
