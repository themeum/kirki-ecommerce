<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\ZipPayment;
use Kirki\Ecommerce\Payments\ZipRejectedException;
use Kirki\Ecommerce\Payments\ZipSignal;
use Kirki\Ecommerce\Payments\ZipUnknownResultException;
use Kirki\Ecommerce\Payments\ZipUrls;
use Kirki\Ecommerce\Payments\ZipUsClient;
use Kirki\Ecommerce\Payments\ZipUsGateway;
use Kirki\Ecommerce\Payments\ZipUsPayload;
use Kirki\Ecommerce\Payments\ZipUsSigner;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['ZipConstant', 'ZipRejectedException', 'ZipUnknownResultException', 'ZipStart', 'ZipSignal', 'ZipUrls', 'ZipPayment', 'ZipRefundResult', 'ZipGateway', 'ZipOrderFields', 'ZipMerchantPayload', 'ZipUsSigner', 'ZipUsClient', 'ZipUsPayload', 'ZipUsGateway'] as $zip_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-zip/src/' . $zip_class . '.php';
}

/**
 * Tests the Zip US gateway driver.
 *
 * The signature vectors were made with the `openssl dgst -sha256 -hmac` command, not with the PHP
 * code under test. The driver follows the Zip docs and has not run against a Zip US account: the
 * rest of these tests prove the docs' rules and nothing more.
 */
class ZipUsGatewayTest extends TestCase
{
    const SECRET = 'test-secret';
    const MERCHANT = 'M1';
    const ATTEMPT = '7-a1b2c3d4e5f6';
    const ORDER_ID = 'O-1';
    const SANDBOX = 'https://gateway.sand.us.zip.co';
    const LIVE = 'https://gateway.us.zip.co';
    const HOOK = 'https://shop.test/wp-json/kirki/payment/webhook/zip';

    // openssl dgst -sha256 -hmac test-secret -binary | openssl base64
    const SIG_JSON = 'XvGbNi77WC+q7JlH49mBPLfTRA+szJQ6PJZpffxPCG4=';
    const SIG_DOCS_EXAMPLE = 'LLhASEsU0h76/Dl4bXSL/4yZ+ukeFY6vM3L/pbAsn5o=';
    const SIG_STATUS_QUERY = '/lIuavT9J2j6n8ROPR3KkwIIlCcSzNi+tfGlKUQ8npc=';
    const SIG_RETURN_DECODED = '2fMsXEba6MWFVNk2qSnhCqn8t1uu1ml7ga+yibNrYRA=';
    const SIG_RETURN_ENCODED = 'kdmRWYvHiliuY9MXS+Z1/WJtY27cIRhQAlrl5XJqQjY=';
    const SIG_RETURN_DOTTED = '8/KMrekt5vGLhbx9pmz+K79CscM9hqOy1VlQSFdocqs=';
    const SIG_CALLBACK = 'rX8KxQcTyUyo1QvcWn/StbgFatiJqUYhliJ8aIkHisQ=';
    const SIG_REFUND = 'n5EMxHfDK9ricxY+b+60C+mM7eVB+73GmedPj2/6f7Q=';

    const CALLBACK_BODY = '{"timestamp":"2026-12-21T07:00:00Z","merchantId":"M1","orderId":"O-1","currency":"USD","amount":123.45,"merchantReference":"7-a1b2c3d4e5f6","success":true,"operation":"AuthorizeOrder"}';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var array{0: int, 1: mixed, 2: array<string, string>} */
    public $response = [200, [], []];

