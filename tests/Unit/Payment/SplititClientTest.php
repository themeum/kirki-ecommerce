<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\SplititClient;
use Kirki\Ecommerce\Payments\SplititConstant;
use Kirki\Ecommerce\Payments\SplititRejectedException;
use Kirki\Ecommerce\Payments\SplititUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['SplititConstant', 'SplititRejectedException', 'SplititUnknownResultException', 'SplititClient'] as $splitit_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-splitit/src/' . $splitit_class . '.php';
}

class SplititClientTest extends TestCase
{
    const CLIENT_ID = 'client-<a&b>';
    const CLIENT_SECRET = 'secret-<a&b>-value';
    const API_KEY = 'api-key-1234-5678';
    const TOKEN = 'eyJ.access.token';
    const SANDBOX_API = 'https://orch-api.sandbox.splitit.com';
    const LIVE_API = 'https://orch-api.splitit.com';
    const SANDBOX_TOKEN_URL = 'https://id.sandbox.splitit.com/connect/token';
    const LIVE_TOKEN_URL = 'https://id.splitit.com/connect/token';

    /** @var array<int, array<string, mixed>> API calls. */
    public $http_calls = [];

    /** @var array<int, array<string, mixed>> Token calls. */
    public $token_calls = [];

    /** @var array<int, array{0: int, 1: mixed}> Answers of API calls, used in order. The last one repeats. */
    public $responses = [[200, []]];

    /** @var array<int, array{0: int, 1: mixed}> Answers of token calls, used in order. The last one repeats. */
    public $token_responses = [];

    /** @var array<string, array{0: mixed, 1: int}> */
    public $cache = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->token_responses = [[200, ['access_token' => static::TOKEN, 'token_type' => 'Bearer', 'expires_in' => 3600]]];
        $this->respond(200, []);

        $test = $this;
        $http = new class($test) {
            protected $test;
            protected $headers = [];
            protected $timeout = null;
            protected $body = '';
            protected $form = false;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function with_headers(array $headers)
            {
                $this->headers = array_merge($this->headers, $headers);

                return $this;
            }

            public function as_form()
            {
                $this->form = true;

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
                return $this->test->answer('GET', $url, $this->headers, $this->timeout, '', false, []);
            }

            public function post(string $url, $data = [])
            {
                return $this->test->answer('POST', $url, $this->headers, $this->timeout, (string) $this->body, $this->form, (array) $data);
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
                return $this->test->cache[$key][0] ?? $default;
            }

            public function put($key, $value, $ttl = null)
            {
                $this->test->cache[$key] = [$value, $ttl];

                return true;
            }

            public function forget($key)
            {
                unset($this->test->cache[$key]);

                return true;
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => new $http($test));
        $container->bind('cache', fn() => $cache);
        $this->set_container_instance($container);
    }

    /**
     * Set the answers of the next API calls.
     *
     * @param int   $status
     * @param mixed $json
     * @return void
     */
    protected function respond(int $status, $json): void
    {
        $this->responses = [[$status, $json]];
    }

    public function answer(string $method, string $url, array $headers, $timeout, string $body, bool $form, array $data)
    {
        if ($form) {
            $this->token_calls[] = ['url' => $url, 'headers' => $headers, 'timeout' => $timeout, 'data' => $data];
            $queue = &$this->token_responses;
        } else {
            $this->http_calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'timeout' => $timeout, 'body' => $body];
            $queue = &$this->responses;
        }

        [$status, $json] = count($queue) > 1 ? array_shift($queue) : $queue[0];

