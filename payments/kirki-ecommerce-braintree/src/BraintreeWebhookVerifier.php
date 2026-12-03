<?php

namespace Kirki\Ecommerce\Payments;

use SimpleXMLElement;

defined('ABSPATH') || exit;

/**
 * Verifies a Braintree webhook and reads its notification.
 *
 * Braintree posts bt_signature and bt_payload. The signature holds "public_key|hex_hmac" pairs,
 * joined by "&". The HMAC is SHA-1 over the payload, keyed with the raw SHA-1 of the private key.
 * The payload is base64 XML.
 */
class BraintreeWebhookVerifier
{
    /** @var string */
    protected string $public_key;

    /** @var string */
    protected string $private_key;

    /**
     * @param string $public_key  The API public key.
     * @param string $private_key The API private key.
     */
    public function __construct(string $public_key, string $private_key)
    {
        $this->public_key = $public_key;
        $this->private_key = $private_key;
    }

    /**
     * Determine whether a webhook carries a valid signature for this account.
     *
     * @param string $signature The raw bt_signature value.
     * @param string $payload   The raw bt_payload value.
     * @return bool
     */
    public function verify(string $signature, string $payload): bool
    {
        if ($this->public_key === '' || $this->private_key === '' || !preg_match(BraintreeConstant::WEBHOOK_PAYLOAD_PATTERN, $payload)) {
            return false;
        }

        $received = $this->signature_for_public_key($signature);

        if ($received === '') {
            return false;
        }

        $key = sha1($this->private_key, true);

        // The Braintree SDKs accept a payload with or without a trailing line break.
        return hash_equals(hash_hmac('sha1', $payload, $key), $received)
            || hash_equals(hash_hmac('sha1', $payload . "\n", $key), $received);
    }

    /**
     * Read a verified payload as a notification.
     *
     * @param string $payload The raw bt_payload value.
     * @return array<string, mixed>|null The kind, the timestamp and the subject as an array, or
     *                                   null when the payload is not a notification.
     */
    public function parse(string $payload): ?array
    {
        $xml = base64_decode($payload, true);

        // A Braintree notification has no DOCTYPE. Refusing one stops every entity expansion.
        if ($xml === false || $xml === '' || stripos($xml, '<!DOCTYPE') !== false || !function_exists('simplexml_load_string')) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $notification = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$notification instanceof SimpleXMLElement || $notification->getName() !== 'notification') {
            return null;
        }

        return [
            'kind' => trim((string) $notification->kind),
            'timestamp' => trim((string) $notification->timestamp),
            'subject' => isset($notification->subject) ? $this->to_array($notification->subject) : [],
        ];
    }

    /**
     * Get the signature of the pair whose public key is ours.
     *
     * @param string $signature The raw bt_signature value.
     * @return string
     */
    protected function signature_for_public_key(string $signature): string
    {
        foreach (explode('&', $signature) as $pair) {
            $parts = explode('|', $pair, 2);

            if (count($parts) === 2 && hash_equals($this->public_key, $parts[0])) {
                return $parts[1];
            }
        }

        return '';
    }

    /**
     * Turn an XML element into nested arrays of strings, keyed by element name.
     *
     * @param SimpleXMLElement $element
     * @return array<string, mixed>|string
     */
    protected function to_array(SimpleXMLElement $element)
    {
        if ($element->count() === 0) {
            return trim((string) $element);
        }

        $values = [];

        foreach ($element->children() as $name => $child) {
            $values[$name] = $this->to_array($child);
        }

        return $values;
    }
}
