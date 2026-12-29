<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Kirki\Ecommerce\Payments\ClearpayClient;
use Kirki\Ecommerce\Payments\ClearpayRejectedException;
use Kirki\Ecommerce\Payments\ClearpayUnknownResultException;

class ClearpayClientTest extends ClearpayTestCase
{
    public function test_each_call_uses_its_method_path_and_timeout(): void
    {
        $client = $this->client();
        $this->respond('/v2/configuration', 200, $this->configuration());
        $this->respond('/v2/checkouts', 201, ['token' => static::TOKEN]);
        $this->respond('/v2/payments/capture', 201, $this->payment());
        $this->respond('/v2/payments/token:' . static::TOKEN, 200, $this->payment());
        $this->respond('/v2/payments/' . static::CLEARPAY_ORDER_ID, 200, $this->payment());
        $this->respond('/v2/payments/' . static::CLEARPAY_ORDER_ID . '/refund', 201, ['refundId' => 'R1']);

        $client->get_configuration();
        $client->create_checkout(['amount' => ['amount' => '1.00', 'currency' => 'GBP']]);
        $client->capture_payment(static::TOKEN, static::UUID);
        $client->get_payment_by_token(static::TOKEN);
        $client->get_payment(static::CLEARPAY_ORDER_ID);
        $client->create_refund(static::CLEARPAY_ORDER_ID, ['requestId' => 'r']);

        $this->assertSame([
            ['GET', static::SANDBOX_HOST . '/v2/configuration', 30],
            ['POST', static::SANDBOX_HOST . '/v2/checkouts', 30],
            ['POST', static::SANDBOX_HOST . '/v2/payments/capture', 75],
            ['GET', static::SANDBOX_HOST . '/v2/payments/token:' . static::TOKEN, 30],
            ['GET', static::SANDBOX_HOST . '/v2/payments/' . static::CLEARPAY_ORDER_ID, 30],
            ['POST', static::SANDBOX_HOST . '/v2/payments/' . static::CLEARPAY_ORDER_ID . '/refund', 75],
        ], array_map(fn($call) => [$call['method'], $call['url'], $call['timeout']], $this->http_calls));
        $this->assertSame(['token' => static::TOKEN, 'merchantReference' => static::UUID], $this->http_calls[2]['body']);
        $this->assertSame('application/json', $this->http_calls[1]['headers']['content-type']);
    }

    public function test_payment_by_token_can_ask_for_accepted_refunds_only(): void
    {
        $path = '/v2/payments/token:' . static::TOKEN . '?successfulRefundsOnly=true';
        $this->respond($path, 200, $this->payment());

        (new ClearpayClient('600032000', static::SECRET, true, 'UA'))->get_payment_by_token(static::TOKEN, true);

        $this->assertSame(static::SANDBOX_HOST . $path, $this->http_calls[0]['url']);
    }

    public function test_live_mode_uses_the_live_host(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration());

        (new ClearpayClient('600032000', static::SECRET, false, 'UA'))->get_configuration();

