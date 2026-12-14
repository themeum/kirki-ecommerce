<?php

/** Registers the kirki-ecommerce library asset source (kirki_library_asset_sources). */

namespace Kirki\EcommerceElements;

defined('ABSPATH') || exit;

/**
 * Development ecommerce asset provider. Its catalog is served by
 * Http\Controllers\LibraryAssetController (routes/api.php).
 */
class LibraryProvider
{
    /** @return array */
    public function register_source($sources, array $args)
    {
        if (!defined('KIRKI_ECOMMERCE_VERSION') || 'ecommerce' !== ($args['library'] ?? '')) {
            return $sources;
        }

        $sources[] = [
            'id'       => 'kirki-ecommerce',
            'version'  => '0.1.0',
            'endpoint' => rest_url(KIRKI_ECOM_ELEMENTS_REST_NAMESPACE . '/builder-assets'),
        ];

        return $sources;
    }
}
