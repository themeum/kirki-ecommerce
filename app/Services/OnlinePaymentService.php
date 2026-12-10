<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\App\Constants\OptionKeys;
use Kirki\Ecommerce\Framework\Collections\Collection;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Wordpress\Extension;
use Kirki\Ecommerce\App\Payment\PaymentGatewayCatalog;
use Kirki\Ecommerce\App\Payment\PaymentGatewayUpdates;
use Kirki\Ecommerce\App\Payment\PaymentProvider;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Framework\Supports\Facades\File;
use Kirki\Ecommerce\Framework\Supports\Facades\Option;
use Exception;
use function Kirki\Ecommerce\Framework\collection;
use function Kirki\Ecommerce\Framework\throw_anyway;
use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Manages online payment providers: discovery, installation, settings and enabling.
 *
 * @since 1.0.0
 */
class OnlinePaymentService
{
    /** @var \Kirki\Ecommerce\App\AppSettings */
    protected $settings;

    /** @var PaymentGatewayCatalog */
    protected $catalog;

    /** @var PaymentGatewayUpdates */
    protected $updates;

    /**
     * Create the service and load the payment settings.
     *
     * @since 1.0.0
     *
     * @param PaymentGatewayCatalog|null $catalog Remote gateway catalog; the default one is used when omitted.
     */
    public function __construct(?PaymentGatewayCatalog $catalog = null)
    {
        $this->settings = Settings::get(OptionKeys::PAYMENT_SETTINGS);
        $this->catalog = $catalog ?: new PaymentGatewayCatalog();
        $this->updates = new PaymentGatewayUpdates($this->catalog);
    }

    /**
     * Get the gateways the remote catalog offers, each flagged with its installed and update state.
     *
     * The update fields are set only for installed gateways. The bundled
     * gateways come first and replace catalog entries with the same ID.
     *
     * @since 1.0.0
     * @since 1.0.4 Lists the bundled gateways too.
     *
     * @return Collection Collection of catalog entries.
     * @throws Exception When the catalog cannot be loaded.
     */
    public function all_installable_providers()
    {
        $bundled_ids = $this->bundled_ids();
        $gateways = collection($this->catalog->all())->reject(fn($gateway) => in_array($gateway['id'], $bundled_ids, true));
        $plugins = $this->installed_plugins();

        $bundled = collection(Payment::bundled_providers())->map(fn($provider) => [
            'id' => $provider->id(),
            'name' => $provider->title(),
            'description' => $provider->description(),
            'version' => '',
            'icon_url' => $provider->icon(),
            'is_installed' => (bool) Payment::get_provider($provider->id()),
            'installed_version' => null,
            'update_available' => false,
            'update_blocked_reason' => null,
        ]);

        return $bundled->merge($gateways->map(function ($gateway) use ($plugins) {
            $is_installed = (bool) Payment::get_provider($gateway['id']);
            $state = $this->updates->state($gateway, $plugins);

            $gateway['is_installed'] = $is_installed;
            $gateway['installed_version'] = $is_installed ? $state['installed_version'] : null;
            $gateway['update_available'] = $is_installed && $state['update_available'];
            $gateway['update_blocked_reason'] = $is_installed ? $state['update_blocked_reason'] : null;

            return $gateway;
        }))->values();
    }

