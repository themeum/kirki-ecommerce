<?php

/**
 * Listing Link Block
 *
 * @package Kirki\Ecommerce\App\Blocks
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.2.0
 */

namespace Kirki\Ecommerce\App\Blocks;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Services\ListingService;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;

/**
 * Base of the blocks that link to a category, brand or collection inside the Navigation block.
 *
 * @since 1.2.0
 */
abstract class ListingLinkBlock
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
     * Get the type of the items that the block links to.
     *
     * @since 1.2.0
     *
     * @return string One of the ListingTypes constants.
     */
    abstract protected function get_type(): string;

    /**
     * Get the name of the block. Saved in the content, so it cannot change after a release.
     *
     * @since 1.2.0
     *
     * @return string
     */
    abstract protected function get_name(): string;

    /**
     * Get the title and description that the editor shows.
     *
     * @since 1.2.0
     *
     * @return array<string, string>
     */
    abstract protected function get_labels(): array;

    /**
     * Register the block type. Hooked to init.
     *
     * @since 1.2.0
     *
     * @return void
     */
    public function register()
    {
        register_block_type($this->get_name(), array_merge($this->get_labels(), [
            'api_version' => 3,
            'category' => BlockRegister::CATEGORY,
            'parent' => ['core/navigation', 'core/navigation-submenu'],
            'attributes' => [
                'id' => ['type' => 'integer', 'default' => 0],
                // WordPress 7.2 permits only blocks with a content attribute in a header template part.
                'label' => ['type' => 'string', 'default' => '', 'role' => 'content'],
            ],
            'supports' => ['html' => false, 'reusable' => false],
            'editor_script_handles' => [BlockRegister::EDITOR_SCRIPT],
            'render_callback' => [$this, 'render'],
        ]));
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
        $type = $this->get_type();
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
