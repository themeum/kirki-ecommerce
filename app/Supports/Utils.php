<?php

/**
 * Utility Functions
 *
 * @package Kirki\Ecommerce\App\Supports
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

namespace Kirki\Ecommerce\App\Supports;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\PageKeys;
use Kirki\Ecommerce\App\Http\Controllers\Site\AccountController;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Framework\Http\Superglobals;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Framework\Sanitizer;
use Kirki\Ecommerce\Framework\Supports\Arr;
use Kirki\Ecommerce\Framework\Wordpress\FilterHook;

/**
 * General-purpose helpers for nonces, site pages, account routes and status badges.
 *
 * @since 1.0.0
 */
class Utils
{
    /**
     * Check whether the request carries a valid plugin nonce.
     *
     * Reads the `kecom_nonce` value from the POST data for POST requests and from
     * the query string otherwise.
     *
     * @since 1.0.0
     *
     * @param string|null $request_method Request method, defaults to the current request's method.
     * @return bool
     */
    public static function is_nonce_verified($request_method = null): bool
    {
        $request_method = !$request_method ? Superglobals::server('REQUEST_METHOD', '', Sanitizer::TEXT) : $request_method;
        $data = strtolower($request_method) === 'post' ? Superglobals::post() : Superglobals::query();
        $nonce_value = Sanitizer::apply_rule(Arr::get($data, 'kecom_nonce', ''), Sanitizer::TEXT);

        return wp_verify_nonce($nonce_value, 'kirki_ecommerce_nonce') !== false;
    }

    /**
     * Get shop page id.
     *
     * @since 1.0.0
     *
     * @return int The shop page id, 0 when none is set.
     */
    public static function get_shop_page_id()
    {
        return Settings::get('advance.pages.' . PageKeys::SHOP, 0);
    }

    /**
     * Get the site pages the plugin manages.
     *
     * The result can be modified through the `DevHookNames::SITE_PAGES` filter.
     *
     * @since 1.0.0
     *
     * @return array<string, string> Page titles keyed by their settings key (`advance.pages.*`).
     */
    public static function get_site_pages()
    {
        $pages = [];

        foreach (PageKeys::get_list() as $key => $name) {
            $pages['advance.pages.' . $key] = $name;
        }

        $pages = FilterHook::apply(DevHookNames::SITE_PAGES, $pages);

        return $pages;
    }

    /**
     * Get account route config.
     *
     * Each entry describes an account page route and, for menu entries, its title,
     * icon, URL and active state. The result can be modified through the
     * `DevHookNames::ACCOUNT_ROUTE_CONFIG` filter.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>> The account route config keyed by route key.
     */
    public static function get_account_route_config()
    {
        $account_page_id = Utils::get_account_page_id();
        $account_page = get_post($account_page_id);
        $account_page_slug = !empty($account_page) ? $account_page->post_name : 'account';

        $route_config = [
            'action' => [
                'url'       => Url::get_account_url('action'),
                'hook'      => 'template_redirect',
                'priority'  => 1,
                'route_path' => $account_page_slug . '/action',
                'route_name' => 'account.action',
                'callback'  => [AccountController::class, 'action'],
                'is_menu'   => false,
            ],
            'dashboard' => [
                'title'     => __('Dashboard', 'kirki-ecommerce'),
                'icon'      => 'layout-grid',
                'url'       => Url::get_account_url(),
                'is_active' => Route::is('account'),
                'route_path' => $account_page_slug,
                'route_name' => 'account',
                'callback'  => [AccountController::class, 'dashboard'],
                'is_menu'   => true,
            ],
            'orders' => [
                'title'     => __('Orders', 'kirki-ecommerce'),
                'icon'      => 'box',
                'url'       => Url::get_account_url('orders'),
                'is_active' => Route::is('account.orders') || Route::is('account.orders.details'),
                'route_path' => $account_page_slug . '/orders',
                'route_name' => 'account.orders',
                'callback'  => [AccountController::class, 'orders'],
                'is_menu'   => true,
            ],
            'wishlist' => [
                'title'     => __('Wishlist', 'kirki-ecommerce'),
                'icon'      => 'heart',
                'url'       => Url::get_account_url('wishlist'),
                'is_active' => Route::is('account.wishlist'),
                'route_path' => $account_page_slug . '/wishlist',
                'route_name' => 'account.wishlist',
                'callback'  => [AccountController::class, 'wishlist'],
                'is_menu'   => true,
            ],
            'orders.show' => [
                'title'     => __('Order Details', 'kirki-ecommerce'),
                'route_path' => $account_page_slug . '/orders/{uuid}',
                'route_name' => 'account.orders.details',
                'callback'  => [AccountController::class, 'order_details'],
            ],
            'addresses' => [
                'title'     => __('Addresses', 'kirki-ecommerce'),
                'icon'      => 'map-pin',
                'url'       => Url::get_account_url('addresses'),
                'is_active' => Route::is('account.addresses'),
                'route_path' => $account_page_slug . '/addresses',
                'route_name' => 'account.addresses',
                'callback'  => [AccountController::class, 'addresses'],
                'is_menu'   => true,
            ],
            'manage' => [
                'title'     => __('Account', 'kirki-ecommerce'),
                'icon'      => 'user',
                'url'       => Url::get_account_url('manage'),
                'is_active' => Route::is('account.manage'),
                'route_path' => $account_page_slug . '/manage',
                'route_name' => 'account.manage',
                'callback'  => [AccountController::class, 'account_details'],
                'is_menu'   => true,
            ],
            'logout' => [
                'title'     => __('Log Out', 'kirki-ecommerce'),
                'icon'      => 'log-out',
                'url'       => wp_logout_url(Url::get_login_url()),
                'is_active' => false,
                'class'     => 'kecom-account-nav-link-logout',
                'is_menu'   => true,
            ],
        ];

        $route_config = FilterHook::apply(DevHookNames::ACCOUNT_ROUTE_CONFIG, $route_config);

        return $route_config;
    }