    /**
     * Install and activate an online payment gateway from the remote catalog.
     *
     * The download URL always comes from the catalog, never from the caller.
     * The catalog cache is dropped first, so the checksum matches the zip on the server now.
     * The zip is installed only when its SHA-256 hash matches the catalog.
     * A removed bundled gateway is added back without the catalog or a download.
     *
     * @since 1.0.0
     * @since 1.0.4 Adds a removed bundled gateway back.
     *
     * @param string $id Payment provider ID.
     * @return PaymentProvider|null
     * @throws HttpException When the gateway is installed, unknown, untrusted, corrupt or fails to install.
     * @throws NotFoundException When the catalog does not offer the gateway.
     */
    public function install(string $id)
    {
        throw_if((bool) Payment::get_provider($id), __('Payment method already installed.', 'kirki-ecommerce'), HttpException::class, Response::CONFLICT);

        if (in_array($id, $this->bundled_ids(), true)) {
            $this->set_removed_provider_ids(array_diff(Payment::removed_provider_ids(), [$id]));

            return $this->find_or_fail($id);
        }

        $this->catalog->flush();

        $gateway = $this->catalog->find($id);

        throw_if(!$gateway, __('Payment method not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);
        throw_if(
            !PaymentGatewayCatalog::is_trusted_url($gateway['download_url'], $this->catalog->base_url()),
            __('The payment method package is not from a trusted source.', 'kirki-ecommerce'),
            Exception::class,
            Response::BAD_REQUEST
        );

        $this->install_package($gateway['download_url']);

        $this->catalog->flush();
        Payment::init_registry();

        $provider = $this->find($id);

        throw_if(!$provider, __('The payment method was installed but did not register.', 'kirki-ecommerce'), Exception::class, Response::INTERNAL_SERVER_ERROR);

        return $provider;
    }

    /**
     * Update the plugin of an installed online payment gateway to the catalog version.
     *
     * The download URL always comes from the catalog, never from the caller.
     * The catalog cache is dropped first, so the update uses the newest entry.
     * The gateway stays active and keeps its saved settings.
     * A gateway that is still installed under its old `kirki-<x>` slug is moved to the new slug.
     *
     * @since 1.0.1
     *
     * @param string $id Payment provider ID.
     * @return PaymentProvider
     * @throws NotFoundException When the gateway is not installed or the catalog does not offer it.
     * @throws HttpException When the gateway is up to date.
     * @throws Exception When the update is blocked, untrusted, corrupt or fails to install.
     */
    public function update_plugin(string $id)
    {
        $this->find_or_fail($id);
        $this->catalog->flush();

        $gateway = $this->catalog->find($id);

        throw_if(!$gateway, __('Payment method not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        $state = $this->updates->state($gateway, $this->installed_plugins());

        throw_if($state['update_blocked_reason'] !== null, (string) $state['update_blocked_reason'], Exception::class, Response::BAD_REQUEST);
        throw_if(!$state['update_available'], __('This payment method is already up to date.', 'kirki-ecommerce'), HttpException::class, Response::CONFLICT);
        throw_if(
            !PaymentGatewayCatalog::is_trusted_url($gateway['download_url'], $this->catalog->base_url()),
            __('The payment method package is not from a trusted source.', 'kirki-ecommerce'),
            Exception::class,
            Response::BAD_REQUEST
        );

        if ($state['is_legacy']) {
            $this->move_plugin($gateway, $state['plugin']);
        } else {
            $this->install_package($gateway['download_url']);
        }

        $this->catalog->flush();
        Payment::init_registry();

        return $this->find_or_fail($id);
    }

    /**
     * Replace an old-slug gateway plugin with the new-slug catalog package.
     *
     * The new plugin is installed inactive. When the old plugin was active, the
     * new basename takes its place in `active_plugins` (site) and in
     * `active_sitewide_plugins` (network), so the new code loads from the next
     * request and never runs next to the old code. Then the old plugin is
     * deleted. A failure before the swap leaves the old plugin as it was.
     *
     * @since 1.0.4
     *
     * @param array<string, string> $gateway    Catalog entry of the new slug.
     * @param string                $old_plugin Basename of the old plugin, e.g. "kirki-stripe/kirki-stripe.php".
     * @return void
     * @throws Exception When the package is untrusted or a step fails.
     */
    protected function move_plugin(array $gateway, string $old_plugin)
    {
        throw_if(
            !PaymentGatewayCatalog::is_trusted_url($gateway['download_url'], $this->catalog->base_url()),
            __('The payment method package is not from a trusted source.', 'kirki-ecommerce'),
            Exception::class,
            Response::BAD_REQUEST
        );

        $new_plugin = PaymentGatewayUpdates::plugin_basename($gateway['slug']);
        $active_plugins = (array) Option::get('active_plugins', [], false);
        $position = array_search($old_plugin, $active_plugins, true);
        $network_plugins = (array) Option::get_site('active_sitewide_plugins', [], false);

        $this->install_package($gateway['download_url'], false);

        if ($position !== false) {
            $active_plugins[$position] = $new_plugin;
            Option::set('active_plugins', array_values(array_unique($active_plugins)), null, false);
        }

        if (isset($network_plugins[$old_plugin])) {
            $moved = [];

            // Keep the key order and the activation time of the old entry.
            foreach ($network_plugins as $plugin => $activated_at) {
                $moved[$plugin === $old_plugin ? $new_plugin : $plugin] = $activated_at;
            }

            Option::set_site('active_sitewide_plugins', $moved, false);
        }

        Extension::remove($old_plugin);
    }

    /**
     * Get the IDs of the bundled gateways.
     *
     * @since 1.0.4
     *
     * @return string[]
     */
    protected function bundled_ids()
    {
        return array_map(fn($provider) => $provider->id(), Payment::bundled_providers());
    }

    /**
     * Save the removed bundled gateway IDs and rebuild the provider registry.
     *
     * @since 1.0.4
     *
     * @param string[] $ids Removed bundled gateway IDs.
     * @return void
     */
    protected function set_removed_provider_ids(array $ids)
    {
        $this->settings->set(['removed_providers' => array_values(array_unique($ids))]);

        Payment::init_registry();
    }

    /**
     * Get the installed plugins, keyed by plugin basename.
     *
     * @since 1.0.1
     *
     * @return array<string, array<string, mixed>>
     */
    protected function installed_plugins()
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        return get_plugins();
    }

    /**
     * Deactivate and delete the plugin of an installed online payment gateway.
     *
     * A bundled gateway has no plugin of its own, so it is only marked as
     * removed and is no longer registered.
     * The saved gateway settings stay in the database, so installing the
     * gateway again restores them.
     *
     * @since 1.0.0
     * @since 1.0.4 Removes bundled gateways instead of rejecting them.
     *
     * @param string $id Payment provider ID.
     * @return bool Always true.
     * @throws NotFoundException When no online provider has that ID.
     * @throws Exception When the plugin cannot be found or removed.
     */
    public function uninstall(string $id)
    {
        $provider = $this->find_or_fail($id);

        if (in_array($id, $this->bundled_ids(), true)) {
            $this->set_removed_provider_ids(array_merge(Payment::removed_provider_ids(), [$id]));

            return true;
        }

        $plugin_basename = $this->find_plugin_basename($provider);

        throw_if(
            !$plugin_basename,
            __('This payment method cannot be removed.', 'kirki-ecommerce'),
            Exception::class,
            Response::BAD_REQUEST
        );

        Extension::deactivate($plugin_basename);
        Extension::remove($plugin_basename);

        return true;
    }

    /**
     * Find the basename of the plugin that registers a provider.
     *
     * The plugin folder is taken from the file of the provider class. Classes
     * outside the plugins folder, or inside this plugin, have no basename.
     *
     * @since 1.0.0
     *
     * @param PaymentProvider $provider Payment provider.
     * @return string|null Plugin basename, e.g. "kirki-stripe/kirki-stripe.php".
     */
    protected function find_plugin_basename(PaymentProvider $provider)
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $class_file = (new \ReflectionClass($provider))->getFileName();
        $plugins_dir = trailingslashit(wp_normalize_path(WP_PLUGIN_DIR));
        $class_file = wp_normalize_path((string) $class_file);

        if (strpos($class_file, $plugins_dir) !== 0) {
            return null;
        }

        $folder = explode('/', substr($class_file, strlen($plugins_dir)))[0];

        if ($folder === dirname(plugin_basename(KIRKI_ECOMMERCE_PLUGIN_FILE))) {
            return null;
        }

        foreach (array_keys(get_plugins()) as $plugin_basename) {
            if (strpos($plugin_basename, $folder . '/') === 0) {
                return $plugin_basename;
            }
        }

        return null;
    }

    /**
     * Download, verify, install and activate a catalog gateway package.
     *
     * The verified local file is given to the extension API, so the file that
     * was hashed is the file that is installed. A local path is not under the
     * catalog base URL, so the global package check does not download it again.
     *
     * @since 1.0.0
     *
     * @param string $download_url Catalog download URL.
     * @param bool   $activate     Whether to activate the plugin after the install.
     * @return void
     * @throws Exception When the download fails, the checksum does not match, or the install or activation fails.
     */
    protected function install_package(string $download_url, bool $activate = true)
    {
        $package_file = $this->updates->verified_package($download_url);

        if (is_wp_error($package_file)) {
            $code = $package_file->get_error_code() === 'kirki_payment_package_integrity' ? Response::BAD_REQUEST : Response::SERVICE_UNAVAILABLE;

            throw_anyway($package_file->get_error_message(), Exception::class, $code);
        }

        try {
            Extension::install($package_file, $activate, true);
        } finally {
            File::delete($package_file);
        }
    }

    /**
     * Get the online payment providers that the settings list.
     *
     * @since 1.0.0
     *
     * @return Collection<PaymentProvider>
     */
    public function get()
    {
        return collection(Payment::get_online_providers())->filter(fn($provider) => $provider->is_listed())->values();
    }

    /**
     * Find an online payment provider by ID.
     *
     * @since 1.0.0
     *
     * @param string $id Payment provider ID.
     * @return PaymentProvider|null Null when the provider does not exist or is an offline one.
     */
    public function find(string $id)
    {
        $provider = Payment::get_provider($id);

        if (!$provider || $provider->is_offline()) {
            return null;
        }

        return $provider;
    }

    /**
     * Find an online payment provider by ID or throw an exception.
     *
     * @since 1.0.0
     *
     * @param string $id Payment provider ID.
     * @return PaymentProvider
     * @throws NotFoundException When no online provider has that ID.
     */
    public function find_or_fail(string $id)
    {
        $provider = $this->find($id);

        throw_if(!$provider, __('Payment method not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        return $provider;
    }

    /**
     * Update an online payment provider's settings.
     *
     * @since 1.0.0
     *
     * @param string               $id   Payment provider ID.
     * @param array<string, mixed> $data Settings to save.
     * @return PaymentProvider
     * @throws NotFoundException When no online provider has that ID.
     */
    public function update(string $id, array $data)
    {
        $provider = $this->find_or_fail($id);

        $provider->save_settings($data);

        return $provider;
    }

    /**
     * Enable or disable an online payment provider.
     *
     * @since 1.0.0
     *
     * @param string $id         Payment provider ID.
     * @param bool   $is_enabled Whether the provider should be enabled.
     * @return bool Always true.
     * @throws NotFoundException When no online provider has that ID.
     */
    public function set_enabled(string $id, bool $is_enabled)
    {
        $provider = $this->find_or_fail($id);

        $provider->set_is_enabled($is_enabled);

        return true;
    }
}
