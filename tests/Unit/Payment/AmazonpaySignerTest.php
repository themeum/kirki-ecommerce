<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\Payments\AmazonpayConstant;
use Kirki\Ecommerce\Payments\AmazonpaySigner;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['AmazonpayConstant', 'AmazonpaySigner'] as $amazonpay_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-amazon-pay/src/' . $amazonpay_class . '.php';
}

class AmazonpaySignerTest extends TestCase
{
    const KEY_ID = 'SANDBOX-AHXYZ123';
    const EMPTY_BODY_HASH = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';
    const SIGNED_HEADERS = 'accept;content-type;x-amz-pay-date;x-amz-pay-host;x-amz-pay-region';
    const URL = 'https://pay-api.amazon.com/v2/checkoutSessions/abc-123/complete';

    /** @var array<string, array{0: string, 1: string}> Key cache by name: private PEM and public PEM. */
    protected static $keys = [];

    /** @var string[] */
    protected $temp_files = [];

    protected function tearDown(): void
    {
        foreach ($this->temp_files as $file) {
            if (is_dir($file)) {
                rmdir($file);
            } elseif (file_exists($file)) {
                unlink($file);
            }
        }

        $this->temp_files = [];

        parent::tearDown();
    }

    // Canonical request, string to sign, authorization.

    public function test_canonical_request_has_the_expected_layout(): void
    {
        $request = $this->signer_for_any_key()->canonical_request('post', '/v2/checkoutSessions/abc-123/complete', [], $this->headers(), '{"a":1}');

        $expected = implode("\n", [
            'POST',
            '/v2/checkoutSessions/abc-123/complete',
            '',
            'accept:application/json',
            'content-type:application/json',
            'x-amz-pay-date:20260101T000000Z',
            'x-amz-pay-host:pay-api.amazon.com',
            'x-amz-pay-region:na',
            '',
            static::SIGNED_HEADERS,
            hash('sha256', '{"a":1}'),
        ]);

        $this->assertSame($expected, $request);
    }

    public function test_canonical_request_of_an_empty_body_uses_the_empty_sha256(): void
    {
        $request = $this->signer_for_any_key()->canonical_request('GET', '/v2/x', [], $this->headers(), '');
        $lines = explode("\n", $request);

        $this->assertSame(static::EMPTY_BODY_HASH, end($lines));
        $this->assertSame(static::EMPTY_BODY_HASH, hash('sha256', ''));
    }

    public function test_canonical_request_lowercases_and_sorts_headers_and_drops_empty_ones(): void
    {
        $headers = [
            'X-Amz-Pay-Region' => 'na',
            'Content-Type' => 'application/json',
            'X-Amz-Pay-Idempotency-Key' => '',
            'Accept' => 'application/json',
            'X-Amz-Pay-Host' => 'pay-api.amazon.com',
            'X-Amz-Pay-Date' => '20260101T000000Z',
            'X-Not-Wanted' => '   ',
        ];

        $request = $this->signer_for_any_key()->canonical_request('POST', '/p', [], $headers, '');

        $this->assertStringContainsString("\n\n" . static::SIGNED_HEADERS . "\n", $request);
        $this->assertStringNotContainsString('idempotency', $request);
        $this->assertStringNotContainsString('x-not-wanted', $request);
    }

    public function test_canonical_request_inserts_the_idempotency_key_header_in_sorted_position(): void
    {
        $headers = $this->headers() + [AmazonpayConstant::HEADER_IDEMPOTENCY_KEY => 'idem-1'];

        $request = $this->signer_for_any_key()->canonical_request('POST', '/p', [], $headers, '');

        $this->assertStringContainsString("x-amz-pay-host:pay-api.amazon.com\nx-amz-pay-idempotency-key:idem-1\nx-amz-pay-region:na\n\n", $request);
        $this->assertStringContainsString("\n\naccept;content-type;x-amz-pay-date;x-amz-pay-host;x-amz-pay-idempotency-key;x-amz-pay-region\n", $request);
    }

    public function test_canonical_request_turns_an_empty_path_into_a_slash(): void
    {
        $lines = explode("\n", $this->signer_for_any_key()->canonical_request('GET', '', [], $this->headers(), ''));

        $this->assertSame('/', $lines[1]);
    }

