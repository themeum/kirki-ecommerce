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
use Kirki\Ecommerce\Payments\Paytabs;
use Kirki\Ecommerce\Payments\PaytabsClient;
use Kirki\Ecommerce\Payments\PaytabsRejectedException;
use Kirki\Ecommerce\Payments\PaytabsUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['PaytabsConstant', 'PaytabsRejectedException', 'PaytabsUnknownResultException', 'PaytabsClient', 'PaytabsTransactionBuilder', 'Paytabs'] as $paytabs_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-paytabs/src/' . $paytabs_class . '.php';
}

class PaytabsTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/paytabs';
    const REFERENCE = '7-a1b2c3d4e5f6';
    const TRAN_REF = 'TST2234701408001';
    const REFUND_TRAN_REF = 'TST2234701408002';
    const REFUND_REFERENCE = 'R7-0-500';
    const PAGE_URL = 'https://secure.paytabs.sa/payment/page/abc';
    const KEY = 'SKJ<a&b>-secret';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';

    /** @var PaytabsClient */
    public $client;

    /** @var array<int, array{0: string, 1: mixed}> */
    public $client_calls = [];

    /** @var array<string, array<int, mixed>> */
    public $answers = [];

    /** @var array<int, array{0: string, 1: array}> */
    public $order_calls = [];

    /** @var string|null */
    public $fail_on = null;

    /** @var array<int, array{0: string, 1: string}> */
    public $logs = [];

    /** @var Order */
    public $order;

    /** @var int[] */
    public $locked_orders = [];

    /** @var array<int, Refund> */
    public $recorded_refunds = [];

    /** @var array<int, array> */
    public $refund_row_updates = [];

    /** @var array<int, mixed> */
    public $refund_updates = [];

    /** @var bool */
    public $lock_busy = false;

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

    public function test_provider_is_online_with_no_currency_list(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('paytabs', $provider->id());
        $this->assertFalse($provider->is_offline());
        $this->assertSame([], $provider->supported_currencies());
    }

    public function test_settings_keep_special_characters_in_the_server_key(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['server_key' => ' ' . static::KEY . ' ']]);

        $this->assertSame(static::KEY, $sanitized['server_key']);
    }

    /**
     * @dataProvider incomplete_settings
     */
    public function test_a_missing_setting_stops_the_payment_before_any_call(array $settings, string $message): void
    {
        $provider = $this->make_provider($this->settings($settings));

        try {
            $provider->pay($this->order);
            $this->fail('No exception.');
        } catch (Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([], $this->client_calls);
        $this->assert_logged('error', $message);
    }

    public function incomplete_settings(): array
    {
        return [
            'no region' => [['region' => ''], 'region is missing'],
            'unknown region' => [['region' => 'XXX'], 'region is missing'],
            'no profile' => [['profile_id' => ''], 'profile ID is missing'],
            'text profile' => [['profile_id' => 'abc'], 'profile ID is missing'],
            'no key' => [['server_key' => ''], 'server key is missing'],
        ];
    }

    public function test_a_disabled_gateway_does_not_start_a_payment(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('PayTabs is not enabled.');

        $this->make_provider(null, false)->pay($this->order);
    }

    // Starting a payment.

    public function test_pay_creates_the_page_stores_the_attempt_and_redirects(): void
    {
        $this->respond('request', ['tran_ref' => static::TRAN_REF, 'redirect_url' => static::PAGE_URL]);

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame(static::PAGE_URL, $action->value);

        $payload = $this->client_calls[0][1];
        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $payload['cart_id']);
        $this->assertSame('sale', $payload['tran_type']);
        $this->assertSame('ecom', $payload['tran_class']);
        $this->assertSame('SAR', $payload['cart_currency']);
        $this->assertSame(10.5, $payload['cart_amount']);
        $this->assertSame(static::WEBHOOK_URL, $payload['callback']);
        $this->assertSame(static::WEBHOOK_URL . '?paytabs_return=1', $payload['return']);
        $this->assertTrue($payload['hide_shipping']);
        $this->assertSame([
            'name' => 'Jane Smith',
            'email' => 'jane@example.com',
            'phone' => '+966500000000',
            'street1' => '1 King Road',
            'city' => 'Riyadh',
            'country' => 'SA',
            'zip' => '11564',
        ], $payload['customer_details']);

        $stored = $this->order->payment_metadata['gateway'];
        $this->assertSame($payload['cart_id'], $stored['reference']);
        $this->assertSame(static::TRAN_REF, $stored['tran_ref']);
        $this->assertSame(1050, $stored['amount']);
        $this->assertSame('SAR', $stored['currency']);
    }

    /**
     * @dataProvider currency_scales
     */
    public function test_amount_is_sent_at_the_currency_scale(string $currency, int $minor, float $amount): void
    {
        $this->order->currency_code = $currency;
        $this->order->invoiced_total = $minor;
        $this->respond('request', ['tran_ref' => static::TRAN_REF, 'redirect_url' => static::PAGE_URL]);

        $this->make_provider()->pay($this->order);

        $this->assertSame($amount, $this->client_calls[0][1]['cart_amount']);
    }

    public function currency_scales(): array
    {
        return ['no decimals' => ['JPY', 1000, 1000.0], 'three decimals' => ['KWD', 1234, 1.234]];
    }

    public function test_customer_falls_back_to_shipping_and_sends_a_two_letter_state(): void
    {
        foreach (['first_name', 'last_name', 'email', 'phone', 'address_line1', 'city', 'state', 'country', 'postal_code'] as $field) {
            $this->order->{'billing_' . $field} = '';
        }
        $this->order->shipping_state = 'ny';
        $this->order->shipping_country = 'us';
        $this->order->shipping_city = str_repeat('a', 200);
        $this->order->shipping_address_line1 = 'ab';
        $this->respond('request', ['tran_ref' => static::TRAN_REF, 'redirect_url' => static::PAGE_URL]);

        $this->make_provider()->pay($this->order);

        $customer = $this->client_calls[0][1]['customer_details'];
        $this->assertSame('John Doe', $customer['name']);
        $this->assertSame('NY', $customer['state']);
        $this->assertSame(128, strlen($customer['city']));
        $this->assertArrayNotHasKey('street1', $customer);
    }

    /**
     * @dataProvider failed_creates
     */
    public function test_pay_fails_and_logs_when_the_page_is_not_created($answer, string $message): void
    {
        $this->respond('request', $answer);

        try {
            $this->make_provider()->pay($this->order);
            $this->fail('No exception.');
        } catch (Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assert_logged('error', $message);
        $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
    }

    public function failed_creates(): array
    {
        require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-paytabs/src/PaytabsRejectedException.php';

        return [
            'rejected' => [new PaytabsRejectedException('Currency not available', 206), 'Currency not available'],
            'no url' => [['tran_ref' => 'TST1'], 'did not return a payment page'],
            'insecure url' => [['tran_ref' => 'TST1', 'redirect_url' => 'http://x.test'], 'did not return a payment page'],
        ];
    }

    // Return, webhook and settlement.

    public function test_authorised_return_pays_the_order_and_shows_the_success_page(): void
    {
        $this->respond_transaction();

        $response = $this->make_provider()->handle_browser_return($this->return_fields('A'));

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([7], $this->locked_orders);
        $this->assertSame([[7, static::TRAN_REF]], array_column($this->calls_of('set_transaction_id'), 1));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(static::REFERENCE, $this->order->payment_metadata['gateway']['reference']);
        $this->assertSame('Visa', $this->order->payment_metadata['gateway']['card_scheme']);
        $this->assertSame([], $this->logs_of('warning'));
    }

    public function test_a_bad_return_signature_only_logs(): void
    {
        $this->respond_transaction();
        $fields = $this->return_fields('A');
        $fields['signature'] = 'wrong';

        $this->assert_redirect($this->make_provider()->handle_browser_return($fields), static::SUCCESS_URL);
        $this->assert_logged('warning', 'no valid signature');
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    /**
     * @dataProvider unmatched_references
     */
    public function test_an_unknown_cart_id_makes_no_call(string $reference): void
    {
        $fields = $this->return_fields('A');
        $fields['cartId'] = $reference;

        $this->assert_redirect($this->make_provider()->handle_browser_return($fields), static::HOME_URL);
        $this->assertSame([], $this->client_calls);
    }

    public function unmatched_references(): array
    {
        return ['empty' => [''], 'older attempt' => ['7-000000000000'], 'other order' => ['8-a1b2c3d4e5f6'], 'text' => ['abc']];
    }

    /**
     * @dataProvider mismatched_amounts
     */
    public function test_a_different_amount_or_currency_holds_the_order(array $overrides): void
    {
        $this->respond_transaction($overrides);

        $this->assert_redirect($this->make_provider()->handle_browser_return($this->return_fields('A')), static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'does not match');
    }

    public function mismatched_amounts(): array
    {
        return ['amount' => [['cart_amount' => '10.00']], 'currency' => [['cart_currency' => 'AED']], 'no amount' => [['cart_amount' => '']]];
    }

    /**
     * @dataProvider foreign_transactions
     */
    public function test_a_transaction_that_is_not_the_attempt_sale_changes_nothing(array $overrides): void
    {
        $this->respond_transaction($overrides);

        $this->assert_redirect($this->make_provider()->handle_browser_return($this->return_fields('A')), static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function foreign_transactions(): array
    {
        return ['other cart' => [['cart_id' => '9-a1b2c3d4e5f6']], 'a refund' => [['tran_type' => 'Refund']]];
    }

    public function test_a_repeat_on_a_paid_order_changes_nothing(): void
    {
        $this->prepare_paid_order();
        $this->respond_transaction();

        $this->assertTrue($this->notify($this->make_provider()));
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_a_repeat_on_a_refunded_order_changes_nothing(): void
    {
        $this->prepare_paid_order();
        $this->order->payment_status = PaymentStatus::REFUNDED;
        $this->respond_transaction();

        $this->assertTrue($this->notify($this->make_provider()));
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_full_refund_sends_the_order_total(): void
    {
        $this->prepare_paid_order();
        $this->respond('request', $this->refund_transaction('A'));

        $this->assertTrue($this->make_provider()->refund($this->order, $this->make_refund(1050)));
        $this->assertSame(10.5, $this->client_calls[0][1]['cart_amount']);
    }

    public function test_a_refund_webhook_without_a_refund_row_changes_nothing(): void
    {
        $this->prepare_paid_order();
        $this->respond('query_transaction', $this->refund_transaction('A'));

        $this->assertTrue($this->notify_refund($this->make_provider()));
        $this->assertSame([], $this->refund_updates);
    }

    public function test_a_second_payment_on_a_paid_order_is_logged(): void
    {
        $this->prepare_paid_order();
        $this->order->payment_transaction_id = 'TSTOTHER';
        $this->respond_transaction();

        $this->assertTrue($this->notify($this->make_provider()));
        $this->assert_logged('critical', 'double payment');
    }

    public function test_a_payment_for_a_cancelled_order_is_not_applied(): void
    {
        $this->order->order_status = OrderStatus::UNPAID_CANCELLED;
        $this->respond_transaction();

        $this->assert_redirect($this->make_provider()->handle_browser_return($this->return_fields('A')), static::FAILED_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'cancelled');
    }

    public function test_a_held_payment_holds_the_order(): void
    {
        $this->respond_transaction(['payment_result' => ['response_status' => 'H']]);

        $this->assert_redirect($this->make_provider()->handle_browser_return($this->return_fields('H')), static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_a_pending_payment_changes_nothing(): void
    {
        $this->respond_transaction(['payment_result' => ['response_status' => 'P']]);

        $this->assert_redirect($this->make_provider()->handle_browser_return($this->return_fields('P')), static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
    }

    /**
     * @dataProvider failed_statuses
     */
    public function test_a_final_failure_fails_the_payment(string $status): void
    {
        $this->respond_transaction(['payment_result' => ['response_status' => $status]]);
        $this->respond('query_cart', [$this->transaction(['payment_result' => ['response_status' => $status]])]);

        $this->assert_redirect($this->make_provider()->handle_browser_return($this->return_fields($status)), static::FAILED_URL);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function failed_statuses(): array
    {
        return ['declined' => ['D'], 'error' => ['E'], 'voided' => ['V'], 'expired' => ['X'], 'cancelled' => ['C']];
    }

    public function test_a_declined_try_followed_by_a_paid_try_pays_the_order(): void
    {
        $declined = $this->transaction(['payment_result' => ['response_status' => 'D']]);
        $this->respond('query_transaction', $declined);
        $this->respond('query_cart', [$declined, $this->transaction(['tran_ref' => 'TSTSECOND'])]);

        $this->assert_redirect($this->make_provider()->handle_browser_return($this->return_fields('D')), static::SUCCESS_URL);
        $this->assertSame([[7, 'TSTSECOND']], array_column($this->calls_of('set_transaction_id'), 1));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_a_declined_try_with_an_open_try_changes_nothing(): void
    {
        $declined = $this->transaction(['payment_result' => ['response_status' => 'D']]);
        $this->respond('query_transaction', $declined);
        $this->respond('query_cart', [$declined, $this->transaction(['payment_result' => ['response_status' => 'P']])]);

        $this->assertTrue($this->notify($this->make_provider()));
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_failure_return_does_not_fail_a_paid_order(): void
    {
        $this->prepare_paid_order();
        $declined = $this->transaction(['payment_result' => ['response_status' => 'D']]);
        $this->respond('query_transaction', $declined);
        $this->respond('query_cart', [$declined]);

        $this->assert_redirect($this->make_provider()->handle_browser_return($this->return_fields('D')), static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_an_unknown_result_shows_success_on_return_and_asks_for_a_retry_on_webhook(): void
    {
        $this->respond('query_transaction', new PaytabsUnknownResultException('x'));
        $provider = $this->make_provider();

        $this->assert_redirect($provider->handle_browser_return($this->return_fields('A')), static::SUCCESS_URL);
        $this->assert_logged('critical', 'no confirmed result');
        $this->assertFalse($this->notify($provider));
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_failed_order_update_asks_for_a_retry(): void
    {
        $this->fail_on = 'mark_payment_as_paid';
        $this->respond_transaction();

        $this->assertFalse($this->notify($this->make_provider()));
        $this->assert_logged('critical', 'did not update');
    }

    /**
     * @dataProvider bad_signatures
     */
    public function test_a_webhook_without_a_valid_signature_is_refused(string $signature): void
    {
        $body = $this->webhook_body();

        $this->assertFalse($this->make_provider()->handle_notification($body, $signature));
        $this->assertSame([], $this->client_calls);
    }

    public function bad_signatures(): array
    {
        return ['missing' => [''], 'wrong' => [str_repeat('a', 64)]];
    }

    /**
     * @dataProvider ipn_formats
     */
    public function test_an_ipn_in_either_format_pays_the_order(array $payload): void
    {
        $this->respond_transaction();

        $this->assertTrue($this->notify($this->make_provider(), $payload));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function ipn_formats(): array
    {
        return [
            'default web' => [['tran_type' => 'Sale', 'payment_result' => ['response_status' => 'A'], 'payment_info' => ['card_scheme' => 'Visa']]],
            'basic web' => [['tran_type' => 'Sale', 'response_status' => 'A', 'cart_total' => '10.50', 'merchant_id' => 1]],
        ];
    }

    public function test_a_webhook_for_an_unknown_cart_is_acknowledged_without_a_call(): void
    {
        $this->assertTrue($this->notify($this->make_provider(), ['cart_id' => '9-a1b2c3d4e5f6']));
        $this->assertSame([], $this->client_calls);
    }

    // Refunds.

    /**
     * @dataProvider accepted_statuses
     */
    public function test_an_accepted_refund_stores_the_reference(string $status): void
    {
        $this->prepare_paid_order();
        $this->respond('request', $this->refund_transaction($status));

        $this->assertTrue($this->make_provider()->refund($this->order, $this->make_refund(500)));
        $this->assertSame([['refund_id' => static::REFUND_TRAN_REF]], $this->refund_row_updates);

        $payload = $this->client_calls[0][1];
        $this->assertSame('refund', $payload['tran_type']);
        $this->assertSame(static::TRAN_REF, $payload['tran_ref']);
        $this->assertSame(static::REFUND_REFERENCE, $payload['cart_id']);
        $this->assertSame(5.0, $payload['cart_amount']);
        $this->assertSame(static::WEBHOOK_URL, $payload['callback']);
        $this->assertSame([], $this->refund_updates);
    }

    public function accepted_statuses(): array
    {
        return ['authorised' => ['A'], 'pending' => ['P']];
    }

    public function test_a_declined_refund_throws_with_the_reason(): void
    {
        $this->prepare_paid_order();
        $this->respond('request', $this->refund_transaction('D'));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('PayTabs declined the refund: Insufficient funds');

        $this->make_provider()->refund($this->order, $this->make_refund(500));
    }

    public function test_a_rejected_refund_throws_with_the_message(): void
    {
        $this->prepare_paid_order();
        $this->respond('request', new PaytabsRejectedException('Amount greater than available balance', 118));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('PayTabs Refund Error: Amount greater than available balance');

        $this->make_provider()->refund($this->order, $this->make_refund(500));
    }

    /**
     * @dataProvider unclear_refunds
     */
    public function test_an_unclear_or_duplicate_refund_is_accepted_when_paytabs_has_it(Exception $answer = null): void
    {
        $this->prepare_paid_order();
        $this->respond('request', $answer);
        $this->respond('query_cart', [$this->refund_transaction('A')]);

        $this->assertTrue($this->make_provider()->refund($this->order, $this->make_refund(500)));
        $this->assertSame([['refund_id' => static::REFUND_TRAN_REF]], $this->refund_row_updates);
    }

    public function unclear_refunds(): array
    {
        require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-paytabs/src/PaytabsRejectedException.php';
        require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-paytabs/src/PaytabsUnknownResultException.php';

        return [
            'unknown' => [new PaytabsUnknownResultException('x')],
            'duplicate' => [new PaytabsRejectedException('Duplicate request', 4)],
        ];
    }

    public function test_an_unclear_refund_that_paytabs_does_not_have_throws(): void
    {
        $this->prepare_paid_order();
        $this->respond('request', new PaytabsUnknownResultException('x'));
        $this->respond('query_cart', []);

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
            $this->fail('No exception.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Check the PayTabs dashboard', $e->getMessage());
        }

        $this->assertSame([], $this->refund_row_updates);
    }

    public function test_an_order_without_a_payment_cannot_be_refunded(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('no PayTabs payment to refund');

        $this->make_provider()->refund($this->order, $this->make_refund(500));
    }

    public function test_the_refund_reference_counts_the_earlier_refunds(): void
    {
        $this->prepare_paid_order();
        $this->recorded_refunds = [$this->make_refund(100, 1), $this->make_refund(500, 2)];
        $this->respond('request', $this->refund_transaction('A'));
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->recorded_refunds[1]);
        $provider->refund($this->order, $this->recorded_refunds[1]);

        $this->assertSame('R7-1-500', $this->client_calls[0][1]['cart_id']);
        $this->assertSame('R7-1-500', $this->client_calls[1][1]['cart_id']);
    }

    public function test_the_refund_reference_does_not_count_a_failed_refund(): void
    {
        $this->prepare_paid_order();
        $failed = $this->make_refund(500, 1);
        $failed->status = RefundStatus::FAILED;
        $this->recorded_refunds = [$failed];
        $this->respond('request', $this->refund_transaction('A'));

        $this->make_provider()->refund($this->order, $this->make_refund(500, 2));

        $this->assertSame('R7-0-500', $this->client_calls[0][1]['cart_id']);
    }

    /**
     * @dataProvider final_refunds
     */
    public function test_a_refund_webhook_finishes_the_pending_refund(string $status, string $expected): void
    {
        $this->seed_pending_refund();
        $this->respond('query_transaction', $this->refund_transaction($status));

        $this->assertTrue($this->notify_refund($this->make_provider()));
        $this->assertSame($expected, $this->refund_updates[0]->status);
        $this->assertSame([7], $this->locked_orders);
    }

    public function final_refunds(): array
    {
        return ['authorised' => ['A', RefundStatus::COMPLETED], 'declined' => ['D', RefundStatus::FAILED]];
    }

    /**
     * @dataProvider closed_refund_statuses
     */
    public function test_refund_that_succeeds_late_is_completed(string $status): void
    {
        $this->seed_pending_refund($status);
        $this->respond('query_transaction', $this->refund_transaction('A'));

        $this->assertTrue($this->notify_refund($this->make_provider()));
        $this->assertSame(RefundStatus::COMPLETED, $this->refund_updates[0]->status);
    }

    public function closed_refund_statuses(): array
    {
        return ['cancelled' => [RefundStatus::CANCELLED], 'failed' => [RefundStatus::FAILED]];
    }

    public function test_an_accepted_refund_with_a_lost_answer_is_recorded(): void
    {
        $this->prepare_paid_order();
        $this->respond('query_transaction', $this->refund_transaction('A'));

        $this->assertTrue($this->notify_refund($this->make_provider()));
        $this->assertSame([['record_gateway_refund', [$this->order, static::REFUND_TRAN_REF, 500]]], $this->order_calls);
    }

    /**
     * @dataProvider dashboard_refunds
     */
    public function test_a_refund_made_in_the_dashboard_is_recorded(array $overrides, bool $is_recorded): void
    {
        $this->prepare_paid_order();
        $refund = array_merge($this->refund_transaction('A'), ['cart_id' => 'dashboard-1', 'previous_tran_ref' => static::TRAN_REF], $overrides);
        $this->respond('query_transaction', $refund);

        $this->assertTrue($this->notify($this->make_provider(), ['tran_ref' => static::REFUND_TRAN_REF, 'cart_id' => 'dashboard-1', 'tran_type' => 'Refund']));
        $this->assertSame($is_recorded ? [['record_gateway_refund', [$this->order, static::REFUND_TRAN_REF, 500]]] : [], $this->order_calls);
    }

    public function dashboard_refunds(): array
    {
        return [
            'done' => [[], true],
            'open' => [['payment_result' => ['response_status' => 'P']], false],
            'other payment' => [['previous_tran_ref' => 'TST0000000000001'], false],
            'other currency' => [['cart_currency' => 'USD'], false],
        ];
    }

    public function test_an_open_refund_stays_pending(): void
    {
        $this->seed_pending_refund();
        $this->respond('query_transaction', $this->refund_transaction('P'));

        $this->assertTrue($this->notify_refund($this->make_provider()));
        $this->assertSame([], $this->refund_updates);
    }

    public function test_completed_refund_that_fails_later_becomes_failed(): void
    {
        $this->seed_pending_refund(RefundStatus::COMPLETED);
        $this->respond('query_transaction', $this->refund_transaction('D'));

        $this->assertTrue($this->notify_refund($this->make_provider()));
        $this->assertSame(RefundStatus::FAILED, $this->refund_updates[0]->status);
    }

    public function test_a_finished_refund_is_not_finished_again(): void
    {
        $this->seed_pending_refund(RefundStatus::COMPLETED);
        $this->respond('query_transaction', $this->refund_transaction('A'));

        $this->assertTrue($this->notify_refund($this->make_provider()));
        $this->assertSame([], $this->refund_updates);
    }

    public function test_a_refund_webhook_asks_for_a_retry_when_the_result_is_unknown_or_the_lock_is_busy(): void
    {
        $this->seed_pending_refund();
        $this->respond('query_transaction', new PaytabsUnknownResultException('x'));
        $this->assertFalse($this->notify_refund($this->make_provider()));

        $this->answers = [];
        $this->respond('query_transaction', $this->refund_transaction('A'));
        $this->lock_busy = true;
        $this->assertFalse($this->notify_refund($this->make_provider()));

        $this->assertSame([], $this->refund_updates);
    }

    // Helpers.

    public function client_answer(string $method, $argument)
    {
        $this->client_calls[] = [$method, $argument];

        if (!array_key_exists($method, $this->answers)) {
            throw new Exception('No fake answer for ' . $method);
        }

        $answer = $this->answers[$method];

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

        if ($method === 'find_by_transaction_id') {
            return $arguments[0] === $this->order->payment_transaction_id ? $this->order : null;
        }

        $this->order_calls[] = [$method, $arguments];

        if ($method === 'mark_payment_as_paid') {
            $this->order->payment_status = PaymentStatus::PAID;
        }

        if ($method === 'set_transaction_id') {
            $this->order->payment_transaction_id = $arguments[1];
        }

        if ($method === 'set_payment_metadata') {
            $this->order->payment_metadata = ['gateway' => json_decode($arguments[1], true)];
        }

        if ($method === 'update_refund') {
            $this->refund_updates[] = $arguments[0];
        }

        return true;
    }

    protected function respond(string $method, $answer): void
    {
        $this->answers[$method] = $answer;
    }

    protected function transaction(array $overrides = []): array
    {
        return array_replace([
            'tran_ref' => static::TRAN_REF,
            'tran_type' => 'Sale',
            'cart_id' => static::REFERENCE,
            'cart_currency' => 'SAR',
            'cart_amount' => '10.50',
            'payment_result' => ['response_status' => 'A', 'response_code' => 'G12345'],
            'payment_info' => ['payment_method' => 'Visa', 'card_scheme' => 'Visa', 'payment_description' => '4111 11## #### 1111'],
        ], $overrides);
    }

    protected function respond_transaction(array $overrides = []): void
    {
        $this->respond('query_transaction', $this->transaction($overrides));
    }

    protected function refund_transaction(string $status): array
    {
        return $this->transaction([
            'tran_ref' => static::REFUND_TRAN_REF,
            'tran_type' => 'Refund',
            'cart_id' => static::REFUND_REFERENCE,
            'cart_amount' => '5.00',
            'payment_result' => ['response_status' => $status, 'response_message' => 'Insufficient funds'],
        ]);
    }

    protected function return_fields(string $status): array
    {
        $fields = ['cartId' => static::REFERENCE, 'tranRef' => static::TRAN_REF, 'respStatus' => $status, 'respMessage' => 'A message & more', 'token' => ''];
        $signed = array_filter($fields);
        ksort($signed);
        $fields['signature'] = hash_hmac('sha256', http_build_query($signed), static::KEY);

        return $fields;
    }

    protected function webhook_body(array $overrides = []): string
    {
        return (string) json_encode(array_merge(['tran_ref' => static::TRAN_REF, 'cart_id' => static::REFERENCE], $overrides));
    }

    protected function notify(Paytabs $provider, array $overrides = []): bool
    {
        $body = $this->webhook_body($overrides);

        return $provider->handle_notification($body, hash_hmac('sha256', $body, static::KEY));
    }

    protected function notify_refund(Paytabs $provider): bool
    {
        return $this->notify($provider, ['tran_ref' => static::REFUND_TRAN_REF, 'cart_id' => static::REFUND_REFERENCE]);
    }

    protected function settings(array $overrides = []): array
    {
        return array_merge(['region' => 'SAU', 'profile_id' => '12345', 'server_key' => static::KEY], $overrides);
    }

    protected function bind_fakes(): void
    {
        $this->bind_money_dependencies('SAR');

        $test = $this;

        $this->client = new class($test) extends PaytabsClient {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function request(array $payload): array
            {
                return $this->test->client_answer('request', $payload);
            }

            public function query_transaction(string $tran_ref): array
            {
                return $this->test->client_answer('query_transaction', $tran_ref);
            }

            public function query_cart(string $cart_id): array
            {
                return $this->test->client_answer('query_cart', $cart_id);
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

    protected function make_provider(?array $settings = null, bool $enabled = true): Paytabs
    {
        $provider = new class($this) extends Paytabs {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = 'paytabs';
                $this->settings_key = 'paytabs';
                $this->title = 'PayTabs';
            }

            public function webhook_url()
            {
                return PaytabsTest::WEBHOOK_URL;
            }

            protected function make_client(string $region, int $profile_id, string $server_key): PaytabsClient
            {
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
            protected $paytabs_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->paytabs_test = $test;
            }

            public function refunds()
            {
                return new class($this->paytabs_test) {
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
        $order->payment_provider = 'paytabs';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'SAR';
        $order->invoiced_total = 1050;

        $billing = ['first_name' => 'Jane', 'last_name' => 'Smith', 'email' => 'jane@example.com', 'phone' => '+966500000000', 'address_line1' => '1 King Road', 'city' => 'Riyadh', 'state' => 'Riyadh Province', 'country' => 'sa', 'postal_code' => '11564'];
        $shipping = ['first_name' => 'John', 'last_name' => 'Doe', 'email' => '', 'phone' => '', 'address_line1' => '2 Queen Road', 'city' => 'Jeddah', 'state' => '', 'country' => 'sa', 'postal_code' => '21577'];

        foreach ($billing as $field => $value) {
            $order->{'billing_' . $field} = $value;
            $order->{'shipping_' . $field} = $shipping[$field];
        }

        $order->customer_first_name = '';
        $order->customer_last_name = '';
        $order->customer_email = '';
        $order->customer_phone = '';
        $order->payment_metadata = ['gateway' => ['reference' => static::REFERENCE, 'tran_ref' => static::TRAN_REF]];

        return $order;
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $paytabs_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->paytabs_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->paytabs_test->refund_row_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';

        return $refund;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(500);
        $refund->status = $status;
        $refund->refund_id = static::REFUND_TRAN_REF;
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
    }

    protected function prepare_paid_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = static::TRAN_REF;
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

        $this->fail(sprintf('No %s log contains "%s". Logs: %s', $level, $text, json_encode($this->logs)));
    }

    protected function assert_redirect($response, string $url): void
    {
        $this->assertSame(303, $response->get_status());
        $this->assertSame($url, $response->get_url());
    }
}
