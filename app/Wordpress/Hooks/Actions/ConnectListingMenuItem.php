<?php

namespace Kirki\Ecommerce\App\Wordpress\Hooks\Actions;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\WPHookNames;
use Kirki\Ecommerce\App\Services\ListingService;
use Kirki\Ecommerce\Framework\Wordpress\BaseHook;
use Kirki\Ecommerce\Framework\Wordpress\Constants\HookTypes;

use function Kirki\Ecommerce\Framework\app;

/**
 * Connects a saved custom menu link to the category, brand or collection at its address.
 *
 * UpdateListingMenuItems reads the connection, so the link follows a slug change.
 *
 * @since 1.2.0
 */
class ConnectListingMenuItem extends BaseHook
{
    /**
     * @inheritDoc
     *
     * @since 1.2.0
     */
    public function get_name()
    {
        return WPHookNames::WP_UPDATE_NAV_MENU_ITEM;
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
     * @inheritDoc
     *
     * @since 1.2.0
     */
    public function get_args_count()
    {
        return 3;
    }

    /**
     * Store the type and the ID of the listing on the menu item, or remove them for another address.
     *
     * @since 1.2.0
     *
     * @param mixed ...$args Hook arguments: the menu ID, the menu item ID and the menu item values.
     * @return void
     */
    public function handle(...$args)
    {
        [, $menu_item_id, $values] = $args;

        if (($values['menu-item-type'] ?? '') !== 'custom') {
            return;
        }

        $service = app(ListingService::class);
        $url = (string) ($values['menu-item-url'] ?? '');
        $listing = $service->find_by_url($url);

        if ($listing !== null && $listing['id'] !== null && url_to_postid($url) === 0) {
            update_post_meta($menu_item_id, ListingService::MENU_ITEM_META, $listing['type'] . ':' . $listing['id']);

            return;
        }

        // The menu editor sends every address again. A deleted or inactive item must stay connected, or its dead link shows.
        if ($listing !== null && $listing['id'] === null) {
            [$type, $id] = array_pad(explode(':', (string) get_post_meta($menu_item_id, ListingService::MENU_ITEM_META, true)), 2, 0);

            if ($type === $listing['type'] && $service->get_urls($type, [(int) $id]) === []) {
                return;
            }
        }

        delete_post_meta($menu_item_id, ListingService::MENU_ITEM_META);
    }
}
