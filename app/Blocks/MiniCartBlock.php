<?php

/**
 * Mini Cart Block
 *
 * @package Kirki\Ecommerce\App\Blocks
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

namespace Kirki\Ecommerce\App\Blocks;

use Kirki\Ecommerce\App\Constants\Hooks\WPHookNames;
use Kirki\Ecommerce\App\Services\MiniCartService;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;
use Kirki\Ecommerce\Framework\Wordpress\FilterHook;

defined('ABSPATH') || exit;

/**
 * Registers the kirki-ecommerce/mini-cart block, rendered server-side by the mini cart service.
 *
 * @since 1.0.0
 */
class MiniCartBlock
{
    /**
     * Mini cart service used to render the block.
     *
     * @var MiniCartService
     */
    protected $service;

    /**
     * Store the mini cart service and register the block on init.
     *
     * @since 1.0.0
     *
     * @param MiniCartService $service Mini cart service.
     */
    public function __construct(MiniCartService $service)
    {
        $this->service = $service;
        ActionHook::add('init', [$this, 'register']);
        FilterHook::add(WPHookNames::BLOCK_CORE_NAVIGATION_LISTABLE_BLOCKS, [$this, 'add_list_item_wrapper']);
    }

    /**
     * Make the Navigation block print the mini cart inside a list item. Hooked to block_core_navigation_listable_blocks.
     *
     * @since 1.2.0
     *
     * @param string[] $block_names Names of the blocks that need a list item.
     * @return string[]
     */
    public function add_list_item_wrapper($block_names)
    {
        $block_names[] = 'kirki-ecommerce/mini-cart';

        return $block_names;
    }

    /**
     * Register the mini cart block type. Hooked to init.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register()
    {
        $block_name = 'kirki-ecommerce/mini-cart';
        $block_config = [
            'api_version'     => 3,
            'title'           => __('Mini Cart', 'kirki-ecommerce'),
            'category'        => BlockRegister::CATEGORY,
            'render_callback' => fn($attributes) => $this->service->get_mini_cart_html($attributes),
            // WordPress 7.2 permits only content blocks in a header template part.
            'supports'        => ['contentRole' => true],
            'editor_script_handles' => [BlockRegister::EDITOR_SCRIPT],
        ];

        register_block_type($block_name, $block_config);
    }
}
