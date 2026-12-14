<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\RevolutClient;
use Kirki\Ecommerce\Payments\RevolutRejectedException;
use Kirki\Ecommerce\Payments\RevolutUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['RevolutConstant', 'RevolutRejectedException', 'RevolutUnknownResultException', 'RevolutClient'] as $revolut_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-revolut/src/' . $revolut_class . '.php';
}

class RevolutClientTest extends TestCase
{
    const KEY = 'sk_<a&b>secret';
    const SANDBOX = 'https://sandbox-merchant.revolut.com';
    const LIVE = 'https://merchant.revolut.com';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var array{0: int, 1: mixed} */
    public $response = [200, []];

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

            public function delete(string $url, $data = [])
            {
                return $this->test->answer('DELETE', $url, $this->headers, $this->timeout, '');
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
            throw new Exception('cURL error 28: Operation timed out for https://merchant.revolut.com/api/orders with Bearer ' . static::KEY);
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
    public function test_each_call_has_its_method_url_and_body(callable $call, string $method, string $path, ?string $body, ?string $key): void
    {
        foreach ([true => static::SANDBOX, false => static::LIVE] as $sandbox => $host) {
            $this->http_calls = [];
            $this->response = [200, ['id' => 'o1']];

            $call(new RevolutClient(static::KEY, (bool) $sandbox));

            $request = $this->http_calls[0];
            $this->assertCount(1, $this->http_calls);
            $this->assertSame($method, $request['method']);
            $this->assertSame($host . $path, $request['url']);
            $this->assertSame(30, $request['timeout']);
            $this->assertSame($key, $request['headers']['Idempotency-Key'] ?? null);

            if ($body !== null) {
                $this->assertSame($body, $request['body']);
                $this->assertSame('application/json', $request['headers']['content-type']);
            } else {
                $this->assertSame('', $request['body']);
                $this->assertArrayNotHasKey('content-type', $request['headers']);
            }
        }
    }

    public function client_calls(): array
    {
        return [
            'create order' => [fn($client) => $client->create_order(['amount' => 1050, 'currency' => 'EUR', 'redirect_url' => 'https://shop.test/x?a=1&b=2', 'name' => 'Zoë']), 'POST', '/api/orders', '{"amount":1050,"currency":"EUR","redirect_url":"https://shop.test/x?a=1&b=2","name":"Zoë"}', null],
            'create order empty payload' => [fn($client) => $client->create_order([]), 'POST', '/api/orders', '{}', null],
            'get order' => [fn($client) => $client->get_order('abc-123'), 'GET', '/api/orders/abc-123', null, null],
            'get order encodes the ID' => [fn($client) => $client->get_order('a/b c'), 'GET', '/api/orders/a%2Fb%20c', null, null],
            'create refund' => [fn($client) => $client->create_refund('abc-123', ['amount' => 500, 'currency' => 'EUR'], 'key-1'), 'POST', '/api/orders/abc-123/refund', '{"amount":500,"currency":"EUR"}', 'key-1'],
            'list webhooks' => [fn($client) => $client->list_webhooks(), 'GET', '/api/webhooks', null, null],
            'create webhook' => [fn($client) => $client->create_webhook('https://shop.test/hook', ['ORDER_COMPLETED', 'ORDER_FAILED']), 'POST', '/api/webhooks', '{"url":"https://shop.test/hook","events":["ORDER_COMPLETED","ORDER_FAILED"]}', null],
            'delete webhook' => [fn($client) => $client->delete_webhook('wh-1'), 'DELETE', '/api/webhooks/wh-1', null, null],
        ];
    }

    /**
     * @dataProvider client_calls
     */
    public function test_every_call_sends_the_auth_version_and_agent_headers(callable $call): void
    {
        $this->response = [200, ['id' => 'o1']];

        $call(new RevolutClient(static::KEY, true));

        $headers = $this->http_calls[0]['headers'];
        $this->assertSame('Bearer ' . static::KEY, $headers['Authorization']);
        $this->assertSame('2026-10-06', $headers['Revolut-Api-Version']);
        $this->assertSame('Kirki eCommerce Revolut/1.0.0', $headers['User-Agent']);
    }

    public function test_idempotency_key_is_sent_only_with_a_refund(): void
    {
        $this->response = [200, ['id' => 'o1']];
        $client = new RevolutClient(static::KEY, true);

        $client->create_order([]);
        $client->get_order('o1');
        $client->create_webhook('https://shop.test/hook', []);
        $client->create_refund('o1', [], 'refund-key');

        $this->assertArrayNotHasKey('Idempotency-Key', $this->http_calls[0]['headers']);
        $this->assertArrayNotHasKey('Idempotency-Key', $this->http_calls[1]['headers']);
        $this->assertArrayNotHasKey('Idempotency-Key', $this->http_calls[2]['headers']);
        $this->assertSame('refund-key', $this->http_calls[3]['headers']['Idempotency-Key']);
    }

    // Outcomes.

    /**
     * @dataProvider success_statuses
     */
    public function test_success_returns_the_body(int $status): void
    {
        $this->response = [$status, ['id' => 'o1', 'state' => 'pending']];

        $client = new RevolutClient(static::KEY, true);

        $this->assertSame(['id' => 'o1', 'state' => 'pending'], $client->create_order([]));
        $this->assertSame(['id' => 'o1', 'state' => 'pending'], $client->get_order('o1'));
    }

    public function success_statuses(): array
    {
        return ['200' => [200], '201' => [201]];
    }

    public function test_delete_webhook_accepts_an_empty_204(): void
    {
        $this->response = [204, null];

        (new RevolutClient(static::KEY, true))->delete_webhook('wh-1');

        $this->assertCount(1, $this->http_calls);
        $this->assertSame('DELETE', $this->http_calls[0]['method']);
    }

    public function test_list_webhooks_reads_the_webhooks_key_and_drops_entries_that_are_not_arrays(): void
    {
        $this->response = [200, ['webhooks' => [['id' => 'w1'], 'junk', 5, null, ['id' => 'w2']]]];

        $this->assertSame([['id' => 'w1'], ['id' => 'w2']], (new RevolutClient(static::KEY, true))->list_webhooks());
    }

    public function test_list_webhooks_answer_without_a_webhooks_key_is_empty(): void
    {
        $this->response = [200, []];

        $this->assertSame([], (new RevolutClient(static::KEY, true))->list_webhooks());
    }

    /**
     * @dataProvider rejected_answers
     */
    public function test_final_error_is_rejected_with_the_message(int $status, array $body, string $message): void
    {
        $this->response = [$status, $body];

        try {
            (new RevolutClient(static::KEY, true))->get_order('o1');
            $this->fail('No exception.');
        } catch (RevolutRejectedException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function rejected_answers(): array
    {
        $hint = ' Check the secret key and Sandbox Mode. Keys with request signing are not supported.';

        return [
            '400 message' => [400, ['message' => 'Invalid amount', 'code' => 1001], 'Invalid amount'],
            '401 message and hint' => [401, ['message' => 'Unauthenticated'], 'Unauthenticated' . $hint],
            '403 message and hint' => [403, ['message' => 'Forbidden'], 'Forbidden' . $hint],
            '404 message' => [404, ['message' => 'Order not found'], 'Order not found'],
            '409 message' => [409, ['message' => 'Already refunded'], 'Already refunded'],
            '422 message' => [422, ['message' => 'Unprocessable'], 'Unprocessable'],
            '400 code only' => [400, ['code' => 'invalid_request'], 'Revolut error code invalid_request.'],
            '404 numeric code' => [404, ['code' => 3004], 'Revolut error code 3004.'],
            '409 empty message uses code' => [409, ['message' => '', 'code' => 'dup'], 'Revolut error code dup.'],
            '401 code and hint' => [401, ['code' => 'unauthenticated'], 'Revolut error code unauthenticated.' . $hint],
            '403 code and hint' => [403, ['code' => 7], 'Revolut error code 7.' . $hint],
            '422 neither' => [422, ['error' => 'x'], 'Revolut refused the request.'],
            '401 neither' => [401, [], 'Revolut refused the request.' . $hint],
        ];
    }

    /**
     * @dataProvider unknown_answers
     */
    public function test_unclear_answer_is_unknown(int $status, $body): void
    {
        $this->response = [$status, $body];

        $this->expectException(RevolutUnknownResultException::class);
        $this->expectExceptionMessage('Revolut did not give a clear result.');

        (new RevolutClient(static::KEY, true))->get_order('o1');
    }

    public function unknown_answers(): array
    {
        return [
            '408' => [408, ['message' => 'timeout']],
            '429' => [429, ['message' => 'too many requests']],
            '500' => [500, ['message' => 'internal']],
            '503' => [503, ['message' => 'unavailable']],
            'not json on 200' => [200, null],
            'not json on 400' => [400, null],
            'not json on 500' => [500, null],
            'connection error' => [0, null],
        ];
    }

    public function test_every_call_is_unknown_when_http_throws(): void
    {
        $this->response = [0, null];
        $client = new RevolutClient(static::KEY, true);

        foreach ([
            fn() => $client->create_order([]),
            fn() => $client->get_order('o1'),
            fn() => $client->create_refund('o1', [], 'k'),
            fn() => $client->list_webhooks(),
            fn() => $client->create_webhook('https://shop.test/hook', []),
            fn() => $client->delete_webhook('wh-1'),
        ] as $call) {
            try {
                $call();
                $this->fail('No exception.');
            } catch (RevolutUnknownResultException $e) {
                $this->assertSame('Revolut did not give a clear result.', $e->getMessage());
            }
        }
    }

    public function test_no_message_holds_the_key_the_header_or_a_url(): void
    {
        $client = new RevolutClient(static::KEY, true);
        $responses = [
            [0, null],
            [200, null],
            [400, null],
            [500, null],
            [401, ['message' => 'bad']],
            [403, ['code' => 'forbidden']],
            [400, ['message' => 'x']],
            [404, []],
        ];

        foreach ($responses as $response) {
            $this->response = $response;

            try {
                $client->create_order(['amount' => 1]);
                $this->fail('No exception.');
            } catch (Exception $e) {
                $this->assertStringNotContainsString(static::KEY, $e->getMessage());
                $this->assertStringNotContainsString('sk_', $e->getMessage());
                $this->assertStringNotContainsString('Bearer', $e->getMessage());
                $this->assertStringNotContainsString('Authorization', $e->getMessage());
                $this->assertStringNotContainsString('revolut.com', $e->getMessage());
                $this->assertStringNotContainsString('http', $e->getMessage());
            }
        }
    }
}
