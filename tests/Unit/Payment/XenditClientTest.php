<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\XenditClient;
use Kirki\Ecommerce\Payments\XenditConstant;
use Kirki\Ecommerce\Payments\XenditRejectedException;
use Kirki\Ecommerce\Payments\XenditUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['XenditConstant', 'XenditRejectedException', 'XenditUnknownResultException', 'XenditClient'] as $xendit_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-xendit/src/' . $xendit_class . '.php';
}

class XenditClientTest extends TestCase
{
    const KEY = 'xnd_development_<a&b>';
    const BASE = 'https://api.xendit.co';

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
            throw new Exception('cURL error 28: Operation timed out for https://api.xendit.co/sessions with Basic ' . base64_encode(static::KEY . ':') . ' and key ' . static::KEY);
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
    public function test_each_call_has_its_method_url_and_body(callable $call, string $method, string $path, ?string $body): void
    {
        $this->response = [200, ['id' => 'x1']];

        $call(new XenditClient(static::KEY));

        $request = $this->http_calls[0];
        $this->assertCount(1, $this->http_calls);
        $this->assertSame($method, $request['method']);
        $this->assertSame(static::BASE . $path, $request['url']);
        $this->assertSame(30, $request['timeout']);

        if ($body !== null) {
            $this->assertSame($body, $request['body']);
            $this->assertSame('application/json', $request['headers']['content-type']);
        } else {
            $this->assertSame('', $request['body']);
            $this->assertArrayNotHasKey('content-type', $request['headers']);
        }
    }

    public function client_calls(): array
    {
        return [
            'create session' => [fn($client) => $client->create_session(['reference_id' => '12-abc', 'amount' => 1050, 'success_return_url' => 'https://shop.test/x?a=1&b=2', 'name' => 'Zoë']), 'POST', '/sessions', '{"reference_id":"12-abc","amount":1050,"success_return_url":"https://shop.test/x?a=1&b=2","name":"Zoë"}'],
            'create session empty payload' => [fn($client) => $client->create_session([]), 'POST', '/sessions', '{}'],
            'get session' => [fn($client) => $client->get_session('ps-123'), 'GET', '/sessions/ps-123', null],
            'get session encodes the ID' => [fn($client) => $client->get_session('a/b c'), 'GET', '/sessions/a%2Fb%20c', null],
            'create refund' => [fn($client) => $client->create_refund(['reference_id' => '12-r-abc', 'payment_id' => 'py-1', 'amount' => 500, 'reason' => 'REQUESTED_BY_CUSTOMER']), 'POST', '/v3/refunds', '{"reference_id":"12-r-abc","payment_id":"py-1","amount":500,"reason":"REQUESTED_BY_CUSTOMER"}'],
            'create refund empty payload' => [fn($client) => $client->create_refund([]), 'POST', '/v3/refunds', '{}'],
            'get refund' => [fn($client) => $client->get_refund('rfd-123'), 'GET', '/v3/refunds/rfd-123', null],
            'get refund encodes the ID' => [fn($client) => $client->get_refund('a/b c'), 'GET', '/v3/refunds/a%2Fb%20c', null],
        ];
    }

    /**
     * @dataProvider client_calls
     */
    public function test_every_call_sends_the_auth_and_agent_headers(callable $call): void
    {
        $this->response = [200, ['id' => 'x1']];

        $call(new XenditClient(static::KEY));

        $headers = $this->http_calls[0]['headers'];
        $this->assertSame('Basic ' . base64_encode(static::KEY . ':'), $headers['Authorization']);
        $this->assertSame('Kirki eCommerce Xendit/1.0.0', $headers['User-Agent']);
        $this->assertSame(XenditConstant::USER_AGENT, $headers['User-Agent']);
    }

    public function test_the_api_version_header_is_sent_only_with_refund_calls(): void
    {
        $this->response = [200, ['id' => 'x1']];
        $client = new XenditClient(static::KEY);

        $client->create_session([]);
        $client->get_session('ps-1');
        $client->create_refund([]);
        $client->get_refund('rfd-1');

        $this->assertArrayNotHasKey('api-version', $this->http_calls[0]['headers']);
        $this->assertArrayNotHasKey('api-version', $this->http_calls[1]['headers']);
        $this->assertSame('2024-11-11', $this->http_calls[2]['headers']['api-version']);
        $this->assertSame('2024-11-11', $this->http_calls[3]['headers']['api-version']);
    }

    public function test_a_post_sets_the_content_type_once(): void
    {
        $this->response = [200, ['id' => 'x1']];
        $client = new XenditClient(static::KEY);

        $client->create_session([]);
        $client->create_refund([]);

        foreach ([0, 1] as $index) {
            $names = array_map('strtolower', array_keys($this->http_calls[$index]['headers']));
            $this->assertCount(1, array_keys($names, 'content-type', true));
        }
    }

    // Outcomes.

    /**
     * @dataProvider success_statuses
     */
    public function test_success_returns_the_body(int $status): void
    {
        $this->response = [$status, ['id' => 'x1', 'status' => 'ACTIVE']];
        $client = new XenditClient(static::KEY);

        $this->assertSame(['id' => 'x1', 'status' => 'ACTIVE'], $client->create_session([]));
        $this->assertSame(['id' => 'x1', 'status' => 'ACTIVE'], $client->get_session('ps-1'));
        $this->assertSame(['id' => 'x1', 'status' => 'ACTIVE'], $client->create_refund([]));
        $this->assertSame(['id' => 'x1', 'status' => 'ACTIVE'], $client->get_refund('rfd-1'));
    }