    public function test_canonical_request_sorts_and_encodes_the_query(): void
    {
        $query = ['b' => 'x y&z', 'a' => '1', 'empty' => '', 'list' => ['no']];

        $lines = explode("\n", $this->signer_for_any_key()->canonical_request('GET', '/p', $query, $this->headers(), ''));

        $this->assertSame('a=1&b=x%20y%26z', $lines[2]);
    }

    public function test_string_to_sign_is_the_algorithm_and_the_sha256_hex_of_the_data(): void
    {
        $this->assertSame("AMZN-PAY-RSASSA-PSS-V2\n" . hash('sha256', 'some data'), $this->signer_for_any_key()->string_to_sign('some data'));
    }

    public function test_authorization_header_has_the_expected_format(): void
    {
        $signer = $this->signer('rsa2048');

        $header = $signer->authorization('POST', static::URL, $this->headers(), '{"a":1}');

        $this->assertSame(1, preg_match('/^AMZN-PAY-RSASSA-PSS-V2 PublicKeyId=([^,]+), SignedHeaders=([^,]+), Signature=([A-Za-z0-9+\/]+=*)$/', $header, $m), $header);
        $this->assertSame(static::KEY_ID, $m[1]);
        $this->assertSame(static::SIGNED_HEADERS, $m[2]);
        $this->assertSame(256, strlen(base64_decode($m[3], true)));
    }

    public function test_authorization_signature_verifies_over_the_canonical_request_of_the_url(): void
    {
        $signer = $this->signer('rsa2048');
        $headers = $this->headers() + [AmazonpayConstant::HEADER_IDEMPOTENCY_KEY => 'idem-1'];
        $url = static::URL . '?z=1&a=b%20c';

        $header = $signer->authorization('post', $url, $headers, '{"a":1}');

        preg_match('/SignedHeaders=([^,]+), Signature=(.+)$/', $header, $m);
        $this->assertSame('accept;content-type;x-amz-pay-date;x-amz-pay-host;x-amz-pay-idempotency-key;x-amz-pay-region', $m[1]);

        $canonical = $signer->canonical_request('POST', '/v2/checkoutSessions/abc-123/complete', ['z' => '1', 'a' => 'b c'], $headers, '{"a":1}');

        $this->assertTrue($this->pss_verifies($signer->string_to_sign($canonical), $m[2], static::$keys['rsa2048'][1], 2048));
    }

    public function test_authorization_of_a_url_without_a_path_signs_a_slash(): void
    {
        $signer = $this->signer('rsa2048');

        $header = $signer->authorization('GET', 'https://pay-api.amazon.com', $this->headers(), '');
        preg_match('/Signature=(.+)$/', $header, $m);

        $canonical = $signer->canonical_request('GET', '/', [], $this->headers(), '');

        $this->assertTrue($this->pss_verifies($signer->string_to_sign($canonical), $m[1], static::$keys['rsa2048'][1], 2048));
    }

    // PSS signatures.

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public function rsa_key_provider(): array
    {
        return [
            '2048-bit PKCS#8' => ['rsa2048', 2048],
            '2047-bit PKCS#8 (odd modulus)' => ['rsa2047', 2047],
            '2049-bit PKCS#8 (modulus one bit over a byte)' => ['rsa2049', 2049],
            '2048-bit PKCS#1' => ['rsa2048_pkcs1', 2048],
        ];
    }

    /**
     * @dataProvider rsa_key_provider
     */
    public function test_payload_signature_verifies_with_an_independent_emsa_pss_verifier(string $name, int $bits): void
    {
        $signer = $this->signer($name);
        $payload = '{"storeId":"amzn1.application-oa2-client.x","scopes":["name","email"]}';

        $signature = $signer->sign_payload($payload);

        $this->assertTrue($this->pss_verifies($signer->string_to_sign($payload), $signature, static::$keys[$name][1], $bits));
        $this->assertFalse($this->pss_verifies($signer->string_to_sign($payload . ' '), $signature, static::$keys[$name][1], $bits));
    }

    /**
     * @dataProvider rsa_key_provider
     */
    public function test_authorization_signature_verifies_for_each_key_shape(string $name, int $bits): void
    {
        $signer = $this->signer($name);

        $header = $signer->authorization('POST', static::URL, $this->headers(), '{"chargeAmount":{"amount":"1.00"}}');
        preg_match('/Signature=(.+)$/', $header, $m);
        $canonical = $signer->canonical_request('POST', '/v2/checkoutSessions/abc-123/complete', [], $this->headers(), '{"chargeAmount":{"amount":"1.00"}}');

        $this->assertTrue($this->pss_verifies($signer->string_to_sign($canonical), $m[1], static::$keys[$name][1], $bits));
    }

