<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Payments\MercadopagoClient;
use Kirki\Ecommerce\Payments\MercadopagoRejectedException;
use Kirki\Ecommerce\Payments\MercadopagoSignature;
use Kirki\Ecommerce\Payments\MercadopagoUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['MercadopagoConstant', 'MercadopagoRejectedException', 'MercadopagoUnknownResultException', 'MercadopagoClient', 'MercadopagoTransactionBuilder', 'MercadopagoSignature'] as $mercadopago_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-mercado-pago/src/' . $mercadopago_class . '.php';
}

class MercadopagoClientTest extends TestCase
{
    const TOKEN = 'APP_USR-secret<a*token';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var array{0: int, 1: mixed} */
    public $response = [200, []];

    protected function setUp(): void
    {
        parent::setUp();

        $this->bind_money_dependencies('BRL');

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
        $container->bind('money', fn() => new MoneyManager());
        $this->set_container_instance($container);
    }

    public function answer(string $method, string $url, array $headers, $timeout, string $body)
    {
        $this->http_calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'timeout' => $timeout, 'body' => $body];
        [$status, $json] = $this->response;

        if ($status === 0) {
            throw new Exception('cURL error 28: Operation timed out for https://api.mercadopago.com/ with ' . static::TOKEN);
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
    public function test_each_call_has_its_method_url_and_headers(callable $call, string $method, string $url, ?string $body, ?string $key): void
    {
        $this->response = [200, ['id' => 1, 'results' => []]];

        $call(new MercadopagoClient(static::TOKEN));

        $request = $this->http_calls[0];
        $this->assertSame($method, $request['method']);
        $this->assertSame($url, $request['url']);
        $this->assertSame('Bearer ' . static::TOKEN, $request['headers']['Authorization']);
        $this->assertSame(30, $request['timeout']);
        $this->assertSame($key, $request['headers']['X-Idempotency-Key'] ?? null);

        if ($body !== null) {
            $this->assertSame($body, $request['body']);
            $this->assertSame('application/json', $request['headers']['content-type']);
        }
    }

    public function client_calls(): array
    {
        return [
            'create preference' => [fn($client) => $client->create_preference(['external_reference' => '7-a', 'back_urls' => ['success' => 'https://shop.test/x']], 'key-1'), 'POST', 'https://api.mercadopago.com/checkout/preferences', '{"external_reference":"7-a","back_urls":{"success":"https://shop.test/x"}}', 'key-1'],
            'get payment' => [fn($client) => $client->get_payment('123'), 'GET', 'https://api.mercadopago.com/v1/payments/123', null, null],
            'search payments' => [fn($client) => $client->search_payments('7-a1b2'), 'GET', 'https://api.mercadopago.com/v1/payments/search?external_reference=7-a1b2&sort=date_created&criteria=desc', null, null],
            'full refund' => [fn($client) => $client->create_refund('123', null, 'key-2'), 'POST', 'https://api.mercadopago.com/v1/payments/123/refunds', '{}', 'key-2'],
            'partial refund' => [fn($client) => $client->create_refund('123', '10.50', 'key-3'), 'POST', 'https://api.mercadopago.com/v1/payments/123/refunds', '{"amount":10.5}', 'key-3'],
            'get refund' => [fn($client) => $client->get_refund('123', '9001'), 'GET', 'https://api.mercadopago.com/v1/payments/123/refunds/9001', null, null],
        ];
    }

    // Outcomes.

    /**
     * @dataProvider success_statuses
     */
    public function test_success_returns_the_body(int $status): void
    {
        $this->response = [$status, ['id' => 'P1']];

        $this->assertSame(['id' => 'P1'], (new MercadopagoClient(static::TOKEN))->get_payment('1'));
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
            (new MercadopagoClient(static::TOKEN))->get_payment('1');
            $this->fail('No exception.');
        } catch (MercadopagoRejectedException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    public function rejected_answers(): array
    {
        return [
            '400 with cause' => [400, ['message' => 'Invalid amount', 'cause' => [['code' => 4020, 'description' => 'notification_url must be https']]], 'Invalid amount notification_url must be https'],
            '400 same cause' => [400, ['message' => 'Too old', 'cause' => [['description' => 'Too old']]], 'Too old'],
            '401 hint' => [401, ['message' => 'invalid access token'], 'invalid access token Check the Access Token.'],
            '403' => [403, ['message' => 'forbidden'], 'forbidden'],
            '404' => [404, ['message' => 'Payment not found'], 'Payment not found'],
            '422 no message' => [422, ['error' => 'x'], 'Mercado Pago refused the request.'],
        ];
    }

    /**
     * @dataProvider unknown_answers
     */
    public function test_unclear_answer_is_unknown(int $status, $body): void
    {
        $this->response = [$status, $body];

        $this->expectException(MercadopagoUnknownResultException::class);

        (new MercadopagoClient(static::TOKEN))->get_payment('1');
    }

    public function unknown_answers(): array
    {
        return [
            '408' => [408, ['message' => 'timeout']],
            '429' => [429, ['message' => 'too many requests']],
            '500' => [500, ['message' => 'internal']],
            '503' => [503, ['message' => 'unavailable']],
            'not json' => [200, null],
            'error page' => [400, null],
            'connection error' => [0, null],
        ];
    }

    public function test_search_without_results_is_unknown(): void
    {
        $this->response = [200, ['paging' => []]];

        $this->expectException(MercadopagoUnknownResultException::class);

        (new MercadopagoClient(static::TOKEN))->search_payments('7-a');
    }

    public function test_no_message_holds_the_token_or_a_url(): void
    {
        $client = new MercadopagoClient(static::TOKEN);

        foreach ([[0, null], [500, null], [401, ['message' => 'bad']], [400, ['message' => 'x']]] as $response) {
            $this->response = $response;

            try {
                $client->create_preference([], 'k');
                $this->fail('No exception.');
            } catch (Exception $e) {
                $this->assertStringNotContainsString(static::TOKEN, $e->getMessage());
                $this->assertStringNotContainsString('api.mercadopago.com', $e->getMessage());
                $this->assertStringNotContainsString('Bearer', $e->getMessage());
            }
        }
    }

    // Webhook signature.

    public function test_signature_matches_the_documented_manifest(): void
    {
        $secret = 'your_secret_key_here';
        $hmac = hash_hmac('sha256', 'id:123456;request-id:bb56a2f1-6aae-46ac-982e-9dcd3581d08e;ts:1742505638683;', $secret);

        $this->assertTrue(MercadopagoSignature::verify($secret, '123456', 'bb56a2f1-6aae-46ac-982e-9dcd3581d08e', 'ts=1742505638683,v1=' . $hmac));
        $this->assertTrue(MercadopagoSignature::verify($secret, '123456', 'bb56a2f1-6aae-46ac-982e-9dcd3581d08e', ' ts=1742505638683 , v1=' . strtoupper($hmac)));
    }

    public function test_signature_lowercases_the_id_and_leaves_out_empty_parts(): void
    {
        $this->assertSame('id:abc123;ts:1;', MercadopagoSignature::manifest('ABC123', '', '1'));
        $this->assertSame('request-id:r;ts:1;', MercadopagoSignature::manifest('', 'r', '1'));

        $hmac = hash_hmac('sha256', 'id:abc123;ts:1;', 's');
        $this->assertTrue(MercadopagoSignature::verify('s', 'ABC123', '', 'ts=1,v1=' . $hmac));
    }

    /**
     * @dataProvider bad_signatures
     */
    public function test_bad_signature_fails(string $secret, string $data_id, string $header): void
    {
        $hmac = hash_hmac('sha256', 'id:123;request-id:r;ts:1;', 's');

        $this->assertFalse(MercadopagoSignature::verify($secret, $data_id, 'r', str_replace('{hmac}', $hmac, $header)));
    }

    public function bad_signatures(): array
    {
        return [
            'other ts' => ['s', '123', 'ts=2,v1={hmac}'],
            'other id' => ['s', '124', 'ts=1,v1={hmac}'],
            'other secret' => ['t', '123', 'ts=1,v1={hmac}'],
            'no secret' => ['', '123', 'ts=1,v1={hmac}'],
            'no ts' => ['s', '123', 'v1={hmac}'],
            'no v1' => ['s', '123', 'ts=1'],
            'malformed' => ['s', '123', 'garbage'],
            'empty' => ['s', '123', ''],
        ];
    }
}
