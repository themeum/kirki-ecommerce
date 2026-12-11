<?php

/**
 * Plugin Name:       Kirki eCommerce
 * Description:       Kirki eCommerce is an all-in-one solution that empowers users to build and run professional online stores with an intuitive UX, modern UI, and lightning-fast performance.
 * Version:           1.0.4
 * Author:            Themeum
 * Author URI:        https://www.themeum.com
 * Text Domain:       kirki-ecommerce
 * Requires PHP:      7.4
 * Requires at least: 6.8
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Domain Path:       /languages
 *
 * @package Kirki\Ecommerce
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\KirkiEcommerce;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;
use Kirki\Ecommerce\Framework\Wordpress\Extension;
use Kirki\Ecommerce\Framework\Wordpress\FilterHook;

/**
 * The kirki ecommerce plugin version
 * @var string
 */
define('KIRKI_ECOMMERCE_VERSION', '1.0.4');

/**
 * The kirki ecommerce plugin slug
 * @var string
 */
define('KIRKI_ECOMMERCE_SLUG', 'kirki-ecommerce');

/**
 * The kirki ecommerce plugin file
 * @var string
 */
define('KIRKI_ECOMMERCE_PLUGIN_FILE', __FILE__);

/**
 * The kirki ecommerce plugin path
 * @var string
 */
define('KIRKI_ECOMMERCE_PLUGIN_PATH', plugin_dir_path(KIRKI_ECOMMERCE_PLUGIN_FILE));

/**
 * The kirki ecommerce plugin URL
 * @var string
 */
define('KIRKI_ECOMMERCE_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * The kirki ecommerce plugin assets path
 * @var string
 */
define('KIRKI_ECOMMERCE_ASSETS_URL', plugins_url('assets', KIRKI_ECOMMERCE_PLUGIN_FILE));

/**
 * The kirki ecommerce plugin assets path
 * @var string
 */
define('KIRKI_ECOMMERCE_ASSETS_PATH', KIRKI_ECOMMERCE_PLUGIN_PATH . 'assets');

/**
 * The kirki ecommerce plugin prefix
 * @var string
 */
define('KIRKI_ECOMMERCE_PREFIX', 'kirki_ecommerce_');

/**
 * The kirki ecommerce plugin mode
 * @var string
 */
define('KIRKI_ECOMMERCE_MODE', 'development');

/**
 * The base URL of the remote payment gateway catalog (public S3 bucket).
 * A definition in wp-config.php wins, so local work can use the local S3.
 * @var string
 */
defined('KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL')
    || define('KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL', 'https://kirki-ecommerce.s3.us-east-1.amazonaws.com/gateways');

/**
 * The base URL of the store presets and the sample products (public S3 bucket).
 * A definition in wp-config.php wins.
 * @var string
 */
defined('KIRKI_ECOMMERCE_PRESETS_URL')
    || define('KIRKI_ECOMMERCE_PRESETS_URL', 'https://kirki-ecommerce.s3.us-east-1.amazonaws.com/preconfigured-data');

require_once KIRKI_ECOMMERCE_PLUGIN_PATH . 'vendor/autoload.php';

// The Kirki builder module needs Kirki. Kirki loads after this plugin, so boot the module on plugins_loaded.
ActionHook::add('plugins_loaded', 'kirki_ecommerce_load_kirki_module');

function kirki_ecommerce_load_kirki_module()
{
    if (Extension::is_active('kirki/kirki.php')) {
        \Kirki\EcommerceElements\KirkiCore::bootstrap();
    }
}

// Register activation, deactivation, and uninstall hooks
register_activation_hook(KIRKI_ECOMMERCE_PLUGIN_FILE, [KirkiEcommerce::class, 'handle_activation']);
register_deactivation_hook(KIRKI_ECOMMERCE_PLUGIN_FILE, [KirkiEcommerce::class, 'handle_deactivation']);
register_uninstall_hook(KIRKI_ECOMMERCE_PLUGIN_FILE, [KirkiEcommerce::class, 'handle_uninstallation']);

// Booting the plugin application
ActionHook::add('init', 'kirki_ecommerce_boot_application', 0);

function kirki_ecommerce_boot_application()
{
    // Do not call bootstrap_path() yet —
    // Application instance must be created with the base path before its path helpers are available.
    // Only after instantiation can you safely use bootstrap_path() to resolve the bootstrap directory.
    require_once KIRKI_ECOMMERCE_PLUGIN_PATH . 'bootstrap/app.php';
}

FilterHook::add('plugin_row_meta', 'kirki_ecommerce_plugin_row_meta', 10, 2);

/**
 * Add the plugin row meta
 *
 * @param array $links The plugin row meta links
 * @param string $file The plugin file
 *
 * @return array The plugin row meta links
 */
function kirki_ecommerce_plugin_row_meta($links, $file)
{
    if (strpos($file, KIRKI_ECOMMERCE_SLUG) !== false) {
        $links[] = '<a href="https://kirki.com/wp-content/uploads/2026/11/kirki-ecommerce-user-guide.pdf" target="_blank" rel="noopener noreferrer">Documentation</a>';
    }

    return $links;
}
