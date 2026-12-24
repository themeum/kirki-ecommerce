<?php

namespace Kirki\Ecommerce\App\Payment;

defined('ABSPATH') || exit;

use Exception;
use Kirki\Ecommerce\Framework\Supports\Facades\File;
use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use WP_Error;

use function Kirki\Ecommerce\Framework\app;

/**
 * Finds updates for the installed payment gateway plugins from the remote catalog.
 *
 * A gateway plugin lives at `<slug>/<slug>.php`. It has an update when the
 * catalog version is greater than its `Version` header. An update is blocked
 * when the store does not meet the catalog `requires_*` values.
 *
 * @since 1.0.1
 */
class PaymentGatewayUpdates
{
    /** @var PaymentGatewayCatalog */
    protected $catalog;

    /**
     * Create the update finder.
     *
     * @since 1.0.1
     *
     * @param PaymentGatewayCatalog|null $catalog Remote gateway catalog; the default one is used when omitted.
     */
    public function __construct(?PaymentGatewayCatalog $catalog = null)
    {
        $this->catalog = $catalog ?: new PaymentGatewayCatalog();
    }

    /**
     * Get the plugin basename of a catalog gateway.
     *
     * @since 1.0.1
     *
     * @param string $slug Gateway plugin slug.
     * @return string Plugin basename, e.g. "kirki-stripe/kirki-stripe.php".
     */
    public static function plugin_basename(string $slug)
    {
        return $slug . '/' . $slug . '.php';
    }

    /**
     * Get the update state of each catalog gateway, keyed by gateway ID.
     *
     * A catalog that cannot be loaded gives an empty list, so a WordPress
     * update check never fails because of the gateway server.
     *
     * @since 1.0.1
     *
     * @return array<string, array<string, mixed>> Each state has gateway, plugin, installed_version, update_available, update_blocked_reason and is_legacy.
     */
    public function states()
    {
        try {
            $gateways = $this->catalog->all();
        } catch (Exception $exception) {
            return [];
        }

        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $plugins = get_plugins();
        $states = [];

        foreach ($gateways as $gateway) {
            $states[$gateway['id']] = $this->state($gateway, $plugins);
        }

        return $states;
    }

    /**
     * Get the update state of one gateway.
     *
     * When the gateway is still installed under its old `kirki-<x>` slug, the
     * state points at that plugin, `is_legacy` is true, and the update is the
     * move to the new slug, whatever the installed version is.
     *
     * @since 1.0.1
     *
     * @param array<string, string>               $gateway Catalog entry.
     * @param array<string, array<string, mixed>> $plugins Installed plugins, as `get_plugins()` returns them.
     * @return array<string, mixed> Keys: gateway, plugin, installed_version, update_available, update_blocked_reason, is_legacy.
     */
    public function state(array $gateway, array $plugins)
    {
        $old_slug = LegacyPaymentGateways::old_slug($gateway['slug']);
        $old_plugin = $old_slug !== null ? static::plugin_basename($old_slug) : null;
        $is_legacy = $old_plugin !== null && isset($plugins[$old_plugin]);
        $plugin = $is_legacy ? $old_plugin : static::plugin_basename($gateway['slug']);
        $installed_version = isset($plugins[$plugin]['Version']) ? (string) $plugins[$plugin]['Version'] : null;
        $is_newer = $installed_version !== null
            && $gateway['version'] !== ''
            && version_compare($gateway['version'], $installed_version, '>');
        $has_update = $is_legacy || $is_newer;
        $blocked_reason = $has_update ? $this->blocked_reason($gateway) : null;

        return [
            'gateway' => $gateway,
            'plugin' => $plugin,
            'installed_version' => $installed_version,
            'update_available' => $has_update && $blocked_reason === null,
            'update_blocked_reason' => $blocked_reason,
            'is_legacy' => $is_legacy,
        ];
    }

    /**
     * Get the first requirement of a gateway that the store does not meet.
     *
     * The reason names the required and the running version, and tells the admin
     * what to do before the gateway can update.
     *
     * @since 1.0.1
     *
     * @param array<string, string> $gateway Catalog entry.
     * @return string|null Null when all requirements are met.
     */
    public function blocked_reason(array $gateway)
    {
        $requirements = [
            [
                $gateway['requires_kirki_ecommerce'] ?? '',
                app()->version(),
                /* translators: 1: minimum Kirki eCommerce version, 2: installed Kirki eCommerce version. */
                __('This update needs Kirki eCommerce %1$s or newer (you have %2$s). Update Kirki eCommerce first, then update this gateway.', 'kirki-ecommerce'),
            ],
            [
                $gateway['requires_wp'] ?? '',
                get_bloginfo('version'),
                /* translators: 1: minimum WordPress version, 2: installed WordPress version. */
                __('This update needs WordPress %1$s or newer (you have %2$s). Update WordPress first, then update this gateway.', 'kirki-ecommerce'),
            ],
            [
                $gateway['requires_php'] ?? '',
                PHP_VERSION,
                /* translators: 1: minimum PHP version, 2: running PHP version. */
                __('This update needs PHP %1$s or newer (you have %2$s). Ask your hosting provider to upgrade PHP, then update this gateway.', 'kirki-ecommerce'),
            ],
        ];

        foreach ($requirements as list($required, $running, $message)) {
            if ($required !== '' && version_compare($running, $required, '<')) {
                return sprintf($message, $required, $running);
            }
        }

        return null;
    }

    /**
     * Download a catalog gateway package and check its checksum.
     *
     * @since 1.0.1
     *
     * @param string $download_url Package URL. It must be a catalog download URL.
     * @return string|WP_Error Path of the verified temporary file, or the reason it failed.
     */
    public function verified_package(string $download_url)
    {
        try {
            $gateway = $this->catalog->find_by_download_url($download_url);
        } catch (Exception $exception) {
            return new WP_Error('kirki_payment_package_unverified', $exception->getMessage());
        }

        if (!$gateway) {
            return new WP_Error(
                'kirki_payment_package_unknown',
                __('The payment method package is not in the payment gateway list.', 'kirki-ecommerce')
            );
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        $package_file = wp_tempnam($download_url);
        $response = Http::with_options(['timeout' => 300, 'stream' => true, 'filename' => $package_file])
            ->get($download_url);

        if (!$response->successful()) {
            File::delete($package_file);

            return new WP_Error('kirki_payment_package_download_failed', __('Could not download the payment method package.', 'kirki-ecommerce'));
        }

        if (!hash_equals($gateway['sha256'], File::hash($package_file, 'sha256'))) {
            File::delete($package_file);

            return new WP_Error('kirki_payment_package_integrity', __('The payment method package failed the integrity check.', 'kirki-ecommerce'));
        }

        return $package_file;
    }
}
