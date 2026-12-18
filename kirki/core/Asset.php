<?php

/** Editor and frontend scripts of the ecommerce module. */

namespace Kirki\EcommerceElements;

use Kirki\EcommerceElements\Resource\CurrencyResource;

defined('ABSPATH') || exit;

/**
 * Editor page (?action=kirki): assets/js/kirki-editor.min.js.
 * Canvas iframe (?action=kirki&load_for=kirki-iframe): nothing.
 * Every other page where Kirki loads its frontend script: assets/js/kirki-preview.min.js and
 * assets/css/kirki-preview.min.css. All three are built by kirki/ (npm run build).
 * Both scripts get window.wp_kirki_ecommerce.
 */
class Asset
{
    /** True on the editor page and its canvas iframe. */
    public static function is_editor()
    {
        return isset($_GET['action']) && 'kirki' === sanitize_text_field(wp_unslash($_GET['action'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    /**
     * True while the editor renders library assets on the server: the canvas's instances and the
     * Library cards (/kirki/v1/library-assets/preview, preview-batch).
     */
    public static function is_library_preview()
    {
        $route = (string) ($GLOBALS['wp']->query_vars['rest_route'] ?? '');
        return false !== strpos($route, '/library-assets/preview');
    }

    public function enqueue()
    {
        if (!static::is_editor()) {
            $this->enqueue_preview();
            return;
        }

        $load_for = isset($_GET['load_for']) ? sanitize_text_field(wp_unslash($_GET['load_for'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ('kirki-iframe' !== $load_for) {
            $this->enqueue_editor();
        }
    }

    protected function enqueue_editor()
    {
        $currencies = CurrencyResource::all() ?? [];
        wp_enqueue_script('kirki-ecommerce-elements-editor', KIRKI_ECOMMERCE_ASSETS_URL . '/js/kirki-editor.min.js', ['kirki-editor'], KIRKI_ECOMMERCE_VERSION, true);
        wp_set_script_translations('kirki-ecommerce-elements-editor', 'kirki-ecommerce', KIRKI_ECOMMERCE_PLUGIN_PATH . 'languages');
        wp_localize_script(
            'kirki-ecommerce-elements-editor',
            'wp_kirki_ecommerce',
            [
                'ecommerceAssetBaseUrl' => KIRKI_ECOM_ELEMENTS_URL . 'assets',
                'previewStyleUrl'       => add_query_arg('ver', KIRKI_ECOMMERCE_VERSION, KIRKI_ECOMMERCE_ASSETS_URL . '/css/kirki-preview.min.css'),
                'currencies'            => $currencies,
                'currencyCode'          => $currencies ? CurrencyResource::current_code() : '',
                'currencyPosition'      => CurrencyResource::symbol_position(),
                'restUrl'               => rest_url(KIRKI_ECOM_ELEMENTS_REST_NAMESPACE . '/'),
            ]
        );

        // Kirki prints only the scripts listed in $kirki_editor_assets on the editor page.
        add_action(
            'wp_enqueue_scripts',
            function () {
                global $kirki_editor_assets;
                $kirki_editor_assets['scripts'][] = 'kirki-ecommerce-elements-editor';
            },
            50
        );
    }

    protected function enqueue_preview()
    {
        // The preview scripts run on top of Kirki's frontend script, which loads only on Kirki pages.
        if (!wp_script_is('kirki', 'enqueued')) {
            return;
        }

        wp_enqueue_script('kirki-ecommerce-elements-preview', KIRKI_ECOMMERCE_ASSETS_URL . '/js/kirki-preview.min.js', ['kirki'], KIRKI_ECOMMERCE_VERSION, true);
        wp_set_script_translations('kirki-ecommerce-elements-preview', 'kirki-ecommerce', KIRKI_ECOMMERCE_PLUGIN_PATH . 'languages');
        // Frontend CSS of the preview scripts (src/preview/styles/main.scss), present after a build.
        if (file_exists(KIRKI_ECOMMERCE_ASSETS_PATH . '/css/kirki-preview.min.css')) {
            wp_enqueue_style('kirki-ecommerce-elements-preview', KIRKI_ECOMMERCE_ASSETS_URL . '/css/kirki-preview.min.css', [], KIRKI_ECOMMERCE_VERSION);
        }
        wp_localize_script(
            'kirki-ecommerce-elements-preview',
            'wp_kirki_ecommerce',
            [
                'restUrl'    => rest_url(KIRKI_ECOM_ELEMENTS_REST_NAMESPACE . '/'),
                'nonce'      => wp_create_nonce('wp_rest'),
                'isLoggedIn' => is_user_logged_in(),
                'loginUrl'   => wp_login_url(home_url(add_query_arg([]))),
            ]
        );
    }
}