    /**
     * Get account menu items.
     *
     * Picks the menu entries from the account route config. The result can be
     * modified through the `DevHookNames::ACCOUNT_MENU_ITEMS` filter.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>> The account menu items keyed by route key.
     */
    public static function get_account_menu_items()
    {
        $route_config = static::get_account_route_config();
        $menu_items = [];

        foreach ($route_config as $key => $route) {
            if (isset($route['is_menu']) && $route['is_menu']) {
                $menu_items[$key] = $route;
            }
        }

        $menu_items = FilterHook::apply(DevHookNames::ACCOUNT_MENU_ITEMS, $menu_items);

        return $menu_items;
    }

    /**
     * Generate site pages.
     *
     * Creates a published page for every site page setting that has none, and
     * publishes the page already stored in the others. Failures are written to
     * the PHP error log instead of being thrown.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function generate_site_pages()
    {
        try {
            $pages = static::get_site_pages();

            foreach ($pages as $settings_key => $page_title) {
                $page_id = Settings::get($settings_key);

                $page_exists = !empty($page_id) && get_post_type($page_id) === 'page';

                if (!$page_exists) {
                    $new_page = [
                        'post_title'   => $page_title,
                        'post_status'  => 'publish',
                        'post_type'    => 'page',
                        'post_content' => '',
                    ];

                    $page_id = wp_insert_post($new_page);
                    Settings::update($settings_key, $page_id);
                } else {
                    wp_update_post([
                        'ID' => $page_id,
                        'post_status'  => 'publish',
                    ]);
                }
            }
        } catch (\Exception $e) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine error path, not debug output; writes to the server's PHP error log rather than this plugin's own framework.log, which is not protected from direct web access.
            error_log('Error generating site pages: ' . $e->getMessage());
        }
    }

    /**
     * Get cart page id.
     *
     * @since 1.0.0
     *
     * @return int The cart page id, 0 when none is set.
     */
    public static function get_cart_page_id()
    {
        return Settings::get('advance.pages.' . PageKeys::CART, 0);
    }

    /**
     * Get checkout page id.
     *
     * @since 1.0.0
     *
     * @return int The checkout page id, 0 when none is set.
     */
    public static function get_checkout_page_id()
    {
        return Settings::get('advance.pages.' . PageKeys::CHECKOUT, 0);
    }

    /**
     * Get account page id.
     *
     * @since 1.0.0
     *
     * @return int The account page id, 0 when none is set.
     */
    public static function get_account_page_id()
    {
        return Settings::get('advance.pages.' . PageKeys::ACCOUNT, 0);
    }

