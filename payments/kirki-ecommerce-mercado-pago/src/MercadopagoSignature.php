<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Verifies the x-signature header of a Mercado Pago webhook.
 *
 * The header is "ts=<milliseconds>,v1=<hex HMAC>". The HMAC-SHA256 with the webhook secret is
 * computed over the manifest "id:<data.id>;request-id:<x-request-id>;ts:<ts>;". The data.id comes
 * from the query string and is lowercased. A part whose value is empty is left out.
 */
class MercadopagoSignature
{
    /**
     * Determine whether a webhook signature is valid.
     *
     * @param string $secret     The webhook secret.
     * @param string $data_id    The data.id query value.
     * @param string $request_id The x-request-id header.
     * @param string $signature  The x-signature header.
     * @return bool
     */
    public static function verify(string $secret, string $data_id, string $request_id, string $signature): bool
    {
        $parts = static::parse($signature);

        if ($secret === '' || $parts['ts'] === '' || $parts['v1'] === '') {
            return false;
        }

        $expected = hash_hmac(MercadopagoConstant::SIGNATURE_ALGORITHM, static::manifest($data_id, $request_id, $parts['ts']), $secret);

        return hash_equals($expected, strtolower($parts['v1']));
    }

    /**
     * Build the signed manifest.
     *
     * @param string $data_id    The data.id query value.
     * @param string $request_id The x-request-id header.
     * @param string $ts         The ts value of the x-signature header.
     * @return string
     */
    public static function manifest(string $data_id, string $request_id, string $ts): string
    {
        $manifest = '';

        foreach (['id' => strtolower($data_id), 'request-id' => $request_id, 'ts' => $ts] as $name => $value) {
            if ($value !== '') {
                $manifest .= $name . ':' . $value . ';';
            }
        }

        return $manifest;
    }

    /**
     * Read the ts and v1 values of an x-signature header.
     *
     * @param string $signature The x-signature header.
     * @return array{ts: string, v1: string}
     */
    protected static function parse(string $signature): array
    {
        $parts = ['ts' => '', 'v1' => ''];

        foreach (explode(',', $signature) as $pair) {
            $pieces = explode('=', trim($pair), 2);

            if (count($pieces) === 2 && array_key_exists($pieces[0], $parts)) {
                $parts[$pieces[0]] = trim($pieces[1]);
            }
        }

        return $parts;
    }
}
