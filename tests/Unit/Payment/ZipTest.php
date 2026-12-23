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
use Kirki\Ecommerce\Payments\Zip;
use Kirki\Ecommerce\Payments\ZipConstant;
use Kirki\Ecommerce\Payments\ZipGateway;
use Kirki\Ecommerce\Payments\ZipMerchantGateway;
use Kirki\Ecommerce\Payments\ZipPayment;
use Kirki\Ecommerce\Payments\ZipRejectedException;
use Kirki\Ecommerce\Payments\ZipSignal;
use Kirki\Ecommerce\Payments\ZipStart;
use Kirki\Ecommerce\Payments\ZipUnknownResultException;
use Kirki\Ecommerce\Payments\ZipUsGateway;
use Kirki\Ecommerce\Tests\Support\FakeZipGateway;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['ZipConstant', 'ZipRejectedException', 'ZipUnknownResultException', 'ZipStart', 'ZipSignal', 'ZipUrls', 'ZipPayment', 'ZipRefundResult', 'ZipGateway', 'ZipOrderFields', 'ZipMerchantClient', 'ZipMerchantPayload', 'ZipMerchantGateway', 'ZipUsSigner', 'ZipUsClient', 'ZipUsPayload', 'ZipUsGateway', 'ZipPaymentCheckJob', 'ZipRefundCheckJob', 'Zip'] as $zip_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-zip/src/' . $zip_class . '.php';
}

/**
 * Tests the Zip provider against a fake ZipGateway, so no test here names a Zip field or a Zip host.
 */
class ZipTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/zip';
    const UUID = 'uuid-1';
    const ATTEMPT = '7-a1b2c3d4e5f6';
    const HANDLE = 'au-co_2epOoDTtnQybbOciXquwiT';
    const RETURN_HANDLE = 'co_2epOoDTtnQybbOciXquwiT';
    const CHARGE_ID = 'au-ch_9';
    const KEY = 'zip-secret<a*key';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';

    /** @var array<int, array{0: string, 1: array}> */
    public $order_calls = [];

    /** @var array<int, array{0: string, 1: string}> */
    public $logs = [];

    /** @var string[] */
    public $db_calls = [];

    /** @var int[] */
    public $locked_orders = [];

    /** @var Order */
    public $order;

    /** @var string|null */
    public $fail_on = null;

    /** @var callable|null Runs after the lock, to act as another request that finished first. */
    public $after_lock = null;

    /** @var array<int, array> */
    public $scheduled_checks = [];

    /** @var array<int, array> */
    public $scheduled_refund_checks = [];

    /** @var bool */
    public $dispatch_fails = false;

    /** @var bool */
    public $lock_busy = false;

    /** @var array<int, Refund> */
    public $recorded_refunds = [];

    /** @var array<int, mixed> */
    public $refund_updates = [];

    /** @var array<int, array<string, mixed>> */
    public $refund_row_updates = [];

    /** @var FakeZipGateway */
    public $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->order = $this->make_order();
        $this->gateway = new FakeZipGateway(new ZipStart('https://sandbox.zip.co/checkout?co=co_2epOoDTtnQybbOciXquwiT', static::HANDLE), new ZipSignal(static::RETURN_HANDLE, 'approved'));
        $this->bind_fakes();
    }

    protected function tearDown(): void
    {
        $router = new \ReflectionProperty(Route::class, 'site_router');
        $router->setAccessible(true);
        $router->setValue(null, null);
        $_GET = [];
        unset($_SERVER['HTTP_X_QP_SIGNATURE']);

        parent::tearDown();
    }

    // Provider and settings.

    public function test_provider_is_online_with_id_zip(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('zip', $provider->id());
        $this->assertFalse($provider->is_offline());
        $this->assertFalse($provider->has_webhook());
    }

    public function test_it_supports_the_two_decimal_currencies_that_zip_lists(): void
    {
        $provider = $this->make_provider();

        $this->assertSame(['AED', 'AUD', 'CAD', 'CZK', 'GBP', 'MXN', 'NZD', 'PHP', 'PLN', 'SAR', 'USD', 'ZAR'], $provider->supported_currencies());

        foreach (['AUD', 'NZD', 'USD', 'GBP', 'ZAR'] as $code) {
            $this->assertTrue($provider->supports_currency($code), $code);
        }
    }

    /**
     * @dataProvider unsupported_currencies
     */
    public function test_it_does_not_support_a_currency_that_zip_would_round(string $code): void
    {
        $this->assertFalse($this->make_provider()->supports_currency($code));
    }

    public function unsupported_currencies(): array
    {
        return ['Kuwaiti dinar' => ['KWD'], 'Bahraini dinar' => ['BHD'], 'Omani rial' => ['OMR'], 'yen' => ['JPY'], 'Singapore dollar' => ['SGD']];
    }

    public function test_the_key_keeps_special_characters(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['api_key' => ' zip-a<b*c ']]);

        $this->assertSame('zip-a<b*c', $sanitized['api_key']);
    }

    public function test_settings_accept_a_partial_save(): void
    {
        $this->assertTrue($this->call($this->make_provider(), 'validate_settings', [['sandbox' => true]]));
        $this->assertTrue($this->call($this->make_provider(), 'validate_settings', [['api_key' => 'abc']]));
    }

    public function test_admin_fields_choose_the_api_and_hold_the_credentials_of_each(): void
    {
        $fields = array_column($this->make_provider()->admin_fields(), null, 'name');

        $this->assertSame(['api', 'api_key', 'merchant_id', 'secret_key', 'sandbox'], array_keys($fields));
        $this->assertSame('select', $fields['api']['type']);
        $this->assertSame(['merchant', 'us'], array_column($fields['api']['options'], 'value'));
        $this->assertSame('password', $fields['api_key']['type']);
        $this->assertSame('text', $fields['merchant_id']['type']);
        $this->assertSame('password', $fields['secret_key']['type']);
        $this->assertSame('checkbox', $fields['sandbox']['type']);
    }

    public function test_a_missing_sandbox_value_means_the_sandbox_host(): void
    {
        $provider = $this->make_real_gateway_provider(['api_key' => static::KEY]);

        $this->assertTrue($this->client_sandbox_flag($provider));
        $this->assertTrue($this->client_sandbox_flag($this->make_real_gateway_provider(['api_key' => static::KEY, 'sandbox' => true])));
        $this->assertFalse($this->client_sandbox_flag($this->make_real_gateway_provider(['api_key' => static::KEY, 'sandbox' => false])));
    }

    public function test_the_webhook_endpoint_changes_nothing(): void
    {
        $this->assertTrue($this->make_provider()->webhook());
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->gateway->calls);
    }

    // Starting a payment.

    public function test_pay_starts_the_session_and_redirects(): void
    {
        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame('https://sandbox.zip.co/checkout?co=co_2epOoDTtnQybbOciXquwiT', $action->value);

        [$method, $arguments] = $this->gateway->calls[0];
        $this->assertSame('start', $method);
        $this->assertSame($this->order, $arguments[0]);
        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $arguments[1]);
        $this->assertSame(static::WEBHOOK_URL, $arguments[2]->return);
        $this->assertSame(static::WEBHOOK_URL, $arguments[2]->callback);
        $this->assertSame(static::WEBHOOK_URL . '?zip_return=cancel&zip_attempt=' . $arguments[1], $arguments[2]->cancel);
    }

    public function test_pay_stores_the_attempt_and_the_checkout_but_no_secret(): void
    {
        $this->make_provider()->pay($this->order);

        $stored = $this->order->payment_metadata['gateway'];
        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $stored['attempt']);
        $this->assertSame(static::HANDLE, $stored['handle']);
        $this->assertSame(12345, $stored['amount']);
        $this->assertSame('AUD', $stored['currency']);
        $this->assertStringNotContainsString(static::KEY, wp_json_encode($stored));
    }

    public function test_pay_keeps_the_checkout_as_a_provisional_transaction_id_without_the_region_prefix(): void
    {
        $this->make_provider()->pay($this->order);

        $this->assertSame('zip:' . static::RETURN_HANDLE, $this->order->payment_transaction_id);
    }

    public function test_every_attempt_has_a_new_reference(): void
    {
        $provider = $this->make_provider();

        $provider->pay($this->order);
        $first = $this->order->payment_metadata['gateway']['attempt'];
        $provider->pay($this->order);

        $this->assertNotSame($first, $this->order->payment_metadata['gateway']['attempt']);
    }

    public function test_pay_schedules_the_first_check(): void
    {
        $this->make_provider()->pay($this->order);

        $this->assertCount(1, $this->scheduled_checks);
        $this->assertSame([7, $this->order->payment_metadata['gateway']['attempt'], 0, 300], $this->scheduled_checks[0]);
    }

    public function test_a_queue_error_does_not_stop_the_payment(): void
    {
        $this->dispatch_fails = true;

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assert_logged('error', 'could not schedule a check');
    }

    public function test_pay_fails_for_a_disabled_provider_without_a_call(): void
    {
        $this->assert_pay_fails($this->make_provider(null, false), 'Zip is not enabled.');
    }

    public function test_pay_fails_for_an_unsupported_currency_without_a_call(): void
    {
        $this->order->currency_code = 'KWD';

        $this->assert_pay_fails($this->make_provider(), 'KWD');
    }

    public function test_pay_fails_without_a_key_before_any_call(): void
    {
        $provider = $this->make_real_gateway_provider(['api_key' => '']);

        $this->assert_pay_fails($provider, 'Zip credentials are missing.');
        $this->assertSame([], $this->gateway->calls);
    }

    public function test_a_refused_start_shows_the_zip_message_and_is_logged(): void
    {
        $this->gateway->start_error = new ZipRejectedException('Billing country not supported');

        $this->assert_pay_fails($this->make_provider(), 'Zip Payment Error: Billing country not supported');
        $this->assert_logged('error', 'Billing country not supported');
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_a_page_that_is_not_https_is_refused(): void
    {
        $this->gateway->start = new ZipStart('http://sandbox.zip.co/checkout', static::HANDLE);

        $this->assert_pay_fails($this->make_provider(), 'Zip did not return a checkout page.');
        $this->assertSame([], $this->order_calls);
    }

    // Return: finding the order.

    public function test_a_return_for_an_unknown_checkout_has_no_order_and_makes_no_zip_call(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->signal = new ZipSignal('co_unknownunknown1', 'approved');

        $response = $this->make_provider()->handle_browser_return(['checkoutId' => 'co_unknownunknown1', 'result' => 'approved']);

        $this->assert_redirect($response, static::HOME_URL);
        $this->assertSame(['read_return'], array_column($this->gateway->calls, 0));
    }

    public function test_a_return_without_a_checkout_id_goes_home(): void
    {
        $this->gateway->signal = new ZipSignal('', 'approved');

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::HOME_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function test_the_return_may_leave_out_the_region_prefix(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->signal = new ZipSignal(static::RETURN_HANDLE, 'approved');
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PENDING);

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
    }

    public function test_the_return_with_the_region_prefix_finds_the_same_order(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->signal = new ZipSignal(static::HANDLE, 'approved');
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PENDING);

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::SUCCESS_URL);
    }

    public function test_an_order_of_another_provider_is_not_found(): void
    {
        $this->prepare_waiting_order();
        $this->order->payment_provider = 'stripe';

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::HOME_URL);
        $this->assertSame(['read_return'], array_column($this->gateway->calls, 0));
    }

    public function test_an_order_whose_stored_checkout_differs_is_not_found(): void
    {
        $this->prepare_waiting_order();
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'handle' => 'au-co_otherotherother']];

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::HOME_URL);
        $this->assertSame(['read_return'], array_column($this->gateway->calls, 0));
    }

    public function test_a_throw_in_the_return_is_logged_and_goes_home(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->read_error = new Exception('boom');

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::HOME_URL);
        $this->assert_logged('critical', 'Zip browser return failed: boom');
    }

    public function test_handle_return_reads_the_query_of_the_request(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PENDING);
        $_GET = ['checkoutId' => static::RETURN_HANDLE, 'result' => 'approved'];

        $response = $this->make_provider()->handle_return(new \Kirki\Ecommerce\Framework\Http\Request());

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame($_GET, $this->gateway->calls[0][1][0]);
    }

    // Return: confirming and settling.

    public function test_an_approved_checkout_is_charged_and_the_order_is_paid(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PAID, ['transaction_id' => static::CHARGE_ID, 'fields' => ['checkout_id' => static::HANDLE, 'charge_id' => static::CHARGE_ID, 'state' => 'captured', 'receipt_number' => 'R-1', 'secret_thing' => 'x']]);

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(['read_return', 'lookup', 'complete'], array_column($this->gateway->calls, 0));
        $this->assertSame(static::CHARGE_ID, $this->order->payment_transaction_id);
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(['transaction', 'commit'], array_values(array_unique($this->db_calls)));
    }

    public function test_every_zip_call_happens_before_the_lock(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PAID, ['transaction_id' => static::CHARGE_ID]);
        $calls_at_lock = null;
        $this->after_lock = function () use (&$calls_at_lock) {
            $calls_at_lock = array_column($this->gateway->calls, 0);
        };

        $this->make_provider()->handle_browser_return([]);

        $this->assertSame(['read_return', 'lookup', 'complete'], $calls_at_lock);
    }

    public function test_settlement_merges_the_safe_fields_and_keeps_the_attempt(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PAID, ['transaction_id' => static::CHARGE_ID, 'fields' => ['checkout_id' => static::HANDLE, 'charge_id' => static::CHARGE_ID, 'state' => 'captured', 'receipt_number' => 'R-1', 'email' => 'x@example.com']]);

        $this->make_provider()->handle_browser_return([]);

        $stored = $this->order->payment_metadata['gateway'];
        $this->assertSame(static::ATTEMPT, $stored['attempt']);
        $this->assertSame(static::HANDLE, $stored['handle']);
        $this->assertSame('R-1', $stored['receipt_number']);
        $this->assertSame(static::CHARGE_ID, $stored['charge_id']);
        $this->assertArrayNotHasKey('email', $stored);
    }

    public function test_a_wrong_approved_amount_holds_the_order_and_never_charges(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED, ['amount_minor' => 12300]);

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertNotContains('complete', array_column($this->gateway->calls, 0));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'expected 123.45 AUD, received 123.00 AUD');
        $this->assert_logged('critical', 'No money moved');
    }

    public function test_a_wrong_approved_currency_holds_the_order_and_never_charges(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED, ['currency' => 'NZD']);

        $this->make_provider()->handle_browser_return([]);

        $this->assertNotContains('complete', array_column($this->gateway->calls, 0));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_a_missing_approved_amount_holds_the_order(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED, ['amount_minor' => -1]);

        $this->make_provider()->handle_browser_return([]);

        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assert_logged('critical', 'received no amount');
    }

    public function test_an_order_that_is_on_hold_already_is_not_put_on_hold_again(): void
    {
        $this->prepare_waiting_order();
        $this->order->order_status = OrderStatus::ON_HOLD_UNPAID;
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED, ['amount_minor' => 1]);

        $this->make_provider()->handle_browser_return([]);

        $this->assertSame(0, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_a_captured_amount_that_differs_holds_the_order_and_goes_to_the_success_page(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PAID, ['transaction_id' => static::CHARGE_ID, 'amount_minor' => 10000]);

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'The order is on hold');
    }

    public function test_a_return_for_a_settled_order_makes_no_zip_call(): void
    {
        $this->prepare_waiting_order();
        $this->order->payment_status = PaymentStatus::PAID;

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(['read_return'], array_column($this->gateway->calls, 0));
    }

    public function test_a_refunded_order_counts_as_settled(): void
    {
        $this->prepare_waiting_order();
        $this->order->payment_status = PaymentStatus::REFUNDED;

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::SUCCESS_URL);
        $this->assertSame(['read_return'], array_column($this->gateway->calls, 0));
    }

    public function test_a_payment_that_settles_while_waiting_for_the_lock_is_not_paid_twice(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PAID, ['transaction_id' => static::CHARGE_ID]);
        $this->after_lock = function () {
            $this->order->payment_status = PaymentStatus::PAID;
            $this->order->payment_transaction_id = static::CHARGE_ID;
        };

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_a_second_transaction_on_a_settled_order_is_logged_as_a_double_payment(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PAID, ['transaction_id' => 'au-ch_second']);
        $this->after_lock = function () {
            $this->order->payment_status = PaymentStatus::PAID;
            $this->order->payment_transaction_id = static::CHARGE_ID;
        };

        $this->make_provider()->handle_browser_return([]);

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'Check for a double payment');
    }

    /**
     * @dataProvider cancelled_statuses
     */
    public function test_a_cancelled_order_is_not_paid_and_the_merchant_is_told_to_refund(string $status): void
    {
        $this->prepare_waiting_order();
        $this->order->order_status = $status;
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PAID, ['transaction_id' => static::CHARGE_ID]);

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'Refund it in the Zip dashboard');
    }

    public function cancelled_statuses(): array
    {
        return ['unpaid cancelled' => [OrderStatus::UNPAID_CANCELLED], 'failed cancelled' => [OrderStatus::FAILED_CANCELLED]];
    }

    public function test_the_two_calls_of_the_same_confirmation_settle_the_order_once(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PAID, ['transaction_id' => static::CHARGE_ID]);
        $provider = $this->make_provider();

        $provider->handle_browser_return([]);
        $provider->handle_browser_return([]);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_an_order_update_that_fails_after_the_charge_goes_to_the_success_page_with_a_critical_log(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PAID, ['transaction_id' => static::CHARGE_ID]);
        $this->fail_on = 'mark_payment_as_paid';

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assert_logged('critical', 'is captured, but order 7 did not update');
        $this->assertContains('rollback', $this->db_calls);
    }

    public function test_a_charge_that_is_not_captured_goes_to_the_success_page_with_a_critical_log(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PENDING, ['fields' => ['state' => 'authorised']]);

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'did not capture the payment of order 7 (state authorised)');
    }

    public function test_a_charge_with_no_clear_result_goes_to_the_success_page(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->complete_error = new ZipUnknownResultException('timeout');

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assert_logged('critical', 'did not confirm the charge of order 7');
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_a_refused_charge_goes_to_the_failed_page_with_a_critical_log(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->complete_error = new ZipRejectedException('Cannot charge checkout.');

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assert_logged('critical', 'refused the charge of the approved checkout of order 7: Cannot charge checkout.');
    }

    // Return: pending, declined, expired, unknown.

    public function test_a_pending_checkout_goes_to_the_success_page_and_changes_nothing(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PENDING);

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
    }

    /**
     * @dataProvider negative_results
     */
    public function test_a_declined_or_cancelled_return_goes_to_the_failed_page_and_changes_nothing(string $result): void
    {
        $this->prepare_waiting_order();
        $this->gateway->signal = new ZipSignal(static::HANDLE, $result);
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PENDING);

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function negative_results(): array
    {
        return ['declined' => ['declined'], 'cancelled' => ['cancelled']];
    }

    public function test_a_referred_return_waits_on_the_success_page(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->signal = new ZipSignal(static::HANDLE, 'referred');
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PENDING);

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::SUCCESS_URL);
    }

    public function test_a_forged_decline_cannot_fail_a_paid_order(): void
    {
        $this->prepare_waiting_order();
        $this->order->payment_status = PaymentStatus::PAID;
        $this->gateway->signal = new ZipSignal(static::HANDLE, 'declined');

        $this->make_provider()->handle_browser_return([]);

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    public function test_an_expired_checkout_fails_the_order_once(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_EXPIRED);

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame([7], $this->locked_orders);
    }

    public function test_an_expired_checkout_does_not_fail_an_order_that_settled_meanwhile(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_EXPIRED);
        $this->after_lock = function () {
            $this->order->payment_status = PaymentStatus::PAID;
        };

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_a_lookup_with_no_clear_result_goes_to_the_success_page_with_a_critical_log(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->lookup_error = new ZipUnknownResultException('timeout');

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assert_logged('critical', 'has no confirmed result');
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_refused_lookup_goes_to_the_failed_page_with_a_warning(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->lookup_error = new ZipRejectedException('Checkout not found');

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assert_logged('warning', 'cannot be read: Checkout not found');
    }

    public function test_a_checkout_of_another_attempt_changes_nothing(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED, ['attempt' => '7-ffffffffffff']);

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertNotContains('complete', array_column($this->gateway->calls, 0));
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'does not belong to attempt');
    }

    // Scheduled checks.

    public function test_a_check_for_a_settled_order_makes_no_call_and_stops(): void
    {
        $this->prepare_waiting_order();
        $this->order->payment_status = PaymentStatus::PAID;

        $this->make_provider()->run_payment_check(7, static::ATTEMPT, 0);

        $this->assertSame([], $this->gateway->calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_a_check_settles_a_late_approval(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_APPROVED);
        $this->gateway->charged = $this->payment(ZipPayment::STATE_PAID, ['transaction_id' => static::CHARGE_ID]);

        $this->make_provider()->run_payment_check(7, static::ATTEMPT, 1);

        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_a_check_of_a_pending_checkout_schedules_the_next_check(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PENDING);

        $this->make_provider()->run_payment_check(7, static::ATTEMPT, 0);

        $this->assertSame([[7, static::ATTEMPT, 1, 600]], $this->scheduled_checks);
    }

    public function test_a_check_with_no_clear_result_schedules_the_next_check(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->lookup_error = new ZipUnknownResultException('timeout');

        $this->make_provider()->run_payment_check(7, static::ATTEMPT, 2);

        $this->assertSame([[7, static::ATTEMPT, 3, 18000]], $this->scheduled_checks);
    }

    public function test_a_check_never_fails_the_order_for_a_declined_checkout(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PENDING);

        $this->make_provider()->run_payment_check(7, static::ATTEMPT, 0);

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_a_check_of_an_expired_checkout_fails_the_order_and_stops(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_EXPIRED);

        $this->make_provider()->run_payment_check(7, static::ATTEMPT, 4);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_a_check_of_an_older_attempt_stops_without_a_call(): void
    {
        $this->prepare_waiting_order();

        $this->make_provider()->run_payment_check(7, '7-ffffffffffff', 0);

        $this->assertSame([], $this->gateway->calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_the_checks_use_the_five_delays_and_the_last_one_logs_a_warning(): void
    {
        $this->prepare_waiting_order();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PENDING);
        $provider = $this->make_provider();

        foreach ([0, 1, 2, 3] as $check) {
            $provider->run_payment_check(7, static::ATTEMPT, $check);
        }

        $this->assertSame([600, 2700, 18000, 64800], array_column($this->scheduled_checks, 3));

        $this->scheduled_checks = [];
        $provider->run_payment_check(7, static::ATTEMPT, 4);

        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('warning', 'The scheduled checks have ended');
        $this->assertSame([300, 600, 2700, 18000, 64800], ZipConstant::PAYMENT_CHECK_DELAYS_SECONDS);
    }

    public function test_a_check_for_a_missing_order_stops(): void
    {
        $this->prepare_waiting_order();

        $this->make_provider()->run_payment_check(99, static::ATTEMPT, 0);

        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('warning', 'found no order 99');
    }

    // Refunds.

    public function test_a_refund_goes_to_zip_and_stays_pending_with_a_finishing_job(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(2000);

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));

        [$method, $arguments] = $this->gateway->calls[0];
        $this->assertSame('refund', $method);
        $this->assertSame('7-0-2000-' . gmdate('YmdH'), $arguments[2]);
        $this->assertMatchesRegularExpression('/^kirki-zip-[a-f0-9]{32}$/', $arguments[3]);
        $this->assertSame([['refund_id' => 'au-rf_1']], $this->refund_row_updates);
        $this->assertSame([[7, 1, 60]], $this->scheduled_refund_checks);
        $this->assertSame([], $this->refund_updates);
    }

    public function test_the_refund_reference_counts_the_earlier_refunds(): void
    {
        $this->prepare_paid_order();
        $this->recorded_refunds = [$this->make_refund(1000, 5)];

        $this->make_provider()->refund($this->order, $this->make_refund(2000, 6));

        $this->assertSame('7-1-2000-' . gmdate('YmdH'), $this->gateway->calls[0][1][2]);
    }

    public function test_a_repeat_in_the_same_hour_has_the_same_reference_and_key(): void
    {
        $this->prepare_paid_order();
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(2000));
        $provider->refund($this->order, $this->make_refund(2000));

        $this->assertSame($this->gateway->calls[0][1][2], $this->gateway->calls[1][1][2]);
        $this->assertSame($this->gateway->calls[0][1][3], $this->gateway->calls[1][1][3]);
    }

    public function test_another_amount_has_another_reference_and_key(): void
    {
        $this->prepare_paid_order();
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(2000));
        $provider->refund($this->order, $this->make_refund(2500));

        $this->assertNotSame($this->gateway->calls[0][1][2], $this->gateway->calls[1][1][2]);
        $this->assertNotSame($this->gateway->calls[0][1][3], $this->gateway->calls[1][1][3]);
    }

    public function test_a_refund_with_no_transaction_id_is_refused_before_any_call(): void
    {
        $this->order->payment_transaction_id = null;

        $this->assert_refund_fails('This order has no Zip payment to refund.');
        $this->assertSame([], $this->gateway->calls);
    }

    public function test_a_provisional_checkout_id_is_not_a_payment_to_refund(): void
    {
        $this->order->payment_transaction_id = 'zip:' . static::RETURN_HANDLE;

        $this->assert_refund_fails('This order has no Zip payment to refund.');
        $this->assertSame([], $this->gateway->calls);
    }

    public function test_a_refused_refund_shows_the_zip_message_and_schedules_nothing(): void
    {
        $this->prepare_paid_order();
        $this->gateway->refund_error = new ZipRejectedException('amount_invalid: Refund exceeds the charge.');

        $this->assert_refund_fails('Zip Refund Error: amount_invalid: Refund exceeds the charge.');
        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assertSame([], $this->refund_row_updates);
    }

    public function test_a_refund_with_no_clear_result_tells_the_merchant_how_to_repeat_it(): void
    {
        $this->prepare_paid_order();
        $this->gateway->refund_error = new ZipUnknownResultException('timeout');

        $this->assert_refund_fails('Zip did not confirm the refund. Try again in the same hour');
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_the_refund_job_completes_a_pending_refund_once(): void
    {
        $this->seed_pending_refund();
        $provider = $this->make_provider();

        $provider->run_refund_check(7, 1);
        $provider->run_refund_check(7, 1);

        $this->assertSame(1, $this->count_order_calls('update_refund'));
        $this->assertSame(RefundStatus::COMPLETED, $this->refund_updates[0]->status);
        $this->assertSame(1, (int) $this->refund_updates[0]->id);
        $this->assertSame('au-rf_1', $this->refund_updates[0]->refund_id);
    }

    public function test_the_refund_job_leaves_a_refund_that_is_not_pending(): void
    {
        $this->seed_pending_refund(RefundStatus::CANCELLED);

        $this->make_provider()->run_refund_check(7, 1);

        $this->assertSame(0, $this->count_order_calls('update_refund'));
    }

    public function test_the_refund_job_leaves_a_refund_without_a_zip_id(): void
    {
        $this->seed_pending_refund(RefundStatus::PENDING, null);

        $this->make_provider()->run_refund_check(7, 1);

        $this->assertSame(0, $this->count_order_calls('update_refund'));
    }

    public function test_the_refund_job_does_nothing_while_another_job_holds_the_lock(): void
    {
        $this->seed_pending_refund();
        $this->lock_busy = true;

        $this->make_provider()->run_refund_check(7, 1);

        $this->assertSame(0, $this->count_order_calls('update_refund'));
    }

    public function test_a_refund_job_for_a_missing_refund_row_does_nothing(): void
    {
        $this->prepare_paid_order();

        $this->make_provider()->run_refund_check(7, 77);

        $this->assertSame(0, $this->count_order_calls('update_refund'));
    }

    public function test_a_failing_refund_update_is_logged_and_does_not_throw(): void
    {
        $this->seed_pending_refund();
        $this->fail_on = 'update_refund';

        $this->make_provider()->run_refund_check(7, 1);

        $this->assert_logged('critical', 'could not complete refund 1 of order 7');
    }

    // The Zip account type.

    public function test_the_us_account_type_accepts_usd_only(): void
    {
        $provider = $this->make_provider($this->settings(['api' => 'us']));

        $this->assertSame(['USD'], $provider->supported_currencies());
        $this->assertTrue($provider->supports_currency('USD'));
        $this->assertFalse($provider->supports_currency('AUD'));
    }

    public function test_a_store_that_never_saved_the_account_type_uses_the_merchant_api(): void
    {
        $provider = $this->make_provider($this->settings());

        $this->assertTrue($provider->supports_currency('AUD'));
        $this->assertTrue($this->call($provider, 'validate_settings', [['api' => 'merchant']]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['api' => 'us']]));
    }

    public function test_settings_refuse_an_unknown_account_type(): void
    {
        $this->expectException(\Kirki\Ecommerce\Framework\Exceptions\ValidationException::class);

        $this->call($this->make_provider(), 'validate_settings', [['api' => 'eu']]);
    }

    public function test_the_secret_and_the_merchant_id_keep_their_characters_and_lose_the_edge_spaces(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['api' => 'us', 'merchant_id' => ' M<a1 ', 'secret_key' => ' s<a&b* ']]);

        $this->assertSame('us', $sanitized['api']);
        $this->assertSame('M<a1', $sanitized['merchant_id']);
        $this->assertSame('s<a&b*', $sanitized['secret_key']);
    }

    public function test_the_us_account_type_builds_the_us_gateway(): void
    {
        $provider = $this->make_real_gateway_provider(['api' => 'us', 'merchant_id' => 'M1', 'secret_key' => 'secret']);

        $this->assertInstanceOf(ZipUsGateway::class, $provider->real_gateway());
    }

    public function test_the_merchant_api_is_the_default_gateway(): void
    {
        $this->assertInstanceOf(ZipMerchantGateway::class, $this->make_real_gateway_provider(['api_key' => static::KEY])->real_gateway());
    }

    /**
     * @dataProvider missing_credentials
     */
    public function test_each_account_type_needs_its_own_credentials(array $settings): void
    {
        $this->order->currency_code = ($settings['api'] ?? '') === 'us' ? 'USD' : 'AUD';
        $provider = $this->make_real_gateway_provider($settings);

        $this->assert_pay_fails($provider, 'Zip credentials are missing.');
        $this->assertSame([], $this->gateway->calls);
    }

    public function missing_credentials(): array
    {
        return [
            'merchant: no key' => [['api' => 'merchant', 'api_key' => '']],
            'merchant: only a US secret' => [['api' => 'merchant', 'secret_key' => 'x', 'merchant_id' => 'M1']],
            'us: no secret' => [['api' => 'us', 'merchant_id' => 'M1']],
            'us: no merchant id' => [['api' => 'us', 'secret_key' => 'secret']],
            'us: only an API key' => [['api' => 'us', 'api_key' => static::KEY]],
        ];
    }

    public function test_the_us_sandbox_switch_defaults_to_the_sandbox_host(): void
    {
        $gateway = $this->make_real_gateway_provider(['api' => 'us', 'merchant_id' => 'M1', 'secret_key' => 'secret'])->real_gateway();
        $client_property = new \ReflectionProperty(ZipUsGateway::class, 'client');
        $client_property->setAccessible(true);
        $client = $client_property->getValue($gateway);
        $sandbox_property = new \ReflectionProperty($client, 'sandbox');
        $sandbox_property->setAccessible(true);

        $this->assertTrue($sandbox_property->getValue($client));
    }

    // An API with a callback (no scheduled checks, no checkout id before the return).

    public function test_a_payment_on_an_api_with_a_callback_schedules_no_check_and_keeps_no_provisional_transaction_id(): void
    {
        $this->gateway->polls = false;
        $this->gateway->start = new ZipStart('https://sandbox.zip.co/checkout/abc', '');

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame('https://sandbox.zip.co/checkout/abc', $action->value);
        $this->assertSame([], $this->scheduled_checks);
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assertSame('', $this->order->payment_metadata['gateway']['handle']);
    }

    public function test_a_return_that_names_our_attempt_finds_the_order_by_it(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->signal = $this->us_signal();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PAID, ['handle' => 'O-1', 'transaction_id' => 'O-1', 'fields' => ['order_id' => 'O-1', 'state' => 'confirmed']]);

        $response = $this->make_provider()->handle_browser_return([], 'raw=1');

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([[], 'raw=1'], $this->gateway->calls[0][1]);
        $this->assertSame('O-1', $this->order->payment_transaction_id);
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    public function test_the_lookup_gets_the_order_id_and_the_signal_when_the_order_stores_none(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->signal = $this->us_signal();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PENDING);

        $this->make_provider()->handle_browser_return([]);

        $lookup = array_values(array_filter($this->gateway->calls, fn($call) => $call[0] === 'lookup'))[0][1];
        $this->assertSame([static::ATTEMPT, 'O-1', $this->gateway->signal], $lookup);
    }

    public function test_a_payment_that_zip_confirmed_is_stored_with_the_order_id(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->signal = $this->us_signal();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PAID, ['handle' => 'O-1', 'transaction_id' => 'O-1', 'fields' => ['order_id' => 'O-1', 'state' => 'confirmed']]);

        $this->make_provider()->handle_browser_return([]);

        $this->assertSame('O-1', $this->order->payment_metadata['gateway']['order_id']);
        $this->assertSame(static::ATTEMPT, $this->order->payment_metadata['gateway']['attempt']);
    }

    public function test_a_signed_amount_that_differs_from_the_order_holds_a_confirmed_payment(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->signal = $this->us_signal();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PAID, ['handle' => 'O-1', 'transaction_id' => 'O-1', 'amount_minor' => 100]);

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_a_return_with_the_attempt_of_another_order_has_no_order(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->signal = new ZipSignal('O-1', 'approved', '8-a1b2c3d4e5f6', 12345, 'AUD');

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::HOME_URL);
        $this->assertSame(['read_return'], array_column($this->gateway->calls, 0));
    }

    public function test_a_return_with_an_attempt_that_is_not_the_stored_one_has_no_order(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->signal = new ZipSignal('O-1', 'approved', '7-ffffffffffff', 12345, 'AUD');

        $this->assert_redirect($this->make_provider()->handle_browser_return([]), static::HOME_URL);
    }

    public function test_a_return_with_a_bad_signature_changes_nothing_and_goes_home(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->read_error = new ZipRejectedException('The Zip return has no valid signature.');

        $this->assert_redirect($this->make_provider()->handle_browser_return([], 'amount=1'), static::HOME_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'no valid signature');
    }

    public function test_a_declined_order_goes_to_the_failed_page_and_changes_nothing(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->signal = $this->us_signal();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_DECLINED, ['handle' => 'O-1']);

        $response = $this->make_provider()->handle_browser_return([]);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
    }

    // The cancel address.

    public function test_a_cancel_goes_to_the_failed_page_and_changes_nothing(): void
    {
        $this->prepare_attempt_order();

        $response = $this->make_provider()->handle_browser_return(['zip_return' => 'cancel', 'zip_attempt' => static::ATTEMPT]);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->gateway->calls);
    }

    public function test_a_cancel_for_a_settled_order_goes_to_the_success_page(): void
    {
        $this->prepare_attempt_order();
        $this->order->payment_status = PaymentStatus::PAID;

        $response = $this->make_provider()->handle_browser_return(['zip_return' => 'cancel', 'zip_attempt' => static::ATTEMPT]);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    /**
     * @dataProvider forged_cancels
     */
    public function test_a_cancel_with_a_forged_attempt_goes_home(array $query): void
    {
        $this->prepare_attempt_order();

        $this->assert_redirect($this->make_provider()->handle_browser_return($query), static::HOME_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function forged_cancels(): array
    {
        return [
            'another order' => [['zip_return' => 'cancel', 'zip_attempt' => '8-a1b2c3d4e5f6']],
            'stale attempt' => [['zip_return' => 'cancel', 'zip_attempt' => '7-ffffffffffff']],
            'odd attempt' => [['zip_return' => 'cancel', 'zip_attempt' => '7-<script>']],
            'no attempt' => [['zip_return' => 'cancel']],
        ];
    }

    // The callback.

    public function test_a_callback_on_an_api_that_polls_changes_nothing(): void
    {
        $this->prepare_attempt_order();

        $this->assertTrue($this->make_provider()->webhook());
        $this->assertSame([], $this->order_calls);
        $this->assertNotContains('read_notification', array_column($this->gateway->calls, 0));
    }

    public function test_a_confirmed_callback_settles_the_order(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->polls = false;
        $this->gateway->notification = $this->us_signal();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PAID, ['handle' => 'O-1', 'transaction_id' => 'O-1']);
        $_SERVER['HTTP_X_QP_SIGNATURE'] = 'signature-value';

        $this->assertTrue($this->make_provider()->webhook());

        $this->assertSame('signature-value', $this->gateway->calls[0][1][1]);
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assertSame('O-1', $this->order->payment_transaction_id);
    }

    public function test_a_repeated_callback_settles_once(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->polls = false;
        $this->gateway->notification = $this->us_signal();
        $this->gateway->payment = $this->payment(ZipPayment::STATE_PAID, ['handle' => 'O-1', 'transaction_id' => 'O-1']);
        $provider = $this->make_provider();

        $provider->webhook();
        $provider->webhook();

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_a_callback_that_needs_no_action_is_answered_with_success(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->polls = false;
        $this->gateway->notification = null;

        $this->assertTrue($this->make_provider()->webhook());
        $this->assertSame(['read_notification'], array_column($this->gateway->calls, 0));
    }

    public function test_a_callback_with_a_bad_signature_changes_nothing_and_is_logged(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->polls = false;
        $this->gateway->notification_error = new ZipRejectedException('The Zip callback has no valid signature.');

        $this->assertTrue($this->make_provider()->webhook());
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'A Zip callback was refused');
    }

    public function test_a_callback_for_no_order_of_this_store_is_answered_with_success(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->polls = false;
        $this->gateway->notification = new ZipSignal('O-9', 'approved', '99-a1b2c3d4e5f6', 12345, 'AUD');

        $this->assertTrue($this->make_provider()->webhook());
        $this->assertSame(['read_notification'], array_column($this->gateway->calls, 0));
    }

    public function test_a_callback_with_no_clear_answer_from_zip_is_answered_so_that_zip_sends_it_again(): void
    {
        $this->prepare_attempt_order();
        $this->gateway->polls = false;
        $this->gateway->notification = $this->us_signal();
        $this->gateway->lookup_error = new ZipUnknownResultException('timeout');

        $this->assertFalse($this->make_provider()->webhook());
    }

    public function test_a_callback_before_the_credentials_are_saved_is_answered_with_success(): void
    {
        $this->assertTrue($this->make_real_gateway_provider(['api' => 'us'])->webhook());
        $this->assertSame([], $this->order_calls);
    }

    // Test harness.

    public function record_call(string $method, array $arguments): void
    {
        $this->gateway->calls[] = [$method, $arguments];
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

        if ($method === 'find_by_transaction_id') {
            return $this->order->payment_transaction_id === $arguments[0] ? $this->order : null;
        }

        if ($method === $this->fail_on) {
            throw new Exception('boom');
        }

        $this->order_calls[] = [$method, $arguments];

        if ($method === 'set_transaction_id') {
            $this->order->payment_transaction_id = $arguments[1];
        }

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

            // The real update moves the row out of pending.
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
        $this->bind_money_dependencies('AUD');

        $test = $this;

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

        $cache = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function lock(string $name, int $seconds = 60)
            {
                return new class($this->test) {
                    protected $test;

                    public function __construct($test)
                    {
                        $this->test = $test;
                    }

                    public function get($callback = null)
                    {
                        return $this->test->lock_busy ? false : $callback();
                    }
                };
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('log', fn() => $log);
        $container->bind('db', fn() => $db);
        $container->bind('cache', fn() => $cache);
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

    protected function settings(array $overrides = []): array
    {
        return array_merge(['api_key' => static::KEY, 'sandbox' => true], $overrides);
    }

    protected function make_provider(?array $settings = null, bool $enabled = true): Zip
    {
        return $this->build_provider($settings ?? $this->settings(), $enabled, false);
    }

    /**
     * Build a provider that makes its own gateway, so make_gateway() and its checks run.
     */
    protected function make_real_gateway_provider(array $settings): Zip
    {
        return $this->build_provider($settings, true, true);
    }

    protected function build_provider(array $settings, bool $enabled, bool $real_gateway): Zip
    {
        $provider = new class($this, $real_gateway) extends Zip {
            protected $test;
            protected $real_gateway;

            public function __construct($test, $real_gateway)
            {
                $this->test = $test;
                $this->real_gateway = $real_gateway;
                $this->id = 'zip';
                $this->title = 'Zip';
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return ZipTest::WEBHOOK_URL;
            }

            public function real_gateway(): ZipGateway
            {
                return $this->get_gateway();
            }

            protected function make_gateway(): ZipGateway
            {
                return $this->real_gateway ? parent::make_gateway() : $this->test->gateway;
            }

            protected function dispatch_payment_check(int $order_id, string $attempt, int $check, int $delay): void
            {
                if ($this->test->dispatch_fails) {
                    throw new Exception('queue table is missing');
                }

                $this->test->scheduled_checks[] = [$order_id, $attempt, $check, $delay];
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $delay): void
            {
                $this->test->scheduled_refund_checks[] = [$order_id, $refund_id, $delay];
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

        foreach (['settings' => $settings, 'is_enabled' => $enabled, 'order_service' => $order_service] as $name => $value) {
            $property = new \ReflectionProperty($base, $name);
            $property->setAccessible(true);
            $property->setValue($provider, $value);
        }

        return $provider;
    }

    protected function client_sandbox_flag(Zip $provider): bool
    {
        $gateway = $provider->real_gateway();
        $this->assertInstanceOf(ZipMerchantGateway::class, $gateway);

        $gateway_property = new \ReflectionProperty(ZipMerchantGateway::class, 'client');
        $gateway_property->setAccessible(true);
        $client = $gateway_property->getValue($gateway);
        $sandbox_property = new \ReflectionProperty($client, 'sandbox');
        $sandbox_property->setAccessible(true);

        return $sandbox_property->getValue($client);
    }

    protected function make_order(): Order
    {
        $order = new class($this) extends Order {
            protected $zip_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->zip_test = $test;
            }

            public function refunds()
            {
                return new class($this->zip_test) {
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
        $order->payment_provider = 'zip';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'AUD';
        $order->invoiced_total = 12345;

        return $order;
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $zip_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->zip_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->zip_test->refund_row_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';

        return $refund;
    }

    /**
     * An order that left for the Zip page: it holds the attempt and the provisional transaction id.
     */
    protected function prepare_waiting_order(): void
    {
        $this->order->payment_transaction_id = 'zip:' . static::RETURN_HANDLE;
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'handle' => static::HANDLE, 'amount' => 12345, 'currency' => 'AUD']];
        $this->gateway->signal = new ZipSignal(static::RETURN_HANDLE, 'approved');
    }

    /**
     * An order of an API that tells its order id only in the return: it stores no checkout id.
     */
    protected function prepare_attempt_order(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'handle' => '', 'amount' => 12345, 'currency' => 'AUD']];
    }

    protected function us_signal(): ZipSignal
    {
        return new ZipSignal('O-1', 'approved', static::ATTEMPT, 12345, 'AUD');
    }

    protected function prepare_paid_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = static::CHARGE_ID;
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'handle' => static::HANDLE, 'charge_id' => static::CHARGE_ID]];
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING, ?string $zip_id = 'au-rf_1'): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(5000);
        $refund->status = $status;
        $refund->refund_id = $zip_id;
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    protected function payment(string $state, array $overrides = []): ZipPayment
    {
        $values = array_merge([
            'attempt' => static::ATTEMPT,
            'handle' => static::HANDLE,
            'transaction_id' => '',
            'amount_minor' => 12345,
            'currency' => 'AUD',
            'fields' => ['checkout_id' => static::HANDLE, 'state' => $state],
        ], $overrides);

        return new ZipPayment($state, $values['attempt'], $values['handle'], $values['transaction_id'], $values['amount_minor'], $values['currency'], $values['fields']);
    }

    protected function assert_pay_fails(Zip $provider, string $message): void
    {
        try {
            $provider->pay($this->order);
            $this->fail('pay() should throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    protected function assert_refund_fails(string $message): void
    {
        try {
            $this->make_provider()->refund($this->order, $this->make_refund(2000));
            $this->fail('refund() should throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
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
