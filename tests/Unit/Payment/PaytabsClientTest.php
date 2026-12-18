<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\PaytabsClient;
use Kirki\Ecommerce\Payments\PaytabsRejectedException;
use Kirki\Ecommerce\Payments\PaytabsUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['PaytabsConstant', 'PaytabsRejectedException', 'PaytabsUnknownResultException', 'PaytabsClient'] as $paytabs_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-paytabs/src/' . $paytabs_class . '.php';
}

class PaytabsClientTest extends TestCase
{
    const KEY = 'SKJ<a&b>-secret';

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

            public function post(string $url, $data = [])
            {
                return $this->test->answer($url, $this->headers, $this->timeout, (string) $this->body);
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => new $http($test));
        $this->set_container_instance($container);
    }

    public function answer(string $url, array $headers, $timeout, string $body)
    {
        $this->http_calls[] = ['url' => $url, 'headers' => $headers, 'timeout' => $timeout, 'body' => $body];
        [$status, $json] = $this->response;

        if ($status === 0) {
            throw new Exception('cURL error 28: timed out for https://secure.paytabs.sa/payment/request with ' . static::KEY);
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
     * @dataProvider regions
     */
    public function test_request_goes_to_the_region_host_with_the_key_and_profile(string $region, string $host): void
    {
        $this->response = [200, ['tran_ref' => 'TST1']];

        $this->client($region)->request(['cart_id' => '7-abc']);

        $request = $this->http_calls[0];
        $this->assertSame($host . '/payment/request', $request['url']);
        $this->assertSame(static::KEY, $request['headers']['authorization']);
        $this->assertSame('Kirki eCommerce PayTabs/1.0.0', $request['headers']['User-Agent']);
        $this->assertSame('application/json', $request['headers']['content-type']);
        $this->assertSame(30, $request['timeout']);
        $this->assertSame('{"profile_id":12345,"cart_id":"7-abc"}', $request['body']);
    }

    public function regions(): array
    {
        return [
            ['SAU', 'https://secure.paytabs.sa'],
            ['ARE', 'https://secure.paytabs.com'],
            ['EGY', 'https://secure-egypt.paytabs.com'],
            ['QAT', 'https://secure-doha.paytabs.com'],
            ['GLOBAL', 'https://secure-global.paytabs.com'],
        ];
    }

    public function test_queries_send_one_identifier(): void
    {
        $this->response = [200, ['tran_ref' => 'TST1']];
        $this->client()->query_transaction('TST1');

        $this->response = [200, [['tran_ref' => 'TST1'], 'junk']];
        $transactions = $this->client()->query_cart('7-abc');

        $this->assertSame('https://secure.paytabs.sa/payment/query', $this->http_calls[0]['url']);
        $this->assertSame('{"profile_id":12345,"tran_ref":"TST1"}', $this->http_calls[0]['body']);
        $this->assertSame('{"profile_id":12345,"cart_id":"7-abc"}', $this->http_calls[1]['body']);
        $this->assertSame([['tran_ref' => 'TST1']], $transactions);
    }

    /**
     * @dataProvider rejected_answers
     */
    public function test_error_body_is_rejected_with_its_message_and_code(int $status): void
    {
        $this->response = [$status, ['code' => 4, 'message' => 'Duplicate request', 'trace' => 'x']];

        try {
            $this->client()->request([]);
            $this->fail('No exception.');
        } catch (PaytabsRejectedException $e) {
            $this->assertSame('Duplicate request', $e->getMessage());
            $this->assertSame(4, $e->getCode());
        }
    }

    public function rejected_answers(): array
    {
        return ['200' => [200], '400' => [400], '401' => [401]];
    }

    /**
     * @dataProvider unknown_answers
     */
    public function test_unclear_answer_is_unknown_and_never_names_the_key_or_url(int $status, $body): void
    {
        $this->response = [$status, $body];

        try {
            $this->client()->request([]);
            $this->fail('No exception.');
        } catch (PaytabsUnknownResultException $e) {
            $this->assertSame('PayTabs did not give a clear result.', $e->getMessage());
        }
    }

    public function unknown_answers(): array
    {
        return [
            'rate limit' => [429, ['code' => 5, 'message' => 'Too many requests']],
            'server error' => [500, ['code' => 1, 'message' => 'internal']],
            'not json' => [200, null],
            'error without a body shape' => [404, ['error' => 'x']],
            'connection error' => [0, null],
        ];
    }

    protected function client(string $region = 'SAU'): PaytabsClient
    {
        return new PaytabsClient($region, 12345, static::KEY);
    }
}