    protected function setUp(): void
    {
        parent::setUp();

        $this->bind_money_dependencies('USD');

        $test = $this;
        $http = new class($test) {
            protected $test;
            protected $headers = [];
            protected $options = [];
            protected $timeout = null;
            protected $body = '';

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function with_headers(array $headers)
            {
                $this->headers = array_merge($this->headers, $headers);

                return $this;
            }

            public function with_options(array $options)
            {
                $this->options = array_merge($this->options, $options);

                return $this;
            }

            public function timeout($seconds)
            {
                $this->timeout = $seconds;

                return $this;
            }

            public function with_body($content, $type = 'application/json')
            {
                $this->body = $content;
                $this->headers['content-type'] = $type;

                return $this;
            }

            public function get(string $url, $query = null)
            {
                return $this->test->answer('GET', $url, $this->headers, $this->timeout, '', $this->options);
            }

            public function post(string $url, $data = [])
            {
                return $this->test->answer('POST', $url, $this->headers, $this->timeout, (string) $this->body, $this->options);
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => new $http($test));
        $container->bind('money', fn() => new MoneyManager());
        $this->set_container_instance($container);
    }

    public function answer(string $method, string $url, array $headers, $timeout, string $body, array $options)
    {
        $this->http_calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'timeout' => $timeout, 'body' => $body, 'options' => $options];
        [$status, $json, $response_headers] = $this->response;

        if ($status === 0) {
            throw new Exception('cURL error 28: Operation timed out for ' . static::SANDBOX . ' with ' . static::SECRET);
        }

        return new class($status, $json, $response_headers) {
            protected $status;
            protected $json;
            protected $headers;

            public function __construct($status, $json, $headers)
            {
                $this->status = $status;
                $this->json = $json;
                $this->headers = $headers;
            }

            public function status()
            {
                return $this->status;
            }

            public function json($key = null, $default = null)
            {
                return $this->json;
            }

            public function header($name)
            {
                return $this->headers[strtolower($name)] ?? '';
            }
        };
    }

    // The signer.

    public function test_a_json_body_is_signed_whole(): void
    {
        $this->assertSame(static::SIG_JSON, ZipUsSigner::sign('{"merchantId":"M1","merchantReference":"7-a1b2c3d4e5f6"}', static::SECRET));
    }

    public function test_the_docs_example_sorts_the_names_and_joins_each_name_to_its_value(): void
    {
        // The Zip docs: b=beta&c=charlie&X-QP-Signature=abc&a=alpha gives "aalphabbetaccharlie".
        $string = ZipUsSigner::pairs_string(['b' => 'beta', 'c' => 'charlie', 'X-QP-Signature' => 'abc', 'a' => 'alpha']);

        $this->assertSame('aalphabbetaccharlie', $string);
        $this->assertSame(static::SIG_DOCS_EXAMPLE, ZipUsSigner::sign($string, static::SECRET));
    }

    public function test_the_signature_name_is_left_out_in_any_case(): void
    {
        $this->assertSame('a1', ZipUsSigner::pairs_string(['a' => '1', 'x-qp-signature' => 'zzz']));
    }

    public function test_names_are_sorted_as_plain_strings(): void
    {
        $this->assertSame('B1a2c3', ZipUsSigner::pairs_string(['c' => '3', 'a' => '2', 'B' => '1']));
    }

    public function test_verify_accepts_the_right_signature_only(): void
    {
        $this->assertTrue(ZipUsSigner::verify('{"merchantId":"M1","merchantReference":"7-a1b2c3d4e5f6"}', static::SECRET, static::SIG_JSON));
        $this->assertFalse(ZipUsSigner::verify('{"merchantId":"M1","merchantReference":"7-a1b2c3d4e5f7"}', static::SECRET, static::SIG_JSON));
        $this->assertFalse(ZipUsSigner::verify('x', 'other-secret', static::SIG_JSON));
        $this->assertFalse(ZipUsSigner::verify('x', static::SECRET, ''));
        $this->assertFalse(ZipUsSigner::verify('x', '', static::SIG_JSON));
    }

    /**
     * @dataProvider return_queries
     */
    public function test_a_return_query_is_verified_in_either_reading_of_the_docs(string $raw_query, bool $expected): void
    {
        $this->assertSame($expected, ZipUsSigner::verify_query($raw_query, static::SECRET));
    }

