<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Payment\PaymentActionType;
use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\Ecommerce\App\Managers\OrderManager;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Billplz;
use Kirki\Ecommerce\Payments\BillplzClient;
use Kirki\Ecommerce\Payments\BillplzRejectedException;
use Kirki\Ecommerce\Payments\BillplzUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['BillplzConstant', 'BillplzRejectedException', 'BillplzUnknownResultException', 'BillplzClient', 'BillplzTransactionBuilder', 'Billplz'] as $billplz_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-billplz/src/' . $billplz_class . '.php';
}

class BillplzTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/billplz';
    const PLAIN_WEBHOOK_URL = 'https://shop.test/?rest_route=/kirki/payment/webhook/billplz';
    const UUID = 'uuid-1';
    const BILL_ID = 'e04e986d8f7bfaad';
    const BILL_URL = 'https://www.billplz-sandbox.com/bills/e04e986d8f7bfaad';
    const COLLECTION = 'testcollection';
    const KEY = 'test-<a&b>-secret';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';

    /** @var BillplzClient */
    public $client;

    /** @var array<int, array{0: string, 1: array}> */
    public $client_calls = [];

    /** @var array<string, array<int, mixed>> */
    public $answers = [];

    /** @var array<int, array{0: string, 1: bool}> */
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

    /** @var \Throwable|null Thrown by the order lookup. */
    public $find_throws = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->order = $this->make_order();
        $this->bind_fakes();
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $_POST = [];

        $router = new \ReflectionProperty(Route::class, 'site_router');
        $router->setAccessible(true);
        $router->setValue(null, null);

        parent::tearDown();
    }

    // 1. Provider and settings.

    public function test_provider_is_online_with_id_billplz_and_no_webhook_to_set_up(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('billplz', $provider->id());
        $this->assertFalse($provider->is_offline());
        $this->assertFalse($provider->has_webhook());
    }

    public function test_only_myr_is_supported(): void
    {
        $provider = $this->make_provider();

        $this->assertSame(['MYR'], $provider->supported_currencies());
        $this->assertTrue($provider->supports_currency('myr'));
        $this->assertFalse($provider->supports_currency('USD'));
    }

    public function test_admin_fields_define_the_key_the_collection_and_the_sandbox_switch(): void
    {
        $fields = array_column($this->make_provider()->admin_fields(), null, 'name');

        $this->assertSame(['secret_key', 'collection_id', 'sandbox'], array_keys($fields));
        $this->assertSame('password', $fields['secret_key']['type']);
        $this->assertSame('text', $fields['collection_id']['type']);
        $this->assertSame('checkbox', $fields['sandbox']['type']);
    }

    public function test_missing_sandbox_value_means_sandbox(): void
    {
        $settings = $this->settings();
        unset($settings['sandbox']);
        $provider = $this->make_provider($settings);
        $this->respond('get_bill:' . static::BILL_ID, $this->bill());

        $this->assertTrue($this->call($provider, 'is_sandbox', []));

        $provider->webhook_for(static::BILL_ID);

        $this->assertSame([[static::KEY, true]], $this->made_clients);
    }

    public function test_sandbox_off_makes_a_live_client(): void
    {
        $provider = $this->make_provider($this->settings(['sandbox' => false]));
        $this->respond('get_bill:' . static::BILL_ID, $this->bill());

        $this->assertFalse($this->call($provider, 'is_sandbox', []));

        $provider->webhook_for(static::BILL_ID);

        $this->assertSame([[static::KEY, false]], $this->made_clients);
    }

    public function test_settings_keep_special_characters_in_the_key_and_clean_the_collection(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['secret_key' => ' sk_<a&b> ', 'collection_id' => ' abc12 ', 'sandbox' => '1']]);

        $this->assertSame('sk_<a&b>', $sanitized['secret_key']);
        $this->assertSame('abc12', $sanitized['collection_id']);
        $this->assertTrue($sanitized['sandbox']);
    }

    public function test_sanitize_leaves_a_missing_sandbox_out(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['secret_key' => 'sk_1']]);

        $this->assertArrayNotHasKey('sandbox', $sanitized);
    }

    public function test_settings_accept_a_partial_save(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($this->call($provider, 'validate_settings', [['sandbox' => true]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['collection_id' => 'abc']]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['secret_key' => 'sk_1']]));
        $this->assertTrue($this->call($provider, 'validate_settings', [[]]));
    }

    public function test_settings_reject_a_key_that_is_not_text(): void
    {
        $this->expectException(ValidationException::class);

        $this->call($this->make_provider(), 'validate_settings', [['secret_key' => ['a']]]);
    }

    // 2. Starting a payment.

    public function test_pay_creates_the_bill_stores_its_id_and_redirects(): void
    {
        $this->order->payment_transaction_id = null;
        $this->order->payment_metadata = null;
        $this->respond_created_bill();

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame(static::BILL_URL, $action->value);
        $this->assertSame([[static::KEY, true]], $this->made_clients);
        $this->assertSame('billplz:' . static::BILL_ID, $this->order->payment_transaction_id);
        $this->assertSame([
            'bill_id' => static::BILL_ID,
            'collection_id' => static::COLLECTION,
            'amount' => 1050,
            'currency' => 'MYR',
            'sandbox' => true,
        ], $this->order->payment_metadata['gateway']);
    }

    public function test_pay_sends_the_bill_in_sen_with_both_urls_equal_to_the_webhook_url(): void
    {
        $this->respond_created_bill();

        $this->make_provider()->pay($this->order);

        $payload = $this->created_payload();

        $this->assertSame([
            'collection_id' => static::COLLECTION,
            'name' => 'Jane Smith',
            'email' => 'jane@example.com',
            'amount' => 1050,
            'description' => 'Order #1007',
            'reference_1_label' => 'Order',
            'reference_1' => '1007',
            'callback_url' => static::WEBHOOK_URL,
            'redirect_url' => static::WEBHOOK_URL,
        ], $payload);
    }

    public function test_pay_sends_the_plain_permalink_webhook_url_as_it_is(): void
    {
        $this->webhook_url = static::PLAIN_WEBHOOK_URL;
        $this->respond_created_bill();

        $this->make_provider()->pay($this->order);

        $this->assertSame(static::PLAIN_WEBHOOK_URL, $this->created_payload()['callback_url']);
        $this->assertSame(static::PLAIN_WEBHOOK_URL, $this->created_payload()['redirect_url']);
    }

    public function test_pay_falls_back_from_billing_to_shipping_to_customer_for_each_field(): void
    {
        $this->order->billing_first_name = '';
        $this->order->billing_last_name = '';
        $this->order->billing_email = '';
        $this->order->shipping_first_name = '';
        $this->order->shipping_last_name = '';
        $this->order->shipping_email = '';
        $this->order->customer_first_name = 'Cara';
        $this->order->customer_last_name = 'Lee';
        $this->order->customer_email = 'cara@example.com';
        $this->respond_created_bill();

        $this->make_provider()->pay($this->order);

        $this->assertSame('Cara Lee', $this->created_payload()['name']);
        $this->assertSame('cara@example.com', $this->created_payload()['email']);
    }

    public function test_pay_uses_the_shipping_name_when_billing_has_none(): void
    {
        $this->order->billing_first_name = '';
        $this->order->billing_last_name = '';
        $this->respond_created_bill();

        $this->make_provider()->pay($this->order);

        $this->assertSame('John Doe', $this->created_payload()['name']);
    }

    public function test_pay_cuts_the_name_and_the_order_text_to_the_billplz_limits(): void
    {
        $this->order->billing_first_name = str_repeat('é', 300);
        $this->order->order_number = str_repeat('9', 300);
        $this->respond_created_bill();

        $this->make_provider()->pay($this->order);

        $payload = $this->created_payload();

        $this->assertSame(255, mb_strlen($payload['name']));
        $this->assertSame(200, mb_strlen($payload['description']));
        $this->assertSame(120, mb_strlen($payload['reference_1']));
    }

    /**
     * @dataProvider failing_creates
     */
    public function test_pay_fails_and_logs_when_the_create_fails($answer, string $message): void
    {
        $this->respond('create_bill', $answer);

        try {
            $this->make_provider()->pay($this->order);
            $this->fail('An exception was expected.');
        } catch (Exception $e) {
            $this->assertSame($message, $e->getMessage());
        }

        $this->assert_logged('error', 'could not start the payment of order 7');
        $this->assertSame([], $this->order_calls);
    }

    public function failing_creates(): array
    {
        return [
            'rejected' => [new BillplzRejectedException('Name can\'t be blank'), 'Billplz Payment Error: Name can\'t be blank'],
            'unknown' => [new BillplzUnknownResultException('Billplz did not give a clear result.'), 'Billplz Payment Error: Billplz did not give a clear result.'],
            'no id' => [['url' => static::BILL_URL], 'Billplz Payment Error: Billplz did not return a payment page.'],
            'bad id' => [['id' => '../x', 'url' => static::BILL_URL], 'Billplz Payment Error: Billplz did not return a payment page.'],
            'no url' => [['id' => static::BILL_ID], 'Billplz Payment Error: Billplz did not return a payment page.'],
            'http url' => [['id' => static::BILL_ID, 'url' => 'http://www.billplz-sandbox.com/bills/x'], 'Billplz Payment Error: Billplz did not return a payment page.'],
        ];
    }

    /**
     * @dataProvider refused_before_any_call
     */
    public function test_pay_refuses_and_logs_before_any_call(string $case, string $message): void
    {
        $settings = $this->settings();
        $enabled = true;

        if ($case === 'disabled') {
            $enabled = false;
        } elseif ($case === 'currency') {
            $this->order->currency_code = 'USD';
        } elseif ($case === 'key') {
            $settings['secret_key'] = '';
        } elseif ($case === 'collection') {
            $settings['collection_id'] = '';
        }

        try {
            $this->make_provider($settings, $enabled)->pay($this->order);
            $this->fail('An exception was expected.');
        } catch (Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('error', 'could not start the payment of order 7');
    }

    public function refused_before_any_call(): array
    {
        return [
            'disabled' => ['disabled', 'Billplz is not enabled.'],
            'currency' => ['currency', 'not available in USD'],
            'key' => ['key', 'The Billplz secret key is missing.'],
            'collection' => ['collection', 'The Billplz collection ID is missing.'],
        ];
    }

    // 3. Order lookup.

    public function test_lookup_finds_the_order_by_the_provisional_and_by_the_final_transaction_id(): void
    {
        $provider = $this->make_provider();

        $this->order->payment_transaction_id = 'billplz:' . static::BILL_ID;
        $this->assertSame($this->order, $this->call($provider, 'find_order_for_bill', [static::BILL_ID]));

        $this->order->payment_transaction_id = static::BILL_ID;
        $this->assertSame($this->order, $this->call($provider, 'find_order_for_bill', [static::BILL_ID]));
    }

    public function test_lookup_refuses_an_unknown_foreign_or_invalid_bill_id(): void
    {
        $provider = $this->make_provider();

        $this->assertNull($this->call($provider, 'find_order_for_bill', ['ffffffffffffffff']));
        $this->assertNull($this->call($provider, 'find_order_for_bill', ['../x']));
        $this->assertNull($this->call($provider, 'find_order_for_bill', ['']));

        $this->order->payment_provider = 'stripe';
        $this->assertNull($this->call($provider, 'find_order_for_bill', [static::BILL_ID]));

        $this->order->payment_provider = 'billplz';
        $this->order->payment_metadata = ['gateway' => ['bill_id' => 'another000bill']];
        $this->assertNull($this->call($provider, 'find_order_for_bill', [static::BILL_ID]));

        $this->assertSame([], $this->client_calls);
    }

    // 4. Confirmation and settlement.

    public function test_a_paid_bill_that_matches_settles_the_order_once(): void
    {
        $this->respond_bill();

        $this->assertSame('paid', $this->confirm());

        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assertSame(static::BILL_ID, $this->order->payment_transaction_id);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('set_transaction_id'));
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
        $this->assertSame([7], $this->locked_orders);
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_settlement_merges_the_safe_bill_fields_into_the_metadata(): void
    {
        $this->order->payment_metadata = ['gateway' => array_merge($this->order->payment_metadata['gateway'], ['custom' => 'kept'])];
        $this->respond_bill();

        $this->confirm();

        $stored = $this->order->payment_metadata['gateway'];

        $this->assertSame('kept', $stored['custom']);
        $this->assertSame(static::BILL_ID, $stored['bill_id']);
        $this->assertSame('paid', $stored['state']);
        $this->assertSame('1050', $stored['amount']);
        $this->assertSame('1050', $stored['paid_amount']);
        $this->assertSame(static::COLLECTION, $stored['collection_id']);
        $this->assertSame('2026-12-17T15:15:09.000+08:00', $stored['paid_at']);
        $this->assertArrayNotHasKey('email', $stored);
        $this->assertArrayNotHasKey('name', $stored);
    }

    public function test_a_repeat_makes_no_second_payment(): void
    {
        $this->respond_bill();

        $this->assertSame('paid', $this->confirm());
        $this->assertSame('already_paid', $this->confirm());

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    /**
     * @dataProvider settled_statuses
     */
    public function test_a_settled_order_does_not_change(string $status): void
    {
        $this->order->payment_status = $status;
        $this->respond_bill();

        $this->assertSame('already_paid', $this->confirm());
        $this->assertSame([], $this->order_calls);
    }

    public function settled_statuses(): array
    {
        return [[PaymentStatus::PAID], [PaymentStatus::REFUNDING], [PaymentStatus::REFUNDED]];
    }

    /**
     * @dataProvider cancelled_statuses
     */
    public function test_a_cancelled_order_is_not_paid_and_the_merchant_is_told_to_refund(string $status): void
    {
        $this->order->order_status = $status;
        $this->respond_bill();

        $this->assertSame('order_cancelled', $this->confirm());
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'order 7 is cancelled. Refund it in the Billplz dashboard');
    }

    public function cancelled_statuses(): array
    {
        return [[OrderStatus::UNPAID_CANCELLED], [OrderStatus::FAILED_CANCELLED]];
    }

    /**
     * @dataProvider wrong_amounts
     */
    public function test_a_bill_with_another_amount_holds_the_order_once(array $overrides): void
    {
        $this->respond_bill($overrides);

        $this->assertSame('held', $this->confirm());
        $this->assertSame('held', $this->confirm());

        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assert_logged('critical', 'does not match order 7: expected 1050 MYR');
    }

    public function wrong_amounts(): array
    {
        return [
            'amount' => [['amount' => 1000]],
            'paid amount' => [['paid_amount' => 1049]],
            'paid more' => [['paid_amount' => 1100]],
        ];
    }

    public function test_an_order_in_another_currency_is_held(): void
    {
        $this->order->currency_code = 'USD';
        $this->respond_bill();

        $this->assertSame('held', $this->confirm());
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    /**
     * @dataProvider unpaid_bills
     */
    public function test_a_bill_that_is_not_paid_changes_nothing(array $overrides): void
    {
        $this->respond_bill($overrides);

        $this->assertSame('not_confirmed', $this->confirm());
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function unpaid_bills(): array
    {
        return [
            'due' => [['paid' => false, 'state' => 'due', 'paid_amount' => 0, 'paid_at' => null]],
            'deleted' => [['paid' => false, 'state' => 'deleted']],
            'paid flag only' => [['paid' => true, 'state' => 'due']],
            'state only' => [['paid' => false, 'state' => 'paid']],
            'paid as a string' => [['paid' => 'true']],
        ];
    }

    public function test_a_paid_bill_of_another_collection_changes_nothing_and_is_logged(): void
    {
        $this->respond_bill(['collection_id' => 'other123']);

        $this->assertSame('not_confirmed', $this->confirm());
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'paid in another collection');
    }

    public function test_an_answer_for_another_bill_changes_nothing(): void
    {
        $this->respond_bill(['id' => 'another000bill']);

        $this->assertSame('not_confirmed', $this->confirm());
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'another bill than the stored one');
    }

    public function test_an_unknown_result_changes_nothing(): void
    {
        $this->respond('get_bill:' . static::BILL_ID, new BillplzUnknownResultException('Billplz did not give a clear result.'));

        $this->assertSame('unknown', $this->confirm());
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_rejected_read_changes_nothing_and_is_logged(): void
    {
        $this->respond('get_bill:' . static::BILL_ID, new BillplzRejectedException('ActiveRecord::RecordNotFound'));

        $this->assertSame('not_confirmed', $this->confirm());
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'cannot be read: ActiveRecord::RecordNotFound');
    }

    public function test_a_failed_order_update_rolls_back_and_is_unknown(): void
    {
        $this->fail_on = 'mark_payment_as_paid';
        $this->respond_bill();

        $this->assertSame('unknown', $this->confirm());
        $this->assertSame(['transaction', 'rollback'], $this->db_calls_summary());
        $this->assert_logged('critical', 'is paid, but order 7 did not update: boom');
    }

    // 5. Customer return.

    public function test_return_of_a_paid_bill_goes_to_the_success_page(): void
    {
        $this->respond_bill();

        $response = $this->return_of(static::BILL_ID);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    public function test_return_of_a_due_bill_goes_to_the_failed_page_and_the_order_is_not_failed(): void
    {
        $this->respond_bill(['paid' => false, 'state' => 'due', 'paid_amount' => 0]);

        $response = $this->return_of(static::BILL_ID);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_return_does_not_trust_the_paid_flag_of_the_url(): void
    {
        $_GET['billplz'] = ['id' => static::BILL_ID, 'paid' => 'true', 'x_signature' => 'forged'];
        $this->respond_bill(['paid' => false, 'state' => 'due', 'paid_amount' => 0]);

        $response = $this->make_provider()->handle_return(new Request());

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function test_return_with_an_unknown_bill_goes_home_without_a_call(): void
    {
        foreach (['ffffffffffffffff', '../x'] as $bill_id) {
            $this->assert_redirect($this->return_of($bill_id), static::HOME_URL);
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_return_without_a_bill_id_does_nothing(): void
    {
        $this->assertNull($this->make_provider()->handle_return(new Request()));
        $this->assertSame([], $this->client_calls);
    }

    public function test_return_of_another_provider_goes_home(): void
    {
        $this->order->payment_provider = 'stripe';

        $this->assert_redirect($this->return_of(static::BILL_ID), static::HOME_URL);
        $this->assertSame([], $this->client_calls);
    }

    public function test_return_with_an_unknown_result_goes_to_the_success_page(): void
    {
        $this->respond('get_bill:' . static::BILL_ID, new BillplzUnknownResultException('Billplz did not give a clear result.'));

        $response = $this->return_of(static::BILL_ID);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'order 7 has no confirmed result');
    }

    public function test_return_of_a_held_payment_goes_to_the_success_page(): void
    {
        $this->respond_bill(['amount' => 1]);

        $this->assert_redirect($this->return_of(static::BILL_ID), static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_return_of_a_cancelled_order_goes_to_the_failed_page(): void
    {
        $this->order->order_status = OrderStatus::UNPAID_CANCELLED;
        $this->respond_bill();

        $this->assert_redirect($this->return_of(static::BILL_ID), static::FAILED_URL);
    }

    public function test_any_error_in_the_return_goes_home(): void
    {
        $this->find_throws = new \Error('database is down');

        $response = $this->return_of(static::BILL_ID);

        $this->assert_redirect($response, static::HOME_URL);
        $this->assert_logged('critical', 'browser return failed: database is down');
    }

    // 6. Callback.

    public function test_callback_of_a_paid_bill_settles_and_is_acknowledged(): void
    {
        $this->respond_bill();

        $this->assertTrue($this->callback_of(static::BILL_ID));
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    public function test_callback_and_return_together_settle_once(): void
    {
        $this->respond_bill();

        $this->assertTrue($this->callback_of(static::BILL_ID));
        $this->return_of(static::BILL_ID);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_callback_of_a_due_bill_is_acknowledged_and_changes_nothing(): void
    {
        $this->respond_bill(['paid' => false, 'state' => 'due', 'paid_amount' => 0]);

        $this->assertTrue($this->callback_of(static::BILL_ID));
        $this->assertSame([], $this->order_calls);
    }

    public function test_callback_with_a_forged_paid_flag_does_not_settle(): void
    {
        $_POST = ['id' => static::BILL_ID, 'paid' => 'true', 'state' => 'paid', 'paid_amount' => '1050'];
        $this->respond_bill(['paid' => false, 'state' => 'due', 'paid_amount' => 0]);

        $this->assertTrue($this->make_provider()->webhook());
        $this->assertSame([], $this->order_calls);
    }

    public function test_callback_of_an_unknown_bill_is_acknowledged_with_no_call_and_a_warning(): void
    {
        $this->assertTrue($this->callback_of('ffffffffffffffff'));

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'callback has no matching order');
    }

    public function test_callback_without_a_bill_id_is_acknowledged_with_no_call(): void
    {
        $this->assertTrue($this->callback_of(''));
        $this->assertSame([], $this->client_calls);
    }

    public function test_callback_of_an_older_bill_changes_no_order(): void
    {
        $this->order->payment_metadata = ['gateway' => ['bill_id' => 'newer0000bill']];
        $this->order->payment_transaction_id = 'billplz:newer0000bill';

        $this->assertTrue($this->callback_of(static::BILL_ID));
        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'callback has no matching order');
    }

    public function test_callback_with_an_unknown_result_is_answered_with_an_error_so_billplz_retries(): void
    {
        $this->respond('get_bill:' . static::BILL_ID, new BillplzUnknownResultException('Billplz did not give a clear result.'));

        $this->assertFalse($this->callback_of(static::BILL_ID));
        $this->assertSame([], $this->order_calls);
    }

    public function test_callback_of_a_rejected_read_is_acknowledged(): void
    {
        $this->respond('get_bill:' . static::BILL_ID, new BillplzRejectedException('ActiveRecord::RecordNotFound'));

        $this->assertTrue($this->callback_of(static::BILL_ID));
        $this->assertSame([], $this->order_calls);
    }

    // 7. Refunds.

    public function test_core_is_told_that_billplz_does_not_support_refunds(): void
    {
        $this->assertFalse($this->make_provider()->supports_refund());
    }

    public function test_refund_always_throws_the_dashboard_message_and_calls_no_api(): void
    {
        $provider = $this->make_provider();

        foreach ([null, static::BILL_ID] as $transaction_id) {
            $this->order->payment_transaction_id = $transaction_id;

            try {
                $provider->refund($this->order, new Refund());
                $this->fail('An exception was expected.');
            } catch (Exception $e) {
                $this->assertSame('Billplz cannot refund through the store. Refund the payment in the Billplz dashboard.', $e->getMessage());
            }
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    // Helpers used by the fakes.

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
        if ($method === 'find_by_transaction_id') {
            if ($this->find_throws) {
                throw $this->find_throws;
            }

            return (string) $this->order->payment_transaction_id === $arguments[0] ? $this->order : null;
        }

        if ($method === $this->fail_on) {
            throw new Exception('boom');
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
            // The real method replaces the gateway key.
            $this->order->payment_metadata = ['gateway' => json_decode($arguments[1], true)];
        }

        return true;
    }

    // Test helpers.

    protected function bind_fakes(): void
    {
        $this->bind_money_dependencies('MYR');

        $test = $this;

        $this->client = new class($test) extends BillplzClient {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function create_bill(array $payload): array
            {
                return $this->test->client_answer('create_bill', [$payload]);
            }

            public function get_bill(string $bill_id): array
            {
                return $this->test->client_answer('get_bill', [$bill_id], 'get_bill:' . $bill_id);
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

    protected function bill(array $overrides = []): array
    {
        return array_replace([
            'id' => static::BILL_ID,
            'collection_id' => static::COLLECTION,
            'paid' => true,
            'state' => 'paid',
            'amount' => 1050,
            'paid_amount' => 1050,
            'due_at' => '2026-12-17',
            'email' => 'jane@example.com',
            'mobile' => null,
            'name' => 'JANE SMITH',
            'url' => static::BILL_URL,
            'paid_at' => '2026-12-17T15:15:09.000+08:00',
        ], $overrides);
    }

    protected function respond_bill(array $overrides = []): void
    {
        $this->respond('get_bill:' . static::BILL_ID, $this->bill($overrides));
    }

    protected function respond_created_bill(): void
    {
        $this->respond('create_bill', $this->bill(['paid' => false, 'state' => 'due', 'paid_amount' => 0, 'paid_at' => null]));
    }

    protected function created_payload(): array
    {
        $this->assertSame('create_bill', $this->client_calls[0][0]);

        return $this->client_calls[0][1][0];
    }

    protected function confirm(): string
    {
        return $this->call($this->make_provider(), 'confirm_bill', [$this->order]);
    }

    protected function return_of(string $bill_id)
    {
        $_GET['billplz'] = ['id' => $bill_id];

        return $this->make_provider()->handle_return(new Request());
    }

    protected function callback_of(string $bill_id): bool
    {
        $_POST = ['id' => $bill_id];

        return $this->make_provider()->webhook();
    }

    protected function settings(array $overrides = []): array
    {
        return array_merge([
            'secret_key' => static::KEY,
            'collection_id' => static::COLLECTION,
            'sandbox' => true,
        ], $overrides);
    }

    protected function make_provider(?array $settings = null, bool $enabled = true): Billplz
    {
        $provider = new class($this) extends Billplz {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = 'billplz';
                $this->settings_key = 'billplz';
                $this->title = 'Billplz';
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return $this->test->webhook_url;
            }

            public function webhook_for(string $bill_id): bool
            {
                $_POST = ['id' => $bill_id];

                return $this->webhook();
            }

            protected function make_client(string $secret_key, bool $sandbox): BillplzClient
            {
                $this->test->made_clients[] = [$secret_key, $sandbox];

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

        $base = \Kirki\Ecommerce\App\Payment\PaymentProvider::class;

        foreach (['settings' => $settings ?? $this->settings(), 'is_enabled' => $enabled, 'order_service' => $order_service] as $name => $value) {
            $property = new \ReflectionProperty($base, $name);
            $property->setAccessible(true);
            $property->setValue($provider, $value);
        }

        return $provider;
    }

    protected function make_order(): Order
    {
        $order = new Order();

        $order->id = 7;
        $order->uuid = static::UUID;
        $order->order_number = '1007';
        $order->payment_provider = 'billplz';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'MYR';
        $order->invoiced_total = 1050;
        $order->payment_transaction_id = 'billplz:' . static::BILL_ID;
        $order->billing_first_name = 'Jane';
        $order->billing_last_name = 'Smith';
        $order->billing_email = 'jane@example.com';
        $order->shipping_first_name = 'John';
        $order->shipping_last_name = 'Doe';
        $order->shipping_email = '';
        $order->customer_first_name = '';
        $order->customer_last_name = '';
        $order->customer_email = '';
        $order->payment_metadata = ['gateway' => [
            'bill_id' => static::BILL_ID,
            'collection_id' => static::COLLECTION,
            'amount' => 1050,
            'currency' => 'MYR',
            'sandbox' => true,
        ]];

        return $order;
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