        if ($status === 0) {
            throw new Exception('cURL error 28: Operation timed out for ' . $url . ' with ' . static::CLIENT_SECRET . ' ' . static::API_KEY . ' ' . static::TOKEN);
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

    protected function client(bool $sandbox = true): SplititClient
    {
        return new SplititClient(static::CLIENT_ID, static::CLIENT_SECRET, static::API_KEY, $sandbox);
    }

    // Requests.

    /**
     * @dataProvider client_calls
     */
    public function test_each_call_has_its_method_url_and_body(callable $call, string $method, string $path, ?string $body): void
    {
        $this->respond(200, ['InstallmentPlanNumber' => 'P1']);

        $call($this->client());

        $request = $this->http_calls[0];
        $this->assertCount(1, $this->http_calls);
        $this->assertSame($method, $request['method']);
        $this->assertSame(static::SANDBOX_API . $path, $request['url']);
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
            'create payment link' => [fn($client) => $client->create_payment_link(['Amount' => '10.50', 'RedirectUrls' => ['SuccessUrl' => 'https://shop.test/x?a=1&b=2'], 'Name' => 'Zoë'], 'key-1'), 'POST', '/api/v1/installmentplans/payment-link/generate', '{"Amount":"10.50","RedirectUrls":{"SuccessUrl":"https://shop.test/x?a=1&b=2"},"Name":"Zoë"}'],
            'create payment link empty payload' => [fn($client) => $client->create_payment_link([], 'key-1'), 'POST', '/api/v1/installmentplans/payment-link/generate', '{}'],
            'get plan' => [fn($client) => $client->get_plan('0XJS76G9N73GQU49E3E0'), 'GET', '/api/v1/installmentplans/0XJS76G9N73GQU49E3E0', null],
            'get plan encodes the number' => [fn($client) => $client->get_plan('a/b c'), 'GET', '/api/v1/installmentplans/a%2Fb%20c', null],
            'create refund' => [fn($client) => $client->create_refund('0XJS76G9N73GQU49E3E0', ['Amount' => '5.00', 'ReferenceId' => '7-0-500'], 'key-2'), 'POST', '/api/v1/installmentplans/0XJS76G9N73GQU49E3E0/refund', '{"Amount":"5.00","ReferenceId":"7-0-500"}'],
            'create refund empty payload' => [fn($client) => $client->create_refund('P1', [], 'key-2'), 'POST', '/api/v1/installmentplans/P1/refund', '{}'],
        ];
    }

    public function test_the_live_environment_uses_the_live_hosts(): void
    {
        $this->client(false)->get_plan('P1');

        $this->assertSame(static::LIVE_TOKEN_URL, $this->token_calls[0]['url']);
        $this->assertSame(static::LIVE_API . '/api/v1/installmentplans/P1', $this->http_calls[0]['url']);
    }

    public function test_every_call_sends_the_token_key_and_agent_headers(): void
    {
        $client = $this->client();

        $client->create_payment_link([], 'key-1');
        $client->get_plan('P1');
        $client->create_refund('P1', [], 'key-2');

        foreach ($this->http_calls as $call) {
            $this->assertSame('Bearer ' . static::TOKEN, $call['headers']['Authorization']);
            $this->assertSame(static::API_KEY, $call['headers']['X-Splitit-Api-Key']);
            $this->assertSame('Kirki Splitit/1.0.0', $call['headers']['User-Agent']);
            $this->assertSame(SplititConstant::USER_AGENT, $call['headers']['User-Agent']);
            $this->assertSame('KirkiECommerce.1.0.0', $call['headers']['X-Splitit-TouchPoint']);
        }
    }

    public function test_the_idempotency_header_is_sent_only_with_create_and_refund(): void
    {
        $client = $this->client();

        $client->create_payment_link([], 'key-1');
        $client->get_plan('P1');
        $client->create_refund('P1', [], 'key-2');

        $this->assertSame('key-1', $this->http_calls[0]['headers']['X-Splitit-IdempotencyKey']);
        $this->assertArrayNotHasKey('X-Splitit-IdempotencyKey', $this->http_calls[1]['headers']);
        $this->assertSame('key-2', $this->http_calls[2]['headers']['X-Splitit-IdempotencyKey']);
    }

    public function test_a_post_sets_the_content_type_once(): void
    {
        $client = $this->client();

        $client->create_payment_link([], 'key-1');
        $client->create_refund('P1', [], 'key-2');

        foreach ([0, 1] as $index) {
            $names = array_map('strtolower', array_keys($this->http_calls[$index]['headers']));
            $this->assertCount(1, array_keys($names, 'content-type', true));
        }
    }

    // Token.

    public function test_the_token_request_is_a_client_credentials_form(): void
    {
        $this->client()->get_plan('P1');

        $this->assertCount(1, $this->token_calls);
        $this->assertSame(static::SANDBOX_TOKEN_URL, $this->token_calls[0]['url']);
        $this->assertSame([
            'grant_type' => 'client_credentials',
            'client_id' => static::CLIENT_ID,
            'client_secret' => static::CLIENT_SECRET,
            'scope' => 'api.v4',
        ], $this->token_calls[0]['data']);
        $this->assertSame(30, $this->token_calls[0]['timeout']);
        $this->assertSame('Kirki Splitit/1.0.0', $this->token_calls[0]['headers']['User-Agent']);
    }

    public function test_two_calls_in_the_token_lifetime_ask_for_one_token(): void
    {
        $client = $this->client();

        $client->get_plan('P1');
        $client->get_plan('P2');
        $this->client()->get_plan('P3');

        $this->assertCount(1, $this->token_calls);
        $this->assertCount(3, $this->http_calls);
    }

