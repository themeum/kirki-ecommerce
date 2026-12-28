<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\FlutterwaveClient;
use Kirki\Ecommerce\Payments\FlutterwaveRejectedException;
use Kirki\Ecommerce\Payments\FlutterwaveUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['FlutterwaveConstant', 'FlutterwaveRejectedException', 'FlutterwaveUnknownResultException', 'FlutterwaveClient'] as $flutterwave_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-flutterwave/src/' . $flutterwave_class . '.php';
}

class FlutterwaveClientTest extends TestCase
{
    const KEY = 'FLWSECK_TEST-<a&b>secret';
    const HOST = 'https://api.flutterwave.com/v3';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var array{0: int, 1: mixed} */
    public $response = [200, ['status' => 'success', 'data' => ['id' => 1]]];

    protected function setUp(): void
    {
        parent::setUp();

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

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => new $http($test));
        $this->set_container_instance($container);
    }

    public function answer(string $method, string $url, array $headers, $timeout, string $body)
    {
        $this->http_calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'timeout' => $timeout, 'body' => $body];
        [$status, $json] = $this->response;

        if ($status === 0) {
            throw new Exception('cURL error 28: Operation timed out with Bearer ' . static::KEY);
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

    /**
     * @dataProvider client_calls
     */
    public function test_each_call_has_its_method_url_headers_and_body(callable $call, string $method, string $path, string $body): void
    {
        $this->assertSame(['id' => 1], $call(new FlutterwaveClient(static::KEY)));

        $this->assertCount(1, $this->http_calls);
        $request = $this->http_calls[0];
        $this->assertSame($method, $request['method']);
        $this->assertSame(static::HOST . $path, $request['url']);
        $this->assertSame($body, $request['body']);
        $this->assertSame(30, $request['timeout']);
        $this->assertSame('Bearer ' . static::KEY, $request['headers']['Authorization']);
        $this->assertSame('Kirki Flutterwave/1.0.0', $request['headers']['User-Agent']);
    }

    public function client_calls(): array
    {
        return [
            'create payment' => [fn($client) => $client->create_payment(['tx_ref' => 'a']), 'POST', '/payments', '{"tx_ref":"a"}'],
            'verify by id' => [fn($client) => $client->verify_transaction('123'), 'GET', '/transactions/123/verify', ''],
            'verify by reference' => [fn($client) => $client->verify_by_reference('7-ab'), 'GET', '/transactions/verify_by_reference?tx_ref=7-ab', ''],
            'refund' => [fn($client) => $client->refund_transaction('123', '5.00'), 'POST', '/transactions/123/refund', '{"amount":"5.00"}'],
        ];
    }

    /**
     * @dataProvider refusals
     */
    public function test_a_client_error_is_a_refusal(int $status, $body, string $message): void
    {
        $this->response = [$status, $body];

        $this->expectException(FlutterwaveRejectedException::class);
        $this->expectExceptionMessage($message);

        (new FlutterwaveClient(static::KEY))->verify_transaction('123');
    }

    public function refusals(): array
    {
        return [
            'message' => [400, ['status' => 'error', 'message' => 'No transaction was found'], 'No transaction was found'],
            'no message' => [404, [], 'Flutterwave refused the request.'],
            'bad key' => [401, ['status' => 'error', 'message' => 'Invalid key'], 'Invalid key Check the secret key.'],
        ];
    }

    /**
     * @dataProvider unclear_results
     */
    public function test_an_unclear_answer_is_an_unknown_result_without_the_key(int $status, $body): void
    {
        $this->response = [$status, $body];

        try {
            (new FlutterwaveClient(static::KEY))->refund_transaction('123', '5.00');
            $this->fail('No exception.');
        } catch (FlutterwaveUnknownResultException $e) {
            $this->assertStringNotContainsString(static::KEY, $e->getMessage());
            $this->assertNull($e->getPrevious());
        }
    }

    public function unclear_results(): array
    {
        return [
            'timeout' => [0, null],
            'request timeout' => [408, ['status' => 'error']],
            'rate limit' => [429, ['status' => 'error']],
            'server error' => [500, ['status' => 'error']],
            'not JSON' => [200, null],
            'success without success status' => [200, ['status' => 'error', 'data' => []]],
            'success without data' => [200, ['status' => 'success', 'data' => null]],
        ];
    }
}