    public function return_queries(): array
    {
        $values = 'timestamp=04%2F27%2F2020%2023%3A27%3A22&merchantId=M1&orderId=O-1&currency=USD&amount=123.45&merchantReference=7-a1b2c3d4e5f6&test=False&success=True';
        $signed = fn(string $signature) => $values . '&X-QP-Signature=' . rawurlencode($signature);

        return [
            'values signed after decoding' => [$signed(static::SIG_RETURN_DECODED), true],
            'values signed as sent' => [$signed(static::SIG_RETURN_ENCODED), true],
            'plus in the signature sent as it is' => [$values . '&X-QP-Signature=' . static::SIG_RETURN_DECODED, true],
            'signature first' => ['X-QP-Signature=' . rawurlencode(static::SIG_RETURN_DECODED) . '&' . $values, true],
            'changed amount' => [str_replace('amount=123.45', 'amount=1.00', $signed(static::SIG_RETURN_DECODED)), false],
            'changed reference' => [str_replace('7-a1b2c3d4e5f6', '8-a1b2c3d4e5f6', $signed(static::SIG_RETURN_DECODED)), false],
            'added value' => [$signed(static::SIG_RETURN_DECODED) . '&extra=1', false],
            'wrong signature' => [$signed(static::SIG_JSON), false],
            'no signature' => [$values, false],
            'empty signature' => [$values . '&X-QP-Signature=', false],
            'empty query' => ['', false],
        ];
    }

    public function test_a_dotted_name_is_signed_with_its_dot(): void
    {
        $raw = 'timestamp=04%2F27%2F2020%2023%3A27%3A22&merchantId=M1&orderId=O-1&currency=USD&amount=123.45&merchantReference=7-a1b2c3d4e5f6&test=False&success=True&customer.firstName=Ana&customer.email=ana%40example.com&X-QP-Signature=' . rawurlencode(static::SIG_RETURN_DOTTED);

        $this->assertTrue(ZipUsSigner::verify_query($raw, static::SECRET));
    }

    public function test_decode_query_keeps_the_dotted_names(): void
    {
        $values = ZipUsSigner::decode_query('customer.firstName=Ana&amount=1.5&timestamp=04%2F27%2F2020%2023%3A27%3A22&empty=');

        $this->assertSame(['customer.firstName' => 'Ana', 'amount' => '1.5', 'timestamp' => '04/27/2020 23:27:22', 'empty' => ''], $values);
    }

    // The client.

    public function test_authorize_signs_the_exact_body_and_reads_the_redirect_without_following_it(): void
    {
        $this->response = [302, null, ['location' => 'https://sandbox.zip.co/checkout/abc']];
        $payload = ['merchantId' => 'M1', 'merchantReference' => static::ATTEMPT];

        $url = $this->client()->authorize($payload);

        $call = $this->http_calls[0];
        $this->assertSame('https://sandbox.zip.co/checkout/abc', $url);
        $this->assertSame('POST', $call['method']);
        $this->assertSame(static::SANDBOX . '/orders/authorize', $call['url']);
        $this->assertSame('{"merchantId":"M1","merchantReference":"7-a1b2c3d4e5f6"}', $call['body']);
        $this->assertSame(static::SIG_JSON, $call['headers']['X-QP-Signature']);
        $this->assertSame('US', $call['headers']['QP-Territory']);
        $this->assertSame('Kirki Zip/1.0.0', $call['headers']['User-Agent']);
        $this->assertSame('application/json', $call['headers']['content-type']);
        $this->assertSame(0, $call['options']['redirection']);
        $this->assertSame(30, $call['timeout']);
    }

    public function test_the_live_host_is_used_when_sandbox_is_off(): void
    {
        $this->response = [302, null, ['location' => 'https://zip.co/x']];

        (new ZipUsClient(static::SECRET, false))->authorize(['a' => 1]);

        $this->assertSame(static::LIVE . '/orders/authorize', $this->http_calls[0]['url']);
    }

    /**
     * @dataProvider answers_without_a_redirect
     */
    public function test_an_answer_without_a_redirect_is_not_a_checkout_page(int $status, $body, string $location, string $expected): void
    {
        $this->response = [$status, $body, $location === '' ? [] : ['location' => $location]];

        $this->expectException($expected);

        $this->client()->authorize([]);
    }

