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
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Flutterwave;
use Kirki\Ecommerce\Payments\FlutterwaveClient;
use Kirki\Ecommerce\Payments\FlutterwaveRejectedException;
use Kirki\Ecommerce\Payments\FlutterwaveUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['FlutterwaveConstant', 'FlutterwaveRejectedException', 'FlutterwaveUnknownResultException', 'FlutterwaveClient', 'FlutterwaveTransactionBuilder', 'Flutterwave'] as $flutterwave_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-flutterwave/src/' . $flutterwave_class . '.php';
}

class FlutterwaveTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/flutterwave';
    const REFERENCE = '7-a1b2c3d4e5f6';
    const TRANSACTION_ID = '285959875';
    const REFUND_ID = '75923';
    const CHECKOUT_URL = 'https://checkout.flutterwave.com/v3/hosted/pay/abc';
    const KEY = 'FLWSECK_TEST-secret';
    const HASH = 'my-secret-hash';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';

    /** @var FlutterwaveClient */
    public $client;

    /** @var array<int, array{0: string, 1: array}> */
    public $client_calls = [];

    /** @var array<string, mixed> */
    public $answers = [];

    /** @var array<int, array{0: string, 1: array}> */
    public $order_calls = [];

    /** @var array<int, array{0: string, 1: string}> */
    public $logs = [];

    /** @var Order */
    public $order;

    /** @var array<int, Refund> */
    public $recorded_refunds = [];

    /** @var array<int, array> */
    public $refund_row_updates = [];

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

        parent::tearDown();
    }

    // Provider and settings.

    public function test_provider_is_online_with_two_secret_fields_and_no_currency_list(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('flutterwave', $provider->id());
        $this->assertFalse($provider->is_offline());
        $this->assertTrue($provider->has_webhook());
        $this->assertSame([], $provider->supported_currencies());
        $this->assertSame(
            ['secret_key' => 'password', 'webhook_secret' => 'password'],
            array_column($provider->admin_fields(), 'type', 'name')
        );
    }

    public function test_settings_keep_special_characters_and_accept_a_partial_save(): void
    {
        $provider = $this->make_provider();

        $sanitized = $this->call($provider, 'sanitize_settings', [['secret_key' => ' a<b&c ', 'webhook_secret' => ' d<e ']]);

        $this->assertSame('a<b&c', $sanitized['secret_key']);
        $this->assertSame('d<e', $sanitized['webhook_secret']);
        $this->assertTrue($this->call($provider, 'validate_settings', [[]]));
    }

    // Starting a payment.

    public function test_pay_creates_the_payment_and_redirects(): void
    {
        $this->answers['create_payment'] = ['link' => static::CHECKOUT_URL];

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame(static::CHECKOUT_URL, $action->value);

        $payload = $this->client_calls[0][1][0];
        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $payload['tx_ref']);
        $this->assertSame('10.50', $payload['amount']);
        $this->assertSame('NGN', $payload['currency']);
        $this->assertSame(static::WEBHOOK_URL . '?flutterwave_return=1', $payload['redirect_url']);
        $this->assertSame(['email' => 'jane@example.com', 'name' => 'Jane Smith', 'phonenumber' => '08012345678'], $payload['customer']);
        $this->assertSame(['order_uuid' => 'uuid-1'], $payload['meta']);
        $this->assertSame(
            ['reference' => $payload['tx_ref'], 'amount' => 1050, 'currency' => 'NGN'],
            $this->order->payment_metadata['gateway']
        );
    }

    /**
     * @dataProvider currency_scales
     */
    public function test_pay_sends_the_amount_at_the_currency_scale(string $currency, int $minor, string $amount): void
    {
        $this->answers['create_payment'] = ['link' => static::CHECKOUT_URL];
        $this->order->currency_code = $currency;
        $this->order->invoiced_total = $minor;

        $this->make_provider()->pay($this->order);

        $this->assertSame($amount, $this->client_calls[0][1][0]['amount']);
    }

    public function currency_scales(): array
    {
        return [['USD', 1050, '10.50'], ['JPY', 1500, '1500'], ['KWD', 1234, '1.234']];
    }

    public function test_customer_falls_back_to_shipping_then_customer(): void
    {
        $this->answers['create_payment'] = ['link' => static::CHECKOUT_URL];
        $this->order->billing_email = '';
        $this->order->billing_first_name = '';
        $this->order->billing_last_name = '';
        $this->order->billing_phone = '';
        $this->order->shipping_first_name = 'John';
        $this->order->customer_email = 'buyer@example.com';

        $this->make_provider()->pay($this->order);

        $this->assertSame(['email' => 'buyer@example.com', 'name' => 'John'], $this->client_calls[0][1][0]['customer']);
    }

    /**
     * @dataProvider failed_starts
     */
    public function test_pay_throws_and_logs_when_the_payment_cannot_start($answer, array $settings, bool $enabled): void
    {
        if ($answer !== null) {
            $this->answers['create_payment'] = $answer;
        }

        try {
            $this->make_provider($settings, $enabled)->pay($this->order);
            $this->fail('No exception.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Flutterwave Payment Error', $e->getMessage());
        }

        $this->assert_logged('error', 'could not start the payment');
        $this->assertSame([], $this->calls_of('set_payment_metadata'));
    }

    public function failed_starts(): array
    {
        $settings = ['secret_key' => self::KEY];

        return [
            'rejected' => [new FlutterwaveRejectedException('Invalid currency'), $settings, true],
            'unknown' => [new FlutterwaveUnknownResultException('No result'), $settings, true],
            'link is not https' => [['link' => 'http://example.com'], $settings, true],
            'no key' => [null, [], true],
            'disabled' => [null, $settings, false],
        ];
    }

    // Return.

    public function test_successful_return_pays_the_order(): void
    {
        $this->respond_transaction();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE, static::TRANSACTION_ID);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(['verify_transaction', [static::TRANSACTION_ID]], $this->client_calls[0]);
        $this->assertSame([[7, static::TRANSACTION_ID]], array_column($this->calls_of('set_transaction_id'), 1));
        $this->assertCount(1, $this->calls_of('mark_payment_as_paid'));
        $this->assertSame([[7, 15]], array_column($this->calls_of('set_payment_provider_fee'), 1));
        $this->assertSame(static::REFERENCE, $this->order->payment_metadata['gateway']['reference']);
        $this->assertSame('FLW-REF', $this->order->payment_metadata['gateway']['flw_ref']);
    }

    public function test_return_without_a_transaction_id_searches_by_reference(): void
    {
        $this->answers['verify_by_reference'] = $this->transaction();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE, '');

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(['verify_by_reference', [static::REFERENCE]], $this->client_calls[0]);
    }

    /**
     * @dataProvider unpaid_returns
     */
    public function test_return_that_does_not_pay_the_order($answer, string $url, int $failed): void
    {
        $this->answers['verify_transaction'] = $answer;

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE, static::TRANSACTION_ID);

        $this->assert_redirect($response, $url);
        $this->assertSame([], $this->calls_of('mark_payment_as_paid'));
        $this->assertCount($failed, $this->calls_of('mark_payment_as_failed'));
    }

    public function unpaid_returns(): array
    {
        $transaction = ['id' => 285959875, 'tx_ref' => self::REFERENCE, 'amount' => 10.5, 'currency' => 'NGN'];

        return [
            'failed' => [$transaction + ['status' => 'failed'], self::FAILED_URL, 1],
            'pending' => [$transaction + ['status' => 'pending'], self::SUCCESS_URL, 0],
            'unknown status' => [$transaction + ['status' => 'odd'], self::FAILED_URL, 0],
            'no transaction' => [new FlutterwaveRejectedException('No transaction was found'), self::FAILED_URL, 0],
            'no clear result' => [new FlutterwaveUnknownResultException('x'), self::SUCCESS_URL, 0],
            'transaction of another attempt' => [array_merge($transaction, ['tx_ref' => '7-000000000000', 'status' => 'successful']), self::FAILED_URL, 0],
        ];
    }

    public function test_return_with_an_unknown_reference_makes_no_call(): void
    {
        $response = $this->make_provider()->handle_browser_return('7-ffffffffffff', static::TRANSACTION_ID);

        $this->assert_redirect($response, static::HOME_URL);
        $this->assertSame([], $this->client_calls);
    }

    public function test_failed_transaction_does_not_fail_a_paid_order(): void
    {
        $this->prepare_paid_order();
        $this->respond_transaction(['status' => 'failed']);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE, static::TRANSACTION_ID);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->calls_of('mark_payment_as_failed'));
    }

    // Settlement.

    /**
     * @dataProvider mismatches
     */
    public function test_wrong_amount_or_currency_holds_the_order_once(array $fields): void
    {
        $this->respond_transaction($fields);
        $provider = $this->make_provider();

        $provider->handle_browser_return(static::REFERENCE, static::TRANSACTION_ID);
        $response = $provider->handle_browser_return(static::REFERENCE, static::TRANSACTION_ID);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertCount(1, $this->calls_of('mark_as_on_hold'));
        $this->assertSame([], $this->calls_of('mark_payment_as_paid'));
        $this->assert_logged('critical', 'does not match order 7');
    }

    public function mismatches(): array
    {
        return [[['amount' => 1]], [['currency' => 'USD']], [['amount' => null]]];
    }

    public function test_a_higher_charged_amount_still_pays_the_order(): void
    {
        $this->respond_transaction(['charged_amount' => 10.65]);

        $this->make_provider()->handle_browser_return(static::REFERENCE, static::TRANSACTION_ID);

        $this->assertCount(1, $this->calls_of('mark_payment_as_paid'));
    }

    public function test_a_repeat_pays_once(): void
    {
        $this->respond_transaction();
        $provider = $this->make_provider();

        $provider->handle_browser_return(static::REFERENCE, static::TRANSACTION_ID);
        $this->assertTrue($provider->handle_notification($this->charge_body(), static::HASH));

        $this->assertCount(1, $this->calls_of('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_a_second_payment_on_a_paid_order_is_logged(): void
    {
        $this->prepare_paid_order();
        $this->respond_transaction(['id' => 999]);

        $this->make_provider()->handle_browser_return(static::REFERENCE, '999');

        $this->assert_logged('critical', 'double payment');
        $this->assertSame([], $this->calls_of('mark_payment_as_paid'));
    }

    public function test_a_refunded_order_stays_refunded(): void
    {
        $this->prepare_paid_order();
        $this->order->payment_status = PaymentStatus::REFUNDED;
        $this->respond_transaction();

        $this->assertTrue($this->make_provider()->handle_notification($this->charge_body(), static::HASH));
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_payment_of_a_cancelled_order_is_logged_and_not_applied(): void
    {
        $this->order->order_status = OrderStatus::UNPAID_CANCELLED;
        $this->respond_transaction();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE, static::TRANSACTION_ID);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assert_logged('critical', 'is cancelled');
        $this->assertSame([], $this->calls_of('mark_payment_as_paid'));
    }

    // Webhook.

    public function test_successful_charge_webhook_pays_the_order(): void
    {
        $this->respond_transaction();

        $this->assertTrue($this->make_provider()->handle_notification($this->charge_body(), static::HASH));

        $this->assertCount(1, $this->calls_of('mark_payment_as_paid'));
    }

    /**
     * @dataProvider bad_hashes
     */
    public function test_webhook_without_the_correct_hash_is_rejected(string $hash, array $settings): void
    {
        $this->respond_transaction();

        $this->assertFalse($this->make_provider($settings)->handle_notification($this->charge_body(), $hash));
        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function bad_hashes(): array
    {
        $settings = ['secret_key' => self::KEY, 'webhook_secret' => self::HASH];

        return [
            'wrong' => ['other', $settings],
            'missing' => ['', $settings],
            'none saved' => ['', ['secret_key' => self::KEY]],
        ];
    }

    /**
     * @dataProvider ignored_bodies
     */
    public function test_ignored_webhook_is_acknowledged_without_a_call(string $body): void
    {
        $this->assertTrue($this->make_provider()->handle_notification($body, static::HASH));
        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function ignored_bodies(): array
    {
        return [
            'not JSON' => ['nope'],
            'failed charge' => ['{"event":"charge.completed","data":{"id":1,"tx_ref":"' . self::REFERENCE . '","status":"failed"}}'],
            'another event' => ['{"event":"transfer.completed","data":{"id":1,"status":"successful"}}'],
            'unknown reference' => ['{"event":"charge.completed","data":{"id":1,"tx_ref":"7-ffffffffffff","status":"successful"}}'],
        ];
    }

    public function test_webhook_with_no_clear_result_asks_for_a_retry(): void
    {
        $this->answers['verify_transaction'] = new FlutterwaveUnknownResultException('x');

        $this->assertFalse($this->make_provider()->handle_notification($this->charge_body(), static::HASH));
    }

    public function test_webhook_never_fails_an_order(): void
    {
        $this->respond_transaction(['status' => 'failed']);

        $this->assertTrue($this->make_provider()->handle_notification($this->charge_body(), static::HASH));
        $this->assertSame([], $this->calls_of('mark_payment_as_failed'));
    }

    // Refunds.

    public function test_refund_stores_the_refund_id_and_stays_pending(): void
    {
        $this->prepare_paid_order();
        $this->answers['refund_transaction'] = ['id' => 75923, 'status' => 'completed'];

        $this->assertTrue($this->make_provider()->refund($this->order, $this->make_refund(500)));

        $this->assertSame(['refund_transaction', [static::TRANSACTION_ID, '5.00']], $this->client_calls[0]);
        $this->assertSame([['refund_id' => static::REFUND_ID]], $this->refund_row_updates);
        $this->assertSame([], $this->calls_of('update_refund'));
    }

    /**
     * @dataProvider failed_refunds
     */
    public function test_refund_that_is_not_accepted_throws($answer, string $message): void
    {
        $this->prepare_paid_order();
        $this->answers['refund_transaction'] = $answer;

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(1050));
            $this->fail('No exception.');
        } catch (Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([], $this->refund_row_updates);
    }

    public function failed_refunds(): array
    {
        return [
            'rejected' => [new FlutterwaveRejectedException('Insufficient balance'), 'Insufficient balance'],
            'unknown' => [new FlutterwaveUnknownResultException('x'), 'Check the Flutterwave dashboard'],
            'failed status' => [['id' => 1, 'status' => 'failed'], 'could not refund'],
            'no refund id' => [['status' => 'completed'], 'Check the Flutterwave dashboard'],
        ];
    }

    public function test_refund_without_a_transaction_makes_no_call(): void
    {
        $this->expectException(Exception::class);

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
        } finally {
            $this->assertSame([], $this->client_calls);
        }
    }

    /**
     * @dataProvider refund_webhooks
     */
    public function test_refund_webhook_finishes_the_pending_refund(string $status, ?string $expected): void
    {
        $this->seed_pending_refund();

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_body($status), static::HASH));

        $updates = $this->calls_of('update_refund');
        $this->assertSame($expected, $updates ? $updates[0][1][0]->status : null);
        $this->assertSame([], $this->client_calls);
    }

    public function refund_webhooks(): array
    {
        return [
            'completed' => ['completed', RefundStatus::COMPLETED],
            'completed mobile money' => ['completed-momo', RefundStatus::COMPLETED],
            'failed' => ['failed', RefundStatus::FAILED],
            'still pending' => ['pending-momo', null],
        ];
    }

    public function test_refund_webhook_inside_a_data_wrapper_works(): void
    {
        $this->seed_pending_refund();
        $body = '{"event":"refund.completed","data":' . $this->refund_body('completed') . '}';

        $this->make_provider()->handle_notification($body, static::HASH);

        $this->assertCount(1, $this->calls_of('update_refund'));
    }

    /**
     * @dataProvider unmatched_refunds
     */
    public function test_refund_webhook_with_no_open_match_changes_no_stored_refund(string $status, string $refund_id, string $provider): void
    {
        $this->seed_pending_refund($status, $refund_id);
        $this->order->payment_provider = $provider;

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_body('completed'), static::HASH));
        $this->assertSame([], $this->calls_of('update_refund'));
    }

    public function unmatched_refunds(): array
    {
        return [
            'already completed' => [RefundStatus::COMPLETED, self::REFUND_ID, 'flutterwave'],
            'another refund id' => [RefundStatus::PENDING, '1', 'flutterwave'],
            'order of another gateway' => [RefundStatus::PENDING, self::REFUND_ID, 'paypal'],
        ];
    }

    /**
     * @dataProvider closed_refund_statuses
     */
    public function test_refund_that_succeeds_late_is_completed(string $status): void
    {
        $this->seed_pending_refund($status);

        $this->make_provider()->handle_notification($this->refund_body('completed'), static::HASH);

        $this->assertSame(RefundStatus::COMPLETED, $this->calls_of('update_refund')[0][1][0]->status);
    }

    public function closed_refund_statuses(): array
    {
        return ['cancelled' => [RefundStatus::CANCELLED], 'failed' => [RefundStatus::FAILED]];
    }

    public function test_completed_refund_that_fails_later_becomes_failed(): void
    {
        $this->seed_pending_refund(RefundStatus::COMPLETED);

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_body('failed'), static::HASH));
        $this->assertSame(RefundStatus::FAILED, $this->calls_of('update_refund')[0][1][0]->status);
    }

    public function test_refund_made_in_the_dashboard_is_recorded(): void
    {
        $this->prepare_paid_order();
        $provider = $this->make_provider();

        $provider->handle_notification($this->refund_body('failed'), static::HASH);
        $this->assertSame([], $this->calls_of('record_gateway_refund'));

        $provider->handle_notification($this->refund_body('completed'), static::HASH);
        $this->assertSame([['record_gateway_refund', [$this->order, static::REFUND_ID, 500]]], $this->calls_of('record_gateway_refund'));
    }

    // Helpers.

    public function client_answer(string $method, array $arguments)
    {
        $this->client_calls[] = [$method, $arguments];

        if (!array_key_exists($method, $this->answers)) {
            throw new Exception('No fake answer for ' . $method);
        }

        if ($this->answers[$method] instanceof \Throwable) {
            throw $this->answers[$method];
        }

        return $this->answers[$method];
    }

    public function handle_order_call(string $method, array $arguments)
    {
        if ($method === 'find_by_transaction_id') {
            return $arguments[0] === (string) $this->order->payment_transaction_id ? $this->order : null;
        }

        $this->order_calls[] = [$method, $arguments];

        if ($method === 'mark_payment_as_paid') {
            $this->order->payment_status = PaymentStatus::PAID;
        }

        if ($method === 'mark_as_on_hold') {
            $this->order->order_status = OrderStatus::ON_HOLD_UNPAID;
        }

        if ($method === 'set_transaction_id') {
            $this->order->payment_transaction_id = $arguments[1];
        }

        if ($method === 'set_payment_metadata') {
            $this->order->payment_metadata = ['gateway' => json_decode($arguments[1], true)];
        }

        return true;
    }

    protected function bind_fakes(): void
    {
        $this->bind_money_dependencies('NGN');

        $test = $this;

        $this->client = new class($test) extends FlutterwaveClient {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function create_payment(array $payload): array
            {
                return $this->test->client_answer('create_payment', [$payload]);
            }

            public function verify_transaction(string $transaction_id): array
            {
                return $this->test->client_answer('verify_transaction', [$transaction_id]);
            }

            public function verify_by_reference(string $reference): array
            {
                return $this->test->client_answer('verify_by_reference', [$reference]);
            }

            public function refund_transaction(string $transaction_id, string $amount): array
            {
                return $this->test->client_answer('refund_transaction', [$transaction_id, $amount]);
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

        $db = new class {
            public function __call($method, $arguments)
            {
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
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

    protected function make_provider(?array $settings = null, bool $enabled = true): Flutterwave
    {
        $provider = new class($this) extends Flutterwave {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = 'flutterwave';
                $this->settings_key = 'flutterwave';
                $this->title = 'Flutterwave';
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return FlutterwaveTest::WEBHOOK_URL;
            }

            protected function make_client(string $secret_key): FlutterwaveClient
            {
                return $this->test->client;
            }
        };

        $order_service = new class($this) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function lock_order(int $id)
            {
            }

            public function find_order_or_fail(int $id)
            {
                if ($id !== (int) $this->test->order->id) {
                    throw new Exception('Order not found.');
                }

                return $this->test->order;
            }
        };

        $values = [
            'settings' => $settings ?? ['secret_key' => static::KEY, 'webhook_secret' => static::HASH],
            'is_enabled' => $enabled,
            'order_service' => $order_service,
        ];

        foreach ($values as $name => $value) {
            $property = new \ReflectionProperty(\Kirki\Ecommerce\App\Payment\PaymentProvider::class, $name);
            $property->setAccessible(true);
            $property->setValue($provider, $value);
        }

        return $provider;
    }

    protected function make_order(): Order
    {
        $order = new class($this) extends Order {
            protected $flutterwave_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->flutterwave_test = $test;
            }

            public function refunds()
            {
                return new class($this->flutterwave_test) {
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
        $order->uuid = 'uuid-1';
        $order->order_number = '1007';
        $order->payment_provider = 'flutterwave';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->payment_transaction_id = '';
        $order->currency_code = 'NGN';
        $order->invoiced_total = 1050;
        $order->billing_first_name = 'Jane';
        $order->billing_last_name = 'Smith';
        $order->billing_email = 'jane@example.com';
        $order->billing_phone = '08012345678';
        $order->shipping_first_name = '';
        $order->shipping_last_name = '';
        $order->shipping_email = '';
        $order->shipping_phone = '';
        $order->customer_first_name = '';
        $order->customer_last_name = '';
        $order->customer_email = '';
        $order->customer_phone = '';
        $order->payment_metadata = ['gateway' => ['reference' => static::REFERENCE, 'amount' => 1050, 'currency' => 'NGN']];

        return $order;
    }

    protected function make_refund(int $minor): Refund
    {
        $refund = new class($this) extends Refund {
            protected $flutterwave_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->flutterwave_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->flutterwave_test->refund_row_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = 1;
        $refund->order_id = 7;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';

        return $refund;
    }

    protected function prepare_paid_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = static::TRANSACTION_ID;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING, string $refund_id = self::REFUND_ID): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(500);
        $refund->status = $status;
        $refund->refund_id = $refund_id;
        $this->recorded_refunds = [$refund];
    }

    protected function transaction(array $overrides = []): array
    {
        return array_replace([
            'id' => 285959875,
            'tx_ref' => static::REFERENCE,
            'flw_ref' => 'FLW-REF',
            'status' => 'successful',
            'amount' => 10.5,
            'charged_amount' => 10.5,
            'currency' => 'NGN',
            'app_fee' => 0.15,
            'payment_type' => 'card',
        ], $overrides);
    }

    protected function respond_transaction(array $overrides = []): void
    {
        $this->answers['verify_transaction'] = $this->transaction($overrides);
    }

    protected function charge_body(): string
    {
        return (string) wp_json_encode(['event' => 'charge.completed', 'data' => $this->transaction()]);
    }

    protected function refund_body(string $status): string
    {
        return (string) wp_json_encode([
            'id' => (int) static::REFUND_ID,
            'AmountRefunded' => 5,
            'status' => $status,
            'TransactionId' => (int) static::TRANSACTION_ID,
        ]);
    }

    protected function call(object $object, string $method, array $arguments)
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($object, $arguments);
    }

    protected function calls_of(string $method): array
    {
        return array_values(array_filter($this->order_calls, fn($call) => $call[0] === $method));
    }

    protected function logs_of(string $level): array
    {
        return array_values(array_filter($this->logs, fn($log) => $log[0] === $level));
    }

    protected function assert_logged(string $level, string $text): void
    {
        foreach ($this->logs_of($level) as $log) {
            if (strpos($log[1], $text) !== false) {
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
