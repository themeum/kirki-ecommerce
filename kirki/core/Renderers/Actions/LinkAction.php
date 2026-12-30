<?php

/** Actions that link to a store page: view-cart-link, checkout, continue-shopping, view-wishlist, login. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\Ecommerce\App\Supports\Url;
use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Sets href to the store page of the action's type. Used with tag a, so these links need no
 * script. Without the ecommerce plugin, or for an unknown type, the element stays as designed.
 */
class LinkAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $url = $this->url();
        if ('' !== $url) {
            $tags->set_attribute('href', esc_url($url));
        }
    }

    protected function url(): string
    {
        if (!class_exists(Url::class)) {
            return '';
        }

        switch ($this->type) {
            case 'view-cart':
            case 'view-cart-link':
                return (string) Url::get_cart_url();
            case 'checkout':
                return (string) Url::get_checkout_url();
            case 'continue-shopping':
                return (string) Url::get_shop_url();
            case 'view-wishlist':
                return (string) Url::get_account_url('wishlist');
            case 'login':
                return (string) Url::get_login_url($this->current_page_url());
            default:
                return '';
        }
    }

    /** The page the shopper is on. In a REST request (GET /global-assets) that is the page that called it. */
    protected function current_page_url(): string
    {
        if (defined('REST_REQUEST') && REST_REQUEST) {
            $referer = wp_get_referer();
            return $referer ? $referer : home_url('/');
        }

        return home_url(add_query_arg([]));
    }
}