    public function answers_without_a_redirect(): array
    {
        return [
            'redirect without a place' => [302, null, '', ZipUnknownResultException::class],
            'success page' => [200, null, '', ZipUnknownResultException::class],
            'server error' => [500, null, '', ZipUnknownResultException::class],
            'bad request' => [400, ['message' => 'Bad'], '', ZipRejectedException::class],
            'unauthorized' => [401, null, '', ZipRejectedException::class],
        ];
    }

    public function test_a_credential_refusal_has_a_hint_and_no_secret(): void
    {
        $this->response = [401, null, []];

        try {
            $this->client()->authorize([]);
            $this->fail('A refusal was expected.');
        } catch (ZipRejectedException $e) {
            $this->assertStringContainsString('Check the merchant id, the secret key and the sandbox switch', $e->getMessage());
            $this->assertStringNotContainsString(static::SECRET, $e->getMessage());
        }
    }

    public function test_a_refusal_reads_the_message_whatever_its_case(): void
    {
        $this->response = [400, ['Message' => 'Order amount is above the limit.'], []];

        $this->expectException(ZipRejectedException::class);
        $this->expectExceptionMessage('Order amount is above the limit.');

        $this->client()->authorize([]);
    }

    public function test_a_connection_error_is_an_unknown_result_without_the_secret(): void
    {
        $this->response = [0, null, []];

        try {
            $this->client()->status(static::ORDER_ID, static::MERCHANT);
            $this->fail('An unknown result was expected.');
        } catch (ZipUnknownResultException $e) {
            $this->assertStringNotContainsString(static::SECRET, $e->getMessage());
            $this->assertStringNotContainsString('zip.co', $e->getMessage());
        }
    }

    public function test_status_signs_the_query_and_reads_the_answer_with_lower_case_keys(): void
    {
        $this->response = [200, ['orderId' => static::ORDER_ID, 'orderStatus' => 'Confirmed'], []];

        $answer = $this->client()->status(static::ORDER_ID, static::MERCHANT);

        $call = $this->http_calls[0];
        $this->assertSame('GET', $call['method']);
        $this->assertSame(static::SANDBOX . '/orders/O-1/status?merchantId=M1&X-QP-Signature=' . rawurlencode(static::SIG_STATUS_QUERY), $call['url']);
        $this->assertSame('US', $call['headers']['QP-Territory']);
        $this->assertSame(['orderid' => 'O-1', 'orderstatus' => 'Confirmed'], $answer);
    }

    public function test_status_url_encodes_the_order_id(): void
    {
        $this->response = [200, ['orderStatus' => 'Created'], []];

        $this->client()->status('a/b c', static::MERCHANT);

        $this->assertStringContainsString('/orders/a%2Fb%20c/status?', $this->http_calls[0]['url']);
    }

    public function test_refund_signs_the_body_and_asks_for_the_answer_at_once(): void
    {
        $this->response = [200, ['success' => true], []];

        $this->client()->refund(static::ORDER_ID, ZipUsPayload::build_refund('M1', '7-0-2000-2026122107', 2000, 'USD', static::HOOK));

        $call = $this->http_calls[0];
        $this->assertSame(static::SANDBOX . '/orders/O-1/refund?sync=true', $call['url']);
        $this->assertSame('{"merchantId":"M1","merchantReference":"7-0-2000-2026122107","currency":"USD","amount":20,"callbackUrl":"https://shop.test/hook"}', str_replace(static::HOOK, 'https://shop.test/hook', $call['body']));
    }

    public function test_the_refund_signature_is_the_signature_of_its_exact_body(): void
    {
        $this->response = [200, ['success' => true], []];

        $this->client()->refund(static::ORDER_ID, ZipUsPayload::build_refund('M1', '7-0-2000-2026122107', 2000, 'USD', 'https://shop.test/hook'));

        $this->assertSame(static::SIG_REFUND, $this->http_calls[0]['headers']['X-QP-Signature']);
    }

    public function test_a_204_refund_answer_is_not_a_result(): void
    {
        $this->response = [204, null, []];

        $this->expectException(ZipUnknownResultException::class);

        $this->client()->refund(static::ORDER_ID, []);
    }

    // The payload.

