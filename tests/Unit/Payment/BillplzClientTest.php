<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\BillplzClient;
use Kirki\Ecommerce\Payments\BillplzRejectedException;
use Kirki\Ecommerce\Payments\BillplzUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['BillplzConstant', 'BillplzRejectedException', 'BillplzUnknownResultException', 'BillplzClient'] as $billplz_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-billplz/src/' . $billplz_class . '.php';
}

class BillplzClientTest extends TestCase
{
    const KEY = 'test-<a&b>-secret';
    const SANDBOX = 'https://www.billplz-sandbox.com';
    const LIVE = 'https://www.billplz.com';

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
            protected $form = false;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function as_form()
            {
                $this->form = true;
                $this->headers['content-type'] = 'application/x-www-form-urlencoded';

                return $this;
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

            public function get(string $url, $query = null)
            {
                return $this->test->answer('GET', $url, $this->headers, $this->timeout, null);
            }

            public function post(string $url, $data = [])
            {
                return $this->test->answer('POST', $url, $this->headers, $this->timeout, $data);
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => new $http($test));
        $this->set_container_instance($container);
    }

    public function answer(string $method, string $url, array $headers, $timeout, $body)
    {
        $this->http_calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'timeout' => $timeout, 'body' => $body];
        [$status, $json] = $this->response;

