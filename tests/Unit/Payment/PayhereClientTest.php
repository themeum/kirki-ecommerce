<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\PayhereClient;
use Kirki\Ecommerce\Payments\PayhereRejectedException;
use Kirki\Ecommerce\Payments\PayhereUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['PayhereConstant', 'PayhereRejectedException', 'PayhereUnknownResultException', 'PayhereClient'] as $payhere_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-payhere/src/' . $payhere_class . '.php';
}

class PayhereClientTest extends TestCase
{
    const APP_ID = 'app-id-123';
    const APP_SECRET = 'app-secret-<a&b>';
    const TOKEN = 'cb5c47fd-741c-489a-b69e-fd73155ca34e';
    const SANDBOX = 'https://sandbox.payhere.lk';
    const LIVE = 'https://www.payhere.lk';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var array<int, array{0: int, 1: mixed}> The answers, in order. The last one repeats. */
    public $responses = [];

    protected function setUp(): void
    {
        parent::setUp();

        $test = $this;
        $http = new class($test) {
            protected $test;
            protected $headers = [];
            protected $timeout = null;
            protected $body_type = null;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function as_form()
            {
                $this->body_type = 'form';
                $this->headers['content-type'] = 'application/x-www-form-urlencoded';

                return $this;
            }

            public function as_json()
            {
                $this->body_type = 'json';
                $this->headers['content-type'] = 'application/json';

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
                return $this->test->answer('GET', $url, $this->headers, $this->timeout, null, $this->body_type);
            }

            public function post(string $url, $data = [])
            {
                return $this->test->answer('POST', $url, $this->headers, $this->timeout, $data, $this->body_type);
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => new $http($test));
        $this->set_container_instance($container);
    }

    public function answer(string $method, string $url, array $headers, $timeout, $body, $body_type)
    {
        $this->http_calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'timeout' => $timeout, 'body' => $body, 'body_type' => $body_type];
        [$status, $json] = count($this->responses) > 1 ? array_shift($this->responses) : $this->responses[0];

        if ($status === 0) {
            throw new Exception('cURL error 28: Operation timed out with Basic ' . base64_encode(static::APP_ID . ':' . static::APP_SECRET) . ' Bearer ' . static::TOKEN);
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

    protected function token_answer(): array
    {
        return [200, ['access_token' => static::TOKEN, 'token_type' => 'bearer', 'expires_in' => 599, 'scope' => 'SANDBOX']];
    }

    protected function client(bool $sandbox = true): PayhereClient
    {
        return new PayhereClient(static::APP_ID, static::APP_SECRET, $sandbox);
    }

    // Requests.

    public function test_the_token_request_is_a_basic_form_post_to_the_host_of_each_mode(): void
    {
        foreach ([true => static::SANDBOX, false => static::LIVE] as $sandbox => $host) {
            $this->http_calls = [];
            $this->responses = [$this->token_answer(), [200, ['status' => 1, 'data' => []]]];

            $this->client((bool) $sandbox)->search_payments('7-aabbccddeeff');

            $token_call = $this->http_calls[0];
            $this->assertSame('POST', $token_call['method']);
            $this->assertSame($host . '/merchant/v1/oauth/token', $token_call['url']);
            $this->assertSame(['grant_type' => 'client_credentials'], $token_call['body']);
            $this->assertSame('form', $token_call['body_type']);
            $this->assertSame('Basic ' . base64_encode(static::APP_ID . ':' . static::APP_SECRET), $token_call['headers']['Authorization']);
            $this->assertSame('Kirki eCommerce PayHere/1.0.0', $token_call['headers']['User-Agent']);
            $this->assertSame(30, $token_call['timeout']);
        }
    }

    public function test_search_is_a_bearer_get_with_the_encoded_order_id(): void
    {
        $this->responses = [$this->token_answer(), [200, ['status' => 1, 'data' => []]]];

        $this->client()->search_payments('7-aabbccddeeff');

        $call = $this->http_calls[1];
        $this->assertCount(2, $this->http_calls);
        $this->assertSame('GET', $call['method']);
        $this->assertSame(static::SANDBOX . '/merchant/v1/payment/search?order_id=7-aabbccddeeff', $call['url']);
        $this->assertSame('Bearer ' . static::TOKEN, $call['headers']['Authorization']);
        $this->assertSame('Kirki eCommerce PayHere/1.0.0', $call['headers']['User-Agent']);
        $this->assertSame(30, $call['timeout']);
    }

    public function test_search_encodes_special_characters_of_the_order_id(): void
    {
        $this->responses = [$this->token_answer(), [200, ['status' => 1, 'data' => []]]];

        $this->client()->search_payments('a b&c=d');

        $this->assertSame(static::SANDBOX . '/merchant/v1/payment/search?order_id=a+b%26c%3Dd', $this->http_calls[1]['url']);
    }

    public function test_full_refund_posts_json_without_an_amount(): void
    {
        $this->responses = [$this->token_answer(), [200, ['status' => 1, 'msg' => 'Successfully processed the refund', 'data' => 560034010257]]];

        $answer = $this->client()->refund_payment('320027150501', 'Item is out of stock');

        $call = $this->http_calls[1];
        $this->assertSame('POST', $call['method']);
        $this->assertSame(static::SANDBOX . '/merchant/v1/payment/refund', $call['url']);
        $this->assertSame('json', $call['body_type']);
        $this->assertSame(['payment_id' => '320027150501', 'description' => 'Item is out of stock'], $call['body']);
        $this->assertSame('Bearer ' . static::TOKEN, $call['headers']['Authorization']);
        $this->assertSame(560034010257, $answer['data']);
    }

    public function test_partial_refund_adds_the_amount_as_text(): void
    {
        $this->responses = [$this->token_answer(), [200, ['status' => 1, 'data' => 1]]];

        $this->client()->refund_payment('320027150501', 'Damaged', '100.50');

        $this->assertSame(['payment_id' => '320027150501', 'description' => 'Damaged', 'amount' => '100.50'], $this->http_calls[1]['body']);
    }

    public function test_one_client_asks_for_one_token(): void
    {
        $this->responses = [$this->token_answer(), [200, ['status' => 1, 'data' => []]]];
        $client = $this->client();

        $client->search_payments('a');
        $client->search_payments('b');

        $this->assertCount(3, $this->http_calls);
    }

    // Answers.

    public function test_search_returns_the_payments(): void
    {
        $payment = ['payment_id' => 320025071278, 'order_id' => '7-aabbccddeeff', 'status' => 'RECEIVED'];
        $this->responses = [$this->token_answer(), [200, ['status' => 1, 'msg' => 'ok', 'data' => [$payment, 'junk']]]];

        $this->assertSame([$payment], $this->client()->search_payments('7-aabbccddeeff'));
    }

    /**
     * @dataProvider empty_searches
     */
    public function test_search_without_a_successful_payment_is_an_empty_list(int $http_status, array $body): void
    {
        $this->responses = [$this->token_answer(), [$http_status, $body]];

        $this->assertSame([], $this->client()->search_payments('7-aabbccddeeff'));
    }

    public function empty_searches(): array
    {
        return [
            'no payments found' => [200, ['status' => -1, 'msg' => 'No payments found', 'data' => null]],
            'pending' => [200, ['status' => 0, 'msg' => 'Payment pending', 'data' => null]],
        ];
    }

    public function test_status_minus_one_with_http_401_is_access_denied_and_not_an_empty_search(): void
    {
        $this->responses = [$this->token_answer(), [401, ['status' => -1, 'msg' => 'Access denied for the domain', 'data' => null]]];

        try {
            $this->client()->search_payments('7-aabbccddeeff');
            $this->fail('A rejected exception was expected.');
        } catch (PayhereRejectedException $e) {
            $this->assertStringContainsString('API key allows this store domain', $e->getMessage());
            $this->assertStringContainsString('IP address', $e->getMessage());
        }
    }

    public function test_http_401_on_a_refund_is_access_denied(): void
    {
        $this->responses = [$this->token_answer(), [401, ['status' => -1, 'msg' => 'Access denied for the domain', 'data' => null]]];

        $this->expectException(PayhereRejectedException::class);
        $this->expectExceptionMessage('PayHere denied access.');

        $this->client()->refund_payment('1', 'x');
    }

    /**
     * @dataProvider refused_refunds
     */
    public function test_a_refused_refund_is_rejected_with_the_payhere_message(int $http_status, array $body, string $message): void
    {
        $this->responses = [$this->token_answer(), [$http_status, $body]];

        try {
            $this->client()->refund_payment('1', 'x');
            $this->fail('A rejected exception was expected.');
        } catch (PayhereRejectedException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function refused_refunds(): array
    {
        return [
            'invalid payment id' => [200, ['status' => -1, 'msg' => 'Error processing refund', 'data' => null], 'Error processing refund'],
            'error initiating' => [200, ['status' => 0, 'msg' => 'Error initiating the refund', 'data' => null], 'Error initiating the refund'],
            'authentication error' => [200, ['status' => -2, 'msg' => 'Authentication error', 'data' => null], 'Authentication error'],
            'the status of an error body is not documented' => [400, ['status' => -1, 'msg' => 'Error processing refund', 'data' => null], 'Error processing refund'],
            'no message' => [200, ['status' => -1, 'data' => null], 'PayHere refused the request.'],
        ];
    }

    public function test_search_with_authentication_error_status_is_rejected(): void
    {
        $this->responses = [$this->token_answer(), [200, ['status' => -2, 'msg' => 'Authentication error', 'data' => null]]];

        $this->expectException(PayhereRejectedException::class);

        $this->client()->search_payments('x');
    }

    // Token.

    public function test_an_expired_token_gets_one_new_token_and_one_repeat(): void
    {
        $this->responses = [
            $this->token_answer(),
            [401, ['error' => 'invalid_token', 'error_description' => 'Access token expired: ' . static::TOKEN]],
            [200, ['access_token' => 'second-token']],
            [200, ['status' => 1, 'data' => 99]],
        ];

        $answer = $this->client()->refund_payment('1', 'x');

        $this->assertSame(99, $answer['data']);
        $this->assertCount(4, $this->http_calls);
        $this->assertSame('/merchant/v1/oauth/token', substr($this->http_calls[2]['url'], strlen(static::SANDBOX)));
        $this->assertSame('Bearer second-token', $this->http_calls[3]['headers']['Authorization']);
    }

    public function test_a_second_invalid_token_is_rejected_without_the_token_in_the_message(): void
    {
        $this->responses = [
            $this->token_answer(),
            [200, ['error' => 'invalid_token', 'error_description' => 'Invalid access token: ' . static::TOKEN]],
            [200, ['access_token' => 'second-token']],
            [200, ['error' => 'invalid_token', 'error_description' => 'Invalid access token: second-token']],
        ];

        try {
            $this->client()->search_payments('x');
            $this->fail('A rejected exception was expected.');
        } catch (PayhereRejectedException $e) {
            $this->assertStringContainsString('did not accept the access token', $e->getMessage());
            $this->assertStringNotContainsString(static::TOKEN, $e->getMessage());
            $this->assertStringNotContainsString('second-token', $e->getMessage());
        }

        $this->assertCount(4, $this->http_calls);
    }

    public function test_refused_credentials_are_rejected_with_the_error_code_only(): void
    {
        $this->responses = [[401, ['error' => 'invalid_client', 'error_description' => 'Bad credentials for ' . static::APP_ID]]];

        try {
            $this->client()->search_payments('x');
            $this->fail('A rejected exception was expected.');
        } catch (PayhereRejectedException $e) {
            $this->assertSame('PayHere refused the App ID and the App Secret. Check them and Sandbox Mode. (invalid_client)', $e->getMessage());
            $this->assertStringNotContainsString(static::APP_ID, $e->getMessage());
        }

        $this->assertCount(1, $this->http_calls);
    }

    public function test_a_token_answer_without_a_token_is_rejected(): void
    {
        $this->responses = [[200, ['token_type' => 'bearer']]];

        $this->expectException(PayhereRejectedException::class);

        $this->client()->search_payments('x');
    }

    public function test_a_token_server_error_is_an_unknown_result(): void
    {
        $this->responses = [[503, null]];

        $this->expectException(PayhereUnknownResultException::class);

        $this->client()->search_payments('x');
    }

    // No clear answer.

    /**
     * @dataProvider unknown_answers
     */
    public function test_no_clear_answer_is_an_unknown_result(int $http_status, $body): void
    {
        $this->responses = [$this->token_answer(), [$http_status, $body]];

        $this->expectException(PayhereUnknownResultException::class);

        $this->client()->refund_payment('1', 'x');
    }

    public function unknown_answers(): array
    {
        return [
            '500' => [500, ['status' => -1, 'msg' => 'Server error']],
            '503' => [503, []],
            '502 html' => [502, null],
            '200 not json' => [200, null],
            '200 json string' => [200, 'ok'],
            '200 without a status' => [200, ['msg' => 'ok']],
            '200 with a text status' => [200, ['status' => 'maybe']],
        ];
    }

    public function test_a_connection_error_is_an_unknown_result_and_hides_every_secret(): void
    {
        $this->responses = [$this->token_answer(), [0, null]];

        try {
            $this->client()->refund_payment('1', 'x');
            $this->fail('An unknown result exception was expected.');
        } catch (PayhereUnknownResultException $e) {
            $this->assertSame('PayHere did not give a clear result.', $e->getMessage());
            $this->assertStringNotContainsString(static::APP_SECRET, $e->getMessage());
            $this->assertStringNotContainsString(static::TOKEN, $e->getMessage());
            $this->assertStringNotContainsString(base64_encode(static::APP_ID . ':' . static::APP_SECRET), $e->getMessage());
        }
    }

    public function test_a_token_connection_error_is_an_unknown_result(): void
    {
        $this->responses = [[0, null]];

        $this->expectException(PayhereUnknownResultException::class);

        $this->client()->search_payments('x');
    }

    public function test_no_message_holds_a_secret_a_token_or_a_url(): void
    {
        $answers = [
            [401, ['status' => -1, 'msg' => 'Access denied for the domain']],
            [200, ['status' => -1, 'msg' => 'Error processing refund']],
            [200, ['error' => 'invalid_token', 'error_description' => 'Invalid access token: ' . static::TOKEN]],
            [500, []],
        ];

        foreach ($answers as $answer) {
            $this->responses = [$this->token_answer(), $answer, $answer];

            try {
                $this->client()->refund_payment('1', 'x');
            } catch (\Throwable $e) {
                $this->assertStringNotContainsString(static::APP_SECRET, $e->getMessage());
                $this->assertStringNotContainsString(static::TOKEN, $e->getMessage());
                $this->assertStringNotContainsString('http', $e->getMessage());
                $this->assertStringNotContainsString('Bearer', $e->getMessage());
            }
        }
    }
}
