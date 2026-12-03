<?php

namespace Kirki\Ecommerce\App\Payment;

defined('ABSPATH') || exit;

/**
 * Maps the released `kirki-<x>` gateway plugin slugs to their `kirki-ecommerce-<x>` slugs.
 *
 * Gateways released before 1.0.4 used the `kirki-` prefix. Such a plugin keeps
 * working until the owner moves it with "Update" in the Payments settings.
 * Remove this class in 2.0.0.
 *
 * @since 1.0.4
 */
class LegacyPaymentGateways
{
    public const OLD_PREFIX = 'kirki-';

    public const NEW_PREFIX = 'kirki-ecommerce-';

    public const SLUGS = [
        'kirki-amazon-pay',
        'kirki-authorizenet',
        'kirki-bkash',
        'kirki-eway',
        'kirki-klarna',
        'kirki-mollie',
        'kirki-payfast',
        'kirki-paymongo',
        'kirki-paystack',
        'kirki-payu',
        'kirki-quickpay',
        'kirki-razorpay',
        'kirki-redsys',
        'kirki-square',
        'kirki-sslcommerz',
        'kirki-stripe',
        'kirki-twocheckout',
    ];

    /**
     * Get the old slug of a new gateway slug.
     *
     * @since 1.0.4
     *
     * @param string $new_slug Gateway slug, e.g. "kirki-ecommerce-stripe".
     * @return string|null The released old slug, or null when the gateway never had one.
     */
    public static function old_slug(string $new_slug)
    {
        if (strpos($new_slug, static::NEW_PREFIX) !== 0) {
            return null;
        }

        $old_slug = static::OLD_PREFIX . substr($new_slug, strlen(static::NEW_PREFIX));

        return in_array($old_slug, static::SLUGS, true) ? $old_slug : null;
    }

    /**
     * Get the new slug of an old gateway slug.
     *
     * @since 1.0.4
     *
     * @param string $old_slug Released old slug, e.g. "kirki-stripe".
     * @return string
     */
    public static function new_slug(string $old_slug)
    {
        return static::NEW_PREFIX . substr($old_slug, strlen(static::OLD_PREFIX));
    }

    /**
     * Point a stored gateway icon URL at the new plugin folder.
     *
     * Orders keep the icon URL from checkout time. When it points into an old
     * gateway folder, that folder no longer exists after the move.
     *
     * @since 1.0.4
     *
     * @param string|null $url Stored icon URL.
     * @return string|null The URL in the new folder, or the URL unchanged.
     */
    public static function icon_url($url)
    {
        if (!is_string($url) || $url === '') {
            return $url;
        }

        foreach (static::SLUGS as $slug) {
            $old_base = plugins_url($slug . '/');

            if (strpos($url, $old_base) === 0) {
                return plugins_url(static::new_slug($slug) . '/') . substr($url, strlen($old_base));
            }
        }

        return $url;
    }
}
