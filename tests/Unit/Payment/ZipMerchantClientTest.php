<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\ZipMerchantClient;
use Kirki\Ecommerce\Payments\ZipMerchantGateway;
use Kirki\Ecommerce\Payments\ZipMerchantPayload;
use Kirki\Ecommerce\Payments\ZipPayment;
use Kirki\Ecommerce\Payments\ZipRejectedException;
use Kirki\Ecommerce\Payments\ZipUnknownResultException;
use Kirki\Ecommerce\Payments\ZipUrls;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['ZipConstant', 'ZipRejectedException', 'ZipUnknownResultException', 'ZipStart', 'ZipSignal', 'ZipUrls', 'ZipPayment', 'ZipRefundResult', 'ZipGateway', 'ZipOrderFields', 'ZipMerchantClient', 'ZipMerchantPayload', 'ZipMerchantGateway'] as $zip_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-zip/src/' . $zip_class . '.php';
}

/**
 * Tests the Zip Merchant API client, the request builder and the gateway. The answers in these tests
 * are the shapes that the Zip sandbox returned on 2026-12-21.
 */
class ZipMerchantClientTest extends TestCase
{
    const KEY = 'zip-secret<a*key';
    const SANDBOX = 'https://sand.merchant-api.com/merchant';
    const LIVE = 'https://merchant-api.com/merchant';
    const CHECKOUT_ID = 'au-co_2epOoDTtnQybbOciXquwiT';
    const ATTEMPT = '7-a1b2c3d4e5f6';
    const RETURN_URL = 'https://shop.test/wp-json/kirki/payment/webhook/zip';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var array{0: int, 1: mixed} */
    public $response = [200, []];

    /** @var array<int, array{0: string, 1: string}> */
    public $logs = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->bind_money_dependencies('AUD');

        $test = $this;
        $http = new class($test) {
            protected $test;
            protected $headers = [];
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
                return $this->test->answer('GET', $url, $this->headers, $this->timeout, '');
            }

