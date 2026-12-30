<?php

namespace Kirki\Ecommerce\Payments;

use Exception;
use Kirki\Ecommerce\Framework\Supports\Facades\File;
use Kirki\Ecommerce\Framework\Supports\Facades\Http;

defined('ABSPATH') || exit;

/**
 * Apple Pay merchant validation: gets a merchant session from Apple with the merchant identity
 * certificate.
 *
 * The framework Http client cannot set a client certificate, so this class sets it on the cURL handle
 * with the `http_api_curl` hook. Replace that when the framework supports client certificates.
 */
class OmiseApplePay
{
    /**
     * Rebuild a PEM block, also when a single-line field removed its line breaks.
     *
     * @param string $pem The value as the merchant pasted it.
     * @return string The PEM block, or the trimmed input when it has no PEM markers.
     */
    public static function normalize_pem(string $pem): string
    {
        $pem = trim($pem);

        if (!preg_match('/-----BEGIN ([A-Z ]+)-----(.+?)-----END \1-----/s', $pem, $matches)) {
            return $pem;
        }

        $body = (string) preg_replace('/\s+/', '', $matches[2]);

        return '-----BEGIN ' . $matches[1] . "-----\n"
            . chunk_split($body, OmiseConstant::PEM_LINE_LENGTH, "\n")
            . '-----END ' . $matches[1] . "-----\n";
    }

    /**
     * Determine whether a private key belongs to a certificate.
     *
     * @param string $certificate The PEM certificate.
     * @param string $private_key The PEM private key.
     * @return bool
     */
    public static function key_matches(string $certificate, string $private_key): bool
    {
        if (strpos($certificate, '-----BEGIN CERTIFICATE-----') === false || openssl_pkey_get_private($private_key) === false) {
            return false;
        }

        return openssl_x509_check_private_key($certificate, $private_key);
    }

    /**
     * Determine whether a URL is an Apple Pay gateway. The certificate is sent to no other host.
     *
     * @param string $url The validation URL from the browser.
     * @return bool
     */
    public static function is_gateway_url(string $url): bool
    {
        if (strpos($url, '\\') !== false) {
            return false;
        }

        $parts = wp_parse_url($url);

        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }

        return preg_match(OmiseConstant::APPLEPAY_HOST_PATTERN, (string) ($parts['host'] ?? '')) === 1;
    }

    /**
     * Determine whether this server can send a client certificate.
     *
     * @return bool
     */
    public static function is_supported(): bool
    {
        return function_exists('curl_setopt') && defined('CURLOPT_SSLCERT');
    }

    /**
     * Ask Apple for a merchant session. The certificate and the key exist on disk only during this call.
     *
     * @param string               $url         An Apple Pay gateway URL.
     * @param array<string, mixed> $payload     The session request fields.
     * @param string               $certificate The PEM merchant identity certificate.
     * @param string               $private_key The PEM private key.
     * @return array<string, mixed>
     * @throws Exception If a file cannot be written or Apple does not give a session.
     */
    public function request_session(string $url, array $payload, string $certificate, string $private_key): array
    {
        $files = [];
        $hook = null;

        try {
            foreach ([$certificate, $private_key] as $contents) {
                $files[] = $this->create_file();
                $this->write_file($files[count($files) - 1], $contents);
            }

            $hook = function ($handle, $arguments, $request_url) use ($url, $files) {
                if ($request_url !== $url) {
                    return;
                }

                curl_setopt($handle, CURLOPT_SSLCERT, $files[0]); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- The HTTP API has no argument for a client certificate.
                curl_setopt($handle, CURLOPT_SSLKEY, $files[1]); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- The HTTP API has no argument for a client certificate.
            };

            $this->add_certificate_hook($hook);

            $response = Http::with_options(['redirection' => 0])
                ->accept_json()
                ->timeout(OmiseConstant::TIMEOUT_SECONDS)
                ->as_json()
                ->post($url, $payload);

            $session = $response->json();

            if ((int) $response->status() !== 200 || !is_array($session)) {
                throw new Exception(sprintf('Apple answered with HTTP status %d.', (int) $response->status()));
            }

            return $session;
        } finally {
            if ($hook !== null) {
                $this->remove_certificate_hook($hook);
            }

            foreach ($files as $file) {
                $this->delete_file($file);
            }
        }
    }

    /**
     * Create an empty temporary file that only its owner can read.
     *
     * @return string The file path.
     * @throws Exception If the file cannot be created.
     */
    protected function create_file(): string
    {
        $path = tempnam($this->temp_directory(), 'omise');

        if ($path === false) {
            throw new Exception('A temporary file cannot be created.');
        }

        return $path;
    }

    /**
     * Write into a file from create_file(). This keeps its owner-only mode, which File::put() does not.
     *
     * @param string $path     The file path.
     * @param string $contents The contents.
     * @return void
     * @throws Exception If the file cannot be written.
     */
    protected function write_file(string $path, string $contents): void
    {
        if (file_put_contents($path, $contents) === false) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A private key must stay owner-only, and WP_Filesystem sets a public mode.
            throw new Exception('A temporary file cannot be written.');
        }
    }

    /**
     * Delete a temporary file.
     *
     * @param string $path The file path.
     * @return void
     */
    protected function delete_file(string $path): void
    {
        File::delete($path);
    }

    /**
     * Get the directory for temporary files.
     *
     * @return string
     */
    protected function temp_directory(): string
    {
        return get_temp_dir();
    }

    /**
     * Add the hook that sets the certificate.
     *
     * @param callable $hook
     * @return void
     */
    protected function add_certificate_hook(callable $hook): void
    {
        add_action('http_api_curl', $hook, 10, 3);
    }

    /**
     * Remove the hook that sets the certificate.
     *
     * @param callable $hook
     * @return void
     */
    protected function remove_certificate_hook(callable $hook): void
    {
        remove_action('http_api_curl', $hook, 10);
    }
}
