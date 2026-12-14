<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Supports\Facades\Cache;
use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Verifies the AWS SNS signature of an Amazon Pay notification.
 */
class AmazonpayNotificationVerifier
{
    /**
     * Determine whether an SNS message has a valid signature from an Amazon SNS certificate.
     *
     * @param array<string, mixed> $message The decoded SNS message.
     * @return bool
     */
    public function verify(array $message): bool
    {
        $algorithm = AmazonpayConstant::SNS_SIGNATURE_ALGORITHMS[(string) ($message['SignatureVersion'] ?? '')] ?? null;
        $signature = base64_decode((string) ($message['Signature'] ?? ''), true);
        $cert_url = (string) ($message['SigningCertURL'] ?? '');
        $string_to_sign = $this->string_to_sign($message);

        if ($algorithm === null || !is_string($signature) || $signature === '' || $string_to_sign === null || !$this->is_allowed_cert_url($cert_url)) {
            return false;
        }

        $certificate = $this->certificate($cert_url);
        $public_key = $certificate === '' ? false : openssl_pkey_get_public($certificate);

        if ($public_key === false) {
            return false;
        }

        return openssl_verify($string_to_sign, $signature, $public_key, $algorithm) === 1;
    }

    /**
     * Determine whether a certificate URL is an HTTPS .pem file on an Amazon SNS host.
     *
     * @param string $url The SigningCertURL.
     * @return bool
     */
    public function is_allowed_cert_url(string $url): bool
    {
        $parts = wp_parse_url($url);

        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $path = (string) ($parts['path'] ?? '');

        return (bool) preg_match(AmazonpayConstant::SNS_CERT_HOST_PATTERN, (string) ($parts['host'] ?? ''))
            && substr($path, -4) === '.pem';
    }

    /**
     * Build the string that an SNS signature covers.
     *
     * @param array<string, mixed> $message The decoded SNS message.
     * @return string|null Null when the type is unknown or a signed field is missing.
     */
    public function string_to_sign(array $message): ?string
    {
        $type = (string) ($message['Type'] ?? '');

        if ($type === AmazonpayConstant::NOTIFICATION) {
            $fields = AmazonpayConstant::SNS_NOTIFICATION_FIELDS;
        } elseif (in_array($type, [AmazonpayConstant::SUBSCRIPTION_CONFIRMATION, AmazonpayConstant::UNSUBSCRIBE_CONFIRMATION], true)) {
            $fields = AmazonpayConstant::SNS_SUBSCRIPTION_FIELDS;
        } else {
            return null;
        }

        $string = '';

        foreach ($fields as $field) {
            if (!isset($message[$field]) || !is_scalar($message[$field])) {
                if (in_array($field, AmazonpayConstant::SNS_OPTIONAL_FIELDS, true)) {
                    continue;
                }

                return null;
            }

            $string .= $field . "\n" . $message[$field] . "\n";
        }

        return $string;
    }

    /**
     * Get the PEM certificate at a URL, from the cache when it is there.
     *
     * @param string $url The allowed certificate URL.
     * @return string The certificate, or empty when it cannot be loaded.
     */
    protected function certificate(string $url): string
    {
        $key = 'amazon_pay_sns_cert_' . md5($url);

        try {
            $cached = Cache::get($key);

            if (is_string($cached) && $cached !== '') {
                return $cached;
            }

            $response = Http::timeout(AmazonpayConstant::TIMEOUT_SECONDS)->get($url);
            $certificate = (string) $response->body();

            if ((int) $response->status() !== Response::OK || strpos($certificate, '-----BEGIN CERTIFICATE-----') === false) {
                return '';
            }

            Cache::put($key, $certificate, AmazonpayConstant::SNS_CERT_CACHE_SECONDS);

            return $certificate;
        } catch (Throwable $e) {
            return '';
        }
    }
}