    public function test_authorize_payload(): void
    {
        $payload = (new ZipUsPayload($this->make_order()))->build_authorize('M1', static::ATTEMPT, $this->urls());

        $this->assertEquals([
            'merchantId' => 'M1',
            'merchantReference' => static::ATTEMPT,
            'order' => [
                'firstName' => 'Olivia',
                'lastName' => 'Nguyen',
                'email' => 'olivia@example.com',
                'phone' => '12125551234',
                'currency' => 'USD',
                'amount' => 123.45,
                'orderNumber' => '1007',
                'billingAddress' => ['line1' => '1 Bill St', 'city' => 'New York', 'state' => 'NY', 'postalCode' => '10001', 'country' => 'US'],
                'shippingAddress' => ['line1' => '9 Ship Rd', 'line2' => 'Unit 2', 'city' => 'Boston', 'state' => 'MA', 'postalCode' => '02110', 'country' => 'US'],
            ],
            'capture' => true,
            'redirectConfirmUrl' => static::HOOK,
            'redirectCancelUrl' => static::HOOK . '?zip_return=cancel&zip_attempt=' . static::ATTEMPT,
            'callbackUrl' => static::HOOK,
        ], $payload);
    }

    public function test_the_payload_falls_back_and_leaves_out_what_the_order_lacks(): void
    {
        $order = $this->make_order([
            'billing_first_name' => '',
            'shipping_first_name' => 'Ship',
            'billing_phone' => '',
            'customer_phone' => '+1 (212) 555-9999',
            'billing_address_line1' => '',
            'shipping_address_line1' => '',
            'shipping_country' => '',
        ]);

        $out = (new ZipUsPayload($order))->build_authorize('M1', static::ATTEMPT, $this->urls())['order'];

        $this->assertSame('Ship', $out['firstName']);
        $this->assertSame('12125559999', $out['phone']);
        $this->assertArrayNotHasKey('billingAddress', $out);
        $this->assertArrayNotHasKey('shippingAddress', $out);
    }

    public function test_no_value_is_cut_because_the_docs_give_no_limit(): void
    {
        $long = str_repeat('é', 300);

        $out = (new ZipUsPayload($this->make_order(['billing_first_name' => $long, 'billing_address_line1' => $long])))->build_authorize('M1', static::ATTEMPT, $this->urls())['order'];

        $this->assertSame($long, $out['firstName']);
        $this->assertSame($long, $out['billingAddress']['line1']);
    }

    // The gateway: start.

    public function test_start_returns_the_zip_page_without_an_order_id(): void
    {
        $this->response = [302, null, ['location' => 'https://sandbox.zip.co/checkout/abc']];

        $start = $this->gateway()->start($this->make_order(), static::ATTEMPT, $this->urls());

        $this->assertSame('https://sandbox.zip.co/checkout/abc', $start->url);
        $this->assertSame('', $start->handle);
        $this->assertFalse($this->gateway()->polls());
    }

    public function test_a_page_that_is_not_https_is_refused(): void
    {
        $this->response = [302, null, ['location' => 'http://sandbox.zip.co/checkout/abc']];

        $this->expectException(ZipRejectedException::class);
        $this->expectExceptionMessage('Zip did not return a checkout page.');

        $this->gateway()->start($this->make_order(), static::ATTEMPT, $this->urls());
    }

    public function test_an_authorize_call_with_no_clear_answer_is_a_refusal_because_no_money_moved(): void
    {
        $this->response = [500, null, []];

        $this->expectException(ZipRejectedException::class);

        $this->gateway()->start($this->make_order(), static::ATTEMPT, $this->urls());
    }

    public function test_a_refused_authorize_keeps_the_zip_message(): void
    {
        $this->response = [400, ['message' => 'Order amount is above the limit.'], []];

        $this->expectException(ZipRejectedException::class);
        $this->expectExceptionMessage('Order amount is above the limit.');

        $this->gateway()->start($this->make_order(), static::ATTEMPT, $this->urls());
    }

    // The gateway: return and callback.