    public function success_statuses(): array
    {
        return ['200' => [200], '201' => [201]];
    }

    /**
     * @dataProvider rejected_answers
     */
    public function test_final_error_is_rejected_with_the_message(int $status, array $body, string $message): void
    {
        $this->response = [$status, $body];

        try {
            (new XenditClient(static::KEY))->get_session('ps-1');
            $this->fail('No exception.');
        } catch (XenditRejectedException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function rejected_answers(): array
    {
        $hint = ' Check the secret key.';

        return [
            '400 message' => [400, ['message' => 'Invalid amount', 'error_code' => 'API_VALIDATION_ERROR'], 'Invalid amount'],
            '401 message and hint' => [401, ['message' => 'Invalid API key'], 'Invalid API key' . $hint],
            '403 message and hint' => [403, ['message' => 'Forbidden'], 'Forbidden' . $hint],
            '404 message' => [404, ['message' => 'Session not found'], 'Session not found'],
            '409 message' => [409, ['message' => 'Duplicate reference'], 'Duplicate reference'],
            '422 message' => [422, ['message' => 'Unprocessable'], 'Unprocessable'],
            '400 error code only' => [400, ['error_code' => 'API_VALIDATION_ERROR'], 'Xendit error code API_VALIDATION_ERROR.'],
            '404 numeric error code' => [404, ['error_code' => 3004], 'Xendit error code 3004.'],
            '409 empty message uses error code' => [409, ['message' => '', 'error_code' => 'DUPLICATE'], 'Xendit error code DUPLICATE.'],
            '401 error code and hint' => [401, ['error_code' => 'INVALID_API_KEY'], 'Xendit error code INVALID_API_KEY.' . $hint],
            '403 error code and hint' => [403, ['error_code' => 7], 'Xendit error code 7.' . $hint],
            '422 neither' => [422, ['error' => 'x'], 'Xendit refused the request.'],
            '400 neither empty body array' => [400, [], 'Xendit refused the request.'],
            '401 neither' => [401, [], 'Xendit refused the request.' . $hint],
            '403 neither' => [403, ['message' => '', 'error_code' => ''], 'Xendit refused the request.' . $hint],
        ];
    }

    public function test_every_call_is_rejected_on_a_final_error(): void
    {
        $this->response = [422, ['message' => 'No']];
        $client = new XenditClient(static::KEY);

        foreach ([
            fn() => $client->create_session([]),
            fn() => $client->get_session('ps-1'),
            fn() => $client->create_refund([]),
            fn() => $client->get_refund('rfd-1'),
        ] as $call) {
            try {
                $call();
                $this->fail('No exception.');
            } catch (XenditRejectedException $e) {
                $this->assertSame('No', $e->getMessage());
            }
        }
    }

    /**
     * @dataProvider unknown_answers
     */
    public function test_unclear_answer_is_unknown(int $status, $body): void
    {
        $this->response = [$status, $body];

        $this->expectException(XenditUnknownResultException::class);
        $this->expectExceptionMessage('Xendit did not give a clear result.');

        (new XenditClient(static::KEY))->get_session('ps-1');
    }

    public function unknown_answers(): array
    {
        return [
            '408' => [408, ['message' => 'timeout']],
            '429' => [429, ['message' => 'too many requests']],
            '500' => [500, ['message' => 'internal']],
            '502' => [502, ['message' => 'bad gateway']],
            '503' => [503, ['message' => 'unavailable']],
            'not json on 200' => [200, null],
            'not json string on 200' => [200, 'plain text'],
            'empty body on 200' => [200, ''],
            'not json on 400' => [400, null],
            'not json on 404' => [404, null],
            'not json on 500' => [500, null],
            'empty body on 201' => [201, ''],
            'connection error' => [0, null],
        ];
    }

    public function test_every_call_is_unknown_when_http_throws(): void
    {
        $this->response = [0, null];
        $client = new XenditClient(static::KEY);

        foreach ([
            fn() => $client->create_session([]),
            fn() => $client->get_session('ps-1'),
            fn() => $client->create_refund([]),
            fn() => $client->get_refund('rfd-1'),
        ] as $call) {
            try {
                $call();
                $this->fail('No exception.');
            } catch (XenditUnknownResultException $e) {
                $this->assertSame('Xendit did not give a clear result.', $e->getMessage());
            }
        }
    }

    public function test_no_message_holds_the_key_the_header_or_a_url(): void
    {
        $client = new XenditClient(static::KEY);
        $responses = [
            [0, null],
            [200, null],
            [400, null],
            [500, null],
            [401, ['message' => 'bad']],
            [403, ['error_code' => 'FORBIDDEN']],
            [400, ['message' => 'x']],
            [404, []],
        ];

        foreach ($responses as $response) {
            $this->response = $response;

            try {
                $client->create_session(['amount' => 1]);
                $this->fail('No exception.');
            } catch (Exception $e) {
                $this->assertNull($e->getPrevious());
                $this->assertStringNotContainsString(static::KEY, $e->getMessage());
                $this->assertStringNotContainsString('xnd_', $e->getMessage());
                $this->assertStringNotContainsString(base64_encode(static::KEY . ':'), $e->getMessage());
                $this->assertStringNotContainsString('Basic', $e->getMessage());
                $this->assertStringNotContainsString('Authorization', $e->getMessage());
                $this->assertStringNotContainsString('xendit.co', $e->getMessage());
                $this->assertStringNotContainsString('http', $e->getMessage());
            }
        }
    }
}