        if ($status === 0) {
            throw new Exception('cURL error 28: Operation timed out for https://www.billplz.com/api/v3/bills with Basic ' . base64_encode(static::KEY . ':'));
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

    public function test_create_bill_posts_the_form_to_the_host_of_each_mode(): void
    {
        foreach ([true => static::SANDBOX, false => static::LIVE] as $sandbox => $host) {
            $this->http_calls = [];
            $this->response = [200, ['id' => 'b1']];

            (new BillplzClient(static::KEY, (bool) $sandbox))->create_bill(['amount' => 1050, 'name' => 'Zoë']);

            $request = $this->http_calls[0];
            $this->assertCount(1, $this->http_calls);
            $this->assertSame('POST', $request['method']);
            $this->assertSame($host . '/api/v3/bills', $request['url']);
            $this->assertSame(['amount' => 1050, 'name' => 'Zoë'], $request['body']);
            $this->assertSame('application/x-www-form-urlencoded', $request['headers']['content-type']);
            $this->assertSame(30, $request['timeout']);
        }
    }

    public function test_get_bill_reads_the_bill_of_each_mode(): void
    {
        foreach ([true => static::SANDBOX, false => static::LIVE] as $sandbox => $host) {
            $this->http_calls = [];
            $this->response = [200, ['id' => 'abc_12-X']];

            (new BillplzClient(static::KEY, (bool) $sandbox))->get_bill('abc_12-X');

            $this->assertSame('GET', $this->http_calls[0]['method']);
            $this->assertSame($host . '/api/v3/bills/abc_12-X', $this->http_calls[0]['url']);
        }
    }

    public function test_every_call_sends_basic_auth_with_an_empty_password_and_the_agent(): void
    {
        $this->response = [200, ['id' => 'b1']];
        $client = new BillplzClient(static::KEY, true);

        $client->create_bill([]);
        $client->get_bill('b1');

        foreach ($this->http_calls as $call) {
            $this->assertSame('Basic ' . base64_encode(static::KEY . ':'), $call['headers']['Authorization']);
            $this->assertSame('Kirki eCommerce Billplz/1.0.0', $call['headers']['User-Agent']);
        }
    }

    /**
     * @dataProvider invalid_bill_ids
     */
    public function test_get_bill_refuses_an_invalid_id_without_a_call(string $bill_id): void
    {
        try {
            (new BillplzClient(static::KEY, true))->get_bill($bill_id);
            $this->fail('A rejected exception was expected.');
        } catch (BillplzRejectedException $e) {
            $this->assertSame([], $this->http_calls);
        }
    }

    public function invalid_bill_ids(): array
    {
        return [
            'empty' => [''],
            'slash' => ['a/b'],
            'path climb' => ['../collections'],
            'query' => ['a?x=1'],
            'space' => ['a b'],
            'too long' => [str_repeat('a', 65)],
        ];
    }

    // Outcomes.

    public function test_success_returns_the_body(): void
    {
        $this->response = [200, ['id' => 'b1', 'state' => 'due']];

        $this->assertSame(['id' => 'b1', 'state' => 'due'], (new BillplzClient(static::KEY, true))->get_bill('b1'));
    }

    /**
     * @dataProvider rejected_answers
     */
    public function test_a_final_error_is_rejected_with_the_billplz_message(int $status, $body, string $message): void
    {
        $this->response = [$status, $body];

        try {
            (new BillplzClient(static::KEY, true))->create_bill([]);
            $this->fail('A rejected exception was expected.');
        } catch (BillplzRejectedException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function rejected_answers(): array
    {
        return [
            '422 list of messages' => [422, ['error' => ['type' => 'UNPROCESSABLE_ENTITY', 'message' => ['Name can\'t be blank', 'Amount is not a number']]], 'Name can\'t be blank Amount is not a number'],
            '404 not found' => [404, ['error' => ['type' => 'RecordNotFound', 'message' => ['ActiveRecord::RecordNotFound']]], 'ActiveRecord::RecordNotFound'],
            '400 string message' => [400, ['error' => ['message' => 'Bad request']], 'Bad request'],
            '403 without a message' => [403, ['error' => ['type' => 'Forbidden']], 'Billplz refused the request.'],
            '422 without an error' => [422, ['unexpected' => true], 'Billplz refused the request.'],
            '401 adds the key hint' => [401, ['error' => ['type' => 'Unauthorized', 'message' => ['Access denied']]], 'Access denied Check the secret key and Sandbox Mode.'],
        ];
    }

    /**
     * @dataProvider unknown_answers
     */
    public function test_no_clear_answer_is_an_unknown_result(int $status, $body): void
    {
        $this->response = [$status, $body];

        $this->expectException(BillplzUnknownResultException::class);

        (new BillplzClient(static::KEY, true))->get_bill('b1');
    }

    public function unknown_answers(): array
    {
        return [
            '408 timeout' => [408, ['error' => ['message' => ['Timeout']]]],
            '429 rate limit' => [429, ['error' => ['type' => 'RateLimit', 'message' => ['Too many']]]],
            '500' => [500, ['error' => ['message' => ['Server error']]]],
            '503' => [503, []],
            '502 html' => [502, null],
            '200 not json' => [200, null],
            '200 json string' => [200, 'ok'],
        ];
    }

    public function test_a_connection_error_is_an_unknown_result_and_hides_the_key(): void
    {
        $this->response = [0, null];

        try {
            (new BillplzClient(static::KEY, true))->get_bill('b1');
            $this->fail('An unknown result exception was expected.');
        } catch (BillplzUnknownResultException $e) {
            $this->assertSame('Billplz did not give a clear result.', $e->getMessage());
            $this->assertStringNotContainsString(static::KEY, $e->getMessage());
            $this->assertStringNotContainsString(base64_encode(static::KEY . ':'), $e->getMessage());
            $this->assertStringNotContainsString('https://', $e->getMessage());
        }
    }

    public function test_no_message_holds_the_key_or_a_url(): void
    {
        foreach ([[401, ['error' => ['message' => ['Access denied']]]], [422, ['error' => ['message' => ['Invalid']]]], [500, []]] as [$status, $body]) {
            $this->response = [$status, $body];

            try {
                (new BillplzClient(static::KEY, true))->create_bill(['collection_id' => 'x']);
            } catch (\Throwable $e) {
                $this->assertStringNotContainsString(static::KEY, $e->getMessage());
                $this->assertStringNotContainsString('http', $e->getMessage());
                $this->assertStringNotContainsString(base64_encode(static::KEY . ':'), $e->getMessage());
            }
        }
    }
}