    public function test_a_signed_return_gives_the_attempt_the_order_id_and_the_signed_amount(): void
    {
        $signal = $this->gateway()->read_return([], $this->signed_return(static::SIG_RETURN_DECODED));

        $this->assertSame(static::ORDER_ID, $signal->handle);
        $this->assertSame(static::ATTEMPT, $signal->attempt);
        $this->assertSame(12345, $signal->amount_minor);
        $this->assertSame('USD', $signal->currency);
        $this->assertSame('approved', $signal->result);
        $this->assertFalse($signal->is_negative());
    }

    public function test_a_return_that_names_a_dotted_customer_field_still_verifies(): void
    {
        $raw = 'timestamp=04%2F27%2F2020%2023%3A27%3A22&merchantId=M1&orderId=O-1&currency=USD&amount=123.45&merchantReference=7-a1b2c3d4e5f6&test=False&success=True&customer.firstName=Ana&customer.email=ana%40example.com&X-QP-Signature=' . rawurlencode(static::SIG_RETURN_DOTTED);

        $this->assertSame(static::ATTEMPT, $this->gateway()->read_return([], $raw)->attempt);
    }

    public function test_a_return_with_success_false_is_negative(): void
    {
        $raw = 'timestamp=04%2F27%2F2020%2023%3A27%3A22&merchantId=M1&orderId=O-1&currency=USD&amount=123.45&merchantReference=7-a1b2c3d4e5f6&test=False&success=False&X-QP-Signature=';
        $signature = \Kirki\Ecommerce\Payments\ZipUsSigner::sign(ZipUsSigner::pairs_string(ZipUsSigner::decode_query($raw)), static::SECRET);

        $signal = $this->gateway()->read_return([], $raw . rawurlencode($signature));

        $this->assertSame('declined', $signal->result);
        $this->assertTrue($signal->is_negative());
    }

    public function test_a_return_with_a_bad_signature_is_refused(): void
    {
        $this->expectException(ZipRejectedException::class);

        $this->gateway()->read_return([], str_replace('amount=123.45', 'amount=1.00', $this->signed_return(static::SIG_RETURN_DECODED)));
    }

    public function test_a_return_for_another_merchant_is_refused_even_when_signed(): void
    {
        $gateway = new ZipUsGateway($this->client(), 'OTHER', static::SECRET, static::HOOK);

        $this->expectException(ZipRejectedException::class);
        $this->expectExceptionMessage('another merchant');

        $gateway->read_return([], $this->signed_return(static::SIG_RETURN_DECODED));
    }

    public function test_a_signed_authorization_callback_gives_a_signal(): void
    {
        $signal = $this->gateway()->read_notification(static::CALLBACK_BODY, static::SIG_CALLBACK);

        $this->assertSame(static::ORDER_ID, $signal->handle);
        $this->assertSame(static::ATTEMPT, $signal->attempt);
        $this->assertSame(12345, $signal->amount_minor);
        $this->assertSame('USD', $signal->currency);
        $this->assertSame('approved', $signal->result);
    }

    public function test_a_callback_with_a_bad_signature_is_refused(): void
    {
        $this->expectException(ZipRejectedException::class);

        $this->gateway()->read_notification(str_replace('123.45', '1.00', static::CALLBACK_BODY), static::SIG_CALLBACK);
    }

    public function test_a_callback_with_no_signature_is_refused(): void
    {
        $this->expectException(ZipRejectedException::class);

        $this->gateway()->read_notification(static::CALLBACK_BODY, '');
    }

    /**
     * @dataProvider other_operations
     */
    public function test_a_callback_for_a_refund_a_void_or_a_capture_changes_nothing(string $operation): void
    {
        $body = str_replace('AuthorizeOrder', $operation, static::CALLBACK_BODY);

        $this->assertNull($this->gateway()->read_notification($body, ZipUsSigner::sign($body, static::SECRET)));
    }

    public function other_operations(): array
    {
        return ['refund' => ['RefundOrder'], 'void' => ['VoidOrder'], 'capture' => ['CaptureOrder'], 'lower case' => ['refund']];
    }

    public function test_a_signed_callback_that_is_not_json_changes_nothing(): void
    {
        $this->assertNull($this->gateway()->read_notification('not json', ZipUsSigner::sign('not json', static::SECRET)));
    }

