<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\AmazonpayConstant;
use Kirki\Ecommerce\Payments\AmazonpayNotificationVerifier;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['AmazonpayConstant', 'AmazonpayNotificationVerifier'] as $amazonpay_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-amazon-pay/src/' . $amazonpay_class . '.php';
}

class AmazonpayNotificationVerifierTest extends TestCase
{
    const CERT_URL = 'https://sns.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem';

    /** @var array<string, array{0: resource, 1: string}> Private key and certificate PEM by name. */
    protected static $certificates = [];

    /** @var array<int, array{url: string, timeout: mixed}> */
    public $http_calls = [];

    /** @var array<int, array{0: int, 1: string}> The queued HTTP answers: status and body. */
    public $http_responses = [];

    /** @var array<string, mixed> */
    public $cache_store = [];

    /** @var array<int, array{0: string, 1: int}> */
    public $cache_puts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->http_calls = [];
        $this->http_responses = [];
        $this->cache_store = [];
        $this->cache_puts = [];
        $this->reset_facade_cache();
        $this->bind_fakes();
        $this->queue_certificate('main');
    }

    // Valid signatures.

    public function test_a_valid_version_1_notification_verifies(): void
    {
        $this->assertTrue($this->verifier()->verify($this->signed($this->notification(), 'main', '1')));
    }

    public function test_a_valid_version_2_notification_verifies(): void
    {
        $this->assertTrue($this->verifier()->verify($this->signed($this->notification(), 'main', '2')));
    }

    public function test_a_valid_notification_with_a_subject_verifies(): void
    {
        foreach (['1', '2'] as $version) {
            $message = $this->notification(['Subject' => 'Amazon Pay notification']);

            $this->assertTrue($this->verifier()->verify($this->signed($message, 'main', $version)), 'Version ' . $version);
        }
    }

    public function test_a_valid_subscription_confirmation_verifies(): void
    {
        $this->assertTrue($this->verifier()->verify($this->signed($this->subscription_confirmation(), 'main', '2')));
    }

    public function test_a_valid_unsubscribe_confirmation_verifies(): void
    {
        $message = $this->subscription_confirmation(['Type' => 'UnsubscribeConfirmation']);

        $this->assertTrue($this->verifier()->verify($this->signed($message, 'main', '2')));
    }

    public function test_a_message_with_unicode_and_a_json_message_verifies(): void
    {
        $message = $this->notification(['Message' => json_encode(['ObjectType' => 'CHARGE', 'note' => "caf\u{e9} \"quoted\"\n"])]);

        $this->assertTrue($this->verifier()->verify($this->signed($message, 'main', '2')));
    }

    // Signature failures.

    public function test_a_changed_message_fails(): void
    {
        $message = $this->signed($this->notification(), 'main', '2');
        $message['Message'] = '{"ObjectType":"REFUND","ObjectId":"S01-9999999-9999999-R999999"}';

        $this->assertFalse($this->verifier()->verify($message));
    }

    public function test_a_changed_signed_field_fails(): void
    {
        foreach (['MessageId', 'Timestamp', 'TopicArn', 'Type'] as $field) {
            $message = $this->signed($this->notification(), 'main', '2');
            $message[$field] = $message[$field] . 'x';

            $this->assertFalse($this->verifier()->verify($message), $field);
        }
    }

    public function test_an_added_or_removed_subject_fails(): void
    {
        $with_subject = $this->signed($this->notification(['Subject' => 'Hello']), 'main', '2');
        unset($with_subject['Subject']);
        $this->assertFalse($this->verifier()->verify($with_subject));

        $without_subject = $this->signed($this->notification(), 'main', '2');
        $without_subject['Subject'] = 'Hello';
        $this->assertFalse($this->verifier()->verify($without_subject));
    }

    public function test_an_unsigned_extra_field_does_not_change_the_result(): void
    {
        $message = $this->signed($this->notification(), 'main', '2');
        $message['UnsubscribeURL'] = 'https://sns.us-east-1.amazonaws.com/?Action=Unsubscribe';

        $this->assertTrue($this->verifier()->verify($message));
    }

    public function test_an_unknown_signature_version_fails(): void
    {
        foreach (['3', '', '0', 'abc'] as $version) {
            $message = $this->signed($this->notification(), 'main', '2');
            $message['SignatureVersion'] = $version;

            $this->assertFalse($this->verifier()->verify($message), 'Version "' . $version . '"');
        }
    }

    public function test_a_missing_signature_version_fails(): void
    {
        $message = $this->signed($this->notification(), 'main', '2');
        unset($message['SignatureVersion']);

        $this->assertFalse($this->verifier()->verify($message));
    }

    public function test_a_signature_made_with_the_other_algorithm_fails(): void
    {
        $message = $this->signed($this->notification(), 'main', '1');
        $message['SignatureVersion'] = '2';
        $this->assertFalse($this->verifier()->verify($message));

        $message = $this->signed($this->notification(), 'main', '2');
        $message['SignatureVersion'] = '1';
        $this->assertFalse($this->verifier()->verify($message));
    }

    public function test_a_signature_that_is_not_base64_fails(): void
    {
        $message = $this->signed($this->notification(), 'main', '2');
        $message['Signature'] = '%%% not base64 !!!';

        $this->assertFalse($this->verifier()->verify($message));
    }

    public function test_an_empty_or_missing_signature_fails(): void
    {
        $message = $this->signed($this->notification(), 'main', '2');
        $message['Signature'] = '';
        $this->assertFalse($this->verifier()->verify($message));

        unset($message['Signature']);
        $this->assertFalse($this->verifier()->verify($message));
    }

    public function test_a_garbled_but_valid_base64_signature_fails(): void
    {
        $message = $this->signed($this->notification(), 'main', '2');
        $message['Signature'] = base64_encode(random_bytes(256));

        $this->assertFalse($this->verifier()->verify($message));
    }

    public function test_a_missing_signed_field_fails(): void
    {
        foreach (['Message', 'MessageId', 'Timestamp', 'TopicArn', 'Type'] as $field) {
            $message = $this->signed($this->notification(), 'main', '2');
            unset($message[$field]);

            $this->assertFalse($this->verifier()->verify($message), $field);
        }

        foreach (['SubscribeURL', 'Token', 'Message'] as $field) {
            $message = $this->signed($this->subscription_confirmation(), 'main', '2');
            unset($message[$field]);

            $this->assertFalse($this->verifier()->verify($message), $field);
        }
    }

    public function test_a_signed_field_that_is_not_a_scalar_fails(): void
    {
        $message = $this->signed($this->notification(), 'main', '2');
        $message['Message'] = ['nested' => 'value'];

        $this->assertFalse($this->verifier()->verify($message));
    }

    public function test_an_unknown_type_fails(): void
    {
        foreach (['Other', '', 'notification'] as $type) {
            $message = $this->notification(['Type' => $type]);

            $this->assertFalse($this->verifier()->verify($this->signed($message, 'main', '2')), 'Type "' . $type . '"');
        }

        $message = $this->notification();
        unset($message['Type']);
        $this->assertFalse($this->verifier()->verify($this->signed($message, 'main', '2')));
    }

    public function test_a_certificate_from_a_different_key_fails(): void
    {
        $this->http_responses = [];
        $this->queue_certificate('other');

        $this->assertFalse($this->verifier()->verify($this->signed($this->notification(), 'main', '2')));
    }

    public function test_an_empty_message_fails_without_an_http_call(): void
    {
        $this->assertFalse($this->verifier()->verify([]));
        $this->assertSame([], $this->http_calls);
    }

    // Certificate URL.

    /**
     * @return array<string, array{0: string}>
     */
    public function bad_cert_url_provider(): array
    {
        return [
            'http scheme' => ['http://sns.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem'],
            'no scheme' => ['sns.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem'],
            'ftp scheme' => ['ftp://sns.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem'],
            'other host' => ['https://sns.example.com/SimpleNotificationService-abc.pem'],
            'amazonaws prefix on an attacker domain' => ['https://evil.amazonaws.com.attacker.com/SimpleNotificationService-abc.pem'],
            'sns host as a subdomain prefix of an attacker domain' => ['https://sns.us-east-1.amazonaws.com.attacker.com/SimpleNotificationService-abc.pem'],
            'host with a leading label' => ['https://xsns.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem'],
            'extra label before sns' => ['https://evil.sns.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem'],
            'not an sns host' => ['https://s3.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem'],
            'port' => ['https://sns.us-east-1.amazonaws.com:8443/SimpleNotificationService-abc.pem'],
            'default port written out' => ['https://sns.us-east-1.amazonaws.com:443/SimpleNotificationService-abc.pem'],
            'user info' => ['https://user@sns.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem'],
            'user and password' => ['https://user:secret@sns.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem'],
            'attacker user info before the host' => ['https://sns.us-east-1.amazonaws.com@attacker.com/SimpleNotificationService-abc.pem'],
            'path without .pem' => ['https://sns.us-east-1.amazonaws.com/SimpleNotificationService-abc.crt'],
            'path ends with .pem.txt' => ['https://sns.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem.txt'],
            'no path' => ['https://sns.us-east-1.amazonaws.com'],
            'empty' => [''],
            'garbage' => ['not a url at all'],
        ];
    }

    /**
     * @dataProvider bad_cert_url_provider
     */
    public function test_a_bad_certificate_url_fails_without_an_http_call(string $url): void
    {
        $message = $this->signed($this->notification(), 'main', '2', $url);

        $this->assertFalse($this->verifier()->is_allowed_cert_url($url));
        $this->assertFalse($this->verifier()->verify($message));
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->cache_puts);
    }

    public function test_a_missing_certificate_url_fails_without_an_http_call(): void
    {
        $message = $this->signed($this->notification(), 'main', '2');
        unset($message['SigningCertURL']);

        $this->assertFalse($this->verifier()->verify($message));
        $this->assertSame([], $this->http_calls);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public function good_cert_url_provider(): array
    {
        return [
            'us-east-1' => ['https://sns.us-east-1.amazonaws.com/SimpleNotificationService-abc.pem'],
            'eu-west-1' => ['https://sns.eu-west-1.amazonaws.com/SimpleNotificationService-0123456789abcdef.pem'],
            'ap-northeast-1' => ['https://sns.ap-northeast-1.amazonaws.com/SimpleNotificationService-0123456789abcdef.pem'],
        ];
    }

    /**
     * @dataProvider good_cert_url_provider
     */
    public function test_an_amazon_sns_certificate_url_is_allowed_and_fetched_with_the_timeout(string $url): void
    {
        $message = $this->signed($this->notification(), 'main', '2', $url);

        $this->assertTrue($this->verifier()->is_allowed_cert_url($url));
        $this->assertTrue($this->verifier()->verify($message));
        $this->assertCount(1, $this->http_calls);
        $this->assertSame($url, $this->http_calls[0]['url']);
        $this->assertSame(AmazonpayConstant::TIMEOUT_SECONDS, $this->http_calls[0]['timeout']);
    }

    // Certificate fetch and cache.

    public function test_a_certificate_fetch_that_is_not_200_fails(): void
    {
        foreach ([404, 403, 500, 301, 204] as $status) {
            $this->setUp();
            $this->http_responses = [[$status, $this->certificate_pem('main')]];

            $this->assertFalse($this->verifier()->verify($this->signed($this->notification(), 'main', '2')), 'Status ' . $status);
            $this->assertCount(1, $this->http_calls);
            $this->assertSame([], $this->cache_puts);
        }
    }

    public function test_a_certificate_body_without_a_certificate_marker_fails_and_is_not_cached(): void
    {
        foreach (['', 'Not Found', '<html>-----BEGIN PUBLIC KEY-----</html>'] as $body) {
            $this->setUp();
            $this->http_responses = [[200, $body]];

            $this->assertFalse($this->verifier()->verify($this->signed($this->notification(), 'main', '2')));
            $this->assertSame([], $this->cache_puts);
        }
    }

    public function test_a_certificate_body_that_is_not_a_readable_certificate_fails(): void
    {
        $this->http_responses = [[200, "-----BEGIN CERTIFICATE-----\nQUJDREVG\n-----END CERTIFICATE-----\n"]];

        $this->assertFalse($this->verifier()->verify($this->signed($this->notification(), 'main', '2')));
    }

    public function test_a_failed_fetch_is_not_cached_so_the_next_message_fetches_again(): void
    {
        $this->http_responses = [[500, ''], [200, $this->certificate_pem('main')]];
        $message = $this->signed($this->notification(), 'main', '2');

        $this->assertFalse($this->verifier()->verify($message));
        $this->assertTrue($this->verifier()->verify($message));
        $this->assertCount(2, $this->http_calls);
    }

    public function test_an_exception_while_fetching_the_certificate_fails_the_verification(): void
    {
        $this->http_responses = ['throw'];

        $this->assertFalse($this->verifier()->verify($this->signed($this->notification(), 'main', '2')));
    }

    public function test_the_second_verification_uses_the_cached_certificate(): void
    {
        $verifier = $this->verifier();

        $this->assertTrue($verifier->verify($this->signed($this->notification(), 'main', '2')));
        $this->assertTrue($verifier->verify($this->signed($this->notification(['MessageId' => 'other-id']), 'main', '1')));

        $this->assertCount(1, $this->http_calls);
        $this->assertCount(1, $this->cache_puts);
        $this->assertSame(AmazonpayConstant::SNS_CERT_CACHE_SECONDS, $this->cache_puts[0][1]);
        $this->assertStringContainsString('BEGIN CERTIFICATE', (string) end($this->cache_store));
    }

    public function test_a_new_verifier_instance_also_uses_the_cache(): void
    {
        $this->assertTrue($this->verifier()->verify($this->signed($this->notification(), 'main', '2')));
        $this->assertTrue($this->verifier()->verify($this->signed($this->notification(), 'main', '2')));

        $this->assertCount(1, $this->http_calls);
    }

    public function test_each_certificate_url_has_its_own_cache_entry(): void
    {
        $this->http_responses = [[200, $this->certificate_pem('main')], [200, $this->certificate_pem('main')]];
        $other_url = 'https://sns.eu-west-1.amazonaws.com/SimpleNotificationService-def.pem';

        $this->assertTrue($this->verifier()->verify($this->signed($this->notification(), 'main', '2')));
        $this->assertTrue($this->verifier()->verify($this->signed($this->notification(), 'main', '2', $other_url)));

        $this->assertCount(2, $this->http_calls);
        $this->assertCount(2, $this->cache_store);
    }

    public function test_a_cached_certificate_from_a_different_key_still_fails(): void
    {
        $this->http_responses = [];
        $this->queue_certificate('other');
        $verifier = $this->verifier();

        $this->assertFalse($verifier->verify($this->signed($this->notification(), 'main', '2')));
        $this->assertFalse($verifier->verify($this->signed($this->notification(), 'main', '2')));
        $this->assertCount(1, $this->http_calls);
    }

    // string_to_sign().

    public function test_string_to_sign_of_a_notification_lists_the_fields_in_order(): void
    {
        $message = $this->notification(['Subject' => 'Hi']);

        $expected = "Message\nm\nMessageId\nid-1\nSubject\nHi\nTimestamp\n2026-01-01T00:00:00.000Z\nTopicArn\narn:aws:sns:us-east-1:1:topic\nType\nNotification\n";

        $this->assertSame($expected, $this->verifier()->string_to_sign($message));
    }

    public function test_string_to_sign_of_a_notification_leaves_out_an_absent_subject(): void
    {
        $string = $this->verifier()->string_to_sign($this->notification());

        $this->assertStringNotContainsString('Subject', (string) $string);
        $this->assertSame("Message\nm\nMessageId\nid-1\nTimestamp\n2026-01-01T00:00:00.000Z\nTopicArn\narn:aws:sns:us-east-1:1:topic\nType\nNotification\n", $string);
    }

    public function test_string_to_sign_of_a_subscription_confirmation_lists_the_fields_in_order(): void
    {
        $expected = "Message\nm\nMessageId\nid-1\nSubscribeURL\nhttps://sns.us-east-1.amazonaws.com/?Action=ConfirmSubscription\nTimestamp\n2026-01-01T00:00:00.000Z\nToken\ntoken-1\nTopicArn\narn:aws:sns:us-east-1:1:topic\nType\nSubscriptionConfirmation\n";

        $this->assertSame($expected, $this->verifier()->string_to_sign($this->subscription_confirmation()));
    }

    public function test_string_to_sign_is_null_for_an_unknown_type_or_a_missing_field(): void
    {
        $this->assertNull($this->verifier()->string_to_sign($this->notification(['Type' => 'Other'])));
        $this->assertNull($this->verifier()->string_to_sign([]));

        $message = $this->notification();
        unset($message['TopicArn']);
        $this->assertNull($this->verifier()->string_to_sign($message));
    }

    // Helpers.

    protected function verifier(): AmazonpayNotificationVerifier
    {
        return new AmazonpayNotificationVerifier();
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function notification(array $overrides = []): array
    {
        return $overrides + [
            'Type' => 'Notification',
            'MessageId' => 'id-1',
            'TopicArn' => 'arn:aws:sns:us-east-1:1:topic',
            'Message' => 'm',
            'Timestamp' => '2026-01-01T00:00:00.000Z',
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function subscription_confirmation(array $overrides = []): array
    {
        return $overrides + [
            'Type' => 'SubscriptionConfirmation',
            'MessageId' => 'id-1',
            'TopicArn' => 'arn:aws:sns:us-east-1:1:topic',
            'Message' => 'm',
            'Timestamp' => '2026-01-01T00:00:00.000Z',
            'Token' => 'token-1',
            'SubscribeURL' => 'https://sns.us-east-1.amazonaws.com/?Action=ConfirmSubscription',
        ];
    }

    /**
     * Sign a message the way AWS SNS does: over the exact SNS string to sign.
     *
     * @param array<string, mixed> $message
     * @param string               $certificate The certificate name whose key signs.
     * @param string               $version     SignatureVersion: 1 (SHA1) or 2 (SHA256).
     * @param string               $cert_url
     * @return array<string, mixed>
     */
    protected function signed(array $message, string $certificate, string $version, string $cert_url = self::CERT_URL): array
    {
        $type = $message['Type'] ?? '';
        $fields = $type === 'Notification'
            ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
            : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];

        $string = '';

        foreach ($fields as $field) {
            if (isset($message[$field]) && is_scalar($message[$field])) {
                $string .= $field . "\n" . $message[$field] . "\n";
            }
        }

        $signature = '';
        $key = $this->certificate($certificate)[0];
        $this->assertTrue(openssl_sign($string, $signature, $key, $version === '1' ? OPENSSL_ALGO_SHA1 : OPENSSL_ALGO_SHA256));

        return $message + [
            'SignatureVersion' => $version,
            'Signature' => base64_encode($signature),
            'SigningCertURL' => $cert_url,
        ];
    }

    /**
     * Get a self-signed certificate by name, creating it on first use.
     *
     * @return array{0: resource, 1: string} The private key and the certificate PEM.
     */
    protected function certificate(string $name): array
    {
        if (isset(static::$certificates[$name])) {
            return static::$certificates[$name];
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key, 'openssl_pkey_new failed: ' . openssl_error_string());

        $csr = openssl_csr_new(['commonName' => 'sns.amazonaws.com'], $key, ['digest_alg' => 'sha256']);
        $this->assertNotFalse($csr, 'openssl_csr_new failed: ' . openssl_error_string());

        $x509 = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
        $this->assertNotFalse($x509, 'openssl_csr_sign failed: ' . openssl_error_string());

        $pem = '';
        openssl_x509_export($x509, $pem);

        return static::$certificates[$name] = [$key, $pem];
    }

    protected function certificate_pem(string $name): string
    {
        return $this->certificate($name)[1];
    }

    protected function queue_certificate(string $name): void
    {
        $this->http_responses[] = [200, $this->certificate_pem($name)];
    }

    public function record_http_call(string $url, $timeout): void
    {
        $this->http_calls[] = ['url' => $url, 'timeout' => $timeout];
    }

    /**
     * @return object The next queued response.
     */
    public function next_response()
    {
        $next = array_shift($this->http_responses);

        if ($next === 'throw') {
            throw new \RuntimeException('Connection failed.');
        }

        list($status, $body) = $next ?? [404, ''];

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

            public function body()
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
            protected $timeout = null;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function timeout($seconds)
            {
                $this->timeout = $seconds;

                return $this;
            }

            public function get(string $url, $query = [])
            {
                $this->test->record_http_call($url, $this->timeout);

                return $this->test->next_response();
            }
        };

        $cache = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function get($key, $default = null)
            {
                return $this->test->cache_store[$key] ?? $default;
            }

            public function put($key, $value, $ttl)
            {
                $this->test->cache_store[$key] = $value;
                $this->test->cache_puts[] = [$key, $ttl];

                return true;
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => $http);
        $container->bind('cache', fn() => $cache);

        $this->set_container_instance($container);
    }
}
