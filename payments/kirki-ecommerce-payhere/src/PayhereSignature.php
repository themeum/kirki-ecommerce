<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * The two MD5 signatures of the PayHere Checkout API.
 *
 * Both are keyed with the upper-case MD5 of the merchant secret. The merchant secret never
 * leaves the server.
 */
class PayhereSignature
{
    /**
     * Get the `hash` of a checkout form.
     *
     * @param string $merchant_id     The PayHere merchant ID.
     * @param string $order_id        The PayHere order ID (the attempt ID).
     * @param string $amount          The amount as it is posted, with two decimals.
     * @param string $currency        The currency code.
     * @param string $merchant_secret The merchant secret of the store's domain.
     * @return string
     */
    public static function checkout_hash(string $merchant_id, string $order_id, string $amount, string $currency, string $merchant_secret): string
    {
        return strtoupper(md5($merchant_id . $order_id . $amount . $currency . static::secret_digest($merchant_secret)));
    }

    /**
     * Get the `md5sig` that PayHere sends with a payment notification.
     *
     * Every value is the text exactly as PayHere posted it. The amount is never re-formatted.
     *
     * @param string $merchant_id     The posted `merchant_id`.
     * @param string $order_id        The posted `order_id`.
     * @param string $amount          The posted `payhere_amount`.
     * @param string $currency        The posted `payhere_currency`.
     * @param string $status_code     The posted `status_code`.
     * @param string $merchant_secret The merchant secret of the store's domain.
     * @return string
     */
    public static function notification_signature(string $merchant_id, string $order_id, string $amount, string $currency, string $status_code, string $merchant_secret): string
    {
        return strtoupper(md5($merchant_id . $order_id . $amount . $currency . $status_code . static::secret_digest($merchant_secret)));
    }

    /**
     * Compare a received signature with the expected one, in constant time and ignoring the case.
     * A missing received signature never matches.
     *
     * @param string $expected The signature that the store computed.
     * @param string $received The signature that PayHere sent.
     * @return bool
     */
    public static function matches(string $expected, string $received): bool
    {
        return $received !== '' && hash_equals(strtoupper($expected), strtoupper($received));
    }

    /**
     * Get the upper-case MD5 of the merchant secret.
     *
     * @param string $merchant_secret
     * @return string
     */
    protected static function secret_digest(string $merchant_secret): string
    {
        return strtoupper(md5($merchant_secret));
    }
}