        $this->assertSame('https://global-api.afterpay.com/v2/configuration', $this->http_calls[0]['url']);
    }

    public function test_requests_carry_basic_auth_accept_and_user_agent(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration());

        $this->client()->get_configuration();
        $headers = $this->http_calls[0]['headers'];

        $this->assertSame('Basic ' . base64_encode('600032000:' . static::SECRET), $headers['authorization']);
        $this->assertSame('application/json', $headers['accept']);
        $this->assertSame('KirkiClearpay/1.0.0 (Kirki eCommerce/1.0.3; PHP/7.4; Merchant/600032000) https://shop.test', $headers['user-agent']);
    }

    public function test_provider_builds_the_user_agent_from_versions_merchant_and_site(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration());

        $this->call($this->make_provider(), 'amount_limits', []);
        $user_agent = $this->http_calls[0]['headers']['user-agent'];

        $this->assertSame(sprintf('Kirki eCommerce Clearpay/1.0.0 (Kirki eCommerce/1.0.3; PHP/%s; Merchant/600032000) %s', PHP_VERSION, home_url()), $user_agent);
    }

    /**
     * @dataProvider success_statuses
     */
    public function test_2xx_with_a_json_object_is_success(int $status): void
    {
        $this->respond('/v2/payments/capture', $status, $this->payment());

        $this->assertSame(static::CLEARPAY_ORDER_ID, $this->client()->capture_payment(static::TOKEN, static::UUID)['id']);
    }

    public function success_statuses(): array
    {
        return ['200' => [200], '201' => [201]];
    }

    /**
     * @dataProvider rejected_statuses
     */
    public function test_final_errors_are_rejected_with_code_and_status(int $status, string $code): void
    {
        $this->respond('/v2/payments/capture', $status, $this->error($code, $status, 'Nope'));

        try {
            $this->client()->capture_payment(static::TOKEN, static::UUID);
            $this->fail('A rejection was expected.');
        } catch (ClearpayRejectedException $e) {
            $this->assertSame($code, $e->error_code());
            $this->assertSame($status, $e->http_status());
            $this->assertSame($code . ': Nope (e-1)', $e->getMessage());
        }
    }

    public function rejected_statuses(): array
    {
        return [
            '400' => [400, 'invalid_json'],
            '401' => [401, 'unauthorized'],
            '402' => [402, 'invalid_token'],
            '404' => [404, 'not_found'],
            '410' => [410, 'payment_captured'],
            '412' => [412, 'invalid_order_transaction_status'],
            '422' => [422, 'invalid_object'],
        ];
    }

    public function test_401_without_a_body_is_rejected(): void
    {
        $this->respond('/v2/configuration', 401, null);

        try {
            $this->client()->get_configuration();
            $this->fail('A rejection was expected.');
        } catch (ClearpayRejectedException $e) {
            $this->assertSame(401, $e->http_status());
            $this->assertSame('unauthorized', $e->error_code());
        }
    }

    /**
     * @dataProvider unknown_responses
     */
    public function test_unclear_answers_are_unknown(int $status, $body): void
    {
        $this->respond('/v2/payments/capture', $status, $body);

        $this->expectException(ClearpayUnknownResultException::class);

        $this->client()->capture_payment(static::TOKEN, static::UUID);
    }

    public function unknown_responses(): array
    {
        return [
            '408' => [408, $this->error('timeout', 408)],
            '409 still processing' => [409, $this->error('conflict', 409)],
            '429' => [429, $this->error('too_many', 429)],
            '500 empty body' => [500, null],
            '502 with error body' => [502, $this->error('error', 502)],
            '503' => [503, null],
            'non-JSON 2xx' => [201, null],
            '422 without errorCode' => [422, ['message' => 'odd']],
            'unexpected 418' => [418, $this->error('teapot', 418)],
            'timeout' => [0, null],
        ];
    }

    public function test_no_message_holds_the_secret_or_a_url(): void
    {
        $messages = [];

        foreach ([[401, null], [422, $this->error('invalid_object', 422)], [500, null], [0, null]] as [$status, $body]) {
            $this->responses = [];
            $this->respond('/v2/checkouts', $status, $body);

            try {
                $this->client()->create_checkout([]);
            } catch (\Exception $e) {
                $messages[] = $e->getMessage();
            }
        }

        $this->assertCount(4, $messages);

        foreach ($messages as $message) {
            $this->assertStringNotContainsString(static::SECRET, $message);
            $this->assertStringNotContainsString(base64_encode('600032000:' . static::SECRET), $message);
            $this->assertStringNotContainsString('https://', $message);
        }
    }

    protected function client(): ClearpayClient
    {
        return new ClearpayClient('600032000', static::SECRET, true, 'KirkiClearpay/1.0.0 (Kirki eCommerce/1.0.3; PHP/7.4; Merchant/600032000) https://shop.test');
    }
}
