<?php

namespace Kirki\Ecommerce\App\Wordpress\Hooks\Actions;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\WPHookNames;
use Kirki\Ecommerce\App\Constants\ListingTypes;
use Kirki\Ecommerce\App\Services\ListingService;
use Kirki\Ecommerce\Framework\Wordpress\BaseHook;
use Kirki\Ecommerce\Framework\Wordpress\Constants\HookTypes;

use function Kirki\Ecommerce\Framework\app;

/**
 * Adds a box for product categories, brands and collections to Appearance > Menus.
 *
 * @since 1.2.0
 */
class AddListingMenuBoxes extends BaseHook
{
    /**
     * Number of the last printed item. WordPress uses negative numbers for items that are not in a menu yet.
     *
     * @var int
     */
    protected $item_number = 0;

    /**
     * @inheritDoc
     *
     * @since 1.2.0
     */
    public function get_name()
    {
        return WPHookNames::ADMIN_HEAD_NAV_MENUS;
    }

    /**
     * @inheritDoc
     *
     * @since 1.2.0
     */
    public function get_type()
    {
        return HookTypes::ACTION;
    }

    /**
     * Register the three boxes.
     *
     * @since 1.2.0
     *
     * @param mixed ...$args Hook arguments, unused.
     * @return void
     */
    public function handle(...$args)
    {
        foreach (ListingTypes::get_list() as $type => $label) {
            add_meta_box("kirki-ecommerce-{$type}", $label, function () use ($type) {
                $this->render($type);
            }, 'nav-menus', 'side');
        }
    }

    /**
     * Print the box of one listing type.
     *
     * The classes and field names are the ones that the menu editor script of WordPress reads.
     * shortcut: lists every active item, add search and pages when stores have too many for one scrolling list.
     *
     * @since 1.2.0
     *
     * @param string $type One of the ListingTypes constants.
     * @return void
     */
    protected function render(string $type)
    {
        $links = app(ListingService::class)->get_links($type);

        if (empty($links)) {
            echo '<p>' . esc_html__('No items.', 'kirki-ecommerce') . '</p>';

            return;
        }

        $box_id = "kirki-ecommerce-menu-{$type}";
        ?>
        <div id="<?php echo esc_attr($box_id); ?>" class="posttypediv">
            <div class="tabs-panel tabs-panel-active">
                <ul class="categorychecklist form-no-clear">
                    <?php foreach ($links as $link) : ?>
                        <?php $field = 'menu-item[' . --$this->item_number . ']'; ?>
                        <li>
                            <label class="menu-item-title">
                                <input type="checkbox" class="menu-item-checkbox" name="<?php echo esc_attr($field); ?>[menu-item-object-id]" value="-1">
                                <?php echo esc_html($link['label']); ?>
                            </label>
                            <input type="hidden" class="menu-item-db-id" name="<?php echo esc_attr($field); ?>[menu-item-db-id]" value="0">
                            <input type="hidden" class="menu-item-type" name="<?php echo esc_attr($field); ?>[menu-item-type]" value="custom">
                            <input type="hidden" class="menu-item-title" name="<?php echo esc_attr($field); ?>[menu-item-title]" value="<?php echo esc_attr($link['label']); ?>">
                            <input type="hidden" class="menu-item-url" name="<?php echo esc_attr($field); ?>[menu-item-url]" value="<?php echo esc_url($link['url']); ?>">
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <p class="button-controls">
                <span class="add-to-menu">
                    <button type="submit" class="button submit-add-to-menu right" id="submit-<?php echo esc_attr($box_id); ?>" name="add-custom-menu-item"><?php esc_html_e('Add to Menu', 'kirki-ecommerce'); ?></button>
                    <span class="spinner"></span>
                </span>
            </p>
        </div>
        <?php
    }
}
