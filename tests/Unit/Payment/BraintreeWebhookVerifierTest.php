<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Kirki\Ecommerce\Payments\BraintreeConstant;
use Kirki\Ecommerce\Payments\BraintreeWebhookVerifier;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['BraintreeConstant', 'BraintreeWebhookVerifier'] as $braintree_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-braintree/src/' . $braintree_class . '.php';
}

class BraintreeWebhookVerifierTest extends TestCase
{
    const PUBLIC_KEY = 'pub_key_abc';
    const PRIVATE_KEY = 'priv_key_secret_xyz';

    // Verify.

    public function test_a_valid_signature_verifies(): void
    {
        $payload = $this->encode($this->local_payment_xml());

        $this->assertTrue($this->verifier()->verify($this->signature($payload), $payload));
    }

    public function test_a_valid_signature_over_a_payload_with_line_breaks_verifies(): void
    {
        // Braintree payloads hold a "\n" after each 60 characters.
        $payload = $this->encode($this->local_payment_xml(), true);

        $this->assertStringContainsString("\n", $payload);
        $this->assertTrue($this->verifier()->verify($this->signature($payload), $payload));
    }

    public function test_a_signature_made_over_the_payload_with_a_trailing_line_break_verifies(): void
    {
        $payload = $this->encode($this->local_payment_xml());

        $this->assertTrue($this->verifier()->verify($this->signature($payload, $payload . "\n"), $payload));
    }

    public function test_the_second_pair_of_a_signature_list_verifies_when_it_is_ours(): void
    {
        $payload = $this->encode($this->local_payment_xml());
        $signature = $this->signature($payload, null, 'other_public_key', 'other_private_key') . '&' . $this->signature($payload);

        $this->assertTrue($this->verifier()->verify($signature, $payload));
    }

    public function test_the_first_pair_of_a_signature_list_verifies_when_it_is_ours(): void
    {
        $payload = $this->encode($this->local_payment_xml());
        $signature = $this->signature($payload) . '&' . $this->signature($payload, null, 'other_public_key', 'other_private_key');

        $this->assertTrue($this->verifier()->verify($signature, $payload));
    }

    public function test_a_pair_for_another_public_key_only_does_not_verify(): void
    {
        $payload = $this->encode($this->local_payment_xml());

        $this->assertFalse($this->verifier()->verify($this->signature($payload, null, 'other_public_key'), $payload));
    }

    public function test_our_public_key_with_a_wrong_hmac_does_not_verify(): void
    {
        $payload = $this->encode($this->local_payment_xml());

        $this->assertFalse($this->verifier()->verify($this->signature($payload, null, static::PUBLIC_KEY, 'wrong_private_key'), $payload));
    }

    public function test_a_changed_payload_does_not_verify(): void
    {
        $payload = $this->encode($this->local_payment_xml());
        $signature = $this->signature($payload);
        $changed = $this->encode(str_replace('PAYID-1', 'PAYID-2', $this->local_payment_xml()));

        $this->assertFalse($this->verifier()->verify($signature, $changed));
    }

