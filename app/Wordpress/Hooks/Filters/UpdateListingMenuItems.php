<?php

namespace Kirki\Ecommerce\App\Wordpress\Hooks\Filters;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\WPHookNames;
use Kirki\Ecommerce\App\Services\ListingService;
use Kirki\Ecommerce\Framework\Wordpress\BaseHook;
use Kirki\Ecommerce\Framework\Wordpress\Constants\HookTypes;

use function Kirki\Ecommerce\Framework\app;

/**
 * Gives menu links that are connected to a listing the current address of that listing.
 *
 * @since 1.2.0
 */
class UpdateListingMenuItems extends BaseHook
{
    /**
     * @inheritDoc
     *
     * @since 1.2.0
     */
    public function get_name()
    {
        return WPHookNames::WP_GET_NAV_MENU_ITEMS;
    }

    /**
     * @inheritDoc
     *
     * @since 1.2.0
     */
    public function get_type()
    {
        return HookTypes::FILTER;
    }

    /**
     * Update the address of each connected item.
     *
     * An item whose listing is deleted or not active is left out on the site and marked as invalid in the admin.
     *
     * @since 1.2.0
     *
     * @param mixed ...$args Hook arguments; the first is the list of menu items.
     * @return array<int, object> The menu items.
     */
    public function handle(...$args)
    {
        $items = $args[0];
        $connections = [];
        $ids = [];

        foreach ($items as $key => $item) {
            $connection = $item->type === 'custom' ? (string) get_post_meta($item->ID, ListingService::MENU_ITEM_META, true) : '';

            if ($connection !== '') {
                [$type, $id] = explode(':', $connection);
                $connections[$key] = [$type, (int) $id];
                $ids[$type][] = (int) $id;
            }
        }

        $urls = [];

        foreach ($ids as $type => $type_ids) {
            $urls[$type] = app(ListingService::class)->get_urls($type, $type_ids);
        }

        foreach ($connections as $key => [$type, $id]) {
            if (isset($urls[$type][$id])) {
                $items[$key]->url = $urls[$type][$id];
            } elseif (is_admin()) {
                $items[$key]->_invalid = true;
            } else {
                unset($items[$key]);
            }
        }

        return $items;
    }
}
