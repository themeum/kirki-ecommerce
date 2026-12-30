<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Checks the X-GP-Signature of a Global Payments message: SHA-512 of the JSON body and the App Key.
 */
class GlobalpaymentsSignature
{
    /**
     * Check the signature of a message body. The official samples sign the body as sent, or the
     * body after a JSON re-encode, so both forms are accepted.
     *
     * @param string $body      The raw request body.
     * @param string $signature The X-GP-Signature header value.
     * @param string $app_key   The App Key.
     * @return bool
     */
    public static function is_valid(string $body, string $signature, string $app_key): bool
    {
        if ($body === '' || $signature === '' || $app_key === '') {
            return false;
        }

        $forms = [$body];
        $decoded = json_decode($body);

        if ($decoded !== null) {
            $forms[] = (string) json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        foreach ($forms as $form) {
            if (hash_equals(hash('sha512', $form . $app_key), strtolower($signature))) {
                return true;
            }
        }

        return false;
    }
}