    public function test_a_payload_with_an_added_trailing_space_does_not_verify(): void
    {
        $payload = $this->encode($this->local_payment_xml());

        $this->assertFalse($this->verifier()->verify($this->signature($payload), $payload . ' '));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public function bad_payload_character_provider(): array
    {
        return [
            'space' => [' '],
            'less than' => ['<'],
            'dash' => ['-'],
            'underscore' => ['_'],
            'carriage return' => ["\r"],
            'tab' => ["\t"],
            'null byte' => ["\0"],
            'unicode' => ["\u{00e9}"],
        ];
    }

    /**
     * @dataProvider bad_payload_character_provider
     */
    public function test_a_payload_with_a_character_outside_the_base64_set_does_not_verify(string $character): void
    {
        $payload = $this->encode($this->local_payment_xml()) . $character;

        // The signature is valid for this exact payload, so only the character check can refuse it.
        $this->assertFalse($this->verifier()->verify($this->signature($payload), $payload));
    }

    public function test_an_empty_payload_does_not_verify(): void
    {
        $this->assertFalse($this->verifier()->verify($this->signature(''), ''));
    }

    public function test_an_empty_public_key_does_not_verify(): void
    {
        $payload = $this->encode($this->local_payment_xml());
        $verifier = new BraintreeWebhookVerifier('', static::PRIVATE_KEY);

        $this->assertFalse($verifier->verify('|' . hash_hmac('sha1', $payload, sha1(static::PRIVATE_KEY, true)), $payload));
    }

    public function test_an_empty_private_key_does_not_verify(): void
    {
        $payload = $this->encode($this->local_payment_xml());
        $verifier = new BraintreeWebhookVerifier(static::PUBLIC_KEY, '');

        $this->assertFalse($verifier->verify($this->signature($payload, null, static::PUBLIC_KEY, ''), $payload));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public function bad_signature_provider(): array
    {
        return [
            'empty' => [''],
            'no separator' => [static::PUBLIC_KEY],
            'no hmac' => [static::PUBLIC_KEY . '|'],
            'only an ampersand' => ['&'],
        ];
    }

    /**
     * @dataProvider bad_signature_provider
     */
    public function test_a_malformed_signature_does_not_verify(string $signature): void
    {
        $this->assertFalse($this->verifier()->verify($signature, $this->encode($this->local_payment_xml())));
    }

    // Parse.

    public function test_parse_returns_the_kind_timestamp_and_nested_subject(): void
    {
        $parsed = $this->verifier()->parse($this->encode($this->local_payment_xml()));

        $this->assertSame('local_payment_completed', $parsed['kind']);
        $this->assertSame('2026-12-02T10:00:00Z', $parsed['timestamp']);
        $this->assertSame(
            ['local-payment' => ['payment-id' => 'PAYID-1', 'payment-method-nonce' => 'nonce-1']],
            $parsed['subject']
        );
    }

    public function test_parse_reads_a_payload_with_line_breaks(): void
    {
        $parsed = $this->verifier()->parse($this->encode($this->local_payment_xml(), true));

        $this->assertSame('local_payment_completed', $parsed['kind']);
        $this->assertSame('PAYID-1', $parsed['subject']['local-payment']['payment-id']);
    }

    public function test_parse_reads_a_transaction_subject_with_deep_hyphenated_names(): void
    {
        $xml = '<notification><timestamp type="datetime">2026-12-02T10:00:00Z</timestamp><kind>transaction_settled</kind>'
            . '<subject><transaction><id>tx-1</id><order-id>7-abcdef123456</order-id><status>settled</status>'
            . '<amount>10.00</amount><credit-card><last-4>1111</last-4></credit-card></transaction></subject></notification>';

        $parsed = $this->verifier()->parse($this->encode($xml));

        $this->assertSame('transaction_settled', $parsed['kind']);
        $this->assertSame(
            [
                'transaction' => [
                    'id' => 'tx-1',
                    'order-id' => '7-abcdef123456',
                    'status' => 'settled',
                    'amount' => '10.00',
                    'credit-card' => ['last-4' => '1111'],
                ],
            ],
            $parsed['subject']
        );
    }

    public function test_parse_reads_a_check_notification(): void
    {
        $xml = '<notification><timestamp type="datetime">2026-12-02T10:00:00Z</timestamp><kind>check</kind><subject><check type="boolean">true</check></subject></notification>';

        $parsed = $this->verifier()->parse($this->encode($xml));

        $this->assertSame(BraintreeConstant::WEBHOOK_KIND_CHECK, $parsed['kind']);
        $this->assertSame(['check' => 'true'], $parsed['subject']);
    }

    public function test_parse_gives_an_empty_subject_when_there_is_none(): void
    {
        $xml = '<notification><timestamp>2026-12-02T10:00:00Z</timestamp><kind>check</kind></notification>';

        $this->assertSame([], $this->verifier()->parse($this->encode($xml))['subject']);
    }

    public function test_parse_trims_values(): void
    {
        $xml = "<notification><timestamp> 2026-12-02T10:00:00Z </timestamp><kind>\n check \n</kind><subject><check>true</check></subject></notification>";

        $parsed = $this->verifier()->parse($this->encode($xml));

        $this->assertSame('check', $parsed['kind']);
        $this->assertSame('2026-12-02T10:00:00Z', $parsed['timestamp']);
    }

    public function test_parse_of_broken_base64_is_null(): void
    {
        $this->assertNull($this->verifier()->parse('not*base64!'));
    }

    public function test_parse_of_an_empty_payload_is_null(): void
    {
        $this->assertNull($this->verifier()->parse(''));
    }

    public function test_parse_of_a_non_notification_root_is_null(): void
    {
        $this->assertNull($this->verifier()->parse($this->encode('<other><kind>check</kind></other>')));
    }

    public function test_parse_of_text_that_is_not_xml_is_null(): void
    {
        $this->assertNull($this->verifier()->parse($this->encode('plain text, not xml')));
    }

    public function test_parse_of_broken_xml_is_null(): void
    {
        $this->assertNull($this->verifier()->parse($this->encode('<notification><kind>check</notification>')));
    }

    public function test_parse_does_not_expand_an_external_entity(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'braintree-xxe');
        file_put_contents($file, 'SECRET-FILE-CONTENT-123');

        try {
            $xml = '<!DOCTYPE notification [<!ENTITY x SYSTEM "file://' . $file . '">]>'
                . '<notification><timestamp>2026-12-02T10:00:00Z</timestamp><kind>check</kind>'
                . '<subject><local-payment><payment-id>before-&x;-after</payment-id></local-payment></subject></notification>';

            $parsed = $this->verifier()->parse($this->encode($xml));
        } finally {
            unlink($file);
        }

        $this->assertStringNotContainsString('SECRET-FILE-CONTENT-123', (string) json_encode($parsed));
    }

    // Helpers.

    protected function verifier(): BraintreeWebhookVerifier
    {
        return new BraintreeWebhookVerifier(static::PUBLIC_KEY, static::PRIVATE_KEY);
    }

    protected function local_payment_xml(): string
    {
        return '<notification><timestamp type="datetime">2026-12-02T10:00:00Z</timestamp><kind>local_payment_completed</kind>'
            . '<subject><local-payment><payment-id>PAYID-1</payment-id><payment-method-nonce>nonce-1</payment-method-nonce></local-payment></subject></notification>';
    }

    /**
     * Base64 encode like Braintree: with chunk_split() style line breaks when asked.
     */
    protected function encode(string $xml, bool $chunked = false): string
    {
        $encoded = base64_encode($xml);

        return $chunked ? chunk_split($encoded, 60, "\n") : $encoded;
    }

    /**
     * Build a "public|hmac" signature. The HMAC covers $signed (default: the payload).
     */
    protected function signature(string $payload, ?string $signed = null, string $public_key = self::PUBLIC_KEY, string $private_key = self::PRIVATE_KEY): string
    {
        return $public_key . '|' . hash_hmac('sha1', $signed ?? $payload, sha1($private_key, true));
    }
}