    public function test_the_token_is_kept_for_its_lifetime_minus_a_minute(): void
    {
        $this->client()->get_plan('P1');

        $this->assertCount(1, $this->cache);
        $entry = reset($this->cache);
        $this->assertSame(static::TOKEN, $entry[0]);
        $this->assertSame(3540, $entry[1]);
    }

    public function test_the_cache_key_differs_by_environment_and_client_and_holds_no_secret(): void
    {
        $this->client(true)->get_plan('P1');
        $this->client(false)->get_plan('P1');
        (new SplititClient('other-client', static::CLIENT_SECRET, static::API_KEY, true))->get_plan('P1');

        $keys = array_keys($this->cache);
        $this->assertCount(3, $keys);
        $this->assertCount(3, array_unique($keys));

        foreach ($keys as $key) {
            $this->assertStringStartsWith('kirki_splitit_token_', $key);
            $this->assertStringNotContainsString(static::CLIENT_ID, $key);
            $this->assertStringNotContainsString(static::CLIENT_SECRET, $key);
        }

        $this->assertCount(3, $this->token_calls);
    }

    public function test_a_short_lived_token_is_not_kept(): void
    {
        $this->token_responses = [[200, ['access_token' => static::TOKEN, 'expires_in' => 30]]];

        $client = $this->client();
        $client->get_plan('P1');
        $client->get_plan('P2');

        $this->assertSame([], $this->cache);
        $this->assertCount(2, $this->token_calls);
    }

    public function test_a_401_drops_the_token_and_tries_once_more_with_a_new_token(): void
    {
        $this->token_responses = [
            [200, ['access_token' => 'old-token', 'expires_in' => 3600]],
            [200, ['access_token' => 'new-token', 'expires_in' => 3600]],
        ];
        $this->responses = [[401, ['Error' => ['Message' => 'expired']]], [200, ['InstallmentPlanNumber' => 'P1']]];

        $plan = $this->client()->get_plan('P1');

        $this->assertSame('P1', $plan['installmentPlanNumber']);
        $this->assertCount(2, $this->token_calls);
        $this->assertSame('Bearer old-token', $this->http_calls[0]['headers']['Authorization']);
        $this->assertSame('Bearer new-token', $this->http_calls[1]['headers']['Authorization']);
    }

    public function test_a_second_401_is_rejected_with_the_hint(): void
    {
        $this->respond(401, ['Error' => ['Message' => 'Unauthorized']]);

        try {
            $this->client()->get_plan('P1');
            $this->fail('No exception.');
        } catch (SplititRejectedException $e) {
            $this->assertSame('Unauthorized Check the client ID, the client secret and the API key.', $e->getMessage());
            $this->assertCount(2, $this->http_calls);
        }
    }

    public function test_refused_credentials_are_rejected_and_no_api_call_follows(): void
    {
        $this->token_responses = [[401, ['error' => 'invalid_client']]];

        try {
            $this->client()->get_plan('P1');
            $this->fail('No exception.');
        } catch (SplititRejectedException $e) {
            $this->assertSame('invalid_client Check the client ID, the client secret and the API key.', $e->getMessage());
            $this->assertSame([], $this->http_calls);
        }
    }

    /**
     * @dataProvider bad_token_answers
     */
    public function test_an_unclear_token_answer_is_unknown(int $status, $body): void
    {
        $this->token_responses = [[$status, $body]];

        try {
            $this->client()->get_plan('P1');
            $this->fail('No exception.');
        } catch (SplititUnknownResultException $e) {
            $this->assertSame([], $this->http_calls);
        }
    }

    public function bad_token_answers(): array
    {
        return [
            'no token field' => [200, ['expires_in' => 3600]],
            'empty token' => [200, ['access_token' => '', 'expires_in' => 3600]],
            'not json' => [200, null],
            '500' => [500, ['error' => 'server']],
            'connection error' => [0, null],
        ];
    }

    // Outcomes.

    public function test_success_returns_the_body_with_lower_case_first_letters(): void
    {
        $this->respond(200, [
            'InstallmentPlanNumber' => 'P1',
            'CheckoutUrl' => ['Url' => 'https://web.sandbox.splitit.com/p1', 'ValidUntil' => '2026-12-22T10:00:00Z'],
            'Refunds' => [['RefundId' => 'R1', 'Status' => 'Pending']],
        ]);

        $expected = [
            'installmentPlanNumber' => 'P1',
            'checkoutUrl' => ['url' => 'https://web.sandbox.splitit.com/p1', 'validUntil' => '2026-12-22T10:00:00Z'],
            'refunds' => [['refundId' => 'R1', 'status' => 'Pending']],
        ];

        $this->assertSame($expected, $this->client()->create_payment_link([], 'k'));
        $this->assertSame($expected, $this->client()->get_plan('P1'));
        $this->assertSame($expected, $this->client()->create_refund('P1', [], 'k'));
    }