            public function post(string $url, $data = [])
            {
                return $this->test->answer('POST', $url, $this->headers, $this->timeout, (string) $this->body);
            }
        };

        $log = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function __call($level, $arguments)
            {
                $this->test->logs[] = [$level, $arguments[0]];
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => new $http($test));
        $container->bind('log', fn() => $log);
        $container->bind('money', fn() => new MoneyManager());
        $this->set_container_instance($container);
    }

    public function answer(string $method, string $url, array $headers, $timeout, string $body)
    {
        $this->http_calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'timeout' => $timeout, 'body' => $body];
        [$status, $json] = $this->response;

        if ($status === 0) {
            throw new Exception('cURL error 28: Operation timed out for ' . static::SANDBOX . ' with ' . static::KEY);
        }

        return new class($status, $json) {
            protected $status;
            protected $json;

            public function __construct($status, $json)
            {
                $this->status = $status;
                $this->json = $json;
            }

            public function status()
            {
                return $this->status;
            }

            public function json($key = null, $default = null)
            {
                return $this->json;
            }
        };
    }

    // Requests.

    /**
     * @dataProvider client_calls
     */
    public function test_each_call_has_its_method_url_and_headers(callable $call, string $method, string $path, ?string $body, ?string $key): void
    {
        $this->response = [200, ['id' => 'x']];

        $call(new ZipMerchantClient(static::KEY, true));

        $request = $this->http_calls[0];
        $this->assertSame($method, $request['method']);
        $this->assertSame(static::SANDBOX . $path, $request['url']);
        $this->assertSame('Bearer ' . static::KEY, $request['headers']['Authorization']);
        $this->assertSame('2021-08-25', $request['headers']['Zip-Version']);
        $this->assertSame('Kirki Zip/1.0.0', $request['headers']['User-Agent']);
        $this->assertSame(30, $request['timeout']);
        $this->assertSame($key, $request['headers']['Idempotency-Key'] ?? null);

        if ($body !== null) {
            $this->assertSame($body, $request['body']);
            $this->assertSame('application/json', $request['headers']['content-type']);
        }
    }

    public function client_calls(): array
    {
        return [
            'create checkout' => [fn($c) => $c->create_checkout(['a' => 1]), 'POST', '/checkouts', '{"a":1}', null],
            'get checkout' => [fn($c) => $c->get_checkout('au-co_x'), 'GET', '/checkouts/au-co_x', null, null],
            'create charge' => [fn($c) => $c->create_charge(['a' => 1], 'k1'), 'POST', '/charges', '{"a":1}', 'k1'],
            'create refund' => [fn($c) => $c->create_refund(['a' => 1], 'k2'), 'POST', '/refunds', '{"a":1}', 'k2'],
        ];
    }

    public function test_live_mode_uses_the_live_host(): void
    {
        $this->response = [200, ['id' => 'x']];

        (new ZipMerchantClient(static::KEY, false))->get_checkout('au-co_x');

        $this->assertSame(static::LIVE . '/checkouts/au-co_x', $this->http_calls[0]['url']);
    }

    public function test_a_checkout_id_is_url_encoded_in_the_path(): void
    {
        $this->response = [200, ['id' => 'x']];

        (new ZipMerchantClient(static::KEY, true))->get_checkout('au-co_x/../y');

        $this->assertSame(static::SANDBOX . '/checkouts/au-co_x%2F..%2Fy', $this->http_calls[0]['url']);
    }

    // Answers.

    /**
     * @dataProvider success_statuses
     */
    public function test_a_2xx_json_object_is_a_success(int $status): void
    {
        $this->response = [$status, ['id' => 'au-co_1']];

        $this->assertSame(['id' => 'au-co_1'], (new ZipMerchantClient(static::KEY, true))->create_checkout([]));
    }

    public function success_statuses(): array
    {
        return ['200' => [200], '201' => [201]];
    }

    public function test_a_validation_error_names_the_fields_and_skips_the_generic_line(): void
    {
        $this->response = [400, ['error' => [
            'code' => 'request_invalid',
            'message' => 'There are errors with the request, please see error items for more detail',
            'details' => [
                ['name' => null, 'message' => 'There are multiple errors with the request, please see error items for more detail', 'code' => 'request_invalid'],
                ['name' => 'Shopper.FirstName', 'message' => "'First Name' must be between 0 and 50 characters. You entered 60 characters.", 'code' => 'invalid_shopper_first_name'],
            ],
        ]]];

        $this->assert_rejected("'First Name' must be between 0 and 50 characters. You entered 60 characters.");
    }

    public function test_an_error_without_details_uses_the_error_message(): void
    {
        $this->response = [400, ['error' => ['code' => 'checkout_not_approved', 'message' => 'Cannot charge checkout co_1 which status is not approved.', 'details' => []]]];

        $this->assert_rejected('Cannot charge checkout co_1 which status is not approved.');
    }

    public function test_a_not_found_answer_is_a_refusal(): void
    {
        $this->response = [404, ['error' => ['code' => 'checkout_not_found', 'message' => 'Checkout not found', 'details' => [['name' => null, 'message' => 'Checkout not found', 'code' => 'checkout_not_found']]]]];

        $this->assert_rejected('Checkout not found');
    }

    /**
     * @dataProvider key_hint_statuses
     */
    public function test_a_wrong_key_adds_a_hint_about_the_key_and_the_sandbox_switch(int $status): void
    {
        $this->response = [$status, ['message' => $status === 401 ? 'Unauthorized' : 'Forbidden']];

        $this->assert_rejected($status === 401 ? 'Unauthorized. Check the API key and the sandbox switch.' : 'Forbidden. Check the API key and the sandbox switch.');
    }

    public function key_hint_statuses(): array
    {
        return ['401 (no key)' => [401], '403 (wrong key or wrong host)' => [403]];
    }

    public function test_an_empty_refusal_has_a_default_message(): void
    {
        $this->response = [402, []];

        $this->assert_rejected('Zip refused the request.');
    }

    /**
     * @dataProvider unclear_answers
     */
    public function test_an_unclear_answer_is_an_unknown_result(int $status, $body): void
    {
        $this->response = [$status, $body];

        $this->expectException(ZipUnknownResultException::class);

        (new ZipMerchantClient(static::KEY, true))->create_charge([], 'k');
    }

    public function unclear_answers(): array
    {
        return [
            'server error' => [500, ['message' => 'oops']],
            'bad gateway' => [502, ['message' => 'oops']],
            'plain text 500' => [500, null],
            'rate limited' => [429, ['message' => 'slow down']],
            'conflict' => [409, ['error' => ['code' => 'conflict']]],
            'html block page' => [403, null],
            'non-JSON success' => [200, null],
            'connection error' => [0, null],
        ];
    }

    public function test_no_message_or_log_holds_the_key_or_a_url(): void
    {
        foreach ([[400, ['error' => ['message' => 'Bad request']]], [500, null], [0, null]] as $response) {
            $this->response = $response;

            try {
                (new ZipMerchantClient(static::KEY, true))->create_checkout([]);
                $this->fail('An exception was expected.');
            } catch (Exception $e) {
                $this->assertStringNotContainsString(static::KEY, $e->getMessage());
                $this->assertStringNotContainsString('merchant-api.com', $e->getMessage());
            }
        }

        $this->assertSame([], $this->logs);
    }

    // The payload.

    public function test_checkout_payload_with_billing_and_shipping(): void
    {
        $payload = (new ZipMerchantPayload($this->make_order()))->build_checkout(static::ATTEMPT, static::RETURN_URL);

        $this->assertSame([
            'shopper' => [
                'first_name' => 'Olivia',
                'last_name' => 'Nguyen',
                'email' => 'olivia@example.com',
                'phone' => '61412345678',
                'billing_address' => ['line1' => '1 Bill St', 'city' => 'Sydney', 'state' => 'NSW', 'postal_code' => '2000', 'country' => 'AU'],
            ],
            'order' => [
                'reference' => static::ATTEMPT,
                'amount' => 123.45,
                'currency' => 'AUD',
                'shipping' => ['pickup' => false, 'address' => ['line1' => '9 Ship Rd', 'line2' => 'Unit 2', 'city' => 'Melbourne', 'state' => 'VIC', 'postal_code' => '3000', 'country' => 'AU']],
                'items' => [['name' => 'Order #1007', 'amount' => 123.45, 'quantity' => 1, 'type' => 'sku', 'reference' => '1007']],
            ],
            'config' => ['redirect_uri' => static::RETURN_URL, 'expires_in' => 24],
        ], $payload);
    }

    public function test_the_item_amount_equals_the_order_amount(): void
    {
        $payload = (new ZipMerchantPayload($this->make_order(['invoiced_total' => 5000])))->build_checkout(static::ATTEMPT, static::RETURN_URL);

        $this->assertSame(50.0, $payload['order']['amount']);
        $this->assertSame($payload['order']['amount'], $payload['order']['items'][0]['amount']);
    }

    public function test_an_order_without_a_shipping_address_is_a_pickup(): void
    {
        $order = $this->make_order();

        foreach (['line1', 'line2', 'city', 'state', 'postal_code', 'country'] as $part) {
            $order->{'shipping_' . ($part === 'line1' ? 'address_line1' : ($part === 'line2' ? 'address_line2' : $part))} = null;
        }

        $payload = (new ZipMerchantPayload($order))->build_checkout(static::ATTEMPT, static::RETURN_URL);

        $this->assertSame(['pickup' => true], $payload['order']['shipping']);
    }

    public function test_billing_falls_back_to_shipping_then_the_customer(): void
    {
        $order = $this->make_order([
            'billing_first_name' => '',
            'billing_last_name' => null,
            'billing_email' => '',
            'billing_phone' => '',
            'billing_address_line1' => '',
            'shipping_first_name' => 'Ship',
            'shipping_last_name' => '',
            'customer_last_name' => 'Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '+61 (2) 9999-0000',
        ]);

        $shopper = (new ZipMerchantPayload($order))->build_checkout(static::ATTEMPT, static::RETURN_URL)['shopper'];

        $this->assertSame('Ship', $shopper['first_name']);
        $this->assertSame('Customer', $shopper['last_name']);
        $this->assertSame('customer@example.com', $shopper['email']);
        $this->assertSame('61299990000', $shopper['phone']);
        $this->assertSame('9 Ship Rd', $shopper['billing_address']['line1']);
    }

    public function test_text_values_are_cut_to_the_limits_that_zip_enforces(): void
    {
        $long = str_repeat('é', 300);
        $order = $this->make_order([
            'billing_first_name' => $long,
            'billing_last_name' => $long,
            'billing_address_line1' => $long,
            'billing_city' => $long,
            'billing_state' => $long,
            'billing_postal_code' => $long,
        ]);

        $shopper = (new ZipMerchantPayload($order))->build_checkout(static::ATTEMPT, static::RETURN_URL)['shopper'];

        $this->assertSame(50, mb_strlen($shopper['first_name']));
        $this->assertSame(50, mb_strlen($shopper['last_name']));
        $this->assertSame(200, mb_strlen($shopper['billing_address']['line1']));
        $this->assertSame(50, mb_strlen($shopper['billing_address']['city']));
        $this->assertSame(50, mb_strlen($shopper['billing_address']['state']));
        $this->assertSame(15, mb_strlen($shopper['billing_address']['postal_code']));
    }

    public function test_an_address_without_a_two_letter_country_is_left_out(): void
    {
        $order = $this->make_order(['billing_country' => 'Australia', 'shipping_country' => '']);

        $payload = (new ZipMerchantPayload($order))->build_checkout(static::ATTEMPT, static::RETURN_URL);

        $this->assertArrayNotHasKey('billing_address', $payload['shopper']);
        $this->assertSame(['pickup' => true], $payload['order']['shipping']);
    }

    public function test_a_lower_case_country_code_is_sent_in_upper_case(): void
    {
        $payload = (new ZipMerchantPayload($this->make_order(['billing_country' => 'au'])))->build_checkout(static::ATTEMPT, static::RETURN_URL);

        $this->assertSame('AU', $payload['shopper']['billing_address']['country']);
    }

    public function test_empty_optional_fields_are_not_sent(): void
    {
        $order = $this->make_order(['billing_phone' => '', 'customer_phone' => '', 'shipping_phone' => '', 'billing_state' => '', 'billing_postal_code' => '']);

        $shopper = (new ZipMerchantPayload($order))->build_checkout(static::ATTEMPT, static::RETURN_URL)['shopper'];

        $this->assertArrayNotHasKey('phone', $shopper);
        $this->assertArrayNotHasKey('state', $shopper['billing_address']);
        $this->assertArrayNotHasKey('postal_code', $shopper['billing_address']);
    }

    public function test_charge_and_refund_payloads(): void
    {
        $this->assertSame(
            ['authority' => ['type' => 'checkout_id', 'value' => static::CHECKOUT_ID], 'reference' => static::ATTEMPT, 'amount' => 123.45, 'currency' => 'AUD', 'capture' => true],
            ZipMerchantPayload::build_charge(static::CHECKOUT_ID, static::ATTEMPT, 12345, 'aud')
        );
        $this->assertSame(
            ['charge_id' => 'au-ch_1', 'reference' => 'r-1', 'reason' => 'Damaged', 'amount' => 20.0],
            ZipMerchantPayload::build_refund('au-ch_1', 'r-1', 'Damaged', 2000, 'AUD')
        );
        $this->assertSame('Refund by merchant', ZipMerchantPayload::build_refund('c', 'r', '  ', 100, 'AUD')['reason']);
        $this->assertSame(255, mb_strlen(ZipMerchantPayload::build_refund('c', 'r', str_repeat('x', 400), 100, 'AUD')['reason']));
    }

    // The gateway.

    public function test_start_returns_the_zip_page_and_the_checkout_id(): void
    {
        $this->response = [201, $this->checkout()];

        $start = $this->gateway()->start($this->make_order(), static::ATTEMPT, $this->urls());

        $this->assertSame('https://sandbox.zip.co/checkout?co=co_2epOoDTtnQybbOciXquwiT&m=test-public-key', $start->url);
        $this->assertSame(static::CHECKOUT_ID, $start->handle);
        $this->assertSame('POST', $this->http_calls[0]['method']);
        $this->assertSame(static::SANDBOX . '/checkouts', $this->http_calls[0]['url']);
    }

    public function test_a_server_error_on_a_checkout_create_names_the_currency(): void
    {
        $this->response = [500, null];

        try {
            $this->gateway()->start($this->make_order(['currency_code' => 'NZD']), static::ATTEMPT, $this->urls());
            $this->fail('An exception was expected.');
        } catch (ZipRejectedException $e) {
            $this->assertStringContainsString('set up for NZD', $e->getMessage());
        }
    }

    public function test_a_refused_checkout_keeps_the_zip_message(): void
    {
        $this->response = [400, ['error' => ['message' => 'x', 'details' => [['message' => 'Billing country not supported', 'code' => 'x']]]]];

        $this->expectException(ZipRejectedException::class);
        $this->expectExceptionMessage('Billing country not supported');

        $this->gateway()->start($this->make_order(), static::ATTEMPT, $this->urls());
    }

    /**
     * @dataProvider bad_checkout_answers
     */
    public function test_start_refuses_an_answer_without_a_checkout_id_or_an_https_page(array $overrides): void
    {
        $this->response = [201, array_merge($this->checkout(), $overrides)];

        $this->expectException(ZipRejectedException::class);

        $this->gateway()->start($this->make_order(), static::ATTEMPT, $this->urls());
    }

    public function bad_checkout_answers(): array
    {
        return [
            'no id' => [['id' => '']],
            'odd id' => [['id' => 'not a checkout']],
            'no page' => [['uri' => '']],
            'http page' => [['uri' => 'http://sandbox.zip.co/checkout?co=co_1']],
        ];
    }

    public function test_read_return_takes_the_checkout_id_and_the_result(): void
    {
        $signal = $this->gateway()->read_return(['result' => 'Declined', 'checkoutId' => 'co_2epOoDTtnQybbOciXquwiT'], '');

        $this->assertSame('co_2epOoDTtnQybbOciXquwiT', $signal->handle);
        $this->assertSame('declined', $signal->result);
        $this->assertTrue($signal->is_negative());
    }

    public function test_this_api_polls_and_has_no_notification(): void
    {
        $this->assertTrue($this->gateway()->polls());
        $this->assertNull($this->gateway()->read_notification('{"a":1}', 'sig'));
    }

    public function test_read_return_drops_an_odd_checkout_id(): void
    {
        $signal = $this->gateway()->read_return(['result' => 'approved', 'checkoutId' => '<script>x</script>'], '');

        $this->assertSame('', $signal->handle);
        $this->assertFalse($signal->is_negative());
    }

    /**
     * @dataProvider checkout_states
     */
    public function test_lookup_maps_each_checkout_state(string $state, string $expected): void
    {
        $this->response = [200, $this->checkout(['state' => $state])];

        $payment = $this->gateway()->lookup(static::ATTEMPT, static::CHECKOUT_ID, null);

        $this->assertSame($expected, $payment->state);
        $this->assertSame(static::ATTEMPT, $payment->attempt);
        $this->assertSame(12345, $payment->amount_minor);
        $this->assertSame('AUD', $payment->currency);
        $this->assertSame('', $payment->transaction_id);
        $this->assertSame('GET', $this->http_calls[0]['method']);
    }

    public function checkout_states(): array
    {
        return [
            'created' => ['created', ZipPayment::STATE_PENDING],
            'approved' => ['approved', ZipPayment::STATE_APPROVED],
            'completed' => ['completed', ZipPayment::STATE_APPROVED],
            'authorised' => ['authorised', ZipPayment::STATE_PENDING],
            'expired' => ['expired', ZipPayment::STATE_EXPIRED],
            'upper case' => ['APPROVED', ZipPayment::STATE_APPROVED],
        ];
    }

    public function test_an_unknown_checkout_state_is_pending_and_logged(): void
    {
        $this->response = [200, $this->checkout(['state' => 'weird'])];

        $payment = $this->gateway()->lookup(static::ATTEMPT, static::CHECKOUT_ID, null);

        $this->assertSame(ZipPayment::STATE_PENDING, $payment->state);
        $this->assertSame('warning', $this->logs[0][0]);
    }

    public function test_lookup_reports_the_reference_that_zip_holds(): void
    {
        $this->response = [200, $this->checkout(['order' => ['reference' => '8-ffffffffffff']])];

        $this->assertSame('8-ffffffffffff', $this->gateway()->lookup(static::ATTEMPT, static::CHECKOUT_ID, null)->attempt);
    }

    public function test_lookup_gives_minus_one_for_a_missing_amount_so_the_order_is_held(): void
    {
        $this->response = [200, $this->checkout(['order' => ['amount' => null]])];

        $this->assertSame(-1, $this->gateway()->lookup(static::ATTEMPT, static::CHECKOUT_ID, null)->amount_minor);
    }

    public function test_a_float_amount_is_converted_without_rounding_errors(): void
    {
        $this->response = [200, $this->checkout(['order' => ['amount' => 50.01]])];

        $this->assertSame(5001, $this->gateway()->lookup(static::ATTEMPT, static::CHECKOUT_ID, null)->amount_minor);
    }

    public function test_complete_charges_with_the_idempotency_key_of_the_attempt(): void
    {
        $this->response = [201, ['id' => 'au-ch_9', 'state' => 'captured', 'amount' => 123.45, 'captured_amount' => 123.45, 'receipt_number' => 'R-1', 'currency' => 'AUD']];

        $paid = $this->gateway()->complete($this->approved_payment(), static::ATTEMPT);

        $call = $this->http_calls[0];
        $this->assertSame(static::SANDBOX . '/charges', $call['url']);
        $this->assertSame('kirki-zip-' . static::ATTEMPT, $call['headers']['Idempotency-Key']);
        $this->assertEquals(['authority' => ['type' => 'checkout_id', 'value' => static::CHECKOUT_ID], 'reference' => static::ATTEMPT, 'amount' => 123.45, 'currency' => 'AUD', 'capture' => true], json_decode($call['body'], true));
        $this->assertSame(ZipPayment::STATE_PAID, $paid->state);
        $this->assertSame('au-ch_9', $paid->transaction_id);
        $this->assertSame(12345, $paid->amount_minor);
        $this->assertSame(['checkout_id' => static::CHECKOUT_ID, 'state' => 'captured', 'charge_id' => 'au-ch_9', 'receipt_number' => 'R-1'], $paid->fields);
    }

    /**
     * @dataProvider uncaptured_charge_states
     */
    public function test_a_charge_that_is_not_captured_is_not_paid(string $state): void
    {
        $this->response = [201, ['id' => 'au-ch_9', 'state' => $state, 'amount' => 123.45]];

        $payment = $this->gateway()->complete($this->approved_payment(), static::ATTEMPT);

        $this->assertSame(ZipPayment::STATE_PENDING, $payment->state);
        $this->assertSame('', $payment->transaction_id);
    }

    public function uncaptured_charge_states(): array
    {
        return ['authorised' => ['authorised'], 'approved' => ['approved'], 'empty' => ['']];
    }

    public function test_a_captured_charge_without_an_id_is_not_paid(): void
    {
        $this->response = [201, ['state' => 'captured', 'amount' => 123.45]];

        $this->assertSame(ZipPayment::STATE_PENDING, $this->gateway()->complete($this->approved_payment(), static::ATTEMPT)->state);
    }

    public function test_the_captured_amount_wins_over_the_charge_amount(): void
    {
        $this->response = [201, ['id' => 'au-ch_9', 'state' => 'captured', 'amount' => 123.45, 'captured_amount' => 100.0]];

        $this->assertSame(10000, $this->gateway()->complete($this->approved_payment(), static::ATTEMPT)->amount_minor);
    }

    public function test_a_refused_charge_throws(): void
    {
        $this->response = [400, ['error' => ['code' => 'checkout_not_approved', 'message' => 'Cannot charge checkout which status is not approved.', 'details' => []]]];

        $this->expectException(ZipRejectedException::class);

        $this->gateway()->complete($this->approved_payment(), static::ATTEMPT);
    }

    public function test_an_unclear_charge_is_an_unknown_result(): void
    {
        $this->response = [504, null];

        $this->expectException(ZipUnknownResultException::class);

        $this->gateway()->complete($this->approved_payment(), static::ATTEMPT);
    }

    public function test_refund_sends_the_charge_id_and_returns_the_refund_id(): void
    {
        $this->response = [201, ['id' => 'au-rf_1', 'charge_id' => 'au-ch_9']];
        $order = $this->make_order(['payment_transaction_id' => 'au-ch_9']);
        $refund = new Refund();
        $refund->invoiced_amount = 2000;
        $refund->reason = 'Damaged';

        $result = $this->gateway()->refund($order, $refund, '7-0-2000-2026122107', 'kirki-zip-abc');

        $call = $this->http_calls[0];
        $this->assertSame('au-rf_1', $result->id);
        $this->assertSame(static::SANDBOX . '/refunds', $call['url']);
        $this->assertSame('kirki-zip-abc', $call['headers']['Idempotency-Key']);
        // JSON has one number type, so 20.0 and 20 are the same value.
        $this->assertEquals(['charge_id' => 'au-ch_9', 'reference' => '7-0-2000-2026122107', 'reason' => 'Damaged', 'amount' => 20.0], json_decode($call['body'], true));
    }

    public function test_a_refund_answer_without_an_id_is_an_unknown_result(): void
    {
        $this->response = [200, ['charge_id' => 'au-ch_9']];
        $refund = new Refund();
        $refund->invoiced_amount = 2000;

        $this->expectException(ZipUnknownResultException::class);

        $this->gateway()->refund($this->make_order(['payment_transaction_id' => 'au-ch_9']), $refund, 'r', 'k');
    }

    // Helpers.

    protected function assert_rejected(string $message): void
    {
        try {
            (new ZipMerchantClient(static::KEY, true))->create_charge([], 'k');
            $this->fail('A refusal was expected.');
        } catch (ZipRejectedException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            $this->assertStringNotContainsString(static::KEY, $e->getMessage());
        }
    }

    protected function urls(): ZipUrls
    {
        return new ZipUrls(static::RETURN_URL, static::RETURN_URL . '?zip_return=cancel', static::RETURN_URL);
    }

    protected function gateway(): ZipMerchantGateway
    {
        return new ZipMerchantGateway(new ZipMerchantClient(static::KEY, true));
    }

    protected function approved_payment(): ZipPayment
    {
        return new ZipPayment(ZipPayment::STATE_APPROVED, static::ATTEMPT, static::CHECKOUT_ID, '', 12345, 'AUD', ['checkout_id' => static::CHECKOUT_ID, 'state' => 'approved']);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function checkout(array $overrides = []): array
    {
        return array_replace_recursive([
            'id' => static::CHECKOUT_ID,
            'uri' => 'https://sandbox.zip.co/checkout?co=co_2epOoDTtnQybbOciXquwiT&m=test-public-key',
            'type' => 'standard',
            'state' => 'created',
            'order' => ['reference' => static::ATTEMPT, 'amount' => 123.45, 'currency' => 'AUD'],
            'config' => ['redirect_uri' => static::RETURN_URL, 'capture' => true, 'channel' => 'online', 'mode' => 'none', 'expires_in' => 24],
        ], $overrides);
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
            'currency_code' => 'AUD',
            'invoiced_total' => 12345,
            'billing_first_name' => 'Olivia',
            'billing_last_name' => 'Nguyen',
            'billing_email' => 'olivia@example.com',
            'billing_phone' => '+61 412 345 678',
            'billing_address_line1' => '1 Bill St',
            'billing_city' => 'Sydney',
            'billing_state' => 'NSW',
            'billing_postal_code' => '2000',
            'billing_country' => 'AU',
            'shipping_address_line1' => '9 Ship Rd',
            'shipping_address_line2' => 'Unit 2',
            'shipping_city' => 'Melbourne',
            'shipping_state' => 'VIC',
            'shipping_postal_code' => '3000',
            'shipping_country' => 'AU',
        ], $overrides);

        foreach ($values as $name => $value) {
            $order->{$name} = $value;
        }

        return $order;
    }
}