    /**
     * Detect whether the current request is on the account page or any of its sub-pages.
     *
     * Usage:
     *   Utils::is_account_page();           // true for any account page/sub-page
     *   Utils::is_account_page('orders');   // true only on /account/orders
     *   Utils::is_account_page('orders/*'); // true on /account/orders/anything
     *
     * The $sub_path argument is matched against the URL path that follows the
     * account page's base path. A single `*` token acts as a wildcard that
     * matches any non-empty path segment(s).
     *
     * @since 1.0.0
     *
     * @param string|null $sub_path Optional sub-path to match. Supports `*` as
     *                              a wildcard (e.g. 'orders/*').
     * @return bool
     */
    public static function is_account_page(?string $sub_path = null): bool
    {
        $account_page_id = static::get_account_page_id();

        if (!$account_page_id) {
            return false;
        }

        // Resolve the account page base path (e.g. "/account" or "/shop/account").
        $account_url  = get_permalink($account_page_id);
        $account_path = rtrim(wp_parse_url($account_url, PHP_URL_PATH), '/');

        // Current request path, stripped of query string.
        $request_uri = Superglobals::server('REQUEST_URI', '', Sanitizer::TEXT);
        $current_path = rtrim(strtok($request_uri, '?'), '/');

        // No sub-path given: match the account root or any page beneath it.
        if ($sub_path === null) {
            return $current_path === $account_path
                || str_starts_with($current_path, $account_path . '/');
        }

        // Build the full expected path including the sub-path.
        $sub_path     = trim($sub_path, '/');
        $target_path  = $account_path . '/' . $sub_path;

        // When the sub-path contains a wildcard, convert to a regex pattern.
        if (str_contains($sub_path, '*')) {
            // Escape everything except `*`, then replace `*` with a regex
            // fragment that matches one or more path characters.
            $pattern = preg_quote($target_path, '#');
            $pattern = str_replace('\\*', '[^/]+(?:/[^/]+)*', $pattern);
            return (bool) preg_match('#^' . $pattern . '$#', $current_path);
        }

        return $current_path === $target_path;
    }

    /**
     * Get the country list with each country's states nested inside it.
     *
     * @since 1.0.0
     * 
     * @param bool $only_selling_countries Whether to return the selling locations list
     *
     * @return array[] The country list.
     */
    public static function get_countries($only_selling_countries = true)
    {
        if ($only_selling_countries) {
            return CountryData::get_selling_countries();
        }

        return CountryData::nested();
    }

    /**
     * Check if user can register.
     *
     * @since 1.0.0
     *
     * @return int 1 if user registration is enabled, 0 otherwise.
     */
    public static function registration_enabled()
    {
        return (int) get_option('users_can_register', 0);
    }

    /**
     * Get the badge CSS class for an order status.
     *
     * Accepts a fulfillment or payment status and falls back to the default badge
     * class for any other value.
     *
     * @since 1.0.0
     *
     * @param string $status The status.
     * @return string The badge class.
     */
    public static function get_status_badge_class(string $status): string
    {
        switch ($status) {
            case FulfillmentStatus::PROCESSING:
                return 'kecom-badge-info-light';
            case FulfillmentStatus::SHIPPED:
                return 'kecom-badge-info-light';
            case FulfillmentStatus::CANCELLED:
                return 'kecom-badge-error-light';
            case FulfillmentStatus::ON_HOLD:
                return 'kecom-badge-caution-light';
            case FulfillmentStatus::UNFULFILLED:
                return 'kecom-badge-slate';
            case FulfillmentStatus::DELIVERED:
                return 'kecom-badge-success-light';
            case PaymentStatus::PAID:
                return 'kecom-badge-success-light';
            case PaymentStatus::UNPAID:
                return 'kecom-badge-warning-light';
            case PaymentStatus::FAILED:
                return 'kecom-badge-error-light';
            default:
                return 'kecom-badge-default';
        }
    }

    /**
     * Check guest checkout is enabled.
     *
     * @since 1.0.0
     *
     * @return bool True if guest checkout is enabled, false otherwise.
     */
    public static function guest_checkout_enabled()
    {
        return Settings::get('checkout.is_allowed_guest_checkout', false);
    }

    /**
     * Get the storefront URL of a plugin page by its page key.
     *
     * @since 1.0.0
     *
     * @param string $page_key One of the PageKeys constants: shop, cart, checkout or account.
     * @return string|null The page URL, null for any other key.
     */
    public static function get_page_url_by_key(string $page_key)
    {
        switch ($page_key) {
            case PageKeys::SHOP:
                return Url::get_shop_url();
            case PageKeys::CART:
                return Url::get_cart_url();
            case PageKeys::CHECKOUT:
                return Url::get_checkout_url();
            case PageKeys::ACCOUNT:
                return Url::get_account_url();
            default:
                return null;
        }
    }

    /**
     * Determine whether the running WordPress is at least the given version.
     *
     * @since 1.0.0
     *
     * @param string $version WordPress version to compare against, such as `6.1`.
     * @return bool
     */
    public static function wp_version_at_least(string $version)
    {
        return version_compare((string) get_bloginfo('version'), $version, '>=');
    }

    /**
     * Get the deepest of the categories assigned to a product; the first one when several have the same depth.
     *
     * @since 1.2.0
     *
     * @param array<int, array<string, mixed>> $categories Categories with their `level`.
     * @return array<string, mixed>|null
     */
    public static function get_deepest_category(array $categories)
    {
        $deepest = null;

        foreach ($categories as $category) {
            if ($deepest === null || (int) ($category['level'] ?? 0) > (int) ($deepest['level'] ?? 0)) {
                $deepest = $category;
            }
        }

        return $deepest;
    }
}
