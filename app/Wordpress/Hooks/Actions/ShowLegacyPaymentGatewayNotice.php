<?php

namespace Kirki\Ecommerce\App\Wordpress\Hooks\Actions;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\WPHookNames;
use Kirki\Ecommerce\App\Payment\LegacyPaymentGateways;
use Kirki\Ecommerce\Framework\Wordpress\BaseHook;
use Kirki\Ecommerce\Framework\Wordpress\Constants\HookTypes;

/**
 * Tells the store owner which payment gateways still use an old `kirki-<x>` plugin slug.
 *
 * @since 1.0.3
 */
class ShowLegacyPaymentGatewayNotice extends BaseHook
{
    /**
     * @inheritDoc
     *
     * @since 1.0.3
     */
    public function get_name()
    {
        return WPHookNames::ADMIN_NOTICES;
    }

    /**
     * @inheritDoc
     *
     * @since 1.0.3
     */
    public function get_type()
    {
        return HookTypes::ACTION;
    }

    /**
     * Print the notice when an old gateway plugin is installed.
     *
     * @since 1.0.3
     *
     * @param mixed ...$args Hook arguments, unused.
     * @return void
     */
    public function handle(...$args)
    {
        if (!current_user_can('install_plugins')) {
            return;
        }

        $names = LegacyPaymentGateways::installed();

        if (empty($names)) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
            esc_html(sprintf(
                /* translators: %s: comma-separated payment gateway plugin names. */
                __('Kirki eCommerce: these payment gateways use an old plugin name and get no more updates: %s.', 'kirki-ecommerce'),
                implode(', ', $names)
            )),
            esc_url(admin_url('admin.php?page=kirki-ecommerce#/settings/payments')),
            esc_html__('Update them on the Payments page. To move an inactive one, activate it first.', 'kirki-ecommerce')
        );
    }
}