    public function test_a_failed_callback_is_negative(): void
    {
        $body = str_replace('"success":true', '"success":false', static::CALLBACK_BODY);

        $this->assertTrue($this->gateway()->read_notification($body, ZipUsSigner::sign($body, static::SECRET))->is_negative());
    }

    public function test_a_callback_without_an_amount_gives_minus_one(): void
    {
        $body = str_replace('"amount":123.45,', '', static::CALLBACK_BODY);

        $this->assertSame(-1, $this->gateway()->read_notification($body, ZipUsSigner::sign($body, static::SECRET))->amount_minor);
    }

    // The gateway: lookup.

    /**
     * @dataProvider order_statuses
     */
    public function test_lookup_maps_each_status(string $status, string $state): void
    {
        $this->response = [200, ['orderId' => static::ORDER_ID, 'orderStatus' => $status], []];

        $payment = $this->gateway()->lookup(static::ATTEMPT, static::ORDER_ID, $this->signal());

        $this->assertSame($state, $payment->state);
        $this->assertSame(static::ATTEMPT, $payment->attempt);
        $this->assertSame(12345, $payment->amount_minor);
        $this->assertSame('USD', $payment->currency);
    }

    public function order_statuses(): array
    {
        return [
            'Confirmed' => ['Confirmed', ZipPayment::STATE_PAID],
            'confirmed in lower case' => ['confirmed', ZipPayment::STATE_PAID],
            'Created' => ['Created', ZipPayment::STATE_PENDING],
            'Declined' => ['Declined', ZipPayment::STATE_DECLINED],
            'Abandoned' => ['Abandoned', ZipPayment::STATE_DECLINED],
            'unknown' => ['Surprise', ZipPayment::STATE_PENDING],
        ];
    }

    public function test_a_confirmed_order_is_paid_with_the_order_id_as_the_transaction_id(): void
    {
        $this->response = [200, ['orderId' => static::ORDER_ID, 'orderStatus' => 'Confirmed'], []];

        $payment = $this->gateway()->lookup(static::ATTEMPT, static::ORDER_ID, $this->signal());

        $this->assertSame(static::ORDER_ID, $payment->transaction_id);
        $this->assertSame(['order_id' => static::ORDER_ID, 'state' => 'confirmed'], $payment->fields);
    }

    public function test_an_order_that_is_not_confirmed_has_no_transaction_id(): void
    {
        $this->response = [200, ['orderId' => static::ORDER_ID, 'orderStatus' => 'Created'], []];

        $this->assertSame('', $this->gateway()->lookup(static::ATTEMPT, static::ORDER_ID, $this->signal())->transaction_id);
    }

    public function test_lookup_without_a_signal_has_no_amount_and_no_attempt_so_the_order_is_not_paid(): void
    {
        $this->response = [200, ['orderId' => static::ORDER_ID, 'orderStatus' => 'Confirmed'], []];

        $payment = $this->gateway()->lookup(static::ATTEMPT, static::ORDER_ID, null);

        $this->assertSame(-1, $payment->amount_minor);
        $this->assertSame('', $payment->attempt);
    }

    public function test_lookup_refuses_an_answer_for_another_order(): void
    {
        $this->response = [200, ['orderId' => 'O-2', 'orderStatus' => 'Confirmed'], []];

        $this->expectException(ZipRejectedException::class);

        $this->gateway()->lookup(static::ATTEMPT, static::ORDER_ID, $this->signal());
    }

    public function test_lookup_needs_an_order_id(): void
    {
        $this->expectException(ZipRejectedException::class);

        $this->gateway()->lookup(static::ATTEMPT, '', $this->signal());
        $this->assertSame([], $this->http_calls);
    }

    public function test_lookup_with_no_clear_answer_is_an_unknown_result(): void
    {
        $this->response = [503, null, []];

        $this->expectException(ZipUnknownResultException::class);

        $this->gateway()->lookup(static::ATTEMPT, static::ORDER_ID, $this->signal());
    }

