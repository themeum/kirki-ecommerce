<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

use function Kirki\Ecommerce\Framework\throw_anyway;

defined('ABSPATH') || exit;

/**
 * Signs Amazon Pay requests and checkout payloads with AMZN-PAY-RSASSA-PSS-V2.
 *
 * PHP OpenSSL has no PSS padding, so this class encodes the message with EMSA-PSS
 * (RFC 8017, section 9.1.1: SHA-256, MGF1 with SHA-256, a 32-byte salt) and applies the raw RSA
 * private-key operation to it.
 */
class AmazonpaySigner
{
    /** @var string */
    protected string $public_key_id;

    /** @var string */
    protected string $private_key;

    /**
     * @param string $public_key_id The Amazon Pay Public Key ID.
     * @param string $private_key   The PEM private key.
     */
    public function __construct(string $public_key_id, string $private_key)
    {
        $this->public_key_id = $public_key_id;
        $this->private_key = $private_key;
    }

    /**
     * Rebuild a PEM private key, also when a single-line field removed its line breaks.
     *
     * @param string $key The key as the merchant pasted it.
     * @return string The PEM key, or the trimmed input when it has no private key markers.
     */
    public static function normalize_key(string $key): string
    {
        $key = trim($key);

        if (!preg_match('/-----BEGIN ((?:RSA )?PRIVATE KEY)-----(.+?)-----END \1-----/s', $key, $matches)) {
            return $key;
        }

        $body = (string) preg_replace('/\s+/', '', $matches[2]);

        return '-----BEGIN ' . $matches[1] . "-----\n"
            . chunk_split($body, AmazonpayConstant::PEM_LINE_LENGTH, "\n")
            . '-----END ' . $matches[1] . "-----\n";
    }

    /**
     * Determine whether a PEM key is an RSA private key that OpenSSL can read.
     *
     * @param string $key The PEM key.
     * @return bool
     */
    public static function is_valid_key(string $key): bool
    {
        $resource = openssl_pkey_get_private($key);

        if ($resource === false) {
            return false;
        }

        $details = openssl_pkey_get_details($resource);

        return is_array($details) && ($details['type'] ?? null) === OPENSSL_KEYTYPE_RSA;
    }

    /**
     * Get the authorization header value for a request.
     *
     * @param string                $method  The HTTP method.
     * @param string                $url     The full request URL.
     * @param array<string, string> $headers The headers to sign, by name.
     * @param string                $body    The exact request body.
     * @return string
     * @throws Exception If the key cannot sign.
     */
    public function authorization(string $method, string $url, array $headers, string $body): string
    {
        $parts = wp_parse_url($url);
        $query = [];

        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        $canonical_headers = $this->canonical_headers($headers);
        $canonical_request = $this->canonical_request($method, (string) ($parts['path'] ?? ''), $query, $headers, $body);

        return sprintf(
            '%s PublicKeyId=%s, SignedHeaders=%s, Signature=%s',
            AmazonpayConstant::ALGORITHM,
            $this->public_key_id,
            implode(';', array_keys($canonical_headers)),
            $this->sign($canonical_request)
        );
    }

    /**
     * Sign a checkout payload for the Amazon Pay script.
     *
     * The payload must hold no backslash, because Amazon Pay removes escape sequences before it
     * checks the signature.
     *
     * @param string $payload The exact payload JSON that the page passes to the script.
     * @return string The base64 signature.
     * @throws Exception If the key cannot sign.
     */
    public function sign_payload(string $payload): string
    {
        return $this->sign($payload);
    }

    /**
     * Build the canonical request.
     *
     * @param string                $method  The HTTP method.
     * @param string                $path    The URL path.
     * @param array<string, mixed>  $query   The query fields.
     * @param array<string, string> $headers The headers to sign, by name.
     * @param string                $body    The exact request body.
     * @return string
     */
    public function canonical_request(string $method, string $path, array $query, array $headers, string $body): string
    {
        $canonical_headers = $this->canonical_headers($headers);
        $header_lines = '';

        foreach ($canonical_headers as $name => $value) {
            $header_lines .= $name . ':' . $value . "\n";
        }

        return implode("\n", [
            strtoupper($method),
            $path === '' ? '/' : $path,
            $this->canonical_query($query),
            $header_lines,
            implode(';', array_keys($canonical_headers)),
            hash(AmazonpayConstant::HASH_ALGORITHM, $body),
        ]);
    }

