<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Payment\PaymentActionType;
use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\Ecommerce\App\Managers\OrderManager;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Mercadopago;
use Kirki\Ecommerce\Payments\MercadopagoConstant;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['MercadopagoConstant', 'MercadopagoRejectedException', 'MercadopagoUnknownResultException', 'MercadopagoClient', 'MercadopagoTransactionBuilder', 'MercadopagoSignature', 'MercadopagoPaymentCheckJob', 'MercadopagoRefundCheckJob', 'Mercadopago'] as $mercadopago_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-mercado-pago/src/' . $mercadopago_class . '.php';
}

class MercadopagoTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/mercado-pago';
    const UUID = 'uuid-1';
    const REFERENCE = '7-a1b2c3d4e5f6';
    const PAYMENT_ID = '123456789';
    const TOKEN = 'APP_USR-secret<a*token';
    const SECRET = 'webhook-secret';
    const NOW = 1764669600;
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';
    const PREFERENCES_PATH = '/checkout/preferences';
    const PAYMENT_PATH = '/v1/payments/' . self::PAYMENT_ID;
    const SEARCH_PATH = '/v1/payments/search';
    const REFUNDS_PATH = '/v1/payments/' . self::PAYMENT_ID . '/refunds';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var array<string, array<int, array{0: int, 1: mixed}>> */
    public $responses = [];

    /** @var array<int, array{0: string, 1: array}> */
    public $order_calls = [];

    /** @var string|null */
    public $fail_on = null;

    /** @var array<int, array{0: string, 1: string}> */
    public $logs = [];

    /** @var string[] */
    public $db_calls = [];

    /** @var Order */
    public $order;

    /** @var int[] */
    public $locked_orders = [];

    /** @var array<int, array> */
    public $scheduled_checks = [];

    /** @var array<int, array> */
    public $scheduled_refund_checks = [];

    /** @var bool */
    public $dispatch_fails = false;

    /** @var callable|null Runs after the lock, to act as another request that finished first. */
    public $after_lock = null;

    /** @var array<int, Refund> */
    public $recorded_refunds = [];

    /** @var array<int, array> */
    public $refund_updates = [];

    /** @var string */
    public $key_window = '2026120210';

    protected function setUp(): void
    {
        parent::setUp();

        $this->order = $this->make_order();
        $this->bind_fakes();
    }

    protected function tearDown(): void
    {
        $router = new \ReflectionProperty(Route::class, 'site_router');
        $router->setAccessible(true);
        $router->setValue(null, null);
        $_POST = [];
        $_GET = [];

        parent::tearDown();
    }

    // Provider and settings.

    public function test_provider_is_online_with_id_mercado_pago(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('mercado-pago', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * @dataProvider country_currencies
     */
    public function test_supported_currency_follows_the_account_country(string $country, string $currency): void
    {
        $provider = $this->make_provider($this->settings(['country' => $country]));

        $this->assertSame([$currency], $provider->supported_currencies());
        $this->assertFalse($provider->supports_currency('USD'));
    }

    public function country_currencies(): array
    {
        return [
            'Argentina' => ['MLA', 'ARS'],
            'Brazil' => ['MLB', 'BRL'],
            'Chile' => ['MLC', 'CLP'],
            'Colombia' => ['MCO', 'COP'],
            'Mexico' => ['MLM', 'MXN'],
            'Peru' => ['MPE', 'PEN'],
            'Uruguay' => ['MLU', 'UYU'],
        ];
    }

    public function test_no_country_means_no_currency_restriction(): void
    {
        $this->assertSame([], $this->make_provider($this->settings(['country' => '']))->supported_currencies());
        $this->assertSame([], $this->make_provider($this->settings(['country' => 'XX']))->supported_currencies());
    }

    public function test_settings_keep_special_characters_in_the_token_and_secret(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['access_token' => ' APP_USR-a<b*c ', 'webhook_secret' => ' s<a&b ', 'country' => 'MLB']]);

        $this->assertSame('APP_USR-a<b*c', $sanitized['access_token']);
        $this->assertSame('s<a&b', $sanitized['webhook_secret']);
        $this->assertSame('MLB', $sanitized['country']);
    }

    public function test_settings_reject_an_unknown_country(): void
    {
        $this->expectException(ValidationException::class);

        $this->call($this->make_provider(), 'validate_settings', [['country' => 'US']]);
    }

    public function test_settings_accept_a_partial_save(): void
    {
        $this->assertTrue($this->call($this->make_provider(), 'validate_settings', [['webhook_secret' => 'abc']]));
    }

    public function test_admin_fields_define_the_secret_fields_and_the_country_select(): void
    {
        $fields = array_column($this->make_provider()->admin_fields(), null, 'name');

        $this->assertSame('password', $fields['access_token']['type']);
        $this->assertSame('password', $fields['webhook_secret']['type']);
        $this->assertSame('select', $fields['country']['type']);
        $this->assertSame(array_keys(MercadopagoConstant::SITE_CURRENCIES), array_column($fields['country']['options'], 'value'));
        $this->assertArrayNotHasKey('sandbox', $fields);
    }

    // Starting a payment.

    public function test_pay_creates_the_preference_and_redirects(): void
    {
        $this->respond_preference();

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame('https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=202809963-920c288b', $action->value);

        $call = $this->http_calls[0];
        $body = $call['body'];
        $reference = $body['external_reference'];

        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://api.mercadopago.com/checkout/preferences', $call['url']);
        $this->assertSame('Bearer ' . static::TOKEN, $call['headers']['Authorization']);
        $this->assertSame('kirki-mercado-pago-' . $reference, $call['headers']['X-Idempotency-Key']);
        $this->assertSame(30, $call['timeout']);
        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $reference);
        $this->assertSame([[
            'id' => '1007',
            'title' => 'Order #1007',
            'description' => 'Camisa, Chapéu',
            'quantity' => 1,
            'currency_id' => 'BRL',
            'unit_price' => 150,
        ]], $body['items']);
        $this->assertStringContainsString('"unit_price":150', $call['raw_body']);
        $this->assertSame([
            'success' => static::WEBHOOK_URL . '?mercado_pago_return=success',
            'pending' => static::WEBHOOK_URL . '?mercado_pago_return=pending',
            'failure' => static::WEBHOOK_URL . '?mercado_pago_return=failure',
        ], $body['back_urls']);
        $this->assertSame(static::WEBHOOK_URL, $body['notification_url']);
        $this->assertSame('approved', $body['auto_return']);
        $this->assertTrue($body['expires']);
        $this->assertSame('2025-12-02T10:00:00.000+00:00', $body['expiration_date_from']);
        $this->assertSame('2025-12-03T10:00:00.000+00:00', $body['expiration_date_to']);
        $this->assertSame('2025-12-05T10:00:00.000+00:00', $body['date_of_expiration']);
        $this->assertSame(['reference' => $reference, 'preference_id' => '202809963-920c288b', 'amount' => '150.00', 'currency' => 'BRL'], $this->order->payment_metadata['gateway']);
        $this->assertSame([[7, $reference, 0, 300]], $this->scheduled_checks);
    }

    public function test_pay_makes_a_new_reference_each_time(): void
    {
        $this->respond_preference();
        $provider = $this->make_provider();

        $provider->pay($this->order);
        $provider->pay($this->order);

        $this->assertNotSame($this->http_calls[0]['body']['external_reference'], $this->http_calls[1]['body']['external_reference']);
    }

    public function test_payer_comes_from_the_billing_address_with_phone_digits(): void
    {
        $this->respond_preference();

        $this->make_provider()->pay($this->order);

        $this->assertSame([
            'name' => 'Ana',
            'surname' => 'Souza',
            'email' => 'ana@example.com',
            'phone' => ['number' => '5511912345678'],
            'address' => ['street_name' => 'Rua A, 10', 'zip_code' => '01000-000'],
        ], $this->http_calls[0]['body']['payer']);
    }

    public function test_payer_falls_back_to_shipping_then_customer_and_is_cut(): void
    {
        $this->respond_preference();
        foreach (['billing_first_name', 'billing_last_name', 'billing_email', 'billing_phone', 'billing_address_line1', 'billing_postal_code'] as $field) {
            $this->order->{$field} = '';
        }
        $this->order->shipping_first_name = str_repeat('N', 150);
        $this->order->customer_last_name = 'Lima';
        $this->order->customer_email = 'lima@example.com';

        $this->make_provider()->pay($this->order);

        $payer = $this->http_calls[0]['body']['payer'];
        $this->assertSame(str_repeat('N', 100), $payer['name']);
        $this->assertSame('Lima', $payer['surname']);
        $this->assertSame('lima@example.com', $payer['email']);
        $this->assertArrayNotHasKey('phone', $payer);
        $this->assertArrayNotHasKey('address', $payer);
    }

    public function test_pay_sends_clp_without_decimals(): void
    {
        $this->order->currency_code = 'CLP';
        $this->order->invoiced_total = 15000;
        $this->respond_preference(['site_id' => 'MLC']);

        $this->make_provider($this->settings(['country' => 'MLC']))->pay($this->order);

        $this->assertSame(15000, $this->http_calls[0]['body']['items'][0]['unit_price']);
        $this->assertSame('15000', $this->order->payment_metadata['gateway']['amount']);
    }

    public function test_pay_sends_a_whole_cop_amount_without_decimals(): void
    {
        $this->order->currency_code = 'COP';
        $this->order->invoiced_total = 1250000;
        $this->respond_preference(['site_id' => 'MCO']);

        $this->make_provider($this->settings(['country' => 'MCO']))->pay($this->order);

        $this->assertSame(12500, $this->http_calls[0]['body']['items'][0]['unit_price']);
    }

    public function test_pay_refuses_cop_with_cents_without_a_call(): void
    {
        $this->order->currency_code = 'COP';
        $this->order->invoiced_total = 1250050;

        try {
            $this->make_provider($this->settings(['country' => 'MCO']))->pay($this->order);
            $this->fail('pay() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('whole amounts only for COP', $e->getMessage());
        }

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('error', 'could not start the payment of order 7');
    }

    public function test_pay_on_an_http_site_sends_no_auto_return(): void
    {
        $this->respond_preference();

        $this->make_provider(null, 'http://shop.test/wp-json/kirki/payment/webhook/mercado-pago')->pay($this->order);

        $this->assertArrayNotHasKey('auto_return', $this->http_calls[0]['body']);
    }

    public function test_pay_keeps_the_route_on_plain_permalinks(): void
    {
        $this->respond_preference();

        $this->make_provider(null, 'https://shop.test/?rest_route=/kirki/payment/webhook/mercado-pago')->pay($this->order);

        $this->assertSame('https://shop.test/?rest_route=/kirki/payment/webhook/mercado-pago&mercado_pago_return=failure', $this->http_calls[0]['body']['back_urls']['failure']);
    }

    /**
     * @dataProvider pay_refusals
     */
    public function test_pay_refuses_and_logs_before_any_call(string $case, string $message): void
    {
        $settings = $this->settings();
        $enabled = true;

        if ($case === 'disabled') {
            $enabled = false;
        } elseif ($case === 'no token') {
            $settings['access_token'] = '';
        } elseif ($case === 'no country') {
            $settings['country'] = '';
        } else {
            $this->order->currency_code = 'USD';
        }

        try {
            $this->make_provider($settings, static::WEBHOOK_URL, $enabled)->pay($this->order);
            $this->fail('pay() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Mercado Pago Payment Error', $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([], $this->http_calls);
        $this->assert_logged('error', 'could not start the payment of order 7');
    }

    public function pay_refusals(): array
    {
        return [
            'disabled' => ['disabled', 'not enabled'],
            'no token' => ['no token', 'credentials are missing'],
            'no country' => ['no country', 'Select the country'],
            'unsupported currency' => ['currency', 'USD'],
        ];
    }

    /**
     * @dataProvider failed_preferences
     */
    public function test_pay_fails_when_the_preference_fails(int $status, $body, string $message): void
    {
        $this->respond(static::PREFERENCES_PATH, $status, $body);

        try {
            $this->make_provider()->pay($this->order);
            $this->fail('pay() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            $this->assertStringNotContainsString(static::TOKEN, $e->getMessage());
        }

        $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('error', 'could not start the payment of order 7');
    }

    public function failed_preferences(): array
    {
        return [
            'rejected' => [400, ['message' => 'unit_price invalid', 'error' => 'bad_request', 'status' => 400, 'cause' => []], 'unit_price invalid'],
            'bad token' => [401, ['message' => 'invalid access token', 'status' => 401], 'Check the Access Token'],
            'server error' => [500, ['message' => 'internal'], 'did not give a clear result'],
            'no https page' => [201, ['id' => 'P', 'init_point' => 'http://example.com', 'site_id' => 'MLB'], 'did not return a checkout page'],
            'no page' => [201, ['id' => 'P', 'site_id' => 'MLB'], 'did not return a checkout page'],
            'other site' => [201, ['id' => 'P', 'init_point' => 'https://www.mercadopago.com.ar/x', 'site_id' => 'MLA'], 'site MLA, but the settings select site MLB'],
        ];
    }

    public function test_queue_error_does_not_stop_the_payment(): void
    {
        $this->respond_preference();
        $this->dispatch_fails = true;

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assert_logged('error', 'could not schedule a check');
    }

    // Return, confirmation and settlement.

    public function test_success_return_settles_an_approved_payment(): void
    {
        $this->respond_payment();

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame('GET', $this->http_calls[0]['method']);
        $this->assertSame('https://api.mercadopago.com/v1/payments/' . static::PAYMENT_ID, $this->http_calls[0]['url']);
        $this->assertSame('Bearer ' . static::TOKEN, $this->http_calls[0]['headers']['Authorization']);
        $this->assertArrayNotHasKey('X-Idempotency-Key', $this->http_calls[0]['headers']);
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
        $this->assertSame([7], $this->locked_orders);
        $this->assertContains(['set_transaction_id', [7, static::PAYMENT_ID]], $this->order_calls);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(0, $this->count_order_calls('set_payment_provider_fee'));
    }

    public function test_settlement_merges_safe_payment_fields_into_the_metadata(): void
    {
        $this->respond_payment();

        $this->make_provider()->handle_browser_return('success', $this->return_query());

        $gateway = $this->order->payment_metadata['gateway'];
        $this->assertSame(static::REFERENCE, $gateway['reference']);
        $this->assertSame('P1', $gateway['preference_id']);
        $this->assertSame(static::PAYMENT_ID, $gateway['payment_id']);
        $this->assertSame('555', $gateway['merchant_order_id']);
        $this->assertSame('approved', $gateway['status']);
        $this->assertFalse($gateway['live_mode']);
        $this->assertArrayNotHasKey('payer', $gateway);
        $this->assertArrayNotHasKey('card', $gateway);
    }

    public function test_settlement_records_only_the_fees_that_the_merchant_pays(): void
    {
        $this->respond_payment(['fee_details' => [
            ['type' => 'mercadopago_fee', 'amount' => 7.5, 'fee_payer' => 'collector'],
            ['type' => 'financing_fee', 'amount' => 3.2, 'fee_payer' => 'payer'],
            ['type' => 'application_fee', 'amount' => 0.25, 'fee_payer' => 'collector'],
        ]]);

        $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assertContains(['set_payment_provider_fee', [7, 775]], $this->order_calls);
    }

    public function test_return_reads_the_collection_id_when_the_payment_id_is_missing(): void
    {
        $this->respond_payment();

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query(['payment_id' => 'null']));

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    /**
     * @dataProvider mismatched_payments
     */
    public function test_amount_or_currency_mismatch_holds_and_goes_to_the_success_page(array $overrides): void
    {
        $this->respond_payment($overrides);

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assert_logged('critical', 'expected 150.00 BRL');
    }

    public function mismatched_payments(): array
    {
        return [
            'smaller amount' => [['transaction_amount' => 100]],
            'other currency' => [['currency_id' => 'ARS']],
            'no amount' => [['transaction_amount' => null]],
        ];
    }

    public function test_a_held_order_is_not_held_twice(): void
    {
        $this->order->order_status = OrderStatus::ON_HOLD_UNPAID;
        $this->respond_payment(['transaction_amount' => 100]);

        $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assertSame(0, $this->count_order_calls('mark_as_on_hold'));
    }

    /**
     * @dataProvider unmatched_references
     */
    public function test_unmatched_reference_makes_no_call_and_goes_home(string $reference): void
    {
        $response = $this->make_provider()->handle_browser_return('success', $this->return_query(['external_reference' => $reference]));

        $this->assert_redirect($response, static::HOME_URL);
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function unmatched_references(): array
    {
        return [
            'empty' => [''],
            'stale attempt' => ['7-ffffffffffff'],
            'other order' => ['8-a1b2c3d4e5f6'],
            'malformed' => ['7-a1b2c3d4e5f6x'],
            'not hex' => ['7-zzzzzzzzzzzz'],
        ];
    }

    public function test_order_of_another_provider_changes_nothing(): void
    {
        $this->order->payment_provider = 'stripe';

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::HOME_URL);
        $this->assertSame([], $this->http_calls);
    }

    public function test_payment_of_another_attempt_goes_home(): void
    {
        $this->respond_payment(['external_reference' => '7-ffffffffffff']);

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::HOME_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'does not belong to order 7');
    }

    public function test_reload_of_a_paid_order_does_not_pay_again(): void
    {
        $this->prepare_paid_order();
        $this->respond_payment();

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_second_payment_on_a_paid_order_is_logged(): void
    {
        $this->prepare_paid_order();
        $this->order->payment_metadata = ['gateway' => ['reference' => static::REFERENCE, 'payment_id' => '111']];
        $this->respond_payment();

        $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'Check for a double payment');
    }

    /**
     * @dataProvider settled_statuses
     */
    public function test_settled_order_does_not_change(string $status): void
    {
        $this->prepare_paid_order();
        $this->order->payment_status = $status;
        $this->respond_payment();

        $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assertSame([], $this->order_calls);
    }

    public function settled_statuses(): array
    {
        return [
            'partially refunded' => [PaymentStatus::PARTIALLY_REFUNDED],
            'refunding' => [PaymentStatus::REFUNDING],
            'refunded' => [PaymentStatus::REFUNDED],
        ];
    }

    public function test_payment_for_a_cancelled_order_is_not_paid(): void
    {
        $this->order->order_status = OrderStatus::UNPAID_CANCELLED;
        $this->respond_payment();

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'Refund it in the Mercado Pago dashboard');
    }

    public function test_another_request_that_settled_first_wins_under_the_lock(): void
    {
        $this->respond_payment();
        $this->after_lock = function () {
            $this->order->payment_status = PaymentStatus::PAID;
            $this->order->payment_metadata = ['gateway' => ['reference' => static::REFERENCE, 'payment_id' => static::PAYMENT_ID]];
        };

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    /**
     * @dataProvider open_statuses
     */
    public function test_open_payment_changes_nothing_and_goes_to_the_success_page(string $status): void
    {
        $this->respond_payment(['status' => $status, 'status_detail' => 'pending_review_manual']);

        $response = $this->make_provider()->handle_browser_return('pending', $this->return_query(['status' => $status]));

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->db_calls);
    }

    public function open_statuses(): array
    {
        return [
            'pending' => ['pending'],
            'in process' => ['in_process'],
            'authorized' => ['authorized'],
        ];
    }

    public function test_success_return_with_a_rejected_payment_is_not_paid(): void
    {
        $this->respond_payment(['status' => 'rejected', 'status_detail' => 'cc_rejected_other_reason']);

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function test_charged_back_payment_changes_nothing_and_is_logged(): void
    {
        $this->respond_payment(['status' => 'charged_back']);

        $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'has the status charged_back');
    }

    /**
     * @dataProvider unclear_payment_answers
     */
    public function test_unclear_payment_answer_goes_to_the_success_page(int $status, $body): void
    {
        $this->respond(static::PAYMENT_PATH, $status, $body);

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'has no confirmed result');
    }

    public function unclear_payment_answers(): array
    {
        return [
            'server error' => [502, ['message' => 'bad gateway']],
            'rate limit' => [429, ['message' => 'too many requests']],
            'not json' => [200, null],
            'connection error' => [0, null],
        ];
    }

    public function test_unknown_payment_id_goes_to_the_failed_page(): void
    {
        $this->respond(static::PAYMENT_PATH, 404, ['message' => 'Payment not found', 'status' => 404]);

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function test_settlement_error_rolls_back_and_goes_to_the_success_page(): void
    {
        $this->respond_payment();
        $this->fail_on = 'mark_payment_as_paid';

        $response = $this->make_provider()->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(['transaction', 'rollback'], $this->db_calls_summary());
        $this->assert_logged('critical', 'did not update');
    }

    public function test_any_error_in_the_return_goes_home(): void
    {
        $response = $this->make_provider($this->settings(['access_token' => '']))->handle_browser_return('success', $this->return_query());

        $this->assert_redirect($response, static::HOME_URL);
        $this->assert_logged('critical', 'browser return failed');
    }

    // Failure.

    public function test_failure_return_with_only_rejected_payments_fails_the_order(): void
    {
        $this->respond_payment(['status' => 'rejected']);
        $this->respond_search([$this->payment(['status' => 'rejected']), $this->payment(['id' => 2, 'status' => 'cancelled'])]);

        $response = $this->make_provider()->handle_browser_return('failure', $this->return_query(['status' => 'rejected']));

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame([7], $this->locked_orders);
        $this->assertStringContainsString('/v1/payments/search?external_reference=' . static::REFERENCE . '&sort=date_created&criteria=desc', $this->http_calls[1]['url']);
    }

    public function test_failure_return_settles_an_approved_retry(): void
    {
        $this->respond_payment(['status' => 'rejected']);
        $this->respond_search([$this->payment(['id' => 222]), $this->payment(['status' => 'rejected'])]);

        $response = $this->make_provider()->handle_browser_return('failure', $this->return_query());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertContains(['set_transaction_id', [7, '222']], $this->order_calls);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_failure_return_with_an_open_payment_changes_nothing(): void
    {
        $this->respond_payment(['status' => 'rejected']);
        $this->respond_search([$this->payment(['id' => 222, 'status' => 'in_process']), $this->payment(['status' => 'rejected'])]);

        $response = $this->make_provider()->handle_browser_return('failure', $this->return_query());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function test_failure_search_ignores_payments_of_another_attempt(): void
    {
        $this->respond_payment(['status' => 'rejected']);
        $this->respond_search([$this->payment(['id' => 222, 'external_reference' => '7-ffffffffffff'])]);

        $this->make_provider()->handle_browser_return('failure', $this->return_query());

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_failure_search_without_a_clear_result_changes_nothing(): void
    {
        $this->respond_payment(['status' => 'rejected']);
        $this->respond(static::SEARCH_PATH, 503, ['message' => 'unavailable']);

        $response = $this->make_provider()->handle_browser_return('failure', $this->return_query());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function test_forged_failure_on_a_paid_order_keeps_it_paid(): void
    {
        $this->respond_payment(['status' => 'rejected']);
        $this->respond_search([$this->payment(['status' => 'rejected'])]);
        $this->after_lock = function () {
            $this->order->payment_status = PaymentStatus::PAID;
        };

        $response = $this->make_provider()->handle_browser_return('failure', $this->return_query());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_failure_return_without_a_payment_makes_no_call(): void
    {
        $response = $this->make_provider()->handle_browser_return('failure', $this->return_query(['payment_id' => 'null', 'collection_id' => 'null']));

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_pending_return_without_a_payment_goes_to_the_success_page(): void
    {
        $response = $this->make_provider()->handle_browser_return('pending', $this->return_query(['payment_id' => '', 'collection_id' => '']));

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->http_calls);
    }

    public function test_failure_return_of_a_paid_order_without_a_payment_goes_to_the_success_page(): void
    {
        $this->prepare_paid_order();

        $response = $this->make_provider()->handle_browser_return('failure', $this->return_query(['payment_id' => '', 'collection_id' => '']));

        $this->assert_redirect($response, static::SUCCESS_URL);
    }

    // Webhooks.

    public function test_payment_notification_settles_from_the_query_id(): void
    {
        $this->respond_payment();

        $handled = $this->make_provider()->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '{"type":"payment","data":{"id":"999"}}', '', '');

        $this->assertTrue($handled);
        $this->assertSame('https://api.mercadopago.com/v1/payments/' . static::PAYMENT_ID, $this->http_calls[0]['url']);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_payment_notification_settles_from_the_body_id(): void
    {
        $this->respond_payment();

        $handled = $this->make_provider()->handle_notification([], '{"action":"payment.updated","type":"payment","data":{"id":"' . static::PAYMENT_ID . '"}}', '', '');

        $this->assertTrue($handled);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_rejected_payment_notification_does_not_fail_the_order(): void
    {
        $this->respond_payment(['status' => 'rejected']);

        $this->assertTrue($this->make_provider()->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', '', ''));
        $this->assertSame([], $this->order_calls);
        $this->assertCount(1, $this->http_calls);
    }

    public function test_notification_for_a_payment_of_another_integration_is_acknowledged(): void
    {
        $this->respond_payment(['external_reference' => 'woo-123']);

        $this->assertTrue($this->make_provider()->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', '', ''));
        $this->assertSame([], $this->order_calls);
    }

    public function test_legacy_ipn_is_acknowledged_without_a_call(): void
    {
        $this->assertTrue($this->make_provider()->handle_notification(['topic' => 'payment', 'id' => static::PAYMENT_ID], '', '', ''));
        $this->assertSame([], $this->http_calls);
    }

    public function test_other_notification_types_are_acknowledged_without_a_call(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($provider->handle_notification(['data_id' => '555', 'type' => 'merchant_order'], '', '', ''));
        $this->assertTrue($provider->handle_notification(['data_id' => '777', 'type' => 'topic_chargebacks_wh'], '', '', ''));
        $this->assertSame([], $this->http_calls);
        $this->assert_logged('warning', 'topic_chargebacks_wh notification for 777');
    }

    public function test_notification_with_an_invalid_id_makes_no_call(): void
    {
        $this->assertTrue($this->make_provider()->handle_notification(['data_id' => '../1', 'type' => 'payment'], '', '', ''));
        $this->assertSame([], $this->http_calls);
    }

    public function test_notification_without_a_clear_result_asks_for_a_retry(): void
    {
        $this->respond(static::PAYMENT_PATH, 500, ['message' => 'internal']);

        $this->assertFalse($this->make_provider()->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', '', ''));
        $this->assertSame([], $this->order_calls);
    }

    public function test_notification_for_an_unknown_payment_is_acknowledged(): void
    {
        $this->respond(static::PAYMENT_PATH, 404, ['message' => 'Payment not found']);

        $this->assertTrue($this->make_provider()->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', '', ''));
    }

    public function test_bad_signature_is_logged_and_the_payments_api_decides(): void
    {
        $this->respond_payment();

        $handled = $this->make_provider($this->settings(['webhook_secret' => static::SECRET]))
            ->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', 'ts=1,v1=00', 'req-1');

        $this->assertTrue($handled);
        $this->assert_logged('warning', 'has no valid signature');
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_valid_signature_logs_nothing(): void
    {
        $this->respond_payment();
        $signature = 'ts=1742505638683,v1=' . hash_hmac('sha256', 'id:' . static::PAYMENT_ID . ';request-id:req-1;ts:1742505638683;', static::SECRET);

        $this->make_provider($this->settings(['webhook_secret' => static::SECRET]))
            ->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', $signature, 'req-1');

        $this->assertSame([], $this->logs_of('warning'));
    }

    public function test_no_secret_means_no_signature_check(): void
    {
        $this->respond_payment();

        $this->make_provider()->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', '', '');

        $this->assertSame([], $this->logs_of('warning'));
    }

    // Payment checks.

    public function test_check_of_a_settled_order_makes_no_call_and_stops(): void
    {
        $this->prepare_paid_order();

        $this->make_provider()->run_payment_check(7, static::REFERENCE, 0);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_settles_a_late_approval(): void
    {
        $this->respond_search([$this->payment(['id' => 222, 'status' => 'rejected']), $this->payment()]);

        $this->make_provider()->run_payment_check(7, static::REFERENCE, 2);

        $this->assertContains(['set_transaction_id', [7, static::PAYMENT_ID]], $this->order_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_with_no_approved_payment_does_not_fail_and_checks_again(): void
    {
        $this->respond_search([$this->payment(['status' => 'rejected'])]);

        $this->make_provider()->run_payment_check(7, static::REFERENCE, 0);

        $this->assertSame([], $this->order_calls);
        $this->assertSame([[7, static::REFERENCE, 1, 600]], $this->scheduled_checks);
    }

    public function test_check_without_a_clear_result_checks_again(): void
    {
        $this->respond(static::SEARCH_PATH, 502, ['message' => 'bad gateway']);

        $this->make_provider()->run_payment_check(7, static::REFERENCE, 3);

        $this->assertSame([[7, static::REFERENCE, 4, 64800]], $this->scheduled_checks);
    }

    public function test_check_of_an_older_attempt_stops_and_reports_an_approved_payment(): void
    {
        $this->respond_search([$this->payment(['external_reference' => '7-ffffffffffff'])]);

        $this->make_provider()->run_payment_check(7, '7-ffffffffffff', 0);

        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('critical', 'older attempt of order 7');
    }

    public function test_checks_use_every_delay_and_the_last_one_logs(): void
    {
        $this->respond_search([]);
        $provider = $this->make_provider();

        for ($check = 0; $check < count(MercadopagoConstant::PAYMENT_CHECK_DELAYS_SECONDS); $check++) {
            $provider->run_payment_check(7, static::REFERENCE, $check);
        }

        $this->assertSame([600, 2700, 18000, 64800, 86400, 100800], array_column($this->scheduled_checks, 3));
        $this->assert_logged('warning', 'The scheduled checks have ended');
    }

    // Refunds.

    public function test_full_refund_sends_no_amount_and_stays_pending(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(15000);
        $this->recorded_refunds = [$refund];
        $this->respond(static::REFUNDS_PATH, 201, ['id' => 9001, 'payment_id' => (int) static::PAYMENT_ID, 'amount' => 150, 'status' => 'approved']);

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));

        $call = $this->http_calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://api.mercadopago.com/v1/payments/' . static::PAYMENT_ID . '/refunds', $call['url']);
        $this->assertSame('{}', $call['raw_body']);
        $this->assertMatchesRegularExpression('/^kirki-mercado-pago-[a-f0-9]{32}$/', $call['headers']['X-Idempotency-Key']);
        $this->assertSame([['refund_id' => '9001']], $this->refund_updates);
        $this->assertSame([[7, 1, 0, 60]], $this->scheduled_refund_checks);
        $this->assertSame(0, $this->count_order_calls('update_refund'));
    }

    public function test_partial_refund_sends_the_amount(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(5000);
        $this->respond(static::REFUNDS_PATH, 201, ['id' => 9001, 'status' => 'in_process']);

        $this->make_provider()->refund($this->order, $refund);

        $this->assertSame(['amount' => 50], $this->http_calls[0]['body']);
        $this->assertSame([['refund_id' => '9001']], $this->refund_updates);
    }

    public function test_partial_refund_in_clp_has_no_decimals(): void
    {
        $this->prepare_paid_order();
        $this->order->currency_code = 'CLP';
        $this->respond(static::REFUNDS_PATH, 201, ['id' => 9001, 'status' => 'approved']);

        $this->make_provider()->refund($this->order, $this->make_refund(5000));

        $this->assertSame('{"amount":5000}', $this->http_calls[0]['raw_body']);
    }

    public function test_full_amount_after_an_earlier_refund_is_sent_as_an_amount(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(15000, 2);
        $this->recorded_refunds = [$this->make_refund(100, 1), $refund];
        $this->respond(static::REFUNDS_PATH, 201, ['id' => 9001, 'status' => 'approved']);

        $this->make_provider()->refund($this->order, $refund);

        $this->assertSame(['amount' => 150], $this->http_calls[0]['body']);
    }

    /**
     * @dataProvider refused_refunds
     */
    public function test_refused_refund_throws_the_mercado_pago_reason(int $status, array $body, string $message): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUNDS_PATH, $status, $body);

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(5000));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function refused_refunds(): array
    {
        return [
            'too old' => [400, ['message' => 'Payment too old to be refunded', 'status' => 400, 'cause' => [['code' => 2024, 'description' => 'Payment too old to be refunded']]], 'Payment too old to be refunded'],
            'partial unsupported' => [400, ['message' => 'Not valid action', 'cause' => [['code' => 3024, 'description' => 'Partial refund unsupported for this transaction']]], 'Partial refund unsupported'],
            'rejected status' => [201, ['id' => 9001, 'status' => 'rejected'], 'refused the refund: rejected'],
        ];
    }

    /**
     * @dataProvider unclear_refunds
     */
    public function test_unclear_refund_throws_the_same_hour_message(int $status, $body): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUNDS_PATH, $status, $body);

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(5000));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('did not confirm the refund. Try again in the same hour', $e->getMessage());
        }

        $this->assertSame([], $this->refund_updates);
    }

    public function unclear_refunds(): array
    {
        return [
            'timeout' => [0, null],
            'server error' => [500, ['message' => 'internal']],
            'no id' => [201, ['status' => 'approved']],
            'unknown status' => [201, ['id' => 9001, 'status' => 'odd']],
        ];
    }

    public function test_refund_key_is_the_same_on_a_repeat_in_the_same_hour_only(): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUNDS_PATH, 201, ['id' => 9001, 'status' => 'approved']);
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(5000));
        $provider->refund($this->order, $this->make_refund(5000));
        $this->key_window = '2026120211';
        $provider->refund($this->order, $this->make_refund(5000));

        $keys = array_map(fn($call) => $call['headers']['X-Idempotency-Key'], $this->http_calls);
        $this->assertSame($keys[0], $keys[1]);
        $this->assertNotSame($keys[0], $keys[2]);
    }

    public function test_second_partial_refund_gets_a_new_key(): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUNDS_PATH, 201, ['id' => 9001, 'status' => 'approved']);
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(5000, 1));
        $this->recorded_refunds = [$this->make_refund(5000, 1)];
        $provider->refund($this->order, $this->make_refund(5000, 2));

        $this->assertNotSame($this->http_calls[0]['headers']['X-Idempotency-Key'], $this->http_calls[1]['headers']['X-Idempotency-Key']);
    }

    public function test_second_try_after_a_failed_refund_sends_the_same_key(): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUNDS_PATH, 201, ['id' => 9001, 'status' => 'approved']);
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(5000, 1));
        $failed = $this->make_refund(5000, 1);
        $failed->status = RefundStatus::FAILED;
        $this->recorded_refunds = [$failed];
        $provider->refund($this->order, $this->make_refund(5000, 2));

        $this->assertSame($this->http_calls[0]['headers']['X-Idempotency-Key'], $this->http_calls[1]['headers']['X-Idempotency-Key']);
    }

    public function test_refund_without_a_payment_id_throws_without_a_call(): void
    {
        $this->expectExceptionMessage('no Mercado Pago payment to refund');

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(5000));
        } finally {
            $this->assertSame([], $this->http_calls);
        }
    }

    // Refund checks.

    public function test_refund_check_completes_an_approved_refund(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond(static::REFUNDS_PATH . '/9001', 200, ['id' => 9001, 'status' => 'approved']);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame('GET', $this->http_calls[0]['method']);
        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    /**
     * @dataProvider failed_refund_statuses
     */
    public function test_refund_check_fails_a_failed_refund(string $status): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond(static::REFUNDS_PATH . '/9001', 200, ['id' => 9001, 'status' => $status]);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::FAILED, $this->refund_update_status());
        $this->assert_logged('warning', 'as ' . $status);
    }

    public function failed_refund_statuses(): array
    {
        return [
            'rejected' => ['rejected'],
            'cancelled' => ['cancelled'],
        ];
    }

    /**
     * @dataProvider open_refund_answers
     */
    public function test_refund_check_waits_for_a_final_state(int $status, $body): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond(static::REFUNDS_PATH . '/9001', $status, $body);

        $this->make_provider()->run_refund_check(7, 1, 1);

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([[7, 1, 2, 18000]], $this->scheduled_refund_checks);
    }

    public function open_refund_answers(): array
    {
        return [
            'in process' => [200, ['id' => 9001, 'status' => 'in_process']],
            'server error' => [500, ['message' => 'internal']],
        ];
    }

    public function test_refund_check_completes_a_cancelled_refund_that_is_approved(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund(RefundStatus::CANCELLED);
        $this->respond(static::REFUNDS_PATH . '/9001', 200, ['id' => 9001, 'status' => 'approved']);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
    }

    public function test_notification_of_a_refunded_payment_records_every_approved_refund(): void
    {
        $this->prepare_paid_order();
        $this->respond_payment(['status' => 'refunded', 'transaction_amount_refunded' => 150]);
        $this->respond(static::REFUNDS_PATH, 200, [
            ['id' => 9001, 'status' => 'approved', 'amount' => 50],
            ['id' => 9002, 'status' => 'in_process', 'amount' => 10],
            ['id' => 9003, 'status' => 'approved', 'amount' => 99.9],
        ]);

        $this->assertTrue($this->make_provider()->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', '', ''));

        $this->assertSame([
            ['record_gateway_refund', [$this->order, '9001', 5000]],
            ['record_gateway_refund', [$this->order, '9003', 9990]],
        ], $this->order_calls);
    }

    public function test_completed_refund_that_fails_later_becomes_failed(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund(RefundStatus::COMPLETED);
        $this->respond_payment(['status' => 'approved', 'transaction_amount_refunded' => 0]);
        $this->respond(static::REFUNDS_PATH, 200, [['id' => 9001, 'status' => 'rejected', 'amount' => 50]]);

        $this->assertTrue($this->make_provider()->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', '', ''));
        $this->assertSame(RefundStatus::FAILED, $this->refund_update_status());
    }

    public function test_notification_of_a_refunded_payment_asks_for_a_retry_without_a_result(): void
    {
        $this->prepare_paid_order();
        $this->respond_payment(['transaction_amount_refunded' => 50]);
        $this->respond(static::REFUNDS_PATH, 500, null);

        $this->assertFalse($this->make_provider()->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', '', ''));
        $this->assertSame([], $this->order_calls);
    }

    public function test_refund_of_another_payment_of_the_order_is_not_recorded(): void
    {
        $this->prepare_paid_order();
        $this->order->payment_transaction_id = '999';
        $this->respond_payment(['status' => 'refunded', 'transaction_amount_refunded' => 150]);

        $this->assertTrue($this->make_provider()->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', '', ''));
        $this->assertSame([], $this->order_calls);
    }

    public function test_refund_check_stops_for_a_missing_or_settled_row(): void
    {
        $this->prepare_paid_order();
        $provider = $this->make_provider();

        $provider->run_refund_check(7, 1, 0);
        $this->seed_pending_refund(RefundStatus::COMPLETED);
        $provider->run_refund_check(7, 1, 0);
        $this->seed_pending_refund(RefundStatus::PENDING, null);
        $provider->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_last_refund_check_logs_a_warning(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond(static::REFUNDS_PATH . '/9001', 200, ['id' => 9001, 'status' => 'in_process']);

        $this->make_provider()->run_refund_check(7, 1, count(MercadopagoConstant::REFUND_CHECK_DELAYS_SECONDS) - 1);

        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'has no final state');
    }

    // Secrets.

    public function test_no_log_entry_holds_the_token_or_the_secret(): void
    {
        $this->respond(static::PREFERENCES_PATH, 401, ['message' => 'invalid access token']);
        $this->respond(static::PAYMENT_PATH, 500, null);
        $provider = $this->make_provider($this->settings(['webhook_secret' => static::SECRET]));

        try {
            $provider->pay($this->order);
        } catch (Exception $e) {
            $this->assertStringNotContainsString(static::TOKEN, $e->getMessage());
        }
        $provider->handle_browser_return('success', $this->return_query());
        $provider->handle_notification(['data_id' => static::PAYMENT_ID, 'type' => 'payment'], '', 'ts=1,v1=00', 'r');

        $this->assertNotEmpty($this->logs);
        foreach ($this->logs as $log) {
            $this->assertStringNotContainsString(static::TOKEN, $log[1]);
            $this->assertStringNotContainsString(static::SECRET, $log[1]);
            $this->assertStringNotContainsString('Bearer', $log[1]);
            $this->assertStringNotContainsString('api.mercadopago.com', $log[1]);
        }
    }

    // Fakes and helpers.

    public function record_http_call(string $method, string $url, array $headers, $timeout, string $body): void
    {
        $this->http_calls[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'timeout' => $timeout,
            'raw_body' => $body,
            'body' => $body === '' ? null : json_decode($body, true),
        ];
    }

    public function respond_to(string $url)
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        if (!isset($this->responses[$path])) {
            throw new Exception('No fake response for ' . $path);
        }

        // The last queued response repeats.
        [$status, $body] = count($this->responses[$path]) > 1 ? array_shift($this->responses[$path]) : $this->responses[$path][0];

        if ($status === 0) {
            throw new Exception('Connection refused');
        }

        return $this->make_response($status, $body);
    }

    public function handle_order_call(string $method, array $arguments)
    {
        if ($method === 'get_refund') {
            foreach ($this->recorded_refunds as $refund) {
                if ((int) $refund->id === $arguments[1]) {
                    return $refund;
                }
            }

            return null;
        }

        if ($method === $this->fail_on) {
            throw new Exception('boom');
        }

        $this->order_calls[] = [$method, $arguments];

        if ($method === 'mark_payment_as_paid') {
            $this->order->payment_status = PaymentStatus::PAID;
        }

        if ($method === 'mark_payment_as_failed') {
            $this->order->payment_status = PaymentStatus::FAILED;
        }

        if ($method === 'mark_as_on_hold') {
            $this->order->order_status = OrderStatus::ON_HOLD_UNPAID;
        }

        if ($method === 'set_payment_metadata') {
            $this->order->payment_metadata = ['gateway' => json_decode($arguments[1], true)];
        }

        if ($method === 'update_refund') {
            $this->refund_updates[] = $arguments[0];
        }

        return true;
    }

    protected function bind_fakes(): void
    {
        $this->bind_money_dependencies('BRL');

        $test = $this;

        $http = new class($test) {
            protected $test;
            protected $headers = [];
            protected $timeout = null;
            protected $body = '';
            protected $content_type = null;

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
                $this->content_type = $type;

                return $this;
            }

            public function get(string $url, $query = null)
            {
                $this->test->record_http_call('GET', $url, $this->headers, $this->timeout, '');

                return $this->test->respond_to($url);
            }

            public function post(string $url, $data = [])
            {
                $this->test->record_http_call('POST', $url, array_merge($this->headers, ['content-type' => $this->content_type]), $this->timeout, (string) $this->body);

                return $this->test->respond_to($url);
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

        $orders = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function __call($method, $arguments)
            {
                return $this->test->handle_order_call($method, $arguments);
            }
        };

        $db = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function __call($method, $arguments)
            {
                $this->test->db_calls[] = ['begin_transaction' => 'transaction', 'commit' => 'commit', 'rollback' => 'rollback'][$method];
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => new $http($test));
        $container->bind('log', fn() => $log);
        $container->bind('db', fn() => $db);
        $container->bind(OrderManager::class, fn() => $orders);
        $container->bind('money', fn() => new MoneyManager());

        $this->set_container_instance($container);

        $site_router = new class {
            public function url($name, $params = [])
            {
                return 'https://shop.test/' . $name;
            }
        };

        $router = new \ReflectionProperty(Route::class, 'site_router');
        $router->setAccessible(true);
        $router->setValue(null, $site_router);
    }

    protected function make_response(int $status, $body)
    {
        return new class($status, $body) {
            protected $status;
            protected $body;

            public function __construct($status, $body)
            {
                $this->status = $status;
                $this->body = $body;
            }

            public function status()
            {
                return $this->status;
            }

            public function json($key = null, $default = null)
            {
                return $this->body;
            }
        };
    }

    protected function respond(string $path, int $status, $body): void
    {
        $this->responses[$path][] = [$status, $body];
    }

    protected function payment(array $overrides = []): array
    {
        return array_replace_recursive([
            'id' => (int) static::PAYMENT_ID,
            'status' => 'approved',
            'status_detail' => 'accredited',
            'external_reference' => static::REFERENCE,
            'transaction_amount' => 150,
            'currency_id' => 'BRL',
            'payment_method_id' => 'visa',
            'payment_type_id' => 'credit_card',
            'live_mode' => false,
            'date_approved' => '2026-12-02T10:00:00.000-03:00',
            'order' => ['id' => 555, 'type' => 'mercadopago'],
            'payer' => ['email' => 'buyer@example.com'],
            'card' => ['last_four_digits' => '3704'],
            'fee_details' => [],
        ], $overrides);
    }

    protected function respond_payment(array $overrides = []): void
    {
        $this->respond(static::PAYMENT_PATH, 200, $this->payment($overrides));
    }

    protected function respond_search(array $payments): void
    {
        $this->respond(static::SEARCH_PATH, 200, ['paging' => ['total' => count($payments), 'limit' => 30, 'offset' => 0], 'results' => $payments]);
    }

    protected function respond_preference(array $overrides = []): void
    {
        $this->respond(static::PREFERENCES_PATH, 201, array_merge([
            'id' => '202809963-920c288b',
            'init_point' => 'https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=202809963-920c288b',
            'site_id' => 'MLB',
        ], $overrides));
    }

    protected function return_query(array $overrides = []): array
    {
        return array_merge([
            'collection_id' => static::PAYMENT_ID,
            'collection_status' => 'approved',
            'payment_id' => static::PAYMENT_ID,
            'status' => 'approved',
            'external_reference' => static::REFERENCE,
            'merchant_order_id' => '555',
            'preference_id' => '202809963-920c288b',
        ], $overrides);
    }

    protected function settings(array $overrides = []): array
    {
        return array_merge([
            'access_token' => static::TOKEN,
            'country' => 'MLB',
            'webhook_secret' => '',
        ], $overrides);
    }

    protected function make_provider(?array $settings = null, string $webhook_url = self::WEBHOOK_URL, bool $enabled = true): Mercadopago
    {
        $provider = new class($this, $webhook_url) extends Mercadopago {
            protected $test;
            protected $test_webhook_url;

            public function __construct($test, $webhook_url)
            {
                $this->test = $test;
                $this->test_webhook_url = $webhook_url;
                $this->id = 'mercado-pago';
                $this->title = 'Mercado Pago';
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return $this->test_webhook_url;
            }

            protected function now(): int
            {
                return MercadopagoTest::NOW;
            }

            protected function dispatch_payment_check(int $order_id, string $reference, int $check, int $delay): void
            {
                if ($this->test->dispatch_fails) {
                    throw new Exception('queue table is missing');
                }

                $this->test->scheduled_checks[] = [$order_id, $reference, $check, $delay];
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void
            {
                $this->test->scheduled_refund_checks[] = [$order_id, $refund_id, $check, $delay];
            }

            protected function refund_key_window(): string
            {
                return $this->test->key_window;
            }
        };

        $base = \Kirki\Ecommerce\App\Payment\PaymentProvider::class;
        $order_service = new class($this) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function lock_order(int $id)
            {
                $this->test->locked_orders[] = $id;

                if ($this->test->after_lock) {
                    ($this->test->after_lock)();
                }
            }

            public function find_order_or_fail(int $id)
            {
                if ($id !== (int) $this->test->order->id) {
                    throw new Exception('Order not found.');
                }

                return $this->test->order;
            }
        };

        foreach (['settings' => $settings ?? $this->settings(), 'is_enabled' => $enabled, 'order_service' => $order_service] as $name => $value) {
            $property = new \ReflectionProperty($base, $name);
            $property->setAccessible(true);
            $property->setValue($provider, $value);
        }

        return $provider;
    }

    protected function make_order(): Order
    {
        $order = new class($this) extends Order {
            protected $mercadopago_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->mercadopago_test = $test;
            }

            public function refunds()
            {
                return new class($this->mercadopago_test) {
                    protected $test;

                    public function __construct($test)
                    {
                        $this->test = $test;
                    }

                    public function get()
                    {
                        return $this->test->recorded_refunds;
                    }
                };
            }
        };

        $order->id = 7;
        $order->uuid = static::UUID;
        $order->order_number = '1007';
        $order->payment_provider = 'mercado-pago';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'BRL';
        $order->invoiced_total = 15000;
        $order->billing_first_name = 'Ana';
        $order->billing_last_name = 'Souza';
        $order->billing_email = 'ana@example.com';
        $order->billing_phone = '+55 (11) 91234-5678';
        $order->billing_address_line1 = 'Rua A, 10';
        $order->billing_postal_code = '01000-000';
        $order->items = [
            (object) ['product_name' => 'Camisa', 'quantity' => 2],
            (object) ['product_name' => 'Chapéu', 'quantity' => 1],
        ];
        $order->payment_metadata = ['gateway' => ['reference' => static::REFERENCE, 'preference_id' => 'P1', 'amount' => '150.00', 'currency' => 'BRL']];

        return $order;
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $mercadopago_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->mercadopago_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->mercadopago_test->refund_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';

        return $refund;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING, ?string $reference = '9001'): void
    {
        $refund = $this->make_refund(5000);
        $refund->status = $status;
        $refund->refund_id = $reference;
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
    }

    protected function prepare_paid_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = static::PAYMENT_ID;
        $this->order->payment_metadata = ['gateway' => ['reference' => static::REFERENCE, 'payment_id' => static::PAYMENT_ID]];
    }

    protected function refund_update_status(): ?string
    {
        foreach ($this->refund_updates as $update) {
            if (is_object($update) && isset($update->status)) {
                return $update->status;
            }
        }

        return null;
    }

    protected function call(object $object, string $method, array $arguments)
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($object, $arguments);
    }

    protected function count_order_calls(string $method): int
    {
        return count(array_filter($this->order_calls, fn($call) => $call[0] === $method));
    }

    protected function db_calls_summary(): array
    {
        return array_values(array_unique($this->db_calls));
    }

    protected function logs_of(string $level): array
    {
        return array_values(array_filter($this->logs, fn($log) => $log[0] === $level));
    }

    protected function assert_logged(string $level, string $text): void
    {
        foreach ($this->logs as $log) {
            if ($log[0] === $level && strpos($log[1], $text) !== false) {
                $this->addToAssertionCount(1);

                return;
            }
        }

        $this->fail(sprintf('No %s log contains "%s". Logs: %s', $level, $text, wp_json_encode($this->logs)));
    }

    protected function assert_redirect($response, string $url): void
    {
        $this->assertSame(303, $response->get_status());
        $this->assertSame($url, $response->get_url());
    }
}
