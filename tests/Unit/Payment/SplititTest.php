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
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Splitit;
use Kirki\Ecommerce\Payments\SplititClient;
use Kirki\Ecommerce\Payments\SplititRejectedException;
use Kirki\Ecommerce\Payments\SplititUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['SplititConstant', 'SplititRejectedException', 'SplititUnknownResultException', 'SplititClient', 'SplititTransactionBuilder', 'Splitit'] as $splitit_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-splitit/src/' . $splitit_class . '.php';
}

class SplititTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/splitit';
    const PLAIN_WEBHOOK_URL = 'https://shop.test/?rest_route=/kirki/payment/webhook/splitit';
    const UUID = 'uuid-1';
    const REFERENCE = '7-a1b2c3d4e5f6';
    const PLAN = '0XJS76G9N73GQU49E3E0';
    const OTHER_PLAN = '1AAAAAAAAAAAAAAAAAAA';
    const PAGE_URL = 'https://web.sandbox.splitit.com/checkout/0XJS76G9N73GQU49E3E0';
    const REFUND_ID = '7c415b13-b16d-486b-ac75-aeb7f852ad8e';
    const REFUND_REFERENCE = '7-0-500';
    const CLIENT_ID = 'client-<a&b>';
    const CLIENT_SECRET = 'secret-<a&b>-value';
    const API_KEY = 'api-key-1234-5678';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';

    /** @var SplititClient */
    public $client;

    /** @var array<int, array{0: string, 1: array}> */
    public $client_calls = [];

    /** @var array<string, array<int, mixed>> */
    public $answers = [];

    /** @var array<int, array{0: string, 1: string, 2: string, 3: bool}> */
    public $made_clients = [];

    /** @var string */
    public $webhook_url = self::WEBHOOK_URL;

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

    /** @var array<int, Refund> */
    public $recorded_refunds = [];

    /** @var array<int, array> Updates of a refund row through Refund::update(). */
    public $refund_row_updates = [];

    /** @var array<int, mixed> Payloads of OrderManager::update_refund(). */
    public $refund_updates = [];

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
        $_GET = [];

        parent::tearDown();
    }

    // 1. Provider and settings.

    public function test_provider_is_online_with_id_splitit(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('splitit', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    public function test_provider_declares_no_currency_restriction(): void
    {
        $provider = $this->make_provider();

        $this->assertSame([], $provider->supported_currencies());
        $this->assertTrue($provider->supports_currency('USD'));
        $this->assertTrue($provider->supports_currency('JPY'));
    }

    public function test_a_missing_sandbox_value_means_the_sandbox(): void
    {
        $settings = $this->settings();
        unset($settings['sandbox']);
        $this->respond_created_plan();

        $this->make_provider($settings)->pay($this->order);

        $this->assertTrue($this->made_clients[0][3]);
    }

    public function test_the_sandbox_value_off_selects_live(): void
    {
        $this->respond_created_plan();

        $this->make_provider($this->settings(['sandbox' => false]))->pay($this->order);

        $this->assertSame([static::CLIENT_ID, static::CLIENT_SECRET, static::API_KEY, false], $this->made_clients[0]);
    }

    public function test_settings_keep_special_characters(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [[
            'client_id' => ' id-<a&b> ',
            'client_secret' => ' sec<a&b> ',
            'api_key' => ' key<a&b> ',
        ]]);

        $this->assertSame('id-<a&b>', $sanitized['client_id']);
        $this->assertSame('sec<a&b>', $sanitized['client_secret']);
        $this->assertSame('key<a&b>', $sanitized['api_key']);
    }

    public function test_settings_accept_a_partial_save(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($this->call($provider, 'validate_settings', [['sandbox' => true]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['client_id' => 'a']]));
        $this->assertTrue($this->call($provider, 'validate_settings', [[]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['client_id' => 'a', 'client_secret' => 'b', 'api_key' => 'c', 'sandbox' => false]]));
    }

    public function test_settings_refuse_a_value_of_the_wrong_type(): void
    {
        $this->expectException(ValidationException::class);

        $this->call($this->make_provider(), 'validate_settings', [['client_id' => ['x']]]);
    }

    /**
     * @dataProvider missing_credentials
     */
    public function test_a_missing_credential_starts_no_payment_and_calls_nothing(string $name): void
    {
        $provider = $this->make_provider($this->settings([$name => '']));

        try {
            $provider->pay($this->order);
            $this->fail('No exception.');
        } catch (Exception $e) {
            $this->assertStringStartsWith('Splitit Payment Error:', $e->getMessage());
        }

        $this->assertSame([], $this->made_clients);
        $this->assertSame([], $this->client_calls);
        $this->assert_logged('error', 'could not start the payment of order 7');
    }

    public function missing_credentials(): array
    {
        return ['client id' => ['client_id'], 'client secret' => ['client_secret'], 'api key' => ['api_key']];
    }

    public function test_a_disabled_gateway_starts_no_payment(): void
    {
        $provider = $this->make_provider(null, false);

        $this->expectExceptionMessage('Splitit Payment Error: Splitit is not enabled.');

        try {
            $provider->pay($this->order);
        } finally {
            $this->assertSame([], $this->client_calls);
        }
    }

    // 3. Starting a payment.

    public function test_pay_creates_a_plan_and_redirects_to_the_checkout_url(): void
    {
        $this->respond_created_plan();

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame(static::PAGE_URL, $action->value);
        $this->assertCount(1, $this->client_calls);
    }

    public function test_pay_sends_the_documented_payload_and_stores_the_attempt(): void
    {
        $this->respond_created_plan();

        $this->make_provider()->pay($this->order);

        $payload = $this->created_payload();
        $reference = $payload['MerchantOrderReference'];

        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $reference);
        $this->assertSame([
            'Amount' => '10.50',
            'Currency' => 'USD',
            'AutoCapture' => true,
            'MerchantOrderReference' => $reference,
            'PurchaseMethod' => 'ECommerce',
            'ShopperDetails' => [
                'FirstName' => 'Jane',
                'LastName' => 'Smith',
                'Email' => 'jane@example.com',
                'PhoneNumber' => '+15551234567',
                'BillingAddress' => [
                    'Line1' => '1 Main St',
                    'Line2' => 'Apt 2',
                    'City' => 'Austin',
                    'State' => 'TX',
                    'PostalCode' => '78701',
                    'Country' => 'US',
                ],
            ],
            'RedirectUrls' => [
                'SuccessUrl' => static::WEBHOOK_URL . '?splitit_return=success&attempt=' . $reference,
                'FailureUrl' => static::WEBHOOK_URL . '?splitit_return=failure&attempt=' . $reference,
                'CancelUrl' => static::WEBHOOK_URL . '?splitit_return=cancel&attempt=' . $reference,
            ],
        ], $payload);
        $this->assertSame('kirki-splitit-' . $reference, $this->client_calls[0][1][1]);
        $this->assertSame([
            'reference' => $reference,
            'plan_number' => static::PLAN,
            'amount' => 1050,
            'currency' => 'USD',
        ], $this->order->payment_metadata['gateway']);
        $this->assertSame('splitit-plan:' . static::PLAN, $this->order->payment_transaction_id);
    }

    public function test_return_urls_work_on_plain_permalinks(): void
    {
        $this->webhook_url = static::PLAIN_WEBHOOK_URL;
        $this->respond_created_plan();

        $this->make_provider()->pay($this->order);

        $reference = $this->created_payload()['MerchantOrderReference'];
        $this->assertSame(static::PLAIN_WEBHOOK_URL . '&splitit_return=success&attempt=' . $reference, $this->created_payload()['RedirectUrls']['SuccessUrl']);
    }

    /**
     * @dataProvider amounts
     */
    public function test_pay_sends_the_amount_at_the_currency_scale(string $currency, int $minor, string $expected): void
    {
        $this->order->currency_code = $currency;
        $this->order->invoiced_total = $minor;
        $this->respond_created_plan();

        $this->make_provider()->pay($this->order);

        $this->assertSame($expected, $this->created_payload()['Amount']);
        $this->assertSame($currency, $this->created_payload()['Currency']);
        $this->assertSame($minor, $this->order->payment_metadata['gateway']['amount']);
    }

    public function amounts(): array
    {
        return [
            'USD 10.50' => ['USD', 1050, '10.50'],
            'USD 0.01' => ['USD', 1, '0.01'],
            'JPY 1500 (no minor unit)' => ['JPY', 1500, '1500'],
            'KWD 12.345 (three decimals)' => ['KWD', 12345, '12.345'],
            'EUR 100.00' => ['EUR', 10000, '100.00'],
        ];
    }

    public function test_a_lower_case_order_currency_is_sent_in_upper_case(): void
    {
        $this->order->currency_code = 'usd';
        $this->respond_created_plan();

        $this->make_provider()->pay($this->order);

        $this->assertSame('USD', $this->created_payload()['Currency']);
        $this->assertSame('USD', $this->order->payment_metadata['gateway']['currency']);
    }

    public function test_the_shopper_falls_back_to_shipping_then_customer(): void
    {
        foreach (['billing_first_name', 'billing_last_name', 'billing_email', 'billing_phone', 'billing_postal_code'] as $field) {
            $this->order->{$field} = '';
        }
        $this->order->shipping_email = '';
        $this->order->shipping_phone = '555 987 6543';
        $this->order->customer_email = 'customer@example.com';
        $this->respond_created_plan();

        $this->make_provider()->pay($this->order);

        $shopper = $this->created_payload()['ShopperDetails'];
        $this->assertSame('John', $shopper['FirstName']);
        $this->assertSame('Doe', $shopper['LastName']);
        $this->assertSame('customer@example.com', $shopper['Email']);
        $this->assertSame('5559876543', $shopper['PhoneNumber']);
        $this->assertSame('9 Side Rd', $shopper['BillingAddress']['Line1']);
        $this->assertSame('GB', $shopper['BillingAddress']['Country']);
    }

    public function test_a_single_name_is_the_last_name(): void
    {
        $this->order->billing_first_name = 'Madonna';
        $this->order->billing_last_name = '';
        $this->respond_created_plan();

        $this->make_provider()->pay($this->order);

        $shopper = $this->created_payload()['ShopperDetails'];
        $this->assertSame('Madonna', $shopper['LastName']);
        $this->assertArrayNotHasKey('FirstName', $shopper);
    }

    public function test_an_incomplete_address_and_a_bad_phone_are_not_sent(): void
    {
        $this->order->billing_postal_code = '';
        $this->order->shipping_country = '';
        $this->order->billing_phone = 'call me';
        $this->respond_created_plan();

        $this->make_provider()->pay($this->order);

        $shopper = $this->created_payload()['ShopperDetails'];
        $this->assertArrayNotHasKey('BillingAddress', $shopper);
        $this->assertArrayNotHasKey('PhoneNumber', $shopper);
    }

    public function test_a_localhost_site_gets_a_clear_error_before_any_request(): void
    {
        $this->webhook_url = 'http://localhost:20100/wp-json/kirki/ecommerce/v1/payment/webhook/splitit';

        $this->expectExceptionMessage('Splitit does not accept a localhost address for the return links.');

        $this->make_provider()->pay($this->order);
    }

    public function test_every_attempt_has_a_new_reference(): void
    {
        $this->respond_created_plan();
        $provider = $this->make_provider();

        $provider->pay($this->order);
        $first = $this->order->payment_metadata['gateway']['reference'];
        $provider->pay($this->order);

        $this->assertNotSame($first, $this->order->payment_metadata['gateway']['reference']);
    }

    public function test_a_rejected_plan_starts_no_payment_and_logs_the_message(): void
    {
        $this->respond('create_payment_link', new SplititRejectedException('Currency is not enabled for this terminal.'));

        try {
            $this->make_provider()->pay($this->order);
            $this->fail('No exception.');
        } catch (Exception $e) {
            $this->assertSame('Splitit Payment Error: Currency is not enabled for this terminal.', $e->getMessage());
        }

        $this->assert_logged('error', 'Currency is not enabled for this terminal.');
        $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
    }

    public function test_an_unknown_create_result_starts_no_payment(): void
    {
        $this->respond('create_payment_link', new SplititUnknownResultException('Splitit did not give a clear result.'));

        $this->expectExceptionMessage('Splitit Payment Error: Splitit did not give a clear result.');

        try {
            $this->make_provider()->pay($this->order);
        } finally {
            $this->assert_logged('error', 'did not give a clear result');
            $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
        }
    }

    /**
     * @dataProvider bad_created_plans
     */
    public function test_a_plan_without_an_https_page_or_a_valid_number_starts_no_payment(array $answer): void
    {
        $this->respond('create_payment_link', $answer);

        $this->expectExceptionMessage('Splitit did not return a payment page.');

        try {
            $this->make_provider()->pay($this->order);
        } finally {
            $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
        }
    }

    public function bad_created_plans(): array
    {
        return [
            'http page' => [['InstallmentPlanNumber' => static::PLAN, 'CheckoutUrl' => ['Url' => 'http://web.splitit.com/x']]],
            'javascript page' => [['InstallmentPlanNumber' => static::PLAN, 'CheckoutUrl' => ['Url' => 'javascript:alert(1)']]],
            'no page' => [['InstallmentPlanNumber' => static::PLAN]],
            'no plan number' => [['CheckoutUrl' => ['Url' => static::PAGE_URL]]],
            'plan number with a colon' => [['InstallmentPlanNumber' => 'splitit-plan:x', 'CheckoutUrl' => ['Url' => static::PAGE_URL]]],
        ];
    }

    // 4. Confirmation and settlement.

    public function test_an_authorized_plan_settles_the_order_once(): void
    {
        $this->respond_plan();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([['get_plan', [static::PLAN]]], $this->client_calls);
        $this->assertSame([[7]], [$this->locked_orders]);
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([7, static::PLAN], $this->calls_of('set_transaction_id')[0][1]);
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    /**
     * @dataProvider paid_statuses
     */
    public function test_in_progress_and_cleared_plans_count_as_paid(string $status): void
    {
        $this->respond_plan(['Status' => $status]);

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function paid_statuses(): array
    {
        return ['in progress' => ['InProgress'], 'cleared' => ['Cleared']];
    }

    public function test_settlement_merges_safe_fields_and_keeps_the_attempt(): void
    {
        $this->respond_plan();

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame([
            'reference' => static::REFERENCE,
            'plan_number' => static::PLAN,
            'amount' => 1050,
            'currency' => 'USD',
            'plan_status' => 'InProgress',
            'authorization_status' => 'Succeeded',
            'paid_amount' => '10.5',
            'paid_currency' => 'USD',
        ], $this->order->payment_metadata['gateway']);
    }

    public function test_a_wrong_amount_puts_the_order_on_hold_once(): void
    {
        $this->respond_plan(['PurchaseAmount' => 9.99]);

        $provider = $this->make_provider();
        $this->assert_redirect($provider->handle_browser_return(static::REFERENCE), static::SUCCESS_URL);
        $provider->handle_browser_return(static::REFERENCE);

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assert_logged('critical', 'expected 10.50 USD, received 9.99 USD');
    }

    public function test_a_wrong_currency_puts_the_order_on_hold(): void
    {
        $this->respond_plan(['Currency' => 'EUR']);

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_a_plan_without_an_amount_is_compared_with_the_stored_attempt(): void
    {
        $this->respond_plan([], ['purchaseAmount', 'Currency']);

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_a_plan_without_an_amount_and_a_changed_order_total_is_held(): void
    {
        $this->order->invoiced_total = 2000;
        $this->respond_plan([], ['purchaseAmount', 'Currency']);

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_a_foreign_merchant_reference_settles_nothing(): void
    {
        $this->respond_plan(['MerchantOrderReference' => '7-ffffffffffff']);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'is not the plan of the latest attempt');
    }

    public function test_a_plan_with_another_number_settles_nothing(): void
    {
        $this->respond_plan(['InstallmentPlanNumber' => static::OTHER_PLAN]);

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame([], $this->order_calls);
    }

    public function test_a_plan_without_a_merchant_reference_still_matches_by_number(): void
    {
        $this->respond_plan([], ['MerchantOrderReference']);

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_a_repeat_confirmation_settles_once(): void
    {
        $this->respond_plan();
        $provider = $this->make_provider();

        $provider->handle_browser_return(static::REFERENCE);
        $provider->handle_browser_return(static::REFERENCE);
        $this->assertTrue($provider->handle_notification($this->plan_event()));

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_a_second_plan_on_a_paid_order_logs_a_double_payment(): void
    {
        $this->prepare_paid_order(static::OTHER_PLAN);
        $this->respond_plan();

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'Check for a double payment');
    }

    /**
     * @dataProvider settled_states
     */
    public function test_a_refunding_or_refunded_order_counts_as_paid(string $status): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->order->payment_status = $status;
        $this->respond_plan();

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE), static::SUCCESS_URL);

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function settled_states(): array
    {
        return ['refunding' => [PaymentStatus::REFUNDING], 'refunded' => [PaymentStatus::REFUNDED]];
    }

    /**
     * @dataProvider cancelled_statuses
     */
    public function test_a_cancelled_order_is_not_paid_and_logs_a_refund_hint(string $status): void
    {
        $this->order->order_status = $status;
        $this->respond_plan();

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'Refund it in the Splitit Merchant Hub');
    }

    public function cancelled_statuses(): array
    {
        return ['unpaid cancelled' => [OrderStatus::UNPAID_CANCELLED], 'failed cancelled' => [OrderStatus::FAILED_CANCELLED]];
    }

    public function test_an_order_that_changes_after_the_gateway_call_is_decided_under_the_lock(): void
    {
        $this->respond_plan();
        $provider = $this->make_provider();

        // A parallel request settles the order between the API read and the lock.
        $this->fail_on_lock = function () {
            $this->order->payment_status = PaymentStatus::PAID;
            $this->order->payment_transaction_id = static::PLAN;
        };

        $provider->handle_browser_return(static::REFERENCE);

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    /** @var callable|null Runs when the order is locked. */
    public $fail_on_lock = null;

    // 5. Return, webhook, failure.

    public function test_a_plan_that_is_still_open_changes_nothing(): void
    {
        foreach ([
            'initializing with a failed authorization' => ['Status' => 'Initializing', 'Authorization' => ['Status' => 'Failed']],
            'pending approval' => ['Status' => 'PendingApproval', 'Authorization' => ['Status' => 'Pending3DS']],
            'authorized but initializing' => ['Status' => 'Initializing'],
        ] as $overrides) {
            $this->order_calls = [];
            $this->answers = [];
            $this->respond_plan($overrides);

            $provider = $this->make_provider();
            $this->assert_redirect($provider->handle_browser_return(static::REFERENCE, 'success'), static::SUCCESS_URL);
            $this->assert_redirect($provider->handle_browser_return(static::REFERENCE, 'failure'), static::FAILED_URL);
            $this->assert_redirect($provider->handle_browser_return(static::REFERENCE, 'cancel'), static::FAILED_URL);
            $this->assertSame([], $this->order_calls);
        }
    }

    /**
     * @dataProvider final_failed_statuses
     */
    public function test_a_canceled_plan_fails_the_order_under_the_lock(string $status): void
    {
        $this->respond_plan(['Status' => $status, 'Authorization' => ['Status' => 'Failed']]);

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE, 'cancel'), static::FAILED_URL);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame([7], $this->locked_orders);
    }

    public function final_failed_statuses(): array
    {
        return ['canceled' => ['Canceled'], 'deleted' => ['Deleted']];
    }

    public function test_a_forged_failure_return_on_a_paid_order_keeps_it_paid(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond_plan(['Status' => 'Canceled', 'Authorization' => ['Status' => 'Failed']]);

        $this->make_provider()->handle_browser_return(static::REFERENCE, 'failure');

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    public function test_a_failure_return_with_an_authorized_plan_settles_the_order(): void
    {
        $this->respond_plan();

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE, 'failure'), static::SUCCESS_URL);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_an_unknown_result_goes_to_the_success_page_and_logs_critical(): void
    {
        $this->respond('get_plan:' . static::PLAN, new SplititUnknownResultException('Splitit did not give a clear result.'));

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'Money may have moved');
    }

    public function test_a_rejected_read_changes_nothing_and_goes_to_the_failed_page(): void
    {
        $this->respond('get_plan:' . static::PLAN, new SplititRejectedException('Plan not found'));

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'cannot be read: Plan not found');
    }

    public function test_an_order_update_that_throws_is_unknown_and_still_redirects(): void
    {
        $this->fail_on = 'mark_payment_as_paid';
        $this->respond_plan();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertContains('rollback', $this->db_calls);
        $this->assert_logged('critical', 'did not update');
    }

    /**
     * @dataProvider unknown_references
     */
    public function test_a_reference_that_matches_no_order_makes_no_call(string $reference): void
    {
        $response = $this->make_provider()->handle_browser_return($reference);

        $this->assert_redirect($response, static::HOME_URL);
        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function unknown_references(): array
    {
        return [
            'empty' => [''],
            'not our shape' => ['abc'],
            'another order' => ['8-a1b2c3d4e5f6'],
            'an older attempt of the order' => ['7-000000000000'],
            'upper case hex' => ['7-A1B2C3D4E5F6'],
        ];
    }

    public function test_an_order_of_another_provider_matches_no_return(): void
    {
        $this->order->payment_provider = 'stripe';

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE), static::HOME_URL);
        $this->assertSame([], $this->client_calls);
    }

    public function test_handle_return_reads_the_get_request(): void
    {
        $this->respond_plan(['Status' => 'Initializing', 'Authorization' => ['Status' => 'Failed']]);
        $_GET = ['splitit_return' => 'cancel', 'attempt' => static::REFERENCE];

        $response = $this->make_provider()->handle_return(Request::capture());

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([['get_plan', [static::PLAN]]], $this->client_calls);
    }

    /**
     * @dataProvider foreign_returns
     */
    public function test_handle_return_without_a_known_argument_gives_null(array $query): void
    {
        $_GET = $query;

        $this->assertNull($this->make_provider()->handle_return(Request::capture()));
        $this->assertSame([], $this->client_calls);
    }

    public function foreign_returns(): array
    {
        return [
            'no argument' => [[]],
            'unknown kind' => [['splitit_return' => 'paid', 'attempt' => self::REFERENCE]],
            'empty kind' => [['splitit_return' => '', 'attempt' => self::REFERENCE]],
        ];
    }

    public function test_a_plan_created_webhook_settles_the_order_found_by_the_plan_number(): void
    {
        $this->respond_plan();

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_event()));

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(static::PLAN, $this->order->payment_transaction_id);
    }

    public function test_a_webhook_after_settlement_finds_the_order_by_the_plain_number(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond_plan();

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_event()));

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([['get_plan', [static::PLAN]]], $this->client_calls);
    }

    public function test_a_webhook_for_an_unknown_plan_answers_true_and_makes_no_call(): void
    {
        $this->assertTrue($this->make_provider()->handle_notification($this->plan_event(static::OTHER_PLAN)));

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_webhook_for_an_older_plan_of_the_order_makes_no_call(): void
    {
        $this->order->payment_transaction_id = 'splitit-plan:' . static::OTHER_PLAN;

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_event(static::OTHER_PLAN)));

        $this->assertSame([], $this->client_calls);
    }

    public function test_a_forged_paid_claim_is_ignored_when_the_api_says_pending(): void
    {
        $this->respond_plan(['Status' => 'Initializing', 'Authorization' => ['Status' => 'Failed']]);
        $body = $this->plan_event(static::PLAN, ['InstallmentPlanStatus' => ['Code' => 'InProgress']]);

        $this->assertTrue($this->make_provider()->handle_notification($body));

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_a_webhook_with_no_signature_headers_still_works(): void
    {
        unset($_SERVER['HTTP_X_SPLITIT_SIGNATURE'], $_SERVER['HTTP_X_SPLITIT_IDEMPOTENCYKEY']);
        $this->respond_plan();

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_event()));

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    /**
     * @dataProvider ignored_bodies
     */
    public function test_an_event_that_the_add_on_does_not_use_answers_true_and_changes_nothing(string $body): void
    {
        $this->assertTrue($this->make_provider()->handle_notification($body));

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function ignored_bodies(): array
    {
        return [
            'plan created failed' => [(string) json_encode(['InstallmentPlanEventType' => 'PlanCreatedFailed', 'InstallmentPlan' => ['InstallmentPlanNumber' => self::PLAN]])],
            'plan cleared' => [(string) json_encode(['InstallmentPlanEventType' => 'PlanCleared', 'InstallmentPlan' => ['InstallmentPlanNumber' => self::PLAN]])],
            'charge succeeded' => [(string) json_encode(['InstallmentPlanEventType' => 'ChargeSucceeded'])],
            'no event' => [(string) json_encode(['x' => 1])],
            'not json' => ['not json'],
            'empty' => [''],
            'json list' => ['[1,2]'],
        ];
    }

    public function test_an_unknown_api_result_on_a_webhook_answers_false_so_splitit_retries(): void
    {
        $this->respond('get_plan:' . static::PLAN, new SplititUnknownResultException('Splitit did not give a clear result.'));

        $this->assertFalse($this->make_provider()->handle_notification($this->plan_event()));

        $this->assertSame([], $this->order_calls);
    }

    public function test_a_rejected_api_read_on_a_webhook_answers_true(): void
    {
        $this->respond('get_plan:' . static::PLAN, new SplititRejectedException('Plan not found'));

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_event()));
    }

    public function test_webhook_reads_the_raw_body_through_handle_notification(): void
    {
        $this->assertTrue($this->make_provider()->webhook());
    }

    // 7. Refunds.

    public function test_a_full_refund_is_sent_and_stays_pending(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond('create_refund', ['RefundId' => static::REFUND_ID, 'InstallmentPlanNumber' => static::PLAN, 'RequestedAmount' => 10.5]);
        $refund = $this->make_refund(1050);

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));

        $this->assertSame([
            'create_refund',
            [static::PLAN, ['Amount' => '10.50', 'ReferenceId' => '7-0-1050'], 'kirki-splitit-refund-7-0-1050'],
        ], $this->client_calls[0]);
        $this->assertSame([['refund_id' => static::REFUND_ID]], $this->refund_row_updates);
        $this->assertSame([], $this->refund_updates);
    }

    public function test_each_partial_refund_has_its_own_reference(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond('create_refund', ['RefundId' => static::REFUND_ID]);
        $first = $this->make_refund(500, 1);
        $second = $this->make_refund(300, 2);
        $this->recorded_refunds = [$first, $second];
        $provider = $this->make_provider();

        $provider->refund($this->order, $first);
        $provider->refund($this->order, $second);

        $this->assertSame('7-1-500', $this->client_calls[0][1][1]['ReferenceId']);
        $this->assertSame('7-1-300', $this->client_calls[1][1][1]['ReferenceId']);
    }

    public function test_a_repeat_of_the_same_refund_sends_the_same_reference_and_key(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond('create_refund', ['RefundId' => static::REFUND_ID]);
        $refund = $this->make_refund(500);
        $provider = $this->make_provider();

        $provider->refund($this->order, $refund);
        $provider->refund($this->order, $refund);

        $this->assertSame($this->client_calls[0][1], $this->client_calls[1][1]);
    }

    public function test_a_zero_decimal_refund_has_no_decimals(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->order->currency_code = 'JPY';
        $this->respond('create_refund', ['RefundId' => static::REFUND_ID]);

        $this->make_provider()->refund($this->order, $this->make_refund(500));

        $this->assertSame('500', $this->client_calls[0][1][1]['Amount']);
    }

    public function test_a_rejected_refund_throws_the_splitit_message(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond('create_refund', new SplititRejectedException('The refund amount requested exceeded the plan refundable amount.'));

        $this->expectExceptionMessage('Splitit Refund Error: The refund amount requested exceeded the plan refundable amount.');

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
        } finally {
            $this->assertSame([], $this->refund_row_updates);
        }
    }

    public function test_an_unknown_refund_result_is_checked_in_the_plan_list(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond('create_refund', new SplititUnknownResultException('x'));
        $this->respond_plan(['Refunds' => [['RefundId' => static::REFUND_ID, 'ReferenceId' => '7-0-500', 'Status' => 'Pending']]]);

        $this->assertTrue($this->make_provider()->refund($this->order, $this->make_refund(500)));

        $this->assertSame([['refund_id' => static::REFUND_ID]], $this->refund_row_updates);
    }

    public function test_an_unknown_refund_result_with_no_listed_refund_asks_the_merchant_to_check(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond('create_refund', new SplititUnknownResultException('x'));
        $this->respond_plan(['Refunds' => []]);

        $this->expectExceptionMessage('Splitit did not confirm the refund. Check the Splitit Merchant Hub before you try again.');

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
        } finally {
            $this->assertSame([], $this->refund_row_updates);
        }
    }

    public function test_an_unreadable_plan_after_an_unknown_refund_result_asks_the_merchant_to_check(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond('create_refund', new SplititUnknownResultException('x'));
        $this->respond_plan_error(new SplititUnknownResultException('x'));

        $this->expectExceptionMessage('Splitit did not confirm the refund.');

        $this->make_provider()->refund($this->order, $this->make_refund(500));
    }

    public function test_an_answer_without_a_refund_id_asks_the_merchant_to_check(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond('create_refund', ['InstallmentPlanNumber' => static::PLAN]);

        $this->expectExceptionMessage('Splitit did not confirm the refund.');

        $this->make_provider()->refund($this->order, $this->make_refund(500));
    }

    /**
     * @dataProvider unrefundable_transaction_ids
     */
    public function test_an_order_without_a_plan_number_cannot_be_refunded(?string $transaction_id): void
    {
        $this->order->payment_transaction_id = $transaction_id;

        $this->expectExceptionMessage('This order has no Splitit plan to refund.');

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
        } finally {
            $this->assertSame([], $this->client_calls);
        }
    }

    public function unrefundable_transaction_ids(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'unsettled prefix' => ['splitit-plan:' . self::PLAN],
            'short' => ['abc'],
            'path characters' => ['../x/refund'],
        ];
    }

    public function test_a_refund_webhook_completes_the_pending_refund_once(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan(['Refunds' => [$this->plan_refund('Success')]]);
        $provider = $this->make_provider();

        $this->assertTrue($provider->handle_notification($this->refund_event()));
        $this->assertTrue($provider->handle_notification($this->refund_event()));

        $this->assertSame([RefundStatus::COMPLETED], array_map(fn($update) => $update->status, $this->refund_updates));
        $this->assertCount(1, $this->client_calls);
    }

    public function test_a_failed_refund_cancels_the_row_and_logs(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan(['Refunds' => [$this->plan_refund('Failed')]]);

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event()));

        $this->assertSame([RefundStatus::CANCELLED], array_map(fn($update) => $update->status, $this->refund_updates));
        $this->assert_logged('warning', 'failed refund');
    }

    public function test_a_refund_that_is_still_pending_answers_false_so_splitit_retries(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan(['Refunds' => [$this->plan_refund('Pending')]]);

        $this->assertFalse($this->make_provider()->handle_notification($this->refund_event()));

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([], $this->logs_of('warning'));
    }

    public function test_an_unknown_refund_status_answers_false_and_logs(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan(['Refunds' => [$this->plan_refund('Reversed')]]);

        $this->assertFalse($this->make_provider()->handle_notification($this->refund_event()));

        $this->assert_logged('warning', 'does not know as done or failed');
    }

    public function test_a_refund_missing_from_the_plan_list_answers_false(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan(['Refunds' => []]);

        $this->assertFalse($this->make_provider()->handle_notification($this->refund_event()));
    }

    // Refund succeeded and refund failed events carry the plan only.

    public function test_a_refund_failed_event_cancels_the_pending_row(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan(['Refunds' => [$this->plan_refund('Failed')]]);

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_only_event('RefundFailed')));

        $this->assertSame([RefundStatus::CANCELLED], array_map(fn($update) => $update->status, $this->refund_updates));
    }

    public function test_a_refund_succeeded_event_completes_the_pending_row(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan(['Refunds' => [$this->plan_refund('Success')]]);

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_only_event('RefundSucceeded')));

        $this->assertSame([RefundStatus::COMPLETED], array_map(fn($update) => $update->status, $this->refund_updates));
    }

    public function test_a_plan_only_refund_event_answers_false_while_the_refund_is_pending(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan(['Refunds' => [$this->plan_refund('Pending')]]);

        $this->assertFalse($this->make_provider()->handle_notification($this->plan_only_event('RefundFailed')));

        $this->assertSame([], $this->refund_updates);
    }

    public function test_a_plan_only_refund_event_with_no_pending_row_makes_no_call(): void
    {
        $this->prepare_paid_order(static::PLAN);

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_only_event('RefundSucceeded')));

        $this->assertSame([], $this->client_calls);
    }

    public function test_a_plan_only_refund_event_with_an_unclear_api_result_answers_false(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan_error(new SplititUnknownResultException('x'));

        $this->assertFalse($this->make_provider()->handle_notification($this->plan_only_event('RefundFailed')));
    }

    // Plan canceled or deleted.

    public function test_a_canceled_plan_event_fails_an_unpaid_order(): void
    {
        $this->respond_plan(['Status' => 'Canceled', 'Authorization' => ['Status' => 'Failed']]);

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_only_event('PlanCancelledSucceeded')));

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_a_canceled_plan_event_puts_a_paid_order_on_hold(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond_plan(['Status' => 'Canceled']);

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_only_event('PlanDeleted')));

        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assert_logged('critical', 'canceled or deleted in Splitit');
    }

    public function test_a_cancel_event_does_nothing_when_the_plan_is_still_active(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond_plan(['Status' => 'InProgress']);

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_only_event('PlanCancelledSucceeded')));

        $this->assertSame(0, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_a_cancel_event_does_not_hold_a_refunded_order(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->order->payment_status = PaymentStatus::REFUNDED;

        $this->assertTrue($this->make_provider()->handle_notification($this->plan_only_event('PlanDeleted')));

        $this->assertSame([], $this->client_calls);
        $this->assertSame(0, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_a_cancel_event_with_an_unclear_api_result_answers_false(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond_plan_error(new SplititUnknownResultException('x'));

        $this->assertFalse($this->make_provider()->handle_notification($this->plan_only_event('PlanDeleted')));
        $this->assertSame(0, $this->count_order_calls('mark_as_on_hold'));
    }

    // Disputes: a different body with no event type.

    /**
     * @dataProvider holding_dispute_statuses
     */
    public function test_a_dispute_puts_a_paid_order_on_hold(string $status): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond_plan();

        $this->assertTrue($this->make_provider()->handle_notification($this->dispute_event($status)));

        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assert_logged('critical', 'DSP_abc');
    }

    public function holding_dispute_statuses(): array
    {
        return [['Open'], ['Pending'], ['UnderReview'], ['Lost']];
    }

    public function test_a_won_dispute_only_logs(): void
    {
        $this->prepare_paid_order(static::PLAN);

        $this->assertTrue($this->make_provider()->handle_notification($this->dispute_event('Won')));

        $this->assertSame(0, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame([], $this->client_calls);
        $this->assert_logged('info', 'was won');
    }

    public function test_a_dispute_for_an_unpaid_or_unknown_order_makes_no_call(): void
    {
        $this->assertTrue($this->make_provider()->handle_notification($this->dispute_event('Open', static::OTHER_PLAN)));
        $this->assertTrue($this->make_provider()->handle_notification($this->dispute_event('Open')));

        $this->assertSame([], $this->client_calls);
        $this->assertSame(0, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_a_dispute_with_an_unclear_api_result_answers_false(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond_plan_error(new SplititUnknownResultException('x'));

        $this->assertFalse($this->make_provider()->handle_notification($this->dispute_event('Open')));
        $this->assertSame(0, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_a_dispute_id_with_odd_characters_is_not_logged(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->respond_plan();

        $this->make_provider()->handle_notification($this->dispute_event('Open', static::PLAN, "DSP\nFAKE ENTRY"));

        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        foreach ($this->logs as $log) {
            $this->assertStringNotContainsString('FAKE ENTRY', $log[1]);
        }
    }

    public function test_an_unknown_api_result_on_a_refund_webhook_answers_false(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan_error(new SplititUnknownResultException('x'));

        $this->assertFalse($this->make_provider()->handle_notification($this->refund_event()));
    }

    public function test_a_rejected_api_read_on_a_refund_webhook_answers_true(): void
    {
        $this->seed_pending_refund();
        $this->respond_plan_error(new SplititRejectedException('Plan not found'));

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event()));
        $this->assertSame([], $this->refund_updates);
    }

    public function test_a_completed_row_makes_no_call(): void
    {
        $this->seed_pending_refund(RefundStatus::COMPLETED);

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event()));

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->refund_updates);
    }

    public function test_a_missing_row_for_a_refund_of_this_store_answers_false(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $this->recorded_refunds = [];

        $this->assertFalse($this->make_provider()->handle_notification($this->refund_event()));

        $this->assertSame([], $this->client_calls);
    }

    public function test_a_refund_made_in_the_dashboard_answers_true_and_makes_no_call(): void
    {
        $this->prepare_paid_order(static::PLAN);
        $body = $this->refund_event(static::PLAN, static::REFUND_ID, 'abcTestId');

        $this->assertTrue($this->make_provider()->handle_notification($body));

        $this->assertSame([], $this->client_calls);
    }

    public function test_a_refund_for_an_unknown_plan_answers_true(): void
    {
        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event(static::OTHER_PLAN)));

        $this->assertSame([], $this->client_calls);
    }

    public function test_a_row_without_a_refund_id_is_matched_by_its_reference_and_filled(): void
    {
        $this->seed_pending_refund(RefundStatus::PENDING, null);
        $this->respond_plan(['Refunds' => [$this->plan_refund('Succeeded')]]);

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event()));

        $this->assertSame([['refund_id' => static::REFUND_ID]], $this->refund_row_updates);
        $this->assertSame([RefundStatus::COMPLETED], array_map(fn($update) => $update->status, $this->refund_updates));
    }

    public function test_a_refund_id_with_path_characters_is_ignored(): void
    {
        $this->seed_pending_refund();

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event(static::PLAN, '../../x')));

        $this->assertSame([], $this->client_calls);
    }

    // Secrets.

    public function test_no_log_entry_or_error_holds_a_secret(): void
    {
        $this->respond('create_payment_link', new SplititRejectedException('Unauthorized. Check the client ID, the client secret and the API key.'));
        $this->respond('get_plan:' . static::PLAN, new SplititRejectedException('Unauthorized. Check the client ID, the client secret and the API key.'));
        $provider = $this->make_provider();

        try {
            $provider->pay($this->order);
        } catch (Exception $e) {
            $this->assertStringNotContainsString(static::CLIENT_SECRET, $e->getMessage());
        }
        $provider->handle_browser_return(static::REFERENCE);
        $provider->handle_notification($this->plan_event());

        $this->assertNotEmpty($this->logs);
        foreach ($this->logs as $log) {
            foreach ([static::CLIENT_SECRET, static::API_KEY] as $secret) {
                $this->assertStringNotContainsString($secret, $log[1]);
            }
        }
    }

    public function test_no_secret_reaches_the_stored_metadata(): void
    {
        $this->respond_created_plan();
        $this->make_provider()->pay($this->order);
        $this->respond_plan(['merchantOrderReference' => $this->order->payment_metadata['gateway']['reference']]);
        $this->make_provider()->handle_browser_return($this->order->payment_metadata['gateway']['reference']);

        foreach ($this->calls_of('set_payment_metadata') as $call) {
            $this->assertStringNotContainsString(static::CLIENT_SECRET, $call[1][1]);
            $this->assertStringNotContainsString(static::API_KEY, $call[1][1]);
            $this->assertStringNotContainsString('secret', $call[1][1]);
        }
    }

    // Fakes and helpers.

    /**
     * Record a client call and return its queued answer. The last queued answer repeats.
     *
     * @param string      $method
     * @param array       $arguments
     * @param string|null $key The answer key, the method name by default.
     * @return mixed
     */
    public function client_answer(string $method, array $arguments, ?string $key = null)
    {
        $this->client_calls[] = [$method, $arguments];
        $key = $key ?? $method;

        if (!isset($this->answers[$key])) {
            throw new Exception('No fake answer for ' . $key);
        }

        $answer = count($this->answers[$key]) > 1 ? array_shift($this->answers[$key]) : $this->answers[$key][0];

        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer;
    }

    public function handle_order_call(string $method, array $arguments)
    {
        if ($method === $this->fail_on) {
            throw new Exception('boom');
        }

        // A lookup is a read, so it is not recorded with the changes.
        if ($method === 'find_by_transaction_id') {
            return $arguments[0] === $this->order->payment_transaction_id ? $this->order : null;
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

        if ($method === 'set_transaction_id') {
            $this->order->payment_transaction_id = $arguments[1];
        }

        if ($method === 'set_payment_metadata') {
            // The real method replaces the gateway key.
            $this->order->payment_metadata = ['gateway' => json_decode($arguments[1], true)];
        }

        if ($method === 'update_refund') {
            $this->refund_updates[] = $arguments[0];

            // The real method saves the row, so a later read sees the new status.
            foreach ($this->recorded_refunds as $refund) {
                if ((int) $refund->id === (int) $arguments[0]->id) {
                    $refund->status = $arguments[0]->status;
                }
            }
        }

        return true;
    }

    protected function bind_fakes(): void
    {
        $this->bind_money_dependencies('USD');

        $test = $this;

        $this->client = new class($test) extends SplititClient {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function create_payment_link(array $payload, string $idempotency_key): array
            {
                return $this->test->client_answer('create_payment_link', [$payload, $idempotency_key]);
            }

            public function get_plan(string $plan_number): array
            {
                return $this->test->client_answer('get_plan', [$plan_number], 'get_plan:' . $plan_number);
            }

            public function create_refund(string $plan_number, array $payload, string $idempotency_key): array
            {
                return $this->test->client_answer('create_refund', [$plan_number, $payload, $idempotency_key]);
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

    protected function respond(string $key, $answer): void
    {
        $this->answers[$key][] = $answer;
    }

    /**
     * Build a plan as GET /installmentplans/{number} returns it, after the client's key change.
     *
     * @param array    $overrides Values to replace.
     * @param string[] $without   Keys to leave out.
     * @return array
     */
    protected function plan(array $overrides = [], array $without = []): array
    {
        $plan = array_replace([
            'InstallmentPlanNumber' => static::PLAN,
            'MerchantOrderReference' => static::REFERENCE,
            'Status' => 'InProgress',
            'Currency' => 'USD',
            'PurchaseAmount' => 10.5,
            'TotalAmount' => 10.5,
            'Authorization' => ['Status' => 'Succeeded'],
            'Refunds' => [],
        ], $overrides);

        return array_diff_key($plan, array_flip($without));
    }

    protected function respond_plan(array $overrides = [], array $without = []): void
    {
        $this->respond('get_plan:' . static::PLAN, $this->plan($overrides, $without));
    }

    protected function respond_plan_error(\Throwable $error): void
    {
        $this->respond('get_plan:' . static::PLAN, $error);
    }

    protected function respond_created_plan(): void
    {
        $this->respond('create_payment_link', [
            'InstallmentPlanNumber' => static::PLAN,
            'MerchantOrderReference' => static::REFERENCE,
            'PurchaseAmount' => 10.5,
            'Currency' => 'USD',
            'CheckoutUrl' => ['Url' => static::PAGE_URL, 'ValidUntil' => '2026-12-22T10:00:00Z'],
        ]);
    }

    protected function plan_refund(string $status): array
    {
        return ['RefundId' => static::REFUND_ID, 'ReferenceId' => static::REFUND_REFERENCE, 'Status' => $status, 'RequestedAmount' => 5.0];
    }

    protected function created_payload(): array
    {
        $this->assertSame('create_payment_link', $this->client_calls[0][0]);

        return $this->client_calls[0][1][0];
    }

    /**
     * Build a PlanCreatedSucceeded webhook body as Splitit documents it: upper-case first letters.
     *
     * @param string $plan_number
     * @param array  $plan_extra  Extra plan fields.
     * @return string
     */
    protected function plan_event(string $plan_number = self::PLAN, array $plan_extra = []): string
    {
        return (string) json_encode([
            'InstallmentPlanEventType' => 'PlanCreatedSucceeded',
            'InstallmentPlan' => array_merge(['InstallmentPlanNumber' => $plan_number, 'RefOrderNumber' => static::REFERENCE], $plan_extra),
        ]);
    }

    protected function plan_only_event(string $type, string $plan_number = self::PLAN): string
    {
        return (string) json_encode(['InstallmentPlanEventType' => $type, 'InstallmentPlan' => ['InstallmentPlanNumber' => $plan_number]]);
    }

    protected function dispute_event(string $status, string $plan_number = self::PLAN, string $dispute_id = 'DSP_abc'): string
    {
        return (string) json_encode([
            'InstallmentPlanNumber' => $plan_number,
            'DisputeStatus' => $status,
            'DisputeCreatedDate' => '2026-11-14T05:44:34.3564309+00:00',
            'Amount' => 50,
            'CurrencyCode' => 'USD',
            'DisputeId' => $dispute_id,
        ]);
    }

    protected function refund_event(string $plan_number = self::PLAN, string $refund_id = self::REFUND_ID, string $reference = self::REFUND_REFERENCE): string
    {
        return (string) json_encode([
            'InstallmentPlanEventType' => 'RefundCompleted',
            'RefundId' => $refund_id,
            'IdempotencyKey' => 'abc',
            'InstallmentPlanNumber' => $plan_number,
            'CurrencyCode' => 'USD',
            'RefundSummary' => ['TotalAmount' => 5.0, 'FailedAmount' => 0.0, 'SucceedAmount' => 5.0, 'PendingAmount' => 0.0],
            'ReferenceId' => $reference,
        ]);
    }

    protected function settings(array $overrides = []): array
    {
        return array_merge([
            'client_id' => static::CLIENT_ID,
            'client_secret' => static::CLIENT_SECRET,
            'api_key' => static::API_KEY,
            'sandbox' => true,
        ], $overrides);
    }

    protected function make_provider(?array $settings = null, bool $enabled = true): Splitit
    {
        $provider = new class($this) extends Splitit {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = 'splitit';
                $this->settings_key = 'splitit';
                $this->title = 'Splitit';
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return $this->test->webhook_url;
            }

            protected function make_client(string $client_id, string $client_secret, string $api_key, bool $sandbox): SplititClient
            {
                $this->test->made_clients[] = [$client_id, $client_secret, $api_key, $sandbox];

                return $this->test->client;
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

                if ($this->test->fail_on_lock) {
                    ($this->test->fail_on_lock)();
                    $this->test->fail_on_lock = null;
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
            protected $splitit_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->splitit_test = $test;
            }

            public function refunds()
            {
                return new class($this->splitit_test) {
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
        $order->payment_provider = 'splitit';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'USD';
        $order->invoiced_total = 1050;
        $order->payment_transaction_id = 'splitit-plan:' . static::PLAN;
        $order->billing_first_name = 'Jane';
        $order->billing_last_name = 'Smith';
        $order->billing_email = 'jane@example.com';
        $order->billing_phone = '+1 (555) 123-4567';
        $order->billing_address_line1 = '1 Main St';
        $order->billing_address_line2 = 'Apt 2';
        $order->billing_city = 'Austin';
        $order->billing_state = 'TX';
        $order->billing_postal_code = '78701';
        $order->billing_country = 'US';
        $order->shipping_first_name = 'John';
        $order->shipping_last_name = 'Doe';
        $order->shipping_email = '';
        $order->shipping_phone = '';
        $order->shipping_address_line1 = '9 Side Rd';
        $order->shipping_address_line2 = '';
        $order->shipping_city = 'London';
        $order->shipping_state = '';
        $order->shipping_postal_code = 'SW1A 1AA';
        $order->shipping_country = 'GB';
        $order->customer_first_name = '';
        $order->customer_last_name = '';
        $order->customer_email = '';
        $order->customer_phone = '';
        $order->payment_metadata = ['gateway' => [
            'reference' => static::REFERENCE,
            'plan_number' => static::PLAN,
            'amount' => 1050,
            'currency' => 'USD',
        ]];

        return $order;
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $splitit_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->splitit_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->splitit_test->refund_row_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';

        return $refund;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING, ?string $refund_id = self::REFUND_ID): void
    {
        $this->prepare_paid_order(static::PLAN);
        $refund = $this->make_refund(500);
        $refund->status = $status;
        $refund->refund_id = $refund_id;
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
    }

    protected function prepare_paid_order(string $plan_number): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = $plan_number;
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

    protected function count_order_calls(string $method): int
    {
        return count($this->calls_of($method));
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
