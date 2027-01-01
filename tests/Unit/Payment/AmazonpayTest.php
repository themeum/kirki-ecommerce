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
use Kirki\Ecommerce\Payments\Amazonpay;
use Kirki\Ecommerce\Payments\AmazonpayConstant;
use Kirki\Ecommerce\Payments\AmazonpayNotificationVerifier;
use Kirki\Ecommerce\Payments\AmazonpayPaymentCheckJob;
use Kirki\Ecommerce\Payments\AmazonpayRefundCheckJob;
use Kirki\Ecommerce\Payments\AmazonpaySigner;
use Kirki\Ecommerce\Payments\AmazonpayTransactionBuilder;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['AmazonpayConstant', 'AmazonpayRejectedException', 'AmazonpayUnknownResultException', 'AmazonpaySigner', 'AmazonpayClient', 'AmazonpayTransactionBuilder', 'AmazonpayNotificationVerifier', 'AmazonpayPaymentCheckJob', 'AmazonpayRefundCheckJob', 'Amazonpay'] as $amazonpay_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-amazon-pay/src/' . $amazonpay_class . '.php';
}

class AmazonpayTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/amazon-pay';
    const UUID = 'uuid-1';
    const ATTEMPT = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
    const SESSION_ID = 'S01-1111111-2222222-Cs333333';
    const CHARGE_ID = 'S01-1111111-2222222-C444444';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';
    const SESSION_PATH = '/checkoutSessions/' . self::SESSION_ID;
    const COMPLETE_PATH = '/checkoutSessions/' . self::SESSION_ID . '/complete';
    const CHARGE_PATH = '/charges/' . self::CHARGE_ID;
    const REFUNDS_PATH = '/refunds';

    /** @var string */
    protected static $private_key = '';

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

    /** @var bool */
    public $notification_is_valid = true;

    /** @var string */
    public $key_window = '2026113010';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        static::$private_key = $pem;
    }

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
        unset($GLOBALS['kirki_test_blog_name']);

        parent::tearDown();
    }

    // Provider and settings.

    public function test_provider_is_online_with_id_amazon_pay(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('amazon-pay', $provider->id());
        $this->assertFalse($provider->is_offline());
        $this->assertSame([], $provider->webhook_events());
    }

    /**
     * @dataProvider region_currencies
     */
    public function test_supported_currencies_follow_the_region(string $region, array $expected): void
    {
        $provider = $this->make_provider(array_merge($this->settings(), ['region' => $region]));

        $this->assertSame($expected, $provider->supported_currencies());
    }

    public function region_currencies(): array
    {
        $multi = ['AUD', 'GBP', 'DKK', 'EUR', 'HKD', 'JPY', 'NZD', 'NOK', 'ZAR', 'SEK', 'CHF', 'USD'];

        return [
            'us' => ['us', ['USD']],
            'jp' => ['jp', ['JPY']],
            'uk' => ['uk', $multi],
            'eu' => ['eu', $multi],
            'unknown region uses us' => ['mars', ['USD']],
        ];
    }

    public function test_us_region_does_not_accept_eur(): void
    {
        $provider = $this->make_provider();

        $this->assertFalse($provider->supports_currency('EUR'));
        $this->assertTrue($provider->supports_currency('usd'));
    }

    public function test_missing_sandbox_value_uses_the_sandbox_environment(): void
    {
        $settings = $this->settings();
        unset($settings['sandbox']);
        $this->respond(static::SESSION_PATH, 200, $this->session(['statusDetails' => ['state' => 'Canceled', 'reasonCode' => 'BuyerCanceled']]));

        $this->make_provider($settings)->handle_browser_return('result', $this->result_query());

        $this->assertStringStartsWith('https://pay-api.amazon.com/sandbox/v2/', $this->http_calls[0]['url']);
    }

    public function test_sandbox_off_uses_the_live_environment(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session(['statusDetails' => ['state' => 'Canceled', 'reasonCode' => 'BuyerCanceled']]));

        $this->make_provider(array_merge($this->settings(), ['sandbox' => false]))->handle_browser_return('result', $this->result_query());

        $this->assertStringStartsWith('https://pay-api.amazon.com/live/v2/', $this->http_calls[0]['url']);
    }

    public function test_settings_rebuild_a_private_key_without_line_breaks(): void
    {
        $provider = $this->make_provider();

        $settings = array_merge($this->settings(), ['private_key' => str_replace("\n", '', static::$private_key)]);
        // The BOOL rule needs a WordPress function that the unit suite does not load.
        unset($settings['sandbox']);

        $sanitized = $this->call($provider, 'sanitize_settings', [$settings]);

        $this->assertSame(trim(static::$private_key), trim($sanitized['private_key']));
        $this->assertTrue($this->call($provider, 'validate_settings', [$sanitized]));
    }

    public function test_settings_reject_text_that_is_not_a_private_key(): void
    {
        $provider = $this->make_provider();

        try {
            $this->call($provider, 'validate_settings', [array_merge($this->settings(), ['private_key' => 'not a key'])]);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('private_key', $e->get_errors());
        }
    }

    /**
     * @dataProvider key_environment_mismatches
     */
    public function test_settings_reject_a_key_prefix_for_the_other_environment(string $public_key_id, bool $sandbox): void
    {
        $provider = $this->make_provider();

        try {
            $this->call($provider, 'validate_settings', [array_merge($this->settings(), ['public_key_id' => $public_key_id, 'sandbox' => $sandbox])]);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('public_key_id', $e->get_errors());
        }
    }

    public function key_environment_mismatches(): array
    {
        return [
            'sandbox key, sandbox off' => ['SANDBOX-AAAA', false],
            'live key, sandbox on' => ['LIVE-AAAA', true],
        ];
    }

    public function test_settings_accept_a_matching_key_prefix_and_partial_saves(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($this->call($provider, 'validate_settings', [['public_key_id' => 'SANDBOX-AAAA', 'sandbox' => true]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['public_key_id' => 'LIVE-AAAA', 'sandbox' => false]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [[]]));
    }

    public function test_settings_reject_an_unknown_region(): void
    {
        $this->expectException(ValidationException::class);

        $this->call($this->make_provider(), 'validate_settings', [['region' => 'mars']]);
    }

    public function test_admin_fields_define_the_region_select_and_secret_fields(): void
    {
        $fields = [];

        foreach ($this->make_provider()->admin_fields() as $field) {
            $fields[$field['name']] = $field;
        }

        $this->assertSame(['region', 'merchant_id', 'store_id', 'public_key_id', 'private_key', 'sandbox'], array_keys($fields));
        $this->assertSame('select', $fields['region']['type']);
        $this->assertSame(['us', 'uk', 'eu', 'jp'], array_column($fields['region']['options'], 'value'));
        $this->assertSame('password', $fields['private_key']['type']);
        $this->assertSame('checkbox', $fields['sandbox']['type']);
    }

    // Starting a payment.

    public function test_pay_returns_the_regional_script_and_a_signed_payload(): void
    {
        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::HTML, $action->type);
        $this->assertStringContainsString('<script src="https://static-na.payments-amazon.com/checkout.js"></script>', $action->value);

        $config = $this->init_checkout_config($action->value);
        $payload = json_decode($config['createCheckoutSessionConfig']['payloadJSON'], true);

        $this->assertSame('merchant-1', $config['merchantId']);
        $this->assertSame('USD', $config['ledgerCurrency']);
        $this->assertSame('PayOnly', $config['productType']);
        $this->assertSame('Checkout', $config['placement']);
        $this->assertSame('AMZN-PAY-RSASSA-PSS-V2', $config['createCheckoutSessionConfig']['algorithm']);
        $this->assertSame('PUBKEY1', $config['createCheckoutSessionConfig']['publicKeyId']);
        $this->assertTrue($config['sandbox']);
        $this->assertSame('ProcessOrder', $payload['webCheckoutDetails']['checkoutMode']);
        $this->assertSame('AuthorizeWithCapture', $payload['paymentDetails']['paymentIntent']);
        $this->assertFalse($payload['paymentDetails']['canHandlePendingAuthorization']);
        $this->assertSame(['amount' => '25.00', 'currencyCode' => 'USD'], $payload['paymentDetails']['chargeAmount']);
        $this->assertSame('USD', $payload['paymentDetails']['presentmentCurrency']);
        $this->assertSame('store-1', $payload['storeId']);
        $this->assertSame(['name', 'email'], $payload['scopes']);
        $this->assertSame(static::UUID, $payload['merchantMetadata']['merchantReferenceId']);
        $this->assertSame(static::WEBHOOK_URL . '?amazon_pay_return=result&order=uuid-1', $payload['webCheckoutDetails']['checkoutResultReturnUrl']);
        $this->assertSame(static::WEBHOOK_URL . '?amazon_pay_return=cancel&order=uuid-1', $payload['webCheckoutDetails']['checkoutCancelUrl']);
        $this->assertArrayNotHasKey('addressDetails', $payload);
    }

    public function test_pay_stores_the_attempt_token_that_the_payload_carries(): void
    {
        $action = $this->make_provider()->pay($this->order);
        $payload = json_decode($this->init_checkout_config($action->value)['createCheckoutSessionConfig']['payloadJSON'], true);
        $stored = $this->order->payment_metadata['gateway'];

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $stored['attempt']);
        $this->assertSame($stored['attempt'], $payload['merchantMetadata']['customInformation']);
        $this->assertSame('25.00', $stored['amount']);
        $this->assertSame('USD', $stored['currency']);
    }

    public function test_pay_makes_a_new_attempt_token_each_time(): void
    {
        $provider = $this->make_provider();

        $provider->pay($this->order);
        $first = $this->order->payment_metadata['gateway']['attempt'];
        $provider->pay($this->order);

        $this->assertNotSame($first, $this->order->payment_metadata['gateway']['attempt']);
    }

    public function test_pay_signs_the_exact_payload_string_in_the_page(): void
    {
        $action = $this->make_provider()->pay($this->order);
        $config = $this->init_checkout_config($action->value)['createCheckoutSessionConfig'];

        $this->assertStringNotContainsString('\\', $config['payloadJSON']);
        $this->assertTrue($this->pss_verifies((new AmazonpaySigner('PUBKEY1', static::$private_key))->string_to_sign($config['payloadJSON']), $config['signature']));
    }

    public function test_pay_holds_no_private_key_in_the_output(): void
    {
        $action = $this->make_provider()->pay($this->order);

        $this->assertStringNotContainsString('PRIVATE KEY', $action->value);
        $this->assertStringNotContainsString(substr(str_replace(["\n", '-----BEGIN PRIVATE KEY-----'], '', static::$private_key), 0, 40), $action->value);
    }

    public function test_pay_escapes_a_store_name_with_markup_and_quotes(): void
    {
        $GLOBALS['kirki_test_blog_name'] = 'Ada\'s "Best" </script><script>alert(1)</script> Shop';

        $action = $this->make_provider()->pay($this->order);
        $payload = json_decode($this->init_checkout_config($action->value)['createCheckoutSessionConfig']['payloadJSON'], true);

        $this->assertSame(2, substr_count($action->value, '</script>'));
        $this->assertStringNotContainsString('"', $payload['merchantMetadata']['merchantStoreName']);
        $this->assertLessThanOrEqual(50, mb_strlen($payload['merchantMetadata']['merchantStoreName']));
    }

    public function test_pay_sends_jpy_without_decimals(): void
    {
        $this->bind_money_dependencies('JPY');
        $this->bind_fakes_after_money();
        $this->order->currency_code = 'JPY';
        $this->order->invoiced_total = 1000;

        $action = $this->make_provider(array_merge($this->settings(), ['region' => 'jp']))->pay($this->order);
        $config = $this->init_checkout_config($action->value);
        $payload = json_decode($config['createCheckoutSessionConfig']['payloadJSON'], true);

        $this->assertSame(['amount' => '1000', 'currencyCode' => 'JPY'], $payload['paymentDetails']['chargeAmount']);
        $this->assertSame('JPY', $config['ledgerCurrency']);
        $this->assertSame('ja_JP', $config['checkoutLanguage']);
        $this->assertStringContainsString('static-fe.payments-amazon.com', $action->value);
    }

    public function test_pay_in_the_eu_region_accepts_another_presentment_currency(): void
    {
        $this->order->currency_code = 'GBP';

        $action = $this->make_provider(array_merge($this->settings(), ['region' => 'eu']))->pay($this->order);
        $config = $this->init_checkout_config($action->value);
        $payload = json_decode($config['createCheckoutSessionConfig']['payloadJSON'], true);

        $this->assertSame('EUR', $config['ledgerCurrency']);
        $this->assertSame('GBP', $payload['paymentDetails']['presentmentCurrency']);
        $this->assertSame('en_GB', $config['checkoutLanguage']);
    }

    public function test_pay_sends_the_sandbox_flag_also_for_an_environment_key(): void
    {
        $action = $this->make_provider(array_merge($this->settings(), ['public_key_id' => 'SANDBOX-PUBKEY1']))->pay($this->order);
        $config = $this->init_checkout_config($action->value);

        // Found in the sandbox: without the flag, initCheckout opened live checkout even for a
        // SANDBOX- key, with the key inside the session config, at the top level, or in both.
        $this->assertTrue($config['sandbox']);
        $this->assertSame('SANDBOX-PUBKEY1', $config['createCheckoutSessionConfig']['publicKeyId']);
        $this->assertArrayNotHasKey('publicKeyId', $config);
    }

    public function test_pay_sends_sandbox_false_in_live_mode(): void
    {
        $action = $this->make_provider(array_merge($this->settings(), ['public_key_id' => 'LIVE-PUBKEY1', 'sandbox' => false]))->pay($this->order);

        $this->assertFalse($this->init_checkout_config($action->value)['sandbox']);
    }

    public function test_pay_puts_a_key_without_prefix_in_the_session_config_with_the_sandbox_flag(): void
    {
        $config = $this->init_checkout_config($this->make_provider()->pay($this->order)->value);

        $this->assertArrayNotHasKey('publicKeyId', $config);
        $this->assertSame('PUBKEY1', $config['createCheckoutSessionConfig']['publicKeyId']);
        $this->assertTrue($config['sandbox']);
    }

    public function test_pay_uses_plain_permalink_return_urls(): void
    {
        $action = $this->make_provider(null, 'https://shop.test/?rest_route=/kirki/payment/webhook/amazon-pay')->pay($this->order);
        $payload = json_decode($this->init_checkout_config($action->value)['createCheckoutSessionConfig']['payloadJSON'], true);

        $this->assertSame('https://shop.test/?rest_route=/kirki/payment/webhook/amazon-pay&amazon_pay_return=result&order=uuid-1', $payload['webCheckoutDetails']['checkoutResultReturnUrl']);
    }

    /**
     * @dataProvider pay_refusals
     */
    public function test_pay_refuses_and_logs_before_any_work(string $case, string $message): void
    {
        $settings = $this->settings();
        $enabled = true;

        if ($case === 'disabled') {
            $enabled = false;
        } elseif ($case === 'missing credential') {
            $settings['private_key'] = '';
        } else {
            $this->order->currency_code = 'EUR';
        }

        try {
            $this->make_provider($settings, static::WEBHOOK_URL, $enabled)->pay($this->order);
            $this->fail('An exception was expected.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Amazon Pay Payment Error', $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('error', 'could not start the payment of order 7');
    }

    public function pay_refusals(): array
    {
        return [
            'disabled' => ['disabled', 'not enabled'],
            'missing credential' => ['missing credential', 'credentials are missing'],
            'unsupported currency' => ['unsupported currency', 'EUR'],
        ];
    }

    // Return and settlement.

    public function test_success_return_completes_captures_and_settles(): void
    {
        $this->respond_success_flow();

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(303, $response->get_status());
        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
        $this->assertContains(['set_transaction_id', [7, static::CHARGE_ID]], $this->order_calls);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([7], $this->locked_orders);
        $this->assertSame(['amount' => '25.00', 'currencyCode' => 'USD'], $this->http_calls[1]['body']['chargeAmount']);
        $this->assertSame('POST', $this->http_calls[1]['method']);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_settlement_merges_gateway_data_and_keeps_the_attempt(): void
    {
        $this->respond_success_flow();

        $this->make_provider()->handle_browser_return('result', $this->result_query());

        $gateway = $this->order->payment_metadata['gateway'];
        $this->assertSame(static::ATTEMPT, $gateway['attempt']);
        $this->assertSame(static::SESSION_ID, $gateway['checkoutSessionId']);
        $this->assertSame(static::CHARGE_ID, $gateway['chargeId']);
        $this->assertSame('P1', $gateway['chargePermissionId']);
        $this->assertSame('Captured', $gateway['chargeState']);
    }

    public function test_completed_session_settles_without_a_second_complete(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->completed_session());
        $this->respond(static::CHARGE_PATH, 200, $this->charge());

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertNotContains('POST', array_column($this->http_calls, 'method'));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_reload_after_completion_finds_the_order_through_the_charge(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->respond(static::SESSION_PATH, 200, $this->completed_session());
        $this->respond(static::CHARGE_PATH, 200, $this->charge());

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        // Found in the sandbox: the reload went to the home page while the lookup read only the session.
        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame(['GET', 'GET'], array_column($this->http_calls, 'method'));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_completed_session_whose_charge_names_another_attempt_changes_nothing(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->completed_session());
        $this->respond(static::CHARGE_PATH, 200, $this->charge(['merchantMetadata' => ['customInformation' => 'other-attempt']]));

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::HOME_URL, rtrim($response->get_url(), '/'));
        $this->assertSame([], $this->order_calls);
    }

    public function test_completed_session_whose_charge_has_no_result_schedules_a_check(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->completed_session());
        $this->respond(static::CHARGE_PATH, 503, null);

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame([[7, static::SESSION_ID, 0, 300]], $this->scheduled_checks);
        $this->assertSame([], $this->order_calls);
    }

    public function test_check_settles_a_session_completed_without_metadata(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->completed_session());
        $this->respond(static::CHARGE_PATH, 200, $this->charge());

        $this->make_provider()->run_payment_check(7, static::SESSION_ID, 0);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_reload_of_a_paid_order_makes_no_complete_call(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->respond(static::SESSION_PATH, 200, $this->session());

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertCount(1, $this->http_calls);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    /**
     * @dataProvider foreign_sessions
     */
    public function test_session_for_another_order_or_attempt_changes_nothing(array $metadata, array $query): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session(['merchantMetadata' => $metadata]));

        $response = $this->make_provider()->handle_browser_return('result', array_merge($this->result_query(), $query));

        $this->assertSame(static::HOME_URL, rtrim($response->get_url(), '/'));
        $this->assertCount(1, $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function foreign_sessions(): array
    {
        return [
            'wrong attempt' => [['customInformation' => 'another-attempt'], []],
            'other order reference' => [['merchantReferenceId' => 'uuid-2'], []],
            'return names another order' => [[], ['order' => 'uuid-2']],
            'no attempt' => [['customInformation' => ''], []],
        ];
    }

    public function test_order_of_another_provider_changes_nothing(): void
    {
        $this->order->payment_provider = 'paypal';
        $this->respond(static::SESSION_PATH, 200, $this->session());

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::HOME_URL, rtrim($response->get_url(), '/'));
        $this->assertCount(1, $this->http_calls);
    }

    /**
     * @dataProvider malformed_session_ids
     */
    public function test_missing_or_malformed_session_id_makes_no_call(string $session_id): void
    {
        $response = $this->make_provider()->handle_browser_return('result', ['order' => static::UUID, 'amazonCheckoutSessionId' => $session_id]);

        $this->assertSame(static::HOME_URL, rtrim($response->get_url(), '/'));
        $this->assertSame([], $this->http_calls);
    }

    public function malformed_session_ids(): array
    {
        return [
            'empty' => [''],
            'path' => ['../charges/C1'],
            'query' => ['S01?x=1'],
        ];
    }

    public function test_session_amount_mismatch_is_not_completed_and_holds(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session(['paymentDetails' => ['chargeAmount' => ['amount' => '1.00']]]));

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertCount(1, $this->http_calls);
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assert_logged('critical', 'does not match order 7');
    }

    public function test_session_currency_mismatch_is_not_completed(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session(['paymentDetails' => ['chargeAmount' => ['currencyCode' => 'EUR']]]));

        $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertCount(1, $this->http_calls);
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_complete_amount_mismatch_holds_the_order(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session());
        $this->respond(static::COMPLETE_PATH, 409, ['reasonCode' => 'AmountMismatch', 'message' => 'Amount mismatch']);

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_declined_session_fails_the_payment(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session(['statusDetails' => ['state' => 'Canceled', 'reasonCode' => 'Declined']]));

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame([7], $this->locked_orders);
    }

    /**
     * @dataProvider unchanged_cancel_reasons
     */
    public function test_buyer_cancel_or_expiry_leaves_the_payment_status(string $reason): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session(['statusDetails' => ['state' => 'Canceled', 'reasonCode' => $reason]]));

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame([], $this->order_calls);
    }

    public function unchanged_cancel_reasons(): array
    {
        return [
            'buyer canceled' => ['BuyerCanceled'],
            'expired' => ['Expired'],
        ];
    }

    public function test_complete_refusal_reads_the_session_again(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session());
        $this->respond(static::SESSION_PATH, 200, $this->session(['statusDetails' => ['state' => 'Canceled', 'reasonCode' => 'Declined']]));
        $this->respond(static::COMPLETE_PATH, 422, ['reasonCode' => 'HardDeclined', 'message' => 'Declined']);

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame(['GET', 'POST', 'GET'], array_column($this->http_calls, 'method'));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_invalid_session_status_with_a_completed_session_settles(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session());
        $this->respond(static::SESSION_PATH, 200, $this->session(['statusDetails' => ['state' => 'Completed'], 'chargeId' => static::CHARGE_ID]));
        $this->respond(static::COMPLETE_PATH, 422, ['reasonCode' => 'InvalidCheckoutSessionStatus', 'message' => 'Not open']);
        $this->respond(static::CHARGE_PATH, 200, $this->charge());

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_other_complete_refusal_does_not_change_the_order(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session());
        $this->respond(static::COMPLETE_PATH, 400, ['reasonCode' => 'CurrencyMismatch', 'message' => 'Currency']);

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame([], $this->order_calls);
    }

    public function test_complete_without_a_clear_result_schedules_a_check(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session());
        $this->respond(static::COMPLETE_PATH, 503, null);

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame([], $this->order_calls);
        $this->assertSame([[7, static::SESSION_ID, 0, 300]], $this->scheduled_checks);
        $this->assert_logged('critical', 'no confirmed result');
    }

    public function test_session_read_without_a_clear_result_schedules_a_check(): void
    {
        $this->respond(static::SESSION_PATH, 500, null);

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame([[7, static::SESSION_ID, 0, 300]], $this->scheduled_checks);
    }

    public function test_session_read_without_a_result_for_an_unknown_order_goes_home(): void
    {
        $this->respond(static::SESSION_PATH, 500, null);

        $response = $this->make_provider()->handle_browser_return('result', array_merge($this->result_query(), ['order' => 'uuid-2']));

        $this->assertSame(static::HOME_URL, rtrim($response->get_url(), '/'));
        $this->assertSame([], $this->scheduled_checks);
    }

    /**
     * @dataProvider pending_charge_states
     */
    public function test_charge_that_is_not_captured_yet_is_checked_later(string $state): void
    {
        $this->respond_success_flow($this->charge(['statusDetails' => ['state' => $state]]));

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertCount(1, $this->scheduled_checks);
    }

    public function pending_charge_states(): array
    {
        return [
            'authorization initiated' => ['AuthorizationInitiated'],
            'authorized' => ['Authorized'],
            'capture initiated' => ['CaptureInitiated'],
        ];
    }

    public function test_declined_charge_fails_the_payment(): void
    {
        $this->respond_success_flow($this->charge(['statusDetails' => ['state' => 'Declined', 'reasonCode' => 'HardDeclined']]));

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
    }

    /**
     * @dataProvider capture_mismatches
     */
    public function test_captured_amount_or_currency_mismatch_holds_and_does_not_pay(array $capture): void
    {
        $this->respond_success_flow($this->charge(['captureAmount' => $capture]));

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assert_logged('critical', 'does not match order 7');
        $this->assertSame(['amount' => $capture['amount'], 'currencyCode' => $capture['currencyCode']], $this->order->payment_metadata['gateway']['captureAmount']);
    }

    public function capture_mismatches(): array
    {
        return [
            'less money' => [['amount' => '24.99', 'currencyCode' => 'USD']],
            'other currency' => [['amount' => '25.00', 'currencyCode' => 'EUR']],
        ];
    }

    public function test_atypical_authorization_is_paid_and_on_hold(): void
    {
        $this->respond_success_flow($this->charge(['statusDetails' => ['reasonCode' => 'StopShipmentAtypicalAuth']]));

        $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(['mark_as_on_hold', 'mark_payment_as_paid'], $this->state_calls());
        $this->assert_logged('warning', 'atypical');
    }

    public function test_atypical_authorization_on_a_failed_order_goes_paid_then_hold(): void
    {
        $this->order->payment_status = PaymentStatus::FAILED;
        $this->order->order_status = OrderStatus::FAILED_UNFULFILLED;
        $this->respond_success_flow($this->charge(['statusDetails' => ['reasonCode' => 'StopShipmentAtypicalAuth']]));

        $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(['mark_payment_as_paid', 'mark_as_on_hold'], $this->state_calls());
    }

    public function test_capture_on_a_cancelled_order_is_logged_and_not_paid(): void
    {
        $this->respond_success_flow();
        $this->after_lock = function () {
            $this->order->order_status = OrderStatus::UNPAID_CANCELLED;
        };

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'is cancelled');
    }

    public function test_a_parallel_settlement_wins_and_this_one_does_nothing(): void
    {
        $this->respond_success_flow();
        $this->after_lock = function () {
            $this->order->payment_status = PaymentStatus::PAID;
            $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'chargeId' => static::CHARGE_ID]];
        };

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_a_second_charge_on_a_settled_order_is_logged(): void
    {
        $this->respond_success_flow();
        $this->after_lock = function () {
            $this->order->payment_status = PaymentStatus::PAID;
            $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'chargeId' => 'OTHER']];
        };

        $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assert_logged('critical', 'double payment');
    }

    public function test_order_update_error_rolls_back_and_schedules_a_check(): void
    {
        $this->respond_success_flow();
        $this->fail_on = 'mark_payment_as_paid';

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame(['transaction', 'rollback'], $this->db_calls_summary());
        $this->assertCount(1, $this->scheduled_checks);
    }

    public function test_cancel_return_changes_nothing_and_goes_to_the_failed_page(): void
    {
        $response = $this->make_provider()->handle_browser_return('cancel', ['order' => static::UUID]);

        $this->assertSame(303, $response->get_status());
        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_cancel_return_for_an_unknown_order_goes_home(): void
    {
        $response = $this->make_provider()->handle_browser_return('cancel', ['order' => 'uuid-2']);

        $this->assertSame(static::HOME_URL, rtrim($response->get_url(), '/'));
    }

    public function test_handle_return_reads_the_get_request(): void
    {
        $_GET = $this->result_query(['amazon_pay_return' => 'cancel']);

        $response = $this->make_provider()->handle_return(\Kirki\Ecommerce\Framework\Http\Request::capture());

        $this->assertSame(static::FAILED_URL, $response->get_url());
    }

    public function test_handle_return_without_the_argument_gives_null(): void
    {
        $_GET = [];

        $this->assertNull($this->make_provider()->handle_return(\Kirki\Ecommerce\Framework\Http\Request::capture()));
    }

    public function test_return_never_throws(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session());
        $this->fail_on = 'find_by_uuid';

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::HOME_URL, rtrim($response->get_url(), '/'));
        $this->assert_logged('critical', 'browser return failed');
    }

    // Payment checks.

    public function test_check_settles_a_late_capture(): void
    {
        $this->respond_success_flow();

        $this->make_provider()->run_payment_check(7, static::SESSION_ID, 0);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_of_a_settled_order_makes_no_call(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;

        $this->make_provider()->run_payment_check(7, static::SESSION_ID, 0);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_fails_a_declined_session(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session(['statusDetails' => ['state' => 'Canceled', 'reasonCode' => 'AmazonCanceled']]));

        $this->make_provider()->run_payment_check(7, static::SESSION_ID, 1);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_stops_for_a_stale_attempt(): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session(['merchantMetadata' => ['customInformation' => 'old-attempt']]));

        $this->make_provider()->run_payment_check(7, static::SESSION_ID, 0);

        $this->assertCount(1, $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
        $this->assertSame([], $this->order_calls);
    }

    public function test_check_without_a_result_schedules_the_next_delay(): void
    {
        $this->respond(static::SESSION_PATH, 503, null);

        $provider = $this->make_provider();

        foreach ([0, 1, 2, 3] as $check) {
            $provider->run_payment_check(7, static::SESSION_ID, $check);
        }

        $this->assertSame([600, 2700, 18000, 64800], array_column($this->scheduled_checks, 3));
        $this->assertSame([1, 2, 3, 4], array_column($this->scheduled_checks, 2));
    }

    public function test_last_check_logs_and_stops(): void
    {
        $this->respond(static::SESSION_PATH, 503, null);

        $this->make_provider()->run_payment_check(7, static::SESSION_ID, 4);

        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('warning', 'scheduled checks have ended');
    }

    public function test_check_for_a_missing_order_stops(): void
    {
        $this->make_provider()->run_payment_check(99, static::SESSION_ID, 0);

        $this->assertSame([], $this->http_calls);
    }

    public function test_queue_error_only_logs(): void
    {
        $this->dispatch_fails = true;
        $this->respond(static::SESSION_PATH, 200, $this->session());
        $this->respond(static::COMPLETE_PATH, 503, null);

        $response = $this->make_provider()->handle_browser_return('result', $this->result_query());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assert_logged('error', 'could not schedule a check');
    }

    public function test_payment_check_job_runs_on_its_queue(): void
    {
        $job = new AmazonpayPaymentCheckJob(7, static::SESSION_ID, 2);

        $this->assertSame([7, static::SESSION_ID, 2], [$job->order_id, $job->session_id, $job->check]);
        $this->assertSame('amazon-pay-payment-checks', AmazonpayPaymentCheckJob::QUEUE);
        $this->assertSame('amazon-pay-refund-checks', AmazonpayRefundCheckJob::QUEUE);
    }

    // Refunds.

    public function test_refund_is_accepted_and_stays_pending(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(1000);
        $this->recorded_refunds = [$refund];
        $this->respond(static::REFUNDS_PATH, 201, $this->amazon_refund('RefundInitiated'));

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));

        $call = $this->http_calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame(['chargeId' => static::CHARGE_ID, 'refundAmount' => ['amount' => '10.00', 'currencyCode' => 'USD']], $call['body']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $call['headers']['x-amz-pay-idempotency-key']);
        $this->assertSame([['refund_id' => 'R1']], $this->refund_updates);
        $this->assertSame([[7, 1, 0, 3600]], $this->scheduled_refund_checks);
    }

    public function test_refund_that_amazon_reports_refunded_still_waits_for_the_check(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(1000);
        $this->respond(static::REFUNDS_PATH, 201, $this->amazon_refund('Refunded'));

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));
        $this->assertSame([['refund_id' => 'R1']], $this->refund_updates);
        $this->assertCount(1, $this->scheduled_refund_checks);
        $this->assertSame(0, $this->count_order_calls('update_refund'));
    }

    public function test_refund_in_jpy_has_no_decimals(): void
    {
        $this->bind_money_dependencies('JPY');
        $this->bind_fakes_after_money();
        $this->prepare_paid_order();
        $this->order->currency_code = 'JPY';
        $this->respond(static::REFUNDS_PATH, 201, $this->amazon_refund('RefundInitiated'));

        $this->make_provider(array_merge($this->settings(), ['region' => 'jp']))->refund($this->order, $this->make_refund(500));

        $this->assertSame(['amount' => '500', 'currencyCode' => 'JPY'], $this->http_calls[0]['body']['refundAmount']);
    }

    public function test_declined_refund_throws(): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUNDS_PATH, 201, $this->amazon_refund('Declined', 'AmazonRejected'));

        $this->expectExceptionMessage('Amazon Pay declined the refund: AmazonRejected');

        $this->make_provider()->refund($this->order, $this->make_refund(1000));
    }

    /**
     * @dataProvider refund_refusals
     */
    public function test_rejected_refund_throws_the_amazon_message(int $status, string $reason): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUNDS_PATH, $status, ['reasonCode' => $reason, 'message' => 'Amazon says no']);

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(1000));
            $this->fail('An exception was expected.');
        } catch (Exception $e) {
            $this->assertSame('Amazon Pay Refund Error: ' . $reason . ': Amazon says no', $e->getMessage());
        }

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function refund_refusals(): array
    {
        return [
            'amount exceeded' => [400, 'TransactionAmountExceeded'],
            'charge status' => [422, 'InvalidChargeStatus'],
            'count exceeded' => [422, 'TransactionCountExceeded'],
            'amazon rejected' => [422, 'AmazonRejected'],
        ];
    }

    public function test_refund_without_a_clear_result_throws_the_repeat_message(): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUNDS_PATH, 500, null);

        $this->expectExceptionMessage('a repeat does not refund twice');

        $this->make_provider()->refund($this->order, $this->make_refund(1000));
    }

    public function test_repeat_in_the_same_hour_sends_the_same_key_and_body(): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUNDS_PATH, 500, null);
        $provider = $this->make_provider();

        foreach ([1, 2] as $refund_id) {
            try {
                $provider->refund($this->order, $this->make_refund(1000, $refund_id));
            } catch (Exception $e) {
                // A failed refund keeps its row, but the repeat does not count it.
                $failed = $this->make_refund(1000, $refund_id);
                $failed->status = RefundStatus::FAILED;
                $this->recorded_refunds = [$failed];
            }
        }

        $this->assertSame($this->http_calls[0]['headers']['x-amz-pay-idempotency-key'], $this->http_calls[1]['headers']['x-amz-pay-idempotency-key']);
        $this->assertSame($this->http_calls[0]['raw_body'], $this->http_calls[1]['raw_body']);
    }

    public function test_key_changes_with_the_hour_the_amount_and_earlier_refunds(): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUNDS_PATH, 201, $this->amazon_refund('RefundInitiated'));
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(1000, 1));
        $provider->refund($this->order, $this->make_refund(900, 2));
        $this->recorded_refunds = [$this->make_refund(1000, 1)];
        $provider->refund($this->order, $this->make_refund(1000, 3));
        $this->recorded_refunds = [];
        $this->key_window = '2026113011';
        $provider->refund($this->order, $this->make_refund(1000, 4));

        $keys = array_map(function ($call) {
            return $call['headers']['x-amz-pay-idempotency-key'];
        }, $this->http_calls);

        $this->assertCount(4, array_unique($keys));
    }

    public function test_refund_without_a_charge_id_throws_without_a_call(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;

        $this->expectExceptionMessage('no Amazon Pay payment to refund');

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(1000));
        } finally {
            $this->assertSame([], $this->http_calls);
        }
    }

    public function test_refund_check_completes_a_refunded_refund(): void
    {
        $this->seed_pending_refund();
        $this->respond('/refunds/R1', 200, $this->amazon_refund('Refunded'));

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_refund_check_fails_a_declined_refund(): void
    {
        $this->seed_pending_refund();
        $this->respond('/refunds/R1', 200, $this->amazon_refund('Declined', 'ProcessingFailure'));

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::FAILED, $this->refund_update_status());
        $this->assert_logged('warning', 'declined refund 1 of order 7');
    }

    /**
     * @dataProvider open_refund_answers
     */
    public function test_refund_check_waits_for_a_final_state($status, $body): void
    {
        $this->seed_pending_refund();
        $this->respond('/refunds/R1', $status, $body);

        $this->make_provider()->run_refund_check(7, 1, 1);

        $this->assertSame(0, $this->count_order_calls('update_refund'));
        $this->assertSame([[7, 1, 2, 64800]], $this->scheduled_refund_checks);
    }

    public function open_refund_answers(): array
    {
        return [
            'initiated' => [200, ['refundId' => 'R1', 'statusDetails' => ['state' => 'RefundInitiated']]],
            'no result' => [503, null],
        ];
    }

    public function test_refund_check_stops_for_a_missing_or_settled_row(): void
    {
        $this->make_provider()->run_refund_check(7, 1, 0);
        $this->seed_pending_refund(RefundStatus::COMPLETED);
        $this->make_provider()->run_refund_check(7, 1, 0);
        $this->seed_pending_refund(RefundStatus::PENDING, null);
        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_last_refund_check_logs_and_stops(): void
    {
        $this->seed_pending_refund();
        $this->respond('/refunds/R1', 503, null);

        $this->make_provider()->run_refund_check(7, 1, 4);

        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'has no final state');
    }

    // Notifications.

    public function test_notification_with_a_bad_signature_is_rejected_without_a_call(): void
    {
        $this->notification_is_valid = false;

        $this->assertFalse($this->make_provider()->handle_notification($this->sns_body('REFUND', 'R1')));
        $this->assertSame([], $this->http_calls);
        $this->assert_logged('warning', 'no valid signature');
    }

    public function test_notification_that_is_not_json_is_rejected(): void
    {
        $this->assertFalse($this->make_provider()->handle_notification('not json'));
    }

    public function test_refund_notification_completes_the_pending_refund(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond('/refunds/R1', 200, $this->amazon_refund('Refunded'));

        $this->assertTrue($this->make_provider()->handle_notification($this->sns_body('REFUND', 'R1')));
        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
    }

    /**
     * @dataProvider closed_refund_statuses
     */
    public function test_refund_that_succeeds_late_is_completed(string $status): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund($status);
        $this->respond('/refunds/R1', 200, $this->amazon_refund('Refunded'));

        $this->assertTrue($this->make_provider()->handle_notification($this->sns_body('REFUND', 'R1')));
        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
    }

    public function closed_refund_statuses(): array
    {
        return ['cancelled' => [RefundStatus::CANCELLED], 'failed' => [RefundStatus::FAILED]];
    }

    public function test_refund_check_continues_for_a_cancelled_refund(): void
    {
        $this->seed_pending_refund(RefundStatus::CANCELLED);
        $this->respond('/refunds/R1', 200, $this->amazon_refund('Refunded'));

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
    }

    public function test_completed_refund_that_fails_later_becomes_failed(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund(RefundStatus::COMPLETED);
        $this->respond('/refunds/R1', 200, $this->amazon_refund('Declined'));

        $this->assertTrue($this->make_provider()->handle_notification($this->sns_body('REFUND', 'R1')));
        $this->assertSame(RefundStatus::FAILED, $this->refund_update_status());
    }

    public function test_refund_made_in_seller_central_is_recorded(): void
    {
        $this->prepare_paid_order();
        $this->respond('/refunds/R1', 200, $this->amazon_refund('Refunded'));

        $this->assertTrue($this->make_provider()->handle_notification($this->sns_body('REFUND', 'R1')));

        $this->assertSame([['record_gateway_refund', [$this->order, 'R1', 1000]]], $this->order_calls);
    }

    /**
     * @dataProvider unrecorded_refunds
     */
    public function test_unknown_refund_that_is_not_done_or_not_in_the_order_currency_is_not_recorded(array $overrides): void
    {
        $this->prepare_paid_order();
        $this->respond('/refunds/R1', 200, array_merge($this->amazon_refund('Refunded'), $overrides));

        $this->assertTrue($this->make_provider()->handle_notification($this->sns_body('REFUND', 'R1')));
        $this->assertSame([], $this->order_calls);
    }

    public function unrecorded_refunds(): array
    {
        return [
            'initiated' => [['statusDetails' => ['state' => 'RefundInitiated']]],
            'other currency' => [['refundAmount' => ['amount' => '10.00', 'currencyCode' => 'EUR']]],
            'no amount' => [['refundAmount' => null]],
        ];
    }

    public function test_refund_notification_without_a_result_asks_for_a_retry(): void
    {
        $this->respond('/refunds/R1', 503, null);

        $this->assertFalse($this->make_provider()->handle_notification($this->sns_body('REFUND', 'R1')));
    }

    public function test_refund_notification_for_an_unknown_charge_is_acknowledged(): void
    {
        $this->respond('/refunds/R1', 200, array_merge($this->amazon_refund('Refunded'), ['chargeId' => 'OTHER']));

        $this->assertTrue($this->make_provider()->handle_notification($this->sns_body('REFUND', 'R1')));
        $this->assertSame(0, $this->count_order_calls('update_refund'));
    }

    /**
     * @dataProvider ignored_notifications
     */
    public function test_other_notifications_are_acknowledged_without_a_call(string $object_type): void
    {
        $this->assertTrue($this->make_provider()->handle_notification($this->sns_body($object_type, 'X1')));
        $this->assertSame([], $this->http_calls);
    }

    public function ignored_notifications(): array
    {
        return [
            'charge' => ['CHARGE'],
            'charge permission' => ['CHARGE_PERMISSION'],
            'chargeback' => ['CHARGEBACK'],
        ];
    }

    public function test_subscription_confirmation_is_acknowledged_without_a_visit(): void
    {
        $body = wp_json_encode(['Type' => 'SubscriptionConfirmation', 'SubscribeURL' => 'https://sns.us-east-1.amazonaws.com/?Action=ConfirmSubscription']);

        $this->assertTrue($this->make_provider()->handle_notification($body));
        $this->assertSame([], $this->http_calls);
    }

    // Builder.

    public function test_store_name_is_cleaned_for_the_payload(): void
    {
        $this->assertSame('Ada\'s Best Shop', AmazonpayTransactionBuilder::clean_store_name('Ada\'s "Best" \\Shop'));
        $this->assertSame(50, mb_strlen(AmazonpayTransactionBuilder::clean_store_name(str_repeat('é', 60))));
        $this->assertSame('', AmazonpayTransactionBuilder::clean_store_name(''));
        $this->assertSame('Ada Shop', AmazonpayTransactionBuilder::clean_store_name("Ada\u{2028} Shop\u{2029}"));
        $this->assertStringNotContainsString('\\', AmazonpayTransactionBuilder::to_json(['name' => AmazonpayTransactionBuilder::clean_store_name("A\u{2028}B")]));
    }

    public function test_store_name_is_left_out_when_it_is_empty(): void
    {
        $payload = (new AmazonpayTransactionBuilder($this->order))->build_payload('store-1', static::ATTEMPT, 'https://r', 'https://c', '');

        $this->assertArrayNotHasKey('merchantStoreName', $payload['merchantMetadata']);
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
        foreach ($this->responses as $path => $queue) {
            if (substr($url, -strlen($path)) === $path) {
                // The last queued response repeats.
                [$status, $body] = count($queue) > 1 ? array_shift($this->responses[$path]) : $queue[0];

                return $this->make_response($status, $body);
            }
        }

        throw new Exception('No fake response for ' . $url);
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

        if ($method === 'find_by_uuid') {
            return $arguments[0] === $this->order->uuid ? $this->order : null;
        }

        if ($method === 'find_by_transaction_id') {
            return $arguments[0] !== '' && $arguments[0] === $this->order->payment_transaction_id ? $this->order : null;
        }

        $this->order_calls[] = [$method, $arguments];

        if ($method === 'mark_payment_as_paid') {
            $this->order->payment_status = PaymentStatus::PAID;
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
        $this->bind_money_dependencies('USD');
        $this->bind_fakes_after_money();
    }

    protected function bind_fakes_after_money(): void
    {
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

            public function content_type($type)
            {
                $this->content_type = $type;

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

    protected function respond_success_flow(?array $charge = null): void
    {
        $this->respond(static::SESSION_PATH, 200, $this->session());
        $this->respond(static::COMPLETE_PATH, 200, ['statusDetails' => ['state' => 'Completed'], 'chargeId' => static::CHARGE_ID, 'chargePermissionId' => 'P1']);
        $this->respond(static::CHARGE_PATH, 200, $charge ?? $this->charge());
    }

    protected function session(array $overrides = []): array
    {
        return array_replace_recursive([
            'checkoutSessionId' => static::SESSION_ID,
            'statusDetails' => ['state' => 'Open', 'reasonCode' => null],
            'paymentDetails' => ['chargeAmount' => ['amount' => '25.00', 'currencyCode' => 'USD']],
            'merchantMetadata' => ['merchantReferenceId' => static::UUID, 'customInformation' => static::ATTEMPT],
            'chargeId' => null,
        ], $overrides);
    }

    protected function charge(array $overrides = []): array
    {
        return array_replace_recursive([
            'chargeId' => static::CHARGE_ID,
            'chargePermissionId' => 'P1',
            'captureAmount' => ['amount' => '25.00', 'currencyCode' => 'USD'],
            'statusDetails' => ['state' => 'Captured', 'reasonCode' => null],
            'releaseEnvironment' => 'Sandbox',
            'merchantMetadata' => ['merchantReferenceId' => static::UUID, 'customInformation' => static::ATTEMPT],
        ], $overrides);
    }

    protected function completed_session(): array
    {
        // Checked in the sandbox: a completed session has no merchant metadata any more.
        return array_merge($this->session(['statusDetails' => ['state' => 'Completed'], 'chargeId' => static::CHARGE_ID]), ['merchantMetadata' => null, 'paymentDetails' => null]);
    }

    protected function amazon_refund(string $state, ?string $reason = null): array
    {
        return [
            'refundId' => 'R1',
            'chargeId' => static::CHARGE_ID,
            'refundAmount' => ['amount' => '10.00', 'currencyCode' => 'USD'],
            'statusDetails' => ['state' => $state, 'reasonCode' => $reason],
        ];
    }

    protected function sns_body(string $object_type, string $object_id): string
    {
        return (string) wp_json_encode([
            'Type' => 'Notification',
            'MessageId' => 'm-1',
            'TopicArn' => 'arn:aws:sns:us-east-1:1:A1',
            'Message' => wp_json_encode(['ObjectType' => $object_type, 'ObjectId' => $object_id, 'NotificationType' => 'STATE_CHANGE']),
            'Timestamp' => '2026-11-30T10:00:00.000Z',
            'SignatureVersion' => '2',
            'Signature' => 'c2ln',
            'SigningCertURL' => 'https://sns.us-east-1.amazonaws.com/SimpleNotificationService-1.pem',
        ]);
    }

    protected function result_query(array $overrides = []): array
    {
        return array_merge(['order' => static::UUID, 'amazonCheckoutSessionId' => static::SESSION_ID], $overrides);
    }

    protected function settings(): array
    {
        return [
            'region' => 'us',
            'merchant_id' => 'merchant-1',
            'store_id' => 'store-1',
            'public_key_id' => 'PUBKEY1',
            'private_key' => static::$private_key,
            'sandbox' => true,
        ];
    }

    protected function make_provider(?array $settings = null, string $webhook_url = self::WEBHOOK_URL, bool $enabled = true): Amazonpay
    {
        $provider = new class($this, $webhook_url) extends Amazonpay {
            protected $test;
            protected $test_webhook_url;

            public function __construct($test, $webhook_url)
            {
                $this->test = $test;
                $this->test_webhook_url = $webhook_url;
                $this->id = 'amazon-pay';
                $this->title = 'Amazon Pay';
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return $this->test_webhook_url;
            }

            protected function dispatch_payment_check(int $order_id, string $session_id, int $check, int $delay): void
            {
                if ($this->test->dispatch_fails) {
                    throw new Exception('queue table is missing');
                }

                $this->test->scheduled_checks[] = [$order_id, $session_id, $check, $delay];
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void
            {
                $this->test->scheduled_refund_checks[] = [$order_id, $refund_id, $check, $delay];
            }

            protected function get_verifier(): AmazonpayNotificationVerifier
            {
                return new class($this->test) extends AmazonpayNotificationVerifier {
                    protected $test;

                    public function __construct($test)
                    {
                        $this->test = $test;
                    }

                    public function verify(array $message): bool
                    {
                        return $this->test->notification_is_valid;
                    }
                };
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
            protected $amazonpay_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->amazonpay_test = $test;
            }

            public function refunds()
            {
                return new class($this->amazonpay_test) {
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
        $order->payment_provider = 'amazon-pay';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'USD';
        $order->invoiced_total = 2500;
        $order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'amount' => '25.00', 'currency' => 'USD']];

        return $order;
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $amazonpay_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->amazonpay_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->amazonpay_test->refund_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';

        return $refund;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING, ?string $reference = 'R1'): void
    {
        $refund = $this->make_refund(1000);
        $refund->status = $status;
        $refund->refund_id = $reference;
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
    }

    protected function prepare_paid_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = static::CHARGE_ID;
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

    protected function init_checkout_config(string $markup): array
    {
        $this->assertSame(1, preg_match('/try \{ amazon\.Pay\.initCheckout\((.+)\); \} catch \(error\)/s', $markup, $matches));

        $config = json_decode($matches[1], true);
        $this->assertIsArray($config);

        return $config;
    }

    protected function pss_verifies(string $data, string $signature): bool
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_private(static::$private_key));
        $public_key = openssl_pkey_get_public($details['key']);
        $encoded = '';

        if (!openssl_public_decrypt(base64_decode($signature), $encoded, $public_key, OPENSSL_NO_PADDING)) {
            return false;
        }

        $em_bits = $details['bits'] - 1;
        $em_length = intdiv($em_bits + 7, 8);
        $encoded = substr($encoded, -$em_length);

        if (substr($encoded, -1) !== "\xbc") {
            return false;
        }

        $masked = substr($encoded, 0, $em_length - 33);
        $hash = substr($encoded, $em_length - 33, 32);
        $mask = '';

        for ($counter = 0; strlen($mask) < strlen($masked); $counter++) {
            $mask .= hash('sha256', $hash . pack('N', $counter), true);
        }

        $block = $masked ^ substr($mask, 0, strlen($masked));
        $block[0] = chr(ord($block[0]) & (0xFF >> (8 * $em_length - $em_bits)));
        $salt = substr($block, -32);

        if (ltrim(substr($block, 0, -32), "\0") !== "\x01") {
            return false;
        }

        return hash_equals($hash, hash('sha256', str_repeat("\0", 8) . hash('sha256', $data, true) . $salt, true));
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

    protected function state_calls(): array
    {
        return array_values(array_filter(array_column($this->order_calls, 0), fn($method) => in_array($method, ['mark_payment_as_paid', 'mark_as_on_hold'], true)));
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
}
