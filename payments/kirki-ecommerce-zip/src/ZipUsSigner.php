<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Signs and verifies messages of the Zip US gateway (docs.us.zip.co, "Formatting Data for Signature
 * Generation").
 *
 * The signature is base64(HMAC-SHA256(data, secret)). For a JSON body, the data is the whole raw
 * body. For a query string or a form, the data is every key and value except the signature, with the
 * keys sorted, and each key joined to its value with nothing between them.
 */
class ZipUsSigner
{
    /**
     * Sign a string.
     *
     * @param string $data   The data to sign.
     * @param string $secret The shared secret.
     * @return string The base64 signature.
     */
    public static function sign(string $data, string $secret): string
    {
        return base64_encode(hash_hmac(ZipConstant::US_SIGNATURE_ALGORITHM, $data, $secret, true));
    }

    /**
     * Check a signature in constant time.
     *
     * @param string $data      The signed data.
     * @param string $secret    The shared secret.
     * @param string $signature The signature that the message carries.
     * @return bool
     */
    public static function verify(string $data, string $secret, string $signature): bool
    {
        return $signature !== '' && $secret !== '' && hash_equals(static::sign($data, $secret), $signature);
    }

    /**
     * Build the signed string of a set of query or form values.
     *
     * @param array<string, string> $pairs The values by name. The signature value is left out.
     * @return string
     */
    public static function pairs_string(array $pairs): string
    {
        $data = '';

        foreach (static::without_signature($pairs) as $name => $value) {
            $data .= $name . $value;
        }

        return $data;
    }

    /**
     * Check the signature of a raw query string, for example the browser return.
     *
     * The docs do not say whether the values are signed as they were sent or after URL decoding (their
     * samples differ). A signature is accepted when it matches in any of the three readings, and
     * each of them is a real HMAC with the secret. PHP renames a name such as `customer.firstName`,
     * so the raw string is read, not `$_GET`.
     *
     * @param string $raw_query The query string without the leading "?".
     * @param string $secret    The shared secret.
     * @return bool
     */
    public static function verify_query(string $raw_query, string $secret): bool
    {
        $parts = static::split_query($raw_query);
        $signature = '';

        foreach ($parts as [$name, $value]) {
            if (strcasecmp(rawurldecode($name), ZipConstant::US_HEADER_SIGNATURE) === 0) {
                $signature = rawurldecode($value);
            }
        }

        if ($signature === '') {
            return false;
        }

        foreach (['rawurldecode', 'urldecode', 'strval'] as $decode) {
            $pairs = [];

            foreach ($parts as [$name, $value]) {
                $pairs[(string) $decode($name)] = (string) $decode($value);
            }

            if (static::verify(static::pairs_string($pairs), $secret, $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the decoded values of a raw query string, with their original names.
     *
     * @param string $raw_query The query string without the leading "?".
     * @return array<string, string>
     */
    public static function decode_query(string $raw_query): array
    {
        $values = [];

        foreach (static::split_query($raw_query) as [$name, $value]) {
            $values[rawurldecode($name)] = rawurldecode($value);
        }

        return $values;
    }

    /**
     * Split a raw query string into raw name and value pairs.
     *
     * @param string $raw_query The query string without the leading "?".
     * @return array<int, array{0: string, 1: string}>
     */
    protected static function split_query(string $raw_query): array
    {
        $parts = [];

        foreach (explode('&', ltrim($raw_query, '?')) as $part) {
            if ($part === '') {
                continue;
            }

            $pair = explode('=', $part, 2);
            $parts[] = [$pair[0], $pair[1] ?? ''];
        }

        return $parts;
    }

    /**
     * Remove the signature and sort the values by name.
     *
     * @param array<string, string> $pairs
     * @return array<string, string>
     */
    protected static function without_signature(array $pairs): array
    {
        foreach (array_keys($pairs) as $name) {
            if (strcasecmp((string) $name, ZipConstant::US_HEADER_SIGNATURE) === 0) {
                unset($pairs[$name]);
            }
        }

        ksort($pairs, SORT_STRING);

        return $pairs;
    }
}
