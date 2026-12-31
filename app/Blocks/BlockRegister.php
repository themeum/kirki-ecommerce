<?php

/**
 * Register all block.
 *
 * @package Kirki\Ecommerce\App\Shortcodes
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

namespace Kirki\Ecommerce\App\Blocks;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Blocks\MiniCartBlock;
use Kirki\Ecommerce\App\Blocks\ProductBrandLinkBlock;
use Kirki\Ecommerce\App\Blocks\ProductCategoryLinkBlock;
use Kirki\Ecommerce\App\Blocks\ProductCollectionLinkBlock;
use Kirki\Ecommerce\App\Constants\Hooks\WPHookNames;
use Kirki\Ecommerce\App\Supports\Assets;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;
use Kirki\Ecommerce\Framework\Wordpress\FilterHook;

use function Kirki\Ecommerce\Framework\app;

/**
 * Registers the plugin's blocks by resolving each block class from the container.
 *
 * @since 1.0.0
 */
class BlockRegister
{
    /**
     * Slug of the block category that groups the plugin's blocks in the editor.
     */
    public const CATEGORY = 'kirki-ecommerce';

    /**
     * Handle of the script that adds the plugin's blocks to the editor.
     */
    public const EDITOR_SCRIPT = 'kirki-ecommerce-blocks';

    /**
     * Fully qualified class names of the blocks to register.
     *
     * @var array<int, string>
     */
    protected $blocks;

    /**
     * Set the block class list and register the blocks.
     *
     * @since 1.0.0
     */
    public function __construct()
    {
        $this->blocks = [
            MiniCartBlock::class,
            ProductCategoryLinkBlock::class,
            ProductBrandLinkBlock::class,
            ProductCollectionLinkBlock::class,
        ];

        ActionHook::add('init', [$this, 'register_editor_script']);
        $this->register();
        FilterHook::add(WPHookNames::BLOCK_CATEGORIES_ALL, [$this, 'add_category']);
    }

    /**
     * Register the editor script of the blocks. Hooked to init.
     *
     * @since 1.2.0
     *
     * @return void
     */
    public function register_editor_script()
    {
        wp_register_script(
            static::EDITOR_SCRIPT,
            Assets::get_url('js/blocks.js'),
            ['wp-api-fetch', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-element', 'wp-hooks', 'wp-i18n', 'wp-server-side-render'],
            app()->version(),
            true
        );
        wp_set_script_translations(static::EDITOR_SCRIPT, 'kirki-ecommerce', KIRKI_ECOMMERCE_PLUGIN_PATH . 'languages');
    }

    /**
     * Add the Kirki eCommerce category after the other block categories. Hooked to block_categories_all.
     *
     * @since 1.2.0
     *
     * @param array<int, array<string, mixed>> $categories Block categories.
     * @return array<int, array<string, mixed>>
     */
    public function add_category($categories)
    {
        $categories[] = [
            'slug' => static::CATEGORY,
            'title' => __('Kirki eCommerce', 'kirki-ecommerce'),
            'icon' => null,
        ];

        return $categories;
    }

    /**
     * Get the class names of the blocks to register.
     *
     * @since 1.0.0
     *
     * @return array<int, string> Fully qualified block class names.
     */
    public function get_blocks(): array
    {
        return $this->blocks;
    }

    /**
     * Register all blocks by instantiating each block class through the container.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register()
    {
        foreach ($this->get_blocks() as $block) {
            app()->make($block);
        }
    }
}