    public function test_the_verifier_rejects_a_signature_over_another_key(): void
    {
        $signer = $this->signer('rsa2048');
        $signature = $signer->sign_payload('x');

        $this->assertTrue($this->pss_verifies($signer->string_to_sign('x'), $signature, $this->key('rsa2048')[1], 2048));
        $this->assertFalse($this->pss_verifies($signer->string_to_sign('x'), $signature, $this->key('rsa2048_other')[1], 2048));
    }

    public function test_two_signatures_of_the_same_data_differ_and_both_verify(): void
    {
        $signer = $this->signer('rsa2048');
        $public_key = static::$keys['rsa2048'][1];

        $first = $signer->sign_payload('same data');
        $second = $signer->sign_payload('same data');

        $this->assertNotSame($first, $second);
        $this->assertTrue($this->pss_verifies($signer->string_to_sign('same data'), $first, $public_key, 2048));
        $this->assertTrue($this->pss_verifies($signer->string_to_sign('same data'), $second, $public_key, 2048));
    }

    public function test_many_signatures_all_verify(): void
    {
        $signer = $this->signer('rsa2047');

        for ($i = 0; $i < 25; $i++) {
            $data = 'payload-' . $i;

            $this->assertTrue($this->pss_verifies($signer->string_to_sign($data), $signer->sign_payload($data), static::$keys['rsa2047'][1], 2047), $data);
        }
    }

    /**
     * @dataProvider rsa_key_provider
     */
    public function test_signature_verifies_with_the_openssl_command_using_a_32_byte_salt(string $name): void
    {
        $this->require_openssl_binary();

        $signer = $this->signer($name);
        $string_to_sign = $signer->string_to_sign('payload to sign');
        $signature = $signer->sign_payload('payload to sign');

        list($status, $output) = $this->openssl_dgst_verify($string_to_sign, $signature, static::$keys[$name][1], 32);
        $this->assertStringContainsString('Verified OK', $output);
        $this->assertSame(0, $status);

        list($status, $output) = $this->openssl_dgst_verify($string_to_sign, $signature, static::$keys[$name][1], 20);
        $this->assertStringNotContainsString('Verified OK', $output);
        $this->assertNotSame(0, $status);

        list(, $output) = $this->openssl_dgst_verify($string_to_sign . 'x', $signature, static::$keys[$name][1], 32);
        $this->assertStringNotContainsString('Verified OK', $output);
    }

    // Invalid keys.