    /**
     * Build the string that the signature covers.
     *
     * @param string $data The canonical request or the payload.
     * @return string
     */
    public function string_to_sign(string $data): string
    {
        return AmazonpayConstant::ALGORITHM . "\n" . hash(AmazonpayConstant::HASH_ALGORITHM, $data);
    }

    /**
     * Sign data with RSASSA-PSS.
     *
     * @param string $data The canonical request or the payload.
     * @return string The base64 signature.
     * @throws Exception If the key cannot sign.
     */
    protected function sign(string $data): string
    {
        $key = openssl_pkey_get_private($this->private_key);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if (!is_array($details) || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            throw_anyway(__('The Amazon Pay private key is not valid.', 'kirki-ecommerce-amazon-pay'));
        }

        $modulus_bits = (int) $details['bits'];
        $encoded = str_pad(
            $this->pss_encode($this->string_to_sign($data), $modulus_bits - 1),
            intdiv($modulus_bits + 7, 8),
            "\0",
            STR_PAD_LEFT
        );

        $signature = '';

        if (!openssl_private_encrypt($encoded, $signature, $key, OPENSSL_NO_PADDING)) {
            throw_anyway(__('The Amazon Pay private key could not sign the request.', 'kirki-ecommerce-amazon-pay'));
        }

        return base64_encode($signature);
    }

    /**
     * Encode a message with EMSA-PSS (RFC 8017, section 9.1.1).
     *
     * @param string $message       The message.
     * @param int    $encoded_bits  The maximum bit length of the encoded message.
     * @return string
     * @throws Exception If the key is too short.
     */
    protected function pss_encode(string $message, int $encoded_bits): string
    {
        $encoded_length = intdiv($encoded_bits + 7, 8);
        $hash_length = AmazonpayConstant::HASH_LENGTH;
        $salt_length = AmazonpayConstant::SALT_LENGTH;

        if ($encoded_length < $hash_length + $salt_length + 2) {
            throw_anyway(__('The Amazon Pay private key is too short.', 'kirki-ecommerce-amazon-pay'));
        }

        $message_hash = hash(AmazonpayConstant::HASH_ALGORITHM, $message, true);
        $salt = $this->salt();
        $hash = hash(AmazonpayConstant::HASH_ALGORITHM, str_repeat("\0", 8) . $message_hash . $salt, true);
        $data_block = str_repeat("\0", $encoded_length - $salt_length - $hash_length - 2) . "\x01" . $salt;
        $masked_block = $data_block ^ $this->mgf1($hash, $encoded_length - $hash_length - 1);
        $unused_bits = 8 * $encoded_length - $encoded_bits;
        $masked_block[0] = chr(ord($masked_block[0]) & (0xFF >> $unused_bits));

        return $masked_block . $hash . "\xbc";
    }

    /**
     * Generate a mask with MGF1 and SHA-256.
     *
     * @param string $seed   The seed.
     * @param int    $length The mask length in bytes.
     * @return string
     */
    protected function mgf1(string $seed, int $length): string
    {
        $mask = '';

        for ($counter = 0; strlen($mask) < $length; $counter++) {
            $mask .= hash(AmazonpayConstant::HASH_ALGORITHM, $seed . pack('N', $counter), true);
        }

        return substr($mask, 0, $length);
    }

    /**
     * Get a new random salt.
     *
     * @return string
     */
    protected function salt(): string
    {
        return random_bytes(AmazonpayConstant::SALT_LENGTH);
    }

    /**
     * Get the headers to sign: lowercase names, sorted, without empty values.
     *
     * @param array<string, string> $headers The headers by name.
     * @return array<string, string>
     */
    protected function canonical_headers(array $headers): array
    {
        $canonical = [];

        foreach ($headers as $name => $value) {
            $value = trim((string) $value);

            if ($value !== '') {
                $canonical[strtolower((string) $name)] = $value;
            }
        }

        ksort($canonical);

        return $canonical;
    }

    /**
     * Build the canonical query string: sorted names, RFC 3986 encoded values.
     *
     * @param array<string, mixed> $query The query fields.
     * @return string
     */
    protected function canonical_query(array $query): string
    {
        $pairs = [];

        ksort($query);

        foreach ($query as $name => $value) {
            if (is_scalar($value) && (string) $value !== '') {
                $pairs[] = rawurlencode((string) $name) . '=' . rawurlencode((string) $value);
            }
        }

        return implode('&', $pairs);
    }
}
