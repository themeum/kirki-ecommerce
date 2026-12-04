<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\AmazonpayClient;
use Kirki\Ecommerce\Payments\AmazonpayRejectedException;
use Kirki\Ecommerce\Payments\AmazonpaySigner;
use Kirki\Ecommerce\Payments\AmazonpayUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['AmazonpayConstant', 'AmazonpayRejectedException', 'AmazonpayUnknownResultException', 'AmazonpaySigner', 'AmazonpayClient'] as $amazonpay_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-amazon-pay/src/' . $amazonpay_class . '.php';
}

class AmazonpayClientTest extends TestCase
{
    const SANDBOX_BASE = 'https://pay-api.amazon.com/sandbox/v2';
    const KEY_ID = 'ABCDEFGH12345';
    const DATE = '20240102T030405Z';
    const SIGNED_HEADERS = 'accept;content-type;x-amz-pay-date;x-amz-pay-host;x-amz-pay-region';
    const SIGNED_HEADERS_WITH_KEY = 'accept;content-type;x-amz-pay-date;x-amz-pay-host;x-amz-pay-idempotency-key;x-amz-pay-region';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var int */
    public $status = 200;

    /** @var mixed */
    public $body = [];

    /** @var Exception|null */
    public $throw = null;

    /** @var string */
    protected $private_key = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->http_calls = [];
        $this->status = 200;
        $this->body = [];
        $this->throw = null;
        $this->bind_fakes();
        $this->private_key = $this->generate_key();
    }

    protected function tearDown(): void
    {
        $this->http_calls = [];
        $this->throw = null;

        parent::tearDown();
    }

    // Calls.

    public function test_get_checkout_session_sends_a_get(): void
    {
        $this->body = ['checkoutSessionId' => 'S01-1'];

        $result = $this->make_client()->get_checkout_session('S01-1');

        $this->assertSame(['checkoutSessionId' => 'S01-1'], $result);
        $this->assertCount(1, $this->http_calls);
        $this->assertSame('GET', $this->http_calls[0]['method']);
        $this->assertSame(static::SANDBOX_BASE . '/checkoutSessions/S01-1', $this->http_calls[0]['url']);
        $this->assertSame(30, $this->http_calls[0]['timeout']);
    }

    public function test_complete_checkout_session_posts_the_charge_amount(): void
    {
        $this->make_client()->complete_checkout_session('S01-1', ['amount' => '25.00', 'currencyCode' => 'USD']);

        $call = $this->http_calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame(static::SANDBOX_BASE . '/checkoutSessions/S01-1/complete', $call['url']);
        $this->assertSame('{"chargeAmount":{"amount":"25.00","currencyCode":"USD"}}', $call['body']);
        $this->assertSame(30, $call['timeout']);
    }

    public function test_get_charge_sends_a_get(): void
    {
        $this->make_client()->get_charge('C1');

        $this->assertSame('GET', $this->http_calls[0]['method']);
        $this->assertSame(static::SANDBOX_BASE . '/charges/C1', $this->http_calls[0]['url']);
    }

    public function test_create_refund_posts_with_the_idempotency_header(): void
    {
        $payload = ['chargeId' => 'C1', 'refundAmount' => ['amount' => '5.00', 'currencyCode' => 'USD']];

        $this->make_client()->create_refund($payload, 'idem-key-1');

        $call = $this->http_calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame(static::SANDBOX_BASE . '/refunds', $call['url']);
        $this->assertSame('{"chargeId":"C1","refundAmount":{"amount":"5.00","currencyCode":"USD"}}', $call['body']);
        $this->assertSame('idem-key-1', $call['headers']['x-amz-pay-idempotency-key']);
    }

    public function test_get_refund_sends_a_get(): void
    {
        $this->make_client()->get_refund('R1');

        $this->assertSame('GET', $this->http_calls[0]['method']);
        $this->assertSame(static::SANDBOX_BASE . '/refunds/R1', $this->http_calls[0]['url']);
    }

    public function test_ids_are_url_encoded_in_the_path(): void
    {
        $this->make_client()->get_charge('a/b c');

        $this->assertSame(static::SANDBOX_BASE . '/charges/a%2Fb%20c', $this->http_calls[0]['url']);
    }

    // Regions.

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public function region_provider(): array
    {
        return [
            'us' => ['us', 'pay-api.amazon.com', 'na'],
            'uk' => ['uk', 'pay-api.amazon.eu', 'eu'],
            'eu' => ['eu', 'pay-api.amazon.eu', 'eu'],
            'jp' => ['jp', 'pay-api.amazon.jp', 'jp'],
            'unknown falls back to us' => ['mars', 'pay-api.amazon.com', 'na'],
            'empty falls back to us' => ['', 'pay-api.amazon.com', 'na'],
        ];
    }

    /**
     * @dataProvider region_provider
     */
    public function test_region_sets_the_host_and_region_header(string $region, string $host, string $api_region): void
    {
        $this->make_client($region)->get_charge('C1');

        $call = $this->http_calls[0];
        $this->assertSame('https://' . $host . '/sandbox/v2/charges/C1', $call['url']);
        $this->assertSame($host, $call['headers']['x-amz-pay-host']);
        $this->assertSame($api_region, $call['headers']['x-amz-pay-region']);
    }

    // Environment.

    /**
     * @return array<string, array{0: string, 1: bool, 2: string, 3: bool}>
     */
    public function environment_provider(): array
    {
        return [
            'unprefixed sandbox' => ['ABC', true, 'https://pay-api.amazon.com/sandbox/v2', false],
            'unprefixed live' => ['ABC', false, 'https://pay-api.amazon.com/live/v2', false],
            'sandbox prefix with sandbox on' => ['SANDBOX-ABC', true, 'https://pay-api.amazon.com/v2', true],
            'sandbox prefix with sandbox off' => ['SANDBOX-ABC', false, 'https://pay-api.amazon.com/v2', true],
            'live prefix with sandbox on' => ['LIVE-ABC', true, 'https://pay-api.amazon.com/v2', true],
            'live prefix with sandbox off' => ['LIVE-ABC', false, 'https://pay-api.amazon.com/v2', true],
        ];
    }

    /**
     * @dataProvider environment_provider
     */
    public function test_environment_comes_from_the_key_or_the_sandbox_flag(string $key_id, bool $sandbox, string $base, bool $has_key): void
    {
        $client = $this->make_client('us', $sandbox, $key_id);

        $this->assertSame($has_key, $client->has_environment_key());
        $this->assertSame($base, $client->base_url());

        $client->get_charge('C1');

        $this->assertSame($base . '/charges/C1', $this->http_calls[0]['url']);
    }

    // Headers.

    public function test_get_sends_the_signed_headers_with_content_type(): void
    {
        $this->make_client()->get_charge('C1');

        // The content type goes through content_type(), never with_headers(): the framework sets
        // a Content-Type header itself, and a second one makes Amazon Pay answer an HTML 400.
        $headers = $this->http_calls[0]['headers'];
        $this->assertSame('application/json', $headers['accept']);
        $this->assertArrayNotHasKey('content-type', $headers);
        $this->assertSame('application/json', $this->http_calls[0]['content_type']);
        $this->assertSame(static::DATE, $headers['x-amz-pay-date']);
        $this->assertSame('pay-api.amazon.com', $headers['x-amz-pay-host']);
        $this->assertSame('na', $headers['x-amz-pay-region']);
        $this->assertArrayNotHasKey('x-amz-pay-idempotency-key', $headers);
        $this->assertStringStartsWith(
            'AMZN-PAY-RSASSA-PSS-V2 PublicKeyId=' . static::KEY_ID . ', SignedHeaders=' . static::SIGNED_HEADERS . ', Signature=',
            $headers['authorization']
        );
    }

    public function test_post_gives_the_content_type_to_the_body_only(): void
    {
        $this->make_client()->complete_checkout_session('S01-1', ['amount' => '1.00', 'currencyCode' => 'USD']);

        $call = $this->http_calls[0];
        $this->assertArrayNotHasKey('content-type', $call['headers']);
        $this->assertSame('application/json', $call['content_type']);
        $this->assertSame('application/json', $call['headers']['accept']);
        $this->assertStringStartsWith(
            'AMZN-PAY-RSASSA-PSS-V2 PublicKeyId=' . static::KEY_ID . ', SignedHeaders=' . static::SIGNED_HEADERS . ', Signature=',
            $call['headers']['authorization']
        );
    }

    public function test_only_create_refund_sends_the_idempotency_key_and_signs_it(): void
    {
        $client = $this->make_client();

        $client->complete_checkout_session('S01-1', ['amount' => '1.00', 'currencyCode' => 'USD']);
        $client->create_refund(['chargeId' => 'C1'], 'idem-key-1');
        $client->get_refund('R1');

        $this->assertArrayNotHasKey('x-amz-pay-idempotency-key', $this->http_calls[0]['headers']);
        $this->assertArrayNotHasKey('x-amz-pay-idempotency-key', $this->http_calls[2]['headers']);
        $this->assertSame('idem-key-1', $this->http_calls[1]['headers']['x-amz-pay-idempotency-key']);
        $this->assertStringContainsString(
            'SignedHeaders=' . static::SIGNED_HEADERS_WITH_KEY . ', Signature=',
            $this->http_calls[1]['headers']['authorization']
        );
        $this->assertStringContainsString(
            'SignedHeaders=' . static::SIGNED_HEADERS . ', Signature=',
            $this->http_calls[0]['headers']['authorization']
        );
    }

    // Signature.

    public function test_post_signature_verifies_over_the_canonical_request(): void
    {
        $this->make_client()->create_refund(['chargeId' => 'C1', 'refundAmount' => ['amount' => '5.00', 'currencyCode' => 'USD']], 'idem-key-1');

        $call = $this->http_calls[0];
        $signed_headers = $call['headers'];
        unset($signed_headers['authorization']);
        $signed_headers['content-type'] = 'application/json';

        $this->assert_signature_verifies($call['headers']['authorization'], 'POST', '/sandbox/v2/refunds', $signed_headers, $call['body']);
    }

    public function test_get_signature_verifies_over_the_canonical_request(): void
    {
        $this->make_client('jp')->get_checkout_session('S01-1');

        $call = $this->http_calls[0];
        $signed_headers = $call['headers'];
        unset($signed_headers['authorization']);
        $signed_headers['content-type'] = 'application/json';

        $this->assert_signature_verifies($call['headers']['authorization'], 'GET', '/sandbox/v2/checkoutSessions/S01-1', $signed_headers, '');
    }

    public function test_signature_verifies_for_a_key_with_an_environment_prefix(): void
    {
        $this->make_client('us', true, 'LIVE-ABC')->complete_checkout_session('S01-1', ['amount' => '1.00', 'currencyCode' => 'USD']);

        $call = $this->http_calls[0];
        $signed_headers = $call['headers'];
        unset($signed_headers['authorization']);
        $signed_headers['content-type'] = 'application/json';

        $this->assert_signature_verifies($call['headers']['authorization'], 'POST', '/v2/checkoutSessions/S01-1/complete', $signed_headers, $call['body']);
    }

    public function test_the_verifier_rejects_a_tampered_body(): void
    {
        $this->make_client()->create_refund(['chargeId' => 'C1'], 'idem-key-1');

        $call = $this->http_calls[0];
        $signed_headers = $call['headers'];
        unset($signed_headers['authorization']);
        $signed_headers['content-type'] = 'application/json';

        $this->assertFalse($this->verify_authorization($call['headers']['authorization'], 'POST', '/sandbox/v2/refunds', $signed_headers, $call['body'] . ' '));
    }

    // Outcomes.

    /**
     * @return array<string, array{0: int}>
     */
    public function success_status_provider(): array
    {
        return ['200' => [200], '201' => [201]];
    }

    /**
     * @dataProvider success_status_provider
     */
    public function test_success_status_returns_the_array(int $status): void
    {
        $this->status = $status;
        $this->body = ['chargeId' => 'C1', 'nested' => ['a' => 1]];

        $this->assertSame(['chargeId' => 'C1', 'nested' => ['a' => 1]], $this->make_client()->get_charge('C1'));
    }

    public function test_success_with_an_empty_array_is_returned(): void
    {
        $this->status = 200;
        $this->body = [];

        $this->assertSame([], $this->make_client()->get_charge('C1'));
    }

    /**
     * @return array<string, array{0: int}>
     */
    public function rejected_status_provider(): array
    {
        return ['400' => [400], '401' => [401], '403' => [403], '404' => [404], '409' => [409], '422' => [422]];
    }

    /**
     * @dataProvider rejected_status_provider
     */
    public function test_refusal_with_a_reason_code_is_rejected(int $status): void
    {
        $this->status = $status;
        $this->body = ['reasonCode' => 'X', 'message' => 'Y'];

        try {
            $this->make_client()->get_charge('C1');
            $this->fail('A rejection was expected.');
        } catch (AmazonpayRejectedException $e) {
            $this->assertSame('X', $e->reason_code());
            $this->assertSame('X: Y', $e->getMessage());
        }
    }

    public function test_refusal_without_a_message_uses_the_reason_code_alone(): void
    {
        $this->status = 400;
        $this->body = ['reasonCode' => 'InvalidRequest'];

        try {
            $this->make_client()->get_charge('C1');
            $this->fail('A rejection was expected.');
        } catch (AmazonpayRejectedException $e) {
            $this->assertSame('InvalidRequest', $e->reason_code());
            $this->assertSame('InvalidRequest', $e->getMessage());
        }
    }

    /**
     * @dataProvider rejected_status_provider
     */
    public function test_refusal_without_a_reason_code_is_unknown(int $status): void
    {
        $this->status = $status;
        $this->body = ['message' => 'No code here'];

        $this->expectException(AmazonpayUnknownResultException::class);

        $this->make_client()->get_charge('C1');
    }

    public function test_refusal_with_an_empty_or_non_string_reason_code_is_unknown(): void
    {
        foreach (['', 12, ['a'], null] as $reason_code) {
            $this->status = 400;
            $this->body = ['reasonCode' => $reason_code, 'message' => 'Y'];

            try {
                $this->make_client()->get_charge('C1');
                $this->fail('An unknown result was expected.');
            } catch (AmazonpayUnknownResultException $e) {
                $this->assertInstanceOf(AmazonpayUnknownResultException::class, $e);
            }
        }
    }

    /**
     * @return array<string, array{0: int}>
     */
    public function unknown_status_provider(): array
    {
        return ['408' => [408], '429' => [429], '500' => [500], '503' => [503], '599' => [599]];
    }

    /**
     * @dataProvider unknown_status_provider
     */
    public function test_unclear_status_is_unknown_even_with_a_reason_code(int $status): void
    {
        $this->status = $status;
        $this->body = ['reasonCode' => 'X', 'message' => 'Y'];

        $this->expectException(AmazonpayUnknownResultException::class);

        $this->make_client()->get_charge('C1');
    }

    public function test_success_with_a_non_array_body_is_unknown(): void
    {
        foreach ([null, 'text', 5, true] as $body) {
            $this->status = 200;
            $this->body = $body;

            try {
                $this->make_client()->get_charge('C1');
                $this->fail('An unknown result was expected.');
            } catch (AmazonpayUnknownResultException $e) {
                $this->assertInstanceOf(AmazonpayUnknownResultException::class, $e);
            }
        }
    }

    public function test_http_layer_failure_is_unknown_for_get_and_post(): void
    {
        $this->throw = new Exception('cURL error 28 for https://pay-api.amazon.com/sandbox/v2/charges/C1 authorization Signature=abc');

        try {
            $this->make_client()->get_charge('C1');
            $this->fail('An unknown result was expected.');
        } catch (AmazonpayUnknownResultException $e) {
            $this->assertInstanceOf(AmazonpayUnknownResultException::class, $e);
        }

        $this->expectException(AmazonpayUnknownResultException::class);

        $this->make_client()->create_refund(['chargeId' => 'C1'], 'idem-key-1');
    }

    // Secrets.

    /**
     * @return array<string, array{0: string}>
     */
    public function failure_provider(): array
    {
        return [
            'rejected' => ['rejected'],
            'rejected without message' => ['rejected_bare'],
            'unknown status' => ['status_500'],
            'unknown 429' => ['status_429'],
            'unknown no reason code' => ['no_reason_code'],
            'unknown non-array body' => ['null_body'],
            'unknown connection error' => ['connection'],
            'invalid key' => ['invalid_key'],
        ];
    }

    /**
     * @dataProvider failure_provider
     */
    public function test_failure_messages_hold_no_secrets(string $failure): void
    {
        $client = $this->make_client();

        switch ($failure) {
            case 'rejected':
                $this->status = 403;
                $this->body = ['reasonCode' => 'InvalidAccountStatus', 'message' => 'The account is closed'];
                break;
            case 'rejected_bare':
                $this->status = 422;
                $this->body = ['reasonCode' => 'Bad'];
                break;
            case 'status_500':
                $this->status = 500;
                $this->body = ['reasonCode' => 'Oops'];
                break;
            case 'status_429':
                $this->status = 429;
                $this->body = [];
                break;
            case 'no_reason_code':
                $this->status = 400;
                $this->body = ['message' => 'x'];
                break;
            case 'null_body':
                $this->status = 200;
                $this->body = null;
                break;
            case 'connection':
                $this->throw = new Exception('Failed https://pay-api.amazon.com/sandbox/v2/refunds authorization Signature=ZZZ ' . $this->private_key);
                break;
            case 'invalid_key':
                $client = $this->make_client('us', true, static::KEY_ID, 'not a key');
                break;
        }

        try {
            $client->create_refund(['chargeId' => 'C1'], 'idem-key-1');
            $this->fail('An exception was expected.');
        } catch (Exception $e) {
            $this->assert_message_holds_no_secrets($e->getMessage());
        }
    }

    public function test_invalid_private_key_is_rejected_before_any_http_call(): void
    {
        foreach (['', 'not a key', "-----BEGIN PRIVATE KEY-----\nAAAA\n-----END PRIVATE KEY-----\n"] as $bad_key) {
            $client = $this->make_client('us', true, static::KEY_ID, $bad_key);

            try {
                $client->get_charge('C1');
                $this->fail('A rejection was expected.');
            } catch (AmazonpayRejectedException $e) {
                $this->assertSame('', $e->reason_code());
                $this->assertStringNotContainsString('AAAA', $e->getMessage());
                $this->assertStringNotContainsString('not a key', $e->getMessage());
                $this->assert_message_holds_no_secrets($e->getMessage());
            }
        }

        $this->assertSame([], $this->http_calls);
    }

    // Helpers.

    public function record_http_call(string $method, string $url, array $headers, $timeout, string $body, $content_type): void
    {
        $this->http_calls[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'timeout' => $timeout,
            'body' => $body,
            'content_type' => $content_type,
        ];
    }

    public function respond()
    {
        if ($this->throw !== null) {
            throw $this->throw;
        }

        $status = $this->status;
        $body = $this->body;

        return new class($status, $body) {
            protected $status;
            protected $body;

            public function __construct($status, $body)
            {
                $this->status = $status;
                $this->body = $body;
            }

            public function status()
            {
                return $this->status;
            }

            public function json($key = null, $default = null)
            {
                return $this->body;
            }
        };
    }

    protected function bind_fakes(): void
    {
        $test = $this;

        $http = new class($test) {
            protected $test;
            protected $headers = [];
            protected $timeout = null;
            protected $body = '';
            protected $content_type = null;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function with_headers(array $headers)
            {
                $this->headers = $headers;

                return $this;
            }

            public function timeout($seconds)
            {
                $this->timeout = $seconds;

                return $this;
            }

            public function content_type($type)
            {
                $this->content_type = $type;

                return $this;
            }

            public function with_body($body, $content_type = null)
            {
                $this->body = (string) $body;
                $this->content_type = $content_type;

                return $this;
            }

            public function get(string $url)
            {
                $this->test->record_http_call('GET', $url, $this->headers, $this->timeout, $this->body, $this->content_type);

                return $this->test->respond();
            }

            public function post(string $url)
            {
                $this->test->record_http_call('POST', $url, $this->headers, $this->timeout, $this->body, $this->content_type);

                return $this->test->respond();
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => $http);

        $this->set_container_instance($container);
    }

    protected function generate_key(): string
    {
        $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $pem = '';
        openssl_pkey_export($resource, $pem);

        return $pem;
    }

    protected function make_client(string $region = 'us', bool $sandbox = true, string $key_id = self::KEY_ID, ?string $private_key = null): AmazonpayClient
    {
        $signer = new AmazonpaySigner($key_id, $private_key ?? $this->private_key);

        return new class($signer, $region, $sandbox, $key_id) extends AmazonpayClient {
            protected function now(): string
            {
                return '20240102T030405Z';
            }
        };
    }

    protected function assert_message_holds_no_secrets(string $message): void
    {
        $this->assertStringNotContainsString('PRIVATE KEY', $message);
        $this->assertStringNotContainsString('BEGIN', $message);
        $this->assertStringNotContainsString(trim(explode("\n", $this->private_key)[1]), $message);
        $this->assertStringNotContainsString('Signature=', $message);
        $this->assertStringNotContainsString('authorization', strtolower($message));
        $this->assertStringNotContainsString('https://', $message);
        $this->assertStringNotContainsString('http://', $message);
    }

    protected function assert_signature_verifies(string $authorization, string $method, string $path, array $headers, string $body): void
    {
        $this->assertTrue($this->verify_authorization($authorization, $method, $path, $headers, $body), 'The signature does not verify.');
    }

    protected function verify_authorization(string $authorization, string $method, string $path, array $headers, string $body): bool
    {
        $this->assertSame(1, preg_match('/, Signature=([A-Za-z0-9+\/=]+)$/', $authorization, $matches));

        $signer = new AmazonpaySigner(static::KEY_ID, $this->private_key);
        $canonical = $signer->canonical_request($method, $path, [], $headers, $body);

        return $this->pss_verify($signer->string_to_sign($canonical), base64_decode($matches[1], true));
    }

    /**
     * Independent EMSA-PSS-VERIFY (RFC 8017, section 9.1.2) with SHA-256, MGF1-SHA256, salt 32.
     */
    protected function pss_verify(string $message, $signature): bool
    {
        if (!is_string($signature)) {
            return false;
        }

        $details = openssl_pkey_get_details(openssl_pkey_get_private($this->private_key));
        $public_key = openssl_pkey_get_public($details['key']);
        $mod_bits = $details['bits'];
        $em_bits = $mod_bits - 1;
        $em_len = (int) ceil($em_bits / 8);
        $h_len = 32;
        $s_len = 32;

        $decrypted = '';

        if (strlen($signature) !== intdiv($mod_bits + 7, 8) || !openssl_public_decrypt($signature, $decrypted, $public_key, OPENSSL_NO_PADDING)) {
            return false;
        }

        $em = substr($decrypted, -$em_len);

        if (strlen($em) !== $em_len || $em_len < $h_len + $s_len + 2 || ord($em[$em_len - 1]) !== 0xbc) {
            return false;
        }

        $masked_db = substr($em, 0, $em_len - $h_len - 1);
        $hash = substr($em, $em_len - $h_len - 1, $h_len);
        $unused_bits = 8 * $em_len - $em_bits;

        if ((ord($masked_db[0]) & (0xFF << (8 - $unused_bits)) & 0xFF) !== 0) {
            return false;
        }

        $mask = '';

        for ($counter = 0; strlen($mask) < strlen($masked_db); $counter++) {
            $mask .= hash('sha256', $hash . pack('N', $counter), true);
        }

        $db = $masked_db ^ substr($mask, 0, strlen($masked_db));
        $db[0] = chr(ord($db[0]) & (0xFF >> $unused_bits));
        $zeros = $em_len - $h_len - $s_len - 2;

        if (substr($db, 0, $zeros) !== str_repeat("\0", $zeros) || $db[$zeros] !== "\x01") {
            return false;
        }

        $salt = substr($db, -$s_len);
        $expected = hash('sha256', str_repeat("\0", 8) . hash('sha256', $message, true) . $salt, true);

        return hash_equals($expected, $hash);
    }
}