    public function test_there_is_no_separate_charge_step(): void
    {
        $payment = new ZipPayment(ZipPayment::STATE_PAID, static::ATTEMPT, static::ORDER_ID, static::ORDER_ID, 12345, 'USD');

        $this->assertSame($payment, $this->gateway()->complete($payment, static::ATTEMPT));
        $this->assertSame([], $this->http_calls);
    }

    // The gateway: refund.

    public function test_a_refund_that_zip_accepts_returns_the_refund_reference_as_its_id(): void
    {
        $this->response = [200, ['Success' => true, 'Operation' => 'RefundOrder'], []];
        $order = $this->make_order(['payment_transaction_id' => static::ORDER_ID]);
        $refund = new Refund();
        $refund->invoiced_amount = 2000;

        $result = $this->gateway()->refund($order, $refund, '7-0-2000-2026122107', 'ignored-key');

        $this->assertSame('7-0-2000-2026122107', $result->id);
        $this->assertSame(static::SANDBOX . '/orders/O-1/refund?sync=true', $this->http_calls[0]['url']);
        $this->assertSame(20, json_decode($this->http_calls[0]['body'], true)['amount']);
        $this->assertSame(static::HOOK, json_decode($this->http_calls[0]['body'], true)['callbackUrl']);
    }

    public function test_a_refund_that_zip_refuses_keeps_the_zip_message(): void
    {
        $this->response = [200, ['Success' => false, 'Message' => 'Amount to be refunded ($1.0) is greater than $0.0 available for refund.'], []];
        $refund = new Refund();
        $refund->invoiced_amount = 100;

        $this->expectException(ZipRejectedException::class);
        $this->expectExceptionMessage('greater than $0.0 available for refund');

        $this->gateway()->refund($this->make_order(['payment_transaction_id' => static::ORDER_ID]), $refund, 'r', 'k');
    }

    public function test_a_refund_answer_without_success_true_is_not_accepted(): void
    {
        $this->response = [200, ['message' => 'ok'], []];
        $refund = new Refund();
        $refund->invoiced_amount = 100;

        $this->expectException(ZipRejectedException::class);

        $this->gateway()->refund($this->make_order(['payment_transaction_id' => static::ORDER_ID]), $refund, 'r', 'k');
    }

    // Helpers.

    protected function client(): ZipUsClient
    {
        return new ZipUsClient(static::SECRET, true);
    }

    protected function gateway(): ZipUsGateway
    {
        return new ZipUsGateway($this->client(), static::MERCHANT, static::SECRET, static::HOOK);
    }

    protected function urls(): ZipUrls
    {
        return new ZipUrls(static::HOOK, static::HOOK . '?zip_return=cancel&zip_attempt=' . static::ATTEMPT, static::HOOK);
    }

    protected function signal(): ZipSignal
    {
        return new ZipSignal(static::ORDER_ID, 'approved', static::ATTEMPT, 12345, 'USD');
    }

    protected function signed_return(string $signature): string
    {
        return 'timestamp=04%2F27%2F2020%2023%3A27%3A22&merchantId=M1&orderId=O-1&currency=USD&amount=123.45&merchantReference=7-a1b2c3d4e5f6&test=False&success=True&X-QP-Signature=' . rawurlencode($signature);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    protected function make_order(array $overrides = []): Order
    {
        $order = new Order();
        $values = array_merge([
            'id' => 7,
            'order_number' => '1007',
            'currency_code' => 'USD',
            'invoiced_total' => 12345,
            'billing_first_name' => 'Olivia',
            'billing_last_name' => 'Nguyen',
            'billing_email' => 'olivia@example.com',
            'billing_phone' => '+1 212 555 1234',
            'billing_address_line1' => '1 Bill St',
            'billing_city' => 'New York',
            'billing_state' => 'NY',
            'billing_postal_code' => '10001',
            'billing_country' => 'US',
            'shipping_address_line1' => '9 Ship Rd',
            'shipping_address_line2' => 'Unit 2',
            'shipping_city' => 'Boston',
            'shipping_state' => 'MA',
            'shipping_postal_code' => '02110',
            'shipping_country' => 'US',
        ], $overrides);

        foreach ($values as $name => $value) {
            $order->{$name} = $value;
        }

        return $order;
    }
}