    public function test_camel_keys_keeps_values_and_list_order(): void
    {
        $this->assertSame(['aB' => [['cD' => 'X', 'eF' => 1], 'plain'], 'g' => null], SplititClient::camel_keys(['AB' => [['CD' => 'X', 'EF' => 1], 'plain'], 'G' => null]));
        $this->assertSame('text', SplititClient::camel_keys('text'));
    }

    /**
     * @dataProvider rejected_answers
     */
    public function test_final_error_is_rejected_with_the_message(int $status, array $body, string $message): void
    {
        $this->respond($status, $body);

        try {
            $this->client()->get_plan('P1');
            $this->fail('No exception.');
        } catch (SplititRejectedException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function rejected_answers(): array
    {
        return [
            '400 message' => [400, ['Error' => ['Code' => '400-511', 'Message' => 'Invalid amount']], 'Invalid amount'],
            '404 message' => [404, ['Error' => ['Message' => 'Plan not found']], 'Plan not found'],
            '409 message' => [409, ['Error' => ['Message' => 'Duplicate']], 'Duplicate'],
            '422 message' => [422, ['Error' => ['Message' => 'Unprocessable']], 'Unprocessable'],
            '400 refund refusal has a top-level message' => [400, ['Message' => 'Plan initializing', 'InstallmentPlanNumber' => 'P1'], 'Plan initializing'],
            '400 error code only' => [400, ['Error' => ['Code' => '400-562']], 'Splitit error code 400-562.'],
            '400 empty message uses the code' => [400, ['Error' => ['Message' => '', 'Code' => '400-578']], 'Splitit error code 400-578.'],
            '403 message and hint' => [403, ['Error' => ['Message' => 'Forbidden']], 'Forbidden Check the client ID, the client secret and the API key.'],
            '422 neither' => [422, ['Error' => []], 'Splitit refused the request.'],
            '400 empty body array' => [400, [], 'Splitit refused the request.'],
        ];
    }

    /**
     * @dataProvider unknown_answers
     */
    public function test_unclear_answer_is_unknown(int $status, $body): void
    {
        $this->respond($status, $body);

        $this->expectException(SplititUnknownResultException::class);
        $this->expectExceptionMessage('Splitit did not give a clear result.');

        $this->client()->get_plan('P1');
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
            'not json on 500' => [500, null],
            'connection error' => [0, null],
        ];
    }

    public function test_every_call_is_unknown_when_http_throws(): void
    {
        $this->respond(0, null);
        $client = $this->client();

        foreach ([
            fn() => $client->create_payment_link([], 'k'),
            fn() => $client->get_plan('P1'),
            fn() => $client->create_refund('P1', [], 'k'),
        ] as $call) {
            try {
                $call();
                $this->fail('No exception.');
            } catch (SplititUnknownResultException $e) {
                $this->assertSame('Splitit did not give a clear result.', $e->getMessage());
                $this->assertNull($e->getPrevious());
            }
        }
    }

    // No secret in a message.

    public function test_no_message_holds_a_secret_a_header_or_a_url(): void
    {
        $responses = [
            [0, null],
            [200, null],
            [400, null],
            [500, null],
            [401, ['Error' => ['Message' => 'bad']]],
            [403, ['Error' => ['Code' => 'FORBIDDEN']]],
            [400, ['Error' => ['Message' => 'x']]],
            [404, []],
        ];

        foreach ($responses as $response) {
            $this->respond($response[0], $response[1]);

            try {
                $this->client()->create_payment_link(['Amount' => '1'], 'k');
                $this->fail('No exception.');
            } catch (Exception $e) {
                $this->assertNull($e->getPrevious());

                foreach ([static::CLIENT_SECRET, static::API_KEY, static::TOKEN, static::CLIENT_ID, 'Bearer', 'Authorization', 'splitit.com', 'http'] as $forbidden) {
                    $this->assertStringNotContainsString($forbidden, $e->getMessage());
                }
            }
        }
    }

    public function test_no_token_message_holds_a_secret_or_a_url(): void
    {
        foreach ([[0, null], [401, ['error' => 'invalid_client']], [500, null], [200, []]] as $answer) {
            $this->token_responses = [$answer];

            try {
                $this->client()->get_plan('P1');
                $this->fail('No exception.');
            } catch (Exception $e) {
                $this->assertNull($e->getPrevious());

                foreach ([static::CLIENT_SECRET, static::API_KEY, static::CLIENT_ID, 'splitit.com', 'http'] as $forbidden) {
                    $this->assertStringNotContainsString($forbidden, $e->getMessage());
                }
            }
        }
    }
}