    public function test_signing_with_an_invalid_key_throws_without_key_material(): void
    {
        $secret = 'SUPERSECRETKEYMATERIAL0123456789';
        $key = "-----BEGIN PRIVATE KEY-----\n" . $secret . "\n-----END PRIVATE KEY-----\n";

        foreach (['sign_payload' => ['x'], 'authorization' => ['POST', static::URL, $this->headers(), '']] as $method => $arguments) {
            try {
                (new AmazonpaySigner(static::KEY_ID, $key))->$method(...$arguments);
                $this->fail('An invalid key must throw.');
            } catch (Exception $e) {
                $this->assertStringNotContainsString($secret, $e->getMessage());
                $this->assertStringNotContainsString('PRIVATE KEY', $e->getMessage());
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_signing_with_an_empty_key_throws(): void
    {
        $this->expectException(Exception::class);

        (new AmazonpaySigner(static::KEY_ID, ''))->sign_payload('x');
    }

    public function test_signing_with_an_ec_key_throws_without_key_material(): void
    {
        $ec = $this->ec_private_pem();
        preg_match('/-----BEGIN [A-Z ]+-----\s*(.+?)\s*-----END/s', $ec, $m);
        $body = substr(str_replace("\n", '', $m[1]), 10, 40);

        try {
            (new AmazonpaySigner(static::KEY_ID, $ec))->sign_payload('x');
            $this->fail('An EC key must throw.');
        } catch (Exception $e) {
            $this->assertStringNotContainsString($body, $e->getMessage());
            $this->assertStringNotContainsString('PRIVATE KEY', $e->getMessage());
        }
    }

    // normalize_key().

    /**
     * @return array<string, array{0: string}>
     */
    public function pem_key_provider(): array
    {
        return [
            'PKCS#8' => ['rsa2048'],
            'PKCS#1' => ['rsa2048_pkcs1'],
        ];
    }

    /**
     * @dataProvider pem_key_provider
     */
    public function test_normalize_key_rebuilds_a_pem_whose_line_breaks_were_removed(string $name): void
    {
        $pem = $this->key($name)[0];
        $single_line = str_replace(["\r", "\n"], '', $pem);

        $this->assertStringNotContainsString("\n", $single_line);
        $this->assertSame(trim($pem), trim(AmazonpaySigner::normalize_key($single_line)));
    }

    /**
     * @dataProvider pem_key_provider
     */
    public function test_normalize_key_keeps_the_marker_type_and_ends_with_a_line_break(string $name): void
    {
        $pem = $this->key($name)[0];
        preg_match('/-----BEGIN ((?:RSA )?PRIVATE KEY)-----/', $pem, $m);

        $normalized = AmazonpaySigner::normalize_key(str_replace("\n", '', $pem));

        $this->assertStringStartsWith('-----BEGIN ' . $m[1] . "-----\n", $normalized);
        $this->assertStringEndsWith("\n-----END " . $m[1] . "-----\n", $normalized);

        foreach (explode("\n", trim($normalized)) as $line) {
            $this->assertLessThanOrEqual(64 + 30, strlen($line));
        }
    }

    public function test_normalize_key_keeps_the_pkcs1_header(): void
    {
        $normalized = AmazonpaySigner::normalize_key('-----BEGIN RSA PRIVATE KEY----- QUJD REVG -----END RSA PRIVATE KEY-----');

        $this->assertSame("-----BEGIN RSA PRIVATE KEY-----\nQUJDREVG\n-----END RSA PRIVATE KEY-----\n", $normalized);
    }

    public function test_normalize_key_handles_spaces_tabs_and_windows_line_ends(): void
    {
        $pem = $this->key('rsa2048')[0];
        $lines = explode("\n", trim($pem));

        $messy = "  \t" . implode("\r\n", $lines) . "\r\n \t";
        $this->assertSame(trim($pem), trim(AmazonpaySigner::normalize_key($messy)));

        $spaced = implode(' ', $lines);
        $this->assertSame(trim($pem), trim(AmazonpaySigner::normalize_key($spaced)));

        $tabbed = implode("\t\t", $lines);
        $this->assertSame(trim($pem), trim(AmazonpaySigner::normalize_key($tabbed)));

        $padded = $lines[0] . "\r\n" . implode("  \r\n  ", array_slice($lines, 1, -1)) . "\r\n" . end($lines);
        $this->assertSame(trim($pem), trim(AmazonpaySigner::normalize_key($padded)));
    }

    public function test_a_normalized_key_still_signs_and_is_valid(): void
    {
        $pem = $this->key('rsa2048')[0];
        $normalized = AmazonpaySigner::normalize_key(str_replace("\n", '', $pem));
        $signer = new AmazonpaySigner(static::KEY_ID, $normalized);

        $this->assertTrue(AmazonpaySigner::is_valid_key($normalized));
        $this->assertTrue($this->pss_verifies($signer->string_to_sign('x'), $signer->sign_payload('x'), static::$keys['rsa2048'][1], 2048));
    }

    public function test_normalize_key_is_idempotent(): void
    {
        $once = AmazonpaySigner::normalize_key(str_replace("\n", '', $this->key('rsa2048')[0]));

        $this->assertSame($once, AmazonpaySigner::normalize_key($once));
    }

    public function test_normalize_key_returns_text_without_markers_trimmed_and_unchanged(): void
    {
        $this->assertSame('not a key  at all', AmazonpaySigner::normalize_key("  not a key  at all \n"));
        $this->assertSame('-----BEGIN PUBLIC KEY----- QUJD -----END PUBLIC KEY-----', AmazonpaySigner::normalize_key(' -----BEGIN PUBLIC KEY----- QUJD -----END PUBLIC KEY----- '));
        $this->assertSame('-----BEGIN PRIVATE KEY----- QUJD', AmazonpaySigner::normalize_key('-----BEGIN PRIVATE KEY----- QUJD'));
        $this->assertSame('-----BEGIN PRIVATE KEY----- QUJD -----END RSA PRIVATE KEY-----', AmazonpaySigner::normalize_key('-----BEGIN PRIVATE KEY----- QUJD -----END RSA PRIVATE KEY-----'));
    }

    public function test_normalize_key_keeps_an_empty_string_empty(): void
    {
        $this->assertSame('', AmazonpaySigner::normalize_key(''));
        $this->assertSame('', AmazonpaySigner::normalize_key(" \t\r\n"));
    }

    // is_valid_key().

    public function test_is_valid_key_accepts_rsa_pkcs8_and_pkcs1_keys(): void
    {
        $this->assertTrue(AmazonpaySigner::is_valid_key($this->key('rsa2048')[0]));
        $this->assertTrue(AmazonpaySigner::is_valid_key($this->key('rsa2048_pkcs1')[0]));
    }

    public function test_is_valid_key_rejects_random_text_and_empty_input(): void
    {
        $this->assertFalse(AmazonpaySigner::is_valid_key('definitely not a key'));
        $this->assertFalse(AmazonpaySigner::is_valid_key(''));
        $this->assertFalse(AmazonpaySigner::is_valid_key("-----BEGIN PRIVATE KEY-----\nQUJDREVG\n-----END PRIVATE KEY-----\n"));
    }

    public function test_is_valid_key_rejects_an_ec_private_key(): void
    {
        $this->assertFalse(AmazonpaySigner::is_valid_key($this->ec_private_pem()));
    }

    public function test_is_valid_key_rejects_a_public_key(): void
    {
        $this->assertFalse(AmazonpaySigner::is_valid_key($this->key('rsa2048')[1]));
    }

    // Helpers.

    /**
     * @return array<string, string>
     */
    protected function headers(): array
    {
        return [
            'accept' => 'application/json',
            'content-type' => 'application/json',
            'x-amz-pay-date' => '20260101T000000Z',
            'x-amz-pay-host' => 'pay-api.amazon.com',
            'x-amz-pay-region' => 'na',
        ];
    }

    protected function signer(string $name): AmazonpaySigner
    {
        return new AmazonpaySigner(static::KEY_ID, $this->key($name)[0]);
    }

    protected function signer_for_any_key(): AmazonpaySigner
    {
        return $this->signer('rsa2048');
    }

    /**
     * Get a generated key by name, creating it on first use.
     *
     * @return array{0: string, 1: string} The private PEM and the public PEM.
     */
    protected function key(string $name): array
    {
        if (isset(static::$keys[$name])) {
            return static::$keys[$name];
        }

        $bits = (int) preg_replace('/\D/', '', explode('_', $name)[0]);
        $resource = openssl_pkey_new(['private_key_bits' => $bits, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($resource, 'openssl_pkey_new failed: ' . openssl_error_string());

        $private = '';
        openssl_pkey_export($resource, $private);
        $public = openssl_pkey_get_details($resource)['key'];

        if (substr($name, -6) === '_pkcs1') {
            $private = $this->convert_pem($private, 'traditional');
        } elseif (strpos($private, 'BEGIN PRIVATE KEY') === false) {
            $private = $this->convert_pem($private, 'pkcs8');
        }

        return static::$keys[$name] = [$private, $public];
    }

    /**
     * Convert an RSA private key between PKCS#1 and PKCS#8 with the openssl command.
     *
     * @param string $pem    The private key PEM.
     * @param string $target traditional (PKCS#1) or pkcs8.
     * @return string
     */
    protected function convert_pem(string $pem, string $target): string
    {
        $header = $target === 'pkcs8' ? 'BEGIN PRIVATE KEY' : 'BEGIN RSA PRIVATE KEY';

        if (strpos($pem, $header) !== false) {
            return $pem;
        }

        if (!$this->has_openssl_binary()) {
            $this->markTestSkipped('The ' . $target . ' key cannot be produced without the openssl command.');
        }

        $file = $this->temp_file($pem);
        $input = escapeshellarg($file);
        // OpenSSL 3 needs -traditional for PKCS#1; OpenSSL 1.1 writes PKCS#1 by default.
        $commands = $target === 'pkcs8'
            ? ['openssl pkcs8 -topk8 -nocrypt -in ' . $input]
            : ['openssl rsa -traditional -in ' . $input, 'openssl rsa -in ' . $input];

        foreach ($commands as $command) {
            $output = [];
            exec($command . ' 2>/dev/null', $output, $status);
            $converted = implode("\n", $output) . "\n";

            if ($status === 0 && strpos($converted, $header) !== false) {
                return $converted;
            }
        }

        $this->markTestSkipped('The openssl command cannot produce a ' . $target . ' key.');
    }

    protected function ec_private_pem(): string
    {
        $resource = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);

        if ($resource === false) {
            $this->markTestSkipped('OpenSSL cannot create an EC key.');
        }

        $pem = '';
        openssl_pkey_export($resource, $pem);

        return $pem;
    }

    /**
     * EMSA-PSS-VERIFY (RFC 8017, section 9.1.2) with SHA-256, MGF1-SHA256 and a 32-byte salt,
     * applied to the raw public-key operation of the signature.
     *
     * @param string $message       The signed message.
     * @param string $signature     The base64 signature.
     * @param string $public_pem    The RSA public key PEM.
     * @param int    $modulus_bits  The modulus size in bits.
     * @return bool
     */
    protected function pss_verifies(string $message, string $signature, string $public_pem, int $modulus_bits): bool
    {
        $raw = base64_decode($signature, true);
        $k = intdiv($modulus_bits + 7, 8);

        if ($raw === false || strlen($raw) !== $k) {
            return false;
        }

        $decoded = '';

        if (!openssl_public_decrypt($raw, $decoded, $public_pem, OPENSSL_NO_PADDING)) {
            return false;
        }

        $decoded = str_pad($decoded, $k, "\0", STR_PAD_LEFT);
        $hash_length = 32;
        $salt_length = 32;
        $em_bits = $modulus_bits - 1;
        $em_length = intdiv($em_bits + 7, 8);
        $em = substr($decoded, $k - $em_length);

        if ($k > $em_length && substr($decoded, 0, $k - $em_length) !== str_repeat("\0", $k - $em_length)) {
            return false;
        }

        $message_hash = hash('sha256', $message, true);

        if ($em_length < $hash_length + $salt_length + 2 || substr($em, -1) !== "\xbc") {
            return false;
        }

        $masked_db = substr($em, 0, $em_length - $hash_length - 1);
        $hash = substr($em, $em_length - $hash_length - 1, $hash_length);
        $unused_bits = 8 * $em_length - $em_bits;

        if ((ord($masked_db[0]) & (0xFF << (8 - $unused_bits)) & 0xFF) !== 0) {
            return false;
        }

        $mask = '';

        for ($counter = 0; strlen($mask) < strlen($masked_db); $counter++) {
            $mask .= hash('sha256', $hash . pack('N', $counter), true);
        }

        $db = $masked_db ^ substr($mask, 0, strlen($masked_db));
        $db[0] = chr(ord($db[0]) & (0xFF >> $unused_bits));
        $padding_length = $em_length - $hash_length - $salt_length - 2;

        if (substr($db, 0, $padding_length) !== str_repeat("\0", $padding_length) || $db[$padding_length] !== "\x01") {
            return false;
        }

        $salt = substr($db, -$salt_length);

        return hash_equals(hash('sha256', str_repeat("\0", 8) . $message_hash . $salt, true), $hash);
    }

    protected function has_openssl_binary(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }

        $output = [];
        exec('command -v openssl 2>/dev/null', $output, $status);

        return $status === 0 && !empty($output);
    }

    protected function require_openssl_binary(): void
    {
        if (!$this->has_openssl_binary()) {
            $this->markTestSkipped('The openssl command is not available.');
        }
    }

    /**
     * Run `openssl dgst` PSS verification.
     *
     * @return array{0: int, 1: string} The exit status and the output.
     */
    protected function openssl_dgst_verify(string $data, string $signature_base64, string $public_pem, int $salt_length): array
    {
        $data_file = $this->temp_file($data);
        $signature_file = $this->temp_file((string) base64_decode($signature_base64, true));
        $public_file = $this->temp_file($public_pem);

        $command = sprintf(
            'openssl dgst -sha256 -sigopt rsa_padding_mode:pss -sigopt rsa_pss_saltlen:%d -sigopt rsa_mgf1_md:sha256 -verify %s -signature %s %s 2>&1',
            $salt_length,
            escapeshellarg($public_file),
            escapeshellarg($signature_file),
            escapeshellarg($data_file)
        );

        $output = [];
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }

    protected function temp_file(string $contents): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'amzpay');
        file_put_contents($file, $contents);
        $this->temp_files[] = $file;

        return $file;
    }
}
