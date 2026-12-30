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
use Kirki\Ecommerce\App\Payment\PaymentProvider;
use Kirki\Ecommerce\App\Supports\CountryData;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Globalpayments;
use Kirki\Ecommerce\Payments\GlobalpaymentsClient;
use Kirki\Ecommerce\Payments\GlobalpaymentsConstant;
use Kirki\Ecommerce\Payments\GlobalpaymentsRejectedException;
use Kirki\Ecommerce\Payments\GlobalpaymentsSignature;
use Kirki\Ecommerce\Payments\GlobalpaymentsUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['Constant', 'RejectedException', 'UnknownResultException', 'Signature', 'Client', 'TransactionBuilder', 'Checkout', 'RefundCheckJob', ''] as $globalpayments_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-global-payments/src/Globalpayments' . $globalpayments_class . '.php';
}

class GlobalpaymentsTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/global-payments';
    const ATTEMPT = '7-9f3ac17e2b00';
    const SECRET = '0123456789abcdef0123456789abcdef';
    const TOKEN = self::ATTEMPT . '.' . self::SECRET;
    const APP_KEY = 'app<key';
    const SUCCESS = 'order=success';
    const FAILED = 'order=failed';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var array<string, array<int, array{0: int, 1: mixed}>> */
    public $responses = [];

    /** @var array<int, array{0: string, 1: array}> */
    public $order_calls = [];

    /** @var array<int, array{0: string, 1: string}> */
    public $logs = [];

    /** @var array<string, mixed> */
    public $cache = [];

    /** @var bool */
    public $lock_busy = false;

    /** @var string[] */
    public $db_calls = [];

    /** @var Order */
    public $order;

    /** @var array<int, array{0: string, 1: string}> */
    public $replies = [];

    /** @var string */
    public $raw_body = '';

    /** @var array<int, Refund> */
    public $recorded_refunds = [];

    /** @var array<int, array> */
    public $refund_updates = [];

    /** @var array<int, array> */
    public $scheduled_refund_checks = [];

    /** @var array<int, array> */
    public $scheduled_payment_checks = [];

    /** @var bool */
    public $queue_fails = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->order = $this->make_order();
        $this->bind_fakes();
        $this->set_country_index(['GB' => ['name' => 'United Kingdom', 'numeric_code' => '826']]);
        $this->cache['globalpayments_token_' . md5('sandbox|app-id|' . self::APP_KEY)] = 'server-token';
        $this->cache['globalpayments_token_' . md5('sandbox|app-id|' . self::APP_KEY) . '_account'] = 'transaction_processing';
    }

    protected function tearDown(): void
    {
        $router = new \ReflectionProperty(Route::class, 'site_router');
        $router->setAccessible(true);
        $router->setValue(null, null);
        $_POST = [];
        $_GET = [];
        unset($_SERVER['HTTP_X_GP_SIGNATURE']);
        $this->set_country_index(null);

        parent::tearDown();
    }

    // Provider.

    public function test_provider_is_online_with_tested_currencies_only_and_no_webhook_to_set_up(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('global-payments', $provider->id());
        $this->assertFalse($provider->is_offline());
        $this->assertTrue($provider->supports_currency('gbp'));
        $this->assertFalse($provider->supports_currency('JPY'));
        $this->assertFalse($provider->supports_currency('SGD'));
        $this->assertFalse($provider->has_webhook());
    }

    public function test_settings_keep_the_app_key_unchanged(): void
    {
        $sanitize = new \ReflectionMethod(Globalpayments::class, 'sanitize_settings');
        $sanitize->setAccessible(true);

        $this->assertSame(self::APP_KEY, $sanitize->invoke($this->make_provider(), ['app_key' => ' ' . self::APP_KEY . ' '])['app_key']);
    }

    public function test_missing_sandbox_value_uses_the_sandbox_host(): void
    {
        $settings = $this->settings();
        unset($settings['sandbox']);
        $this->respond_link();

        $this->make_provider($settings)->pay($this->order);

        $this->assertStringStartsWith(GlobalpaymentsConstant::SANDBOX_BASE_URL, $this->http_calls[0]['url']);
    }

    // Client.

    public function test_server_token_request_signs_the_nonce_with_the_app_key(): void
    {
        $this->cache = [];
        $this->respond('/accesstoken', 200, ['token' => 'T1', 'seconds_to_expire' => '86399']);
        $this->respond('/transactions/TRN_1', 200, ['status' => 'CAPTURED']);

        $this->make_client()->get_transaction('TRN_1');

        $body = $this->http_calls[0]['data'];
        $this->assertSame(hash('sha512', $body['nonce'] . self::APP_KEY), $body['secret']);
        $this->assertSame('Bearer T1', $this->http_calls[1]['headers']['Authorization']);
        $this->assertSame(GlobalpaymentsConstant::USER_AGENT, $this->http_calls[1]['headers']['User-Agent']);
        $this->assertSame(30, $this->http_calls[1]['timeout']);
    }

    public function test_browser_token_can_only_tokenize_a_card_and_is_not_cached(): void
    {
        $this->respond('/accesstoken', 200, ['token' => 'BROWSER']);
        $cached = $this->cache;

        $this->assertSame('BROWSER', $this->make_client()->browser_token());
        $this->assertSame(['PMT_POST_Create_Single'], $this->http_calls[0]['data']['permissions']);
        $this->assertSame($cached, $this->cache);
    }

    /**
     * @dataProvider account_lists
     */
    public function test_the_payment_account_comes_from_the_app_accounts(array $accounts, string $expected): void
    {
        $this->cache = [];
        $this->respond('/accesstoken', 200, ['token' => 'T1', 'scope' => ['accounts' => $accounts]]);
        $client = $this->make_client();

        $this->assertSame($expected, $client->payment_account_name());
        $this->assertSame($expected, $client->payment_account_name());
        $this->assertCount(1, $this->http_calls);
    }

    public function account_lists(): array
    {
        return [
            'separate page account' => [[['name' => 'transaction_processing'], ['name' => 'transaction_processing_hpp']], 'transaction_processing_hpp'],
            'one account' => [[['name' => 'transaction_processing']], 'transaction_processing'],
            'no list' => [[], 'transaction_processing'],
        ];
    }

    public function test_a_signed_declined_result_fails_the_order_when_the_search_lags(): void
    {
        $this->seed_card();
        $this->respond_search([$this->transaction(['status' => 'INITIATED', 'type' => 'SALE'])]);
        $this->post_signed_return($this->transaction(['status' => 'DECLINED']));

        $this->assertStringContainsString(self::FAILED, $this->replies[0][1]);
        $this->assertContains('mark_payment_as_failed', array_column($this->order_calls, 0));
    }

    public function test_a_signed_declined_result_keeps_the_order_when_another_try_is_open(): void
    {
        $this->seed_card();
        $this->respond_search([$this->transaction(['status' => 'DECLINED']), $this->transaction(['id' => 'TRN_2', 'status' => 'PENDING'])]);
        $this->post_signed_return($this->transaction(['status' => 'DECLINED']));

        $this->assertStringContainsString(self::SUCCESS, $this->replies[0][1]);
        $this->assertNotContains('mark_payment_as_failed', array_column($this->order_calls, 0));
    }

    public function test_account_country_offers_supported_countries_only(): void
    {
        $this->set_country_index(array_fill_keys(['AU', 'BD', 'GB'], ['name' => 'Country']));
        $provider = $this->make_provider();
        $init = new \ReflectionMethod($provider, 'init_admin_fields');
        $init->setAccessible(true);
        $init->invoke($provider);
        $fields = array_column($provider->admin_fields(), null, 'name');

        $this->assertSame(['AU', 'GB'], array_column($fields['country']['options'], 'value'));
        $this->assertArrayNotHasKey('checkout_type', $fields);
        $this->assertArrayNotHasKey('account_name', $fields);

        $validate = new \ReflectionMethod($provider, 'validate_settings');
        $validate->setAccessible(true);
        $this->assertTrue($validate->invoke($provider, ['country' => 'AU']));
        $this->assertTrue($validate->invoke($provider, ['country' => '']));

        $this->expectException(\Kirki\Ecommerce\Framework\Exceptions\ValidationException::class);
        $validate->invoke($provider, ['country' => 'BD']);
    }

    /**
     * @dataProvider checkout_countries
     */
    public function test_the_account_country_chooses_the_checkout(string $country, string $expected): void
    {
        $this->respond_link();
        $this->respond('/accesstoken', 200, ['token' => 'BROWSER']);

        $action = $this->make_provider(array_merge($this->settings(), ['country' => $country, 'checkout_type' => 'fields']))->pay($this->order);

        $this->assertSame($expected, $action->type);
    }

    public function checkout_countries(): array
    {
        return [
            'Europe' => ['GB', PaymentActionType::REDIRECT],
            'empty' => ['', PaymentActionType::REDIRECT],
            'Asia Pacific' => ['AU', PaymentActionType::HTML],
            'saved but not supported' => ['BD', PaymentActionType::REDIRECT],
        ];
    }

    public function test_declined_at_http_200_is_rejected(): void
    {
        $this->respond('/transactions', 200, ['action' => ['result_code' => 'DECLINED'], 'payment_method' => ['message' => 'Declined by bank']]);

        $this->expectException(GlobalpaymentsRejectedException::class);
        $this->expectExceptionMessage('Declined by bank');

        $this->make_client()->sale([], 'key');
    }

    public function test_a_refused_currency_at_http_502_is_rejected(): void
    {
        $this->respond('/transactions', 502, ['error_code' => 'SYSTEM_ERROR_DOWNSTREAM', 'detailed_error_code' => '50024', 'detailed_error_description' => 'currency card combination not allowed']);

        $this->expectException(GlobalpaymentsRejectedException::class);
        $this->expectExceptionMessage('currency card combination not allowed');

        $this->make_client()->sale([], 'key');
    }

    public function test_another_downstream_error_stays_unknown(): void
    {
        $this->respond('/transactions', 502, ['error_code' => 'SYSTEM_ERROR_DOWNSTREAM', 'detailed_error_code' => '50046']);

        $this->expectException(GlobalpaymentsUnknownResultException::class);

        $this->make_client()->sale([], 'key');
    }

    public function test_client_error_is_rejected_and_unauthorized_forgets_the_token(): void
    {
        $this->respond('/links', 401, ['error_code' => 'NOT_AUTHENTICATED', 'detailed_error_description' => 'Invalid token']);

        try {
            $this->make_client()->create_link([]);
            $this->fail('Expected a failure.');
        } catch (GlobalpaymentsRejectedException $e) {
            $this->assertSame('Invalid token', $e->getMessage());
        }

        $this->assertSame([], $this->cache);
    }

    /**
     * @dataProvider unknown_responses
     */
    public function test_unclear_responses_are_unknown_and_hold_no_secret(int $status, $body): void
    {
        $this->respond('/links', $status, $body);

        try {
            $this->make_client()->create_link([]);
            $this->fail('Expected a failure.');
        } catch (GlobalpaymentsUnknownResultException $e) {
            $this->assertStringNotContainsString(self::APP_KEY, $e->getMessage());
            $this->assertStringNotContainsString('server-token', $e->getMessage());
            $this->assertStringNotContainsString('http', $e->getMessage());
        }
    }

    public function unknown_responses(): array
    {
        return [
            'connection error' => [0, null],
            'server error' => [502, ['error_code' => 'X']],
            'non JSON body' => [200, null],
            'duplicate request' => [409, ['error_code' => 'DUPLICATE_ACTION']],
        ];
    }

    public function test_signature_accepts_the_body_and_its_reencoded_form_only(): void
    {
        $body = '{"id": "TRN_1", "url": "https://a.test/"}';

        $this->assertTrue(GlobalpaymentsSignature::is_valid($body, hash('sha512', $body . 'k'), 'k'));
        $this->assertTrue(GlobalpaymentsSignature::is_valid($body, hash('sha512', '{"id":"TRN_1","url":"https://a.test/"}k'), 'k'));
        $this->assertFalse(GlobalpaymentsSignature::is_valid($body, hash('sha512', $body . 'other'), 'k'));
        $this->assertFalse(GlobalpaymentsSignature::is_valid($body, '', 'k'));
    }

    // Hosted page.

    public function test_pay_creates_a_link_and_redirects(): void
    {
        $this->respond_link();

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame('https://pay.test/page', $action->value);
        $payload = $this->http_calls[0]['data'];
        $attempt = $payload['reference'];
        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $attempt);
        $this->assertSame($attempt, $payload['order']['reference']);
        $this->assertSame('2500', $payload['order']['amount']);
        $this->assertSame(['CARD'], $payload['order']['transaction_configuration']['allowed_payment_methods']);
        $this->assertSame('London', $payload['payer']['billing_address']['line_2']);
        $this->assertStringContainsString('globalpayments_action=return', $payload['notifications']['return_url']);
        $this->assertStringContainsString('globalpayments_action=status', $payload['notifications']['status_url']);
        $this->assertStringContainsString('attempt=' . $attempt, $payload['notifications']['cancel_url']);
        $this->assertSame($attempt, $this->order->payment_metadata['gateway']['attempt']);
    }

    public function test_the_payment_page_offers_cards_only_and_ignores_saved_methods(): void
    {
        $this->order->currency_code = 'PLN';
        $this->respond_link();

        $this->make_provider(array_merge($this->settings(), ['enable_blik' => true, 'enable_bank_payment' => true]))->pay($this->order);

        $this->assertSame(['CARD'], $this->http_calls[0]['data']['order']['transaction_configuration']['allowed_payment_methods']);
    }

    /**
     * @dataProvider payment_failures
     */
    public function test_pay_logs_and_goes_to_the_failed_page_when_the_payment_cannot_start(array $settings, bool $enabled, int $status, $body, int $calls): void
    {
        $this->respond('/links', $status, $body);

        $action = $this->make_provider(array_merge($this->settings(), $settings), $enabled)->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertStringContainsString(self::FAILED, $action->value);
        $this->assertCount($calls, $this->http_calls);
        $this->assertContains('error', array_column($this->logs, 0));
        $this->assertSame([], $this->order_calls);
    }

    public function payment_failures(): array
    {
        return [
            'no credentials' => [['app_key' => ''], true, 200, [], 0],
            'disabled' => [[], false, 200, [], 0],
            'rejected' => [[], true, 400, ['error_code' => 'INVALID_REQUEST_DATA'], 1],
            'not https' => [[], true, 200, ['url' => 'http://pay.test'], 1],
            'currency not allowed' => [[], true, 501, ['error_code' => 'UNKNOWN_RESPONSE', 'detailed_error_description' => 'Currency SGD not allowed.'], 1],
        ];
    }

    // Confirmation.

    public function test_matching_transaction_pays_the_order(): void
    {
        $this->respond_transaction();

        $url = $this->make_provider()->handle_result($this->message());

        $this->assertStringContainsString(self::SUCCESS, $url);
        $this->assertSame(['set_payment_metadata', 'set_transaction_id', 'mark_payment_as_paid'], array_column($this->order_calls, 0));
        $this->assertSame('TRN_1', $this->order_calls[1][1][1]);
    }

    /**
     * @dataProvider mismatches
     */
    public function test_another_amount_or_currency_holds_the_order(array $overrides): void
    {
        $this->respond_transaction($overrides);

        $this->make_provider()->handle_result($this->message());

        $this->assertContains('mark_as_on_hold', array_column($this->order_calls, 0));
        $this->assertNotContains('mark_payment_as_paid', array_column($this->order_calls, 0));
        $this->assertSame('critical', $this->logs[count($this->logs) - 1][0]);
    }

    public function mismatches(): array
    {
        return ['amount' => [['amount' => '100']], 'currency' => [['currency' => 'EUR']]];
    }

    public function test_a_reference_of_another_payment_changes_nothing(): void
    {
        $this->respond_transaction(['reference' => '8-aaaaaaaaaaaa']);

        $this->assertFalse($this->make_provider()->handle_status($this->message()));
        $this->assertSame([], $this->order_calls);
    }

    public function test_an_unknown_attempt_makes_no_call(): void
    {
        $url = $this->make_provider()->handle_result(['id' => 'TRN_1', 'reference' => '7-000000000000']);

        $this->assertSame('https://shop.test', $url);
        $this->assertSame([], $this->http_calls);
    }

    public function test_a_repeat_does_not_settle_again_and_a_second_payment_is_reported(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_metadata = ['gateway' => ['attempt' => self::ATTEMPT, 'transaction_id' => 'TRN_1']];
        $this->respond_transaction();

        $this->assertTrue($this->make_provider()->handle_status($this->message()));
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->logs_of('critical'));

        $this->respond('/transactions/TRN_2', 200, $this->transaction(['id' => 'TRN_2']));
        $this->make_provider()->handle_status($this->message(['id' => 'TRN_2']));

        $this->assertNotEmpty($this->logs_of('critical'));
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_payment_of_a_cancelled_order_asks_for_a_refund(): void
    {
        $this->order->order_status = OrderStatus::UNPAID_CANCELLED;
        $this->respond_transaction();

        $this->make_provider()->handle_status($this->message());

        $this->assertSame([], $this->order_calls);
        $this->assertNotEmpty($this->logs_of('critical'));
    }

    public function test_a_pending_payment_goes_to_the_success_page_and_stays_unpaid(): void
    {
        $this->respond_transaction(['status' => 'PENDING']);

        $this->assertStringContainsString(self::SUCCESS, $this->make_provider()->handle_result($this->message()));
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_query_with_no_result_goes_to_the_success_page(): void
    {
        $this->respond('/transactions/TRN_1', 500, null);

        $this->assertStringContainsString(self::SUCCESS, $this->make_provider()->handle_result($this->message()));
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_declined_card_fails_the_order_when_no_other_try_is_open(): void
    {
        $this->respond_transaction(['status' => 'DECLINED']);
        $this->respond_search([$this->transaction(['status' => 'DECLINED'])]);

        $this->assertStringContainsString(self::FAILED, $this->make_provider()->handle_result($this->message()));
        $this->assertSame(['mark_payment_as_failed'], array_column($this->order_calls, 0));
    }

    public function test_search_records_that_are_not_payments_do_not_keep_a_declined_order_open(): void
    {
        $this->respond_transaction(['status' => 'DECLINED']);
        $this->respond_search([
            $this->transaction(['id' => 'TRN_new_link', 'type' => '', 'status' => 'INITIATED', 'amount' => '']),
            $this->transaction(['id' => 'AUT_1', 'type' => 'SALE', 'status' => 'PENDING']),
            $this->transaction(['id' => 'TRN_refund', 'type' => 'REFUND']),
            $this->transaction(['status' => 'DECLINED', 'type' => 'SALE']),
        ]);

        $this->assertStringContainsString(self::FAILED, $this->make_provider()->handle_result($this->message()));
        $this->assertSame(['mark_payment_as_failed'], array_column($this->order_calls, 0));
    }

    public function test_a_later_successful_try_pays_the_order_after_a_decline(): void
    {
        $this->respond_transaction(['status' => 'DECLINED']);
        $this->respond('/transactions/TRN_2', 200, $this->transaction(['id' => 'TRN_2']));
        $this->respond_search([$this->transaction(['status' => 'DECLINED']), $this->transaction(['id' => 'TRN_2'])]);

        $this->assertStringContainsString(self::SUCCESS, $this->make_provider()->handle_result($this->message()));
        $this->assertContains('mark_payment_as_paid', array_column($this->order_calls, 0));
        $this->assertNotContains('mark_payment_as_failed', array_column($this->order_calls, 0));
    }

    public function test_a_message_with_no_transaction_fails_no_order(): void
    {
        $this->respond_search([]);

        $this->make_provider()->handle_result(['reference' => self::ATTEMPT]);

        $this->assertSame([], $this->order_calls);
    }

    public function test_a_signed_paid_result_settles_without_a_query(): void
    {
        $this->seed_card();
        $this->post_signed_return($this->transaction());

        $this->assertStringContainsString(self::SUCCESS, $this->replies[0][1]);
        $this->assertContains('mark_payment_as_paid', array_column($this->order_calls, 0));
        $this->assertSame([], $this->http_calls);
    }

    public function test_a_signed_result_with_another_amount_holds_the_order(): void
    {
        $this->seed_card();
        $this->post_signed_return($this->transaction(['amount' => '1']));

        $this->assertNotContains('mark_payment_as_paid', array_column($this->order_calls, 0));
        $this->assertContains('mark_as_on_hold', array_column($this->order_calls, 0));
    }

    public function test_a_signed_result_that_is_not_paid_is_queried(): void
    {
        $this->seed_card();
        $this->respond_transaction(['status' => 'PENDING']);
        $this->post_signed_return($this->transaction(['status' => 'PENDING']));

        $this->assertCount(1, $this->http_calls);
        $this->assertNotContains('mark_payment_as_paid', array_column($this->order_calls, 0));
    }

    public function test_return_post_with_a_bad_signature_still_uses_the_query_and_redirects(): void
    {
        $_GET = [GlobalpaymentsConstant::ACTION_ARGUMENT => 'return'];
        $_SERVER['HTTP_X_GP_SIGNATURE'] = 'wrong';
        $this->raw_body = json_encode($this->message());
        $this->respond_transaction();

        $this->assertTrue($this->make_provider()->webhook());

        $this->assertNotEmpty($this->logs_of('warning'));
        $this->assertContains('mark_payment_as_paid', array_column($this->order_calls, 0));
        $this->assertSame('text/html', $this->replies[0][0]);
        $this->assertStringContainsString('window.top.location.replace', $this->replies[0][1]);
    }

    public function test_cancel_changes_nothing(): void
    {
        $request = new class extends \Kirki\Ecommerce\Framework\Http\Request {
            public function __construct()
            {
            }

            public function text(string $key, $default = null)
            {
                return ['globalpayments_action' => 'cancel', 'attempt' => GlobalpaymentsTest::ATTEMPT][$key] ?? $default;
            }
        };

        $this->assertStringContainsString(self::FAILED, $this->make_provider()->handle_return($request)->get_url());
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->http_calls);
    }

    // Card fields and 3-D Secure.

    public function test_card_dialog_holds_only_the_restricted_token_and_no_form(): void
    {
        $this->respond('/accesstoken', 200, ['token' => 'BROWSER']);

        $action = $this->make_provider($this->card_settings())->pay($this->order);

        $this->assertSame(PaymentActionType::HTML, $action->type);
        $this->assertStringContainsString('BROWSER', $action->value);
        $this->assertStringNotContainsString('server-token', $action->value);
        $this->assertStringNotContainsString(self::APP_KEY, $action->value);
        $this->assertStringNotContainsString('<form', $action->value);
        $this->assertStringContainsString('https://store.test/webhook?globalpayments_action=enroll', $action->value);
        $this->assertNotEmpty($this->order->payment_metadata['gateway']['secret']);
    }

    public function test_a_wrong_token_makes_no_call(): void
    {
        $this->seed_card();

        $reply = $this->make_provider($this->card_settings())->handle_step('charge', ['token' => self::ATTEMPT . '.wrong']);

        $this->assertSame('done', $reply['step']);
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_enrolled_card_is_authenticated_then_charged_once(): void
    {
        $this->seed_card();
        $this->respond('/authentications', 200, ['id' => 'AUT_1', 'status' => 'AVAILABLE', 'three_ds' => ['enrolled_status' => 'ENROLLED', 'method_url' => 'https://acs.test/m', 'method_data' => ['encoded_method_data' => 'bWV0aG9k']]]);
        $this->respond('/initiate', 200, ['status' => 'CHALLENGE_REQUIRED', 'three_ds' => ['acs_challenge_request_url' => 'https://acs.test/c', 'challenge_value' => 'Y3JlcQ']]);
        $this->respond('/result', 200, ['status' => 'SUCCESS_AUTHENTICATED']);
        $this->respond('/transactions', 200, ['id' => 'TRN_1', 'action' => ['result_code' => 'SUCCESS']]);
        $this->respond_transaction();
        $provider = $this->make_provider($this->card_settings());

        $this->assertSame('authenticate', $provider->handle_step('enroll', ['token' => self::TOKEN, 'payment_id' => 'PMT_abc'])['step']);
        $this->assertSame(['step' => 'challenge', 'url' => 'https://acs.test/c', 'creq' => 'Y3JlcQ'], $provider->handle_step('authenticate', ['token' => self::TOKEN, 'color_depth' => '24']));
        $this->assertStringContainsString(self::SUCCESS, $provider->handle_step('charge', ['token' => self::TOKEN, 'amount' => '1'])['redirect']);
        $provider->handle_step('charge', ['token' => self::TOKEN]);

        $sales = array_values(array_filter($this->http_calls, function ($call) {
            return $call['method'] === 'POST' && substr($call['url'], -13) === '/transactions';
        }));
        $this->assertCount(1, $sales);
        $this->assertSame('2500', $sales[0]['data']['amount']);
        $this->assertSame(['id' => 'AUT_1'], $sales[0]['data']['payment_method']['authentication']);
        $this->assertSame('kirki-global-payments-' . self::ATTEMPT, $sales[0]['headers']['X-GP-Idempotency']);
    }

    public function test_charge_without_authentication_does_not_charge_an_enrolled_card(): void
    {
        $this->seed_card(['payment_id' => 'PMT_abc', 'authentication_id' => 'AUT_1', 'enrolled' => true]);
        $this->respond('/result', 200, ['status' => 'NOT_AUTHENTICATED']);

        $reply = $this->make_provider($this->card_settings())->handle_step('charge', ['token' => self::TOKEN]);

        $this->assertStringContainsString(self::FAILED, $reply['redirect']);
        $this->assertCount(1, $this->http_calls);
        $this->assertSame(['mark_payment_as_failed'], array_column($this->order_calls, 0));
    }

    public function test_charge_before_enrollment_charges_nothing(): void
    {
        $this->seed_card();

        $this->assertSame('error', $this->make_provider($this->card_settings())->handle_step('charge', ['token' => self::TOKEN])['step']);
        $this->assertSame([], $this->http_calls);
    }

    public function test_card_that_is_not_enrolled_is_charged_without_authentication(): void
    {
        $this->seed_card();
        $this->respond('/authentications', 200, ['id' => 'AUT_1', 'status' => 'NOT_ENROLLED', 'three_ds' => ['enrolled_status' => 'NOT_ENROLLED']]);
        $this->respond('/transactions', 200, ['id' => 'TRN_1']);
        $this->respond_transaction();
        $provider = $this->make_provider($this->card_settings());

        $this->assertSame(['step' => 'charge'], $provider->handle_step('enroll', ['token' => self::TOKEN, 'payment_id' => 'PMT_abc']));
        $this->assertStringContainsString(self::SUCCESS, $provider->handle_step('charge', ['token' => self::TOKEN])['redirect']);
        $this->assertArrayNotHasKey('authentication', $this->http_calls[1]['data']['payment_method']);
    }

    public function test_a_sale_settles_from_its_response_when_the_query_lags(): void
    {
        $this->seed_card(['payment_id' => 'PMT_abc', 'enrolled' => false]);
        $this->respond('/transactions', 200, $this->transaction());
        $this->respond('/transactions/TRN_1', 404, null);

        $reply = $this->make_provider($this->card_settings())->handle_step('charge', ['token' => self::TOKEN]);

        $this->assertStringContainsString(self::SUCCESS, $reply['redirect']);
        $this->assertContains('mark_payment_as_paid', array_column($this->order_calls, 0));
        $this->assertCount(1, $this->http_calls);
    }

    public function test_pay_schedules_the_first_payment_check(): void
    {
        $this->respond_link();

        $this->make_provider()->pay($this->order);

        $attempt = $this->order->payment_metadata['gateway']['attempt'];
        $this->assertSame([[7, $attempt, 0, 60]], $this->scheduled_payment_checks);
    }

    public function test_a_queue_error_does_not_stop_the_payment(): void
    {
        $this->queue_fails = true;
        $this->respond_link();

        $this->assertSame(PaymentActionType::REDIRECT, $this->make_provider()->pay($this->order)->type);
        $this->assertNotEmpty($this->logs_of('error'));
    }

    public function test_a_payment_check_settles_a_late_payment_and_stops(): void
    {
        $this->seed_card();
        $this->respond_search([$this->transaction()]);
        $this->respond_transaction();

        $this->make_provider()->run_payment_check(7, self::ATTEMPT, 0);

        $this->assertContains('mark_payment_as_paid', array_column($this->order_calls, 0));
        $this->assertSame([], $this->scheduled_payment_checks);
    }

    public function test_a_payment_check_with_no_result_is_scheduled_again_until_the_last_one(): void
    {
        $this->seed_card();
        $this->respond_search([]);
        $provider = $this->make_provider();

        foreach (range(0, 5) as $check) {
            $provider->run_payment_check(7, self::ATTEMPT, $check);
        }

        $this->assertSame([300, 600, 2700, 18000, 64800], array_column($this->scheduled_payment_checks, 3));
        $this->assertNotContains('mark_payment_as_failed', array_column($this->order_calls, 0));
        $this->assertNotEmpty($this->logs_of('warning'));
    }

    public function test_a_payment_check_of_an_older_attempt_makes_no_call(): void
    {
        $this->seed_card();

        $this->make_provider()->run_payment_check(7, '7-000000000000', 0);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_payment_checks);
    }

    public function test_declined_sale_fails_the_order(): void
    {
        $this->seed_card(['payment_id' => 'PMT_abc', 'enrolled' => false]);
        $this->respond('/transactions', 200, ['action' => ['result_code' => 'DECLINED']]);

        $reply = $this->make_provider($this->card_settings())->handle_step('charge', ['token' => self::TOKEN]);

        $this->assertStringContainsString(self::FAILED, $reply['redirect']);
        $this->assertContains('mark_payment_as_failed', array_column($this->order_calls, 0));
    }

    public function test_sale_with_no_result_goes_to_the_success_page_and_logs(): void
    {
        $this->seed_card(['payment_id' => 'PMT_abc', 'enrolled' => false]);
        $this->respond('/transactions', 500, null);

        $reply = $this->make_provider($this->card_settings())->handle_step('charge', ['token' => self::TOKEN]);

        $this->assertStringContainsString(self::SUCCESS, $reply['redirect']);
        $this->assertNotEmpty($this->logs_of('critical'));
        $this->assertNotContains('mark_payment_as_failed', array_column($this->order_calls, 0));
    }

    public function test_a_charge_in_progress_charges_nothing(): void
    {
        $this->seed_card(['payment_id' => 'PMT_abc', 'enrolled' => false]);
        $this->lock_busy = true;

        $this->assertSame('error', $this->make_provider($this->card_settings())->handle_step('charge', ['token' => self::TOKEN])['step']);
        $this->assertSame([], $this->http_calls);
    }

    // Refunds.

    public function test_accepted_refund_stays_pending_and_gets_a_check(): void
    {
        $this->order->payment_transaction_id = 'TRN_1';
        $this->respond('/refund', 200, ['id' => 'TRN_R', 'status' => 'CAPTURED', 'action' => ['result_code' => 'SUCCESS']]);

        $this->make_provider()->refund($this->order, $this->make_refund(1000));

        $this->assertSame(['amount' => '1000'], $this->http_calls[0]['data']);
        $this->assertSame('kirki-gp-refund-7-0-1000', $this->http_calls[0]['headers']['X-GP-Idempotency']);
        $this->assertSame([['refund_id' => 'TRN_R']], $this->refund_updates);
        $this->assertSame([[7, 1, 0, 60]], $this->scheduled_refund_checks);
    }

    /**
     * @dataProvider refund_failures
     */
    public function test_refund_that_is_not_accepted_throws(int $status, $body, string $message, string $transaction_id = 'TRN_1'): void
    {
        $this->order->payment_transaction_id = $transaction_id;
        $this->respond('/refund', $status, $body);

        $this->expectExceptionMessage($message);

        $this->make_provider()->refund($this->order, $this->make_refund(1000));
    }

    public function refund_failures(): array
    {
        return [
            'rejected' => [400, ['detailed_error_description' => 'Refund not allowed'], 'Refund not allowed'],
            'unknown' => [500, null, 'did not confirm the refund'],
            'no id' => [200, ['status' => 'CAPTURED'], 'did not confirm the refund'],
            'no payment' => [200, [], 'no Global Payments payment', ''],
        ];
    }

    /**
     * @dataProvider refund_checks
     */
    public function test_refund_check_outcomes(string $status, int $updates, int $checks): void
    {
        $refund = $this->make_refund(1000);
        $refund->status = RefundStatus::PENDING;
        $refund->refund_id = 'TRN_R';
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
        $this->respond('/transactions/TRN_R', 200, ['status' => $status]);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertCount($updates, array_keys(array_column($this->order_calls, 0), 'update_refund'));
        $this->assertCount($checks, $this->scheduled_refund_checks);
    }

    public function refund_checks(): array
    {
        return ['completed' => ['CAPTURED', 1, 0], 'failed' => ['DECLINED', 1, 0], 'open' => ['PENDING', 0, 1]];
    }

    public function test_billing_fields_fall_back_to_the_shipping_address(): void
    {
        $this->order->billing_address_line1 = '';
        $this->order->billing_city = '';
        $this->order->shipping_address_line1 = 'Dock 2';
        $this->order->shipping_city = 'Leeds';
        $this->respond_link();

        $this->make_provider()->pay($this->order);

        $this->assertSame('Dock 2', $this->http_calls[0]['data']['payer']['billing_address']['line_1']);
        $this->assertSame('Leeds', $this->http_calls[0]['data']['payer']['billing_address']['city']);
    }

    /**
     * @dataProvider minor_unit_currencies
     */
    public function test_amount_is_the_order_total_in_minor_units(string $currency): void
    {
        $this->order->currency_code = $currency;
        $this->order->invoiced_total = 12340;
        $this->respond_link();

        $this->make_provider()->pay($this->order);

        $this->assertSame('12340', $this->http_calls[0]['data']['order']['amount']);
        $this->assertSame($currency, $this->http_calls[0]['data']['order']['currency']);
    }

    public function minor_unit_currencies(): array
    {
        return ['no decimals' => ['KRW'], 'three decimals' => ['KWD']];
    }

    public function test_a_payment_of_a_refunded_order_changes_nothing(): void
    {
        $this->order->payment_status = PaymentStatus::REFUNDED;
        $this->order->payment_metadata = ['gateway' => ['attempt' => self::ATTEMPT, 'transaction_id' => 'TRN_1']];
        $this->respond_transaction();

        $this->make_provider()->handle_status($this->message());

        $this->assertSame([], $this->order_calls);
    }

    public function test_later_steps_use_the_stored_ids_and_not_the_posted_ids(): void
    {
        $this->seed_card(['payment_id' => 'PMT_abc', 'authentication_id' => 'AUT_1', 'enrolled' => true]);
        $this->respond('/result', 200, ['status' => 'SUCCESS_AUTHENTICATED']);
        $this->respond('/transactions', 200, ['id' => 'TRN_1']);
        $this->respond_transaction();

        $this->make_provider($this->card_settings())->handle_step('charge', ['token' => self::TOKEN, 'payment_id' => 'PMT_other', 'authentication_id' => 'AUT_other']);

        $this->assertStringContainsString('AUT_1', $this->http_calls[0]['url']);
        $this->assertSame('PMT_abc', $this->http_calls[1]['data']['payment_method']['id']);
    }

    public function test_a_repeat_of_a_refund_has_the_same_key_and_the_next_refund_has_another(): void
    {
        $this->order->payment_transaction_id = 'TRN_1';
        $this->respond('/refund', 200, ['id' => 'TRN_R', 'status' => 'CAPTURED']);
        $provider = $this->make_provider();
        $first = $this->make_refund(2500);

        $provider->refund($this->order, $first);
        $provider->refund($this->order, $first);
        $this->recorded_refunds = [$first];
        $second = $this->make_refund(2500);
        $second->id = 2;
        $provider->refund($this->order, $second);

        $keys = array_column(array_column($this->http_calls, 'headers'), 'X-GP-Idempotency');
        $this->assertSame($keys[0], $keys[1]);
        $this->assertNotSame($keys[0], $keys[2]);
    }

    public function test_a_completed_refund_is_not_checked_again(): void
    {
        $refund = $this->make_refund(1000);
        $refund->status = RefundStatus::COMPLETED;
        $refund->refund_id = 'TRN_R';
        $this->recorded_refunds = [$refund];

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    // Helpers.

    public function record_http_call(string $method, string $url, array $headers, $timeout, array $data): void
    {
        $this->http_calls[] = compact('method', 'url', 'headers', 'timeout', 'data');
    }

    public function respond_to(string $url)
    {
        foreach ($this->responses as $path => $queue) {
            if (substr($url, -strlen($path)) === $path) {
                [$status, $body] = count($queue) > 1 ? array_shift($this->responses[$path]) : $queue[0];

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

                    public function json()
                    {
                        return $this->body;
                    }
                };
            }
        }

        throw new Exception('No fake response for ' . $url);
    }

    public function handle_order_call(string $method, array $arguments)
    {
        if ($method === 'get_refund') {
            return $this->recorded_refunds[0] ?? null;
        }

        $this->order_calls[] = [$method, $arguments];

        if ($method === 'mark_payment_as_paid') {
            $this->order->payment_status = PaymentStatus::PAID;
        }

        if ($method === 'set_payment_metadata') {
            $this->order->payment_metadata = ['gateway' => json_decode($arguments[1], true)];
        }

        return true;
    }

    protected function respond(string $path, int $status, $body): void
    {
        $this->responses[$path][] = [$status, $body];
    }

    protected function respond_link(): void
    {
        $this->respond('/links', 200, ['id' => 'LNK_1', 'url' => 'https://pay.test/page']);
    }

    protected function respond_transaction(array $overrides = []): void
    {
        $this->respond('/transactions/TRN_1', 200, $this->transaction($overrides));
    }

    protected function respond_search(array $transactions): void
    {
        $this->respond('/transactions', 200, ['transactions' => $transactions]);
    }

    protected function transaction(array $overrides = []): array
    {
        return array_merge(['id' => 'TRN_1', 'status' => 'CAPTURED', 'amount' => '2500', 'currency' => 'GBP', 'reference' => self::ATTEMPT], $overrides);
    }

    protected function message(array $overrides = []): array
    {
        return array_merge(['id' => 'TRN_1', 'reference' => self::ATTEMPT], $overrides);
    }

    protected function logs_of(string $level): array
    {
        return array_values(array_filter($this->logs, function ($log) use ($level) {
            return $log[0] === $level;
        }));
    }

    protected function post_signed_return(array $message): void
    {
        $this->raw_body = json_encode($message);
        $_SERVER['HTTP_X_GP_SIGNATURE'] = hash('sha512', $this->raw_body . self::APP_KEY);
        $_GET['globalpayments_action'] = 'return';

        $this->make_provider()->webhook();
    }

    protected function seed_card(array $extra = []): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => self::ATTEMPT, 'secret' => self::SECRET] + $extra];
    }

    protected function settings(): array
    {
        return ['app_id' => 'app-id', 'app_key' => self::APP_KEY, 'sandbox' => true];
    }

    protected function card_settings(): array
    {
        return array_merge($this->settings(), ['country' => 'AU']);
    }

    protected function make_client(): GlobalpaymentsClient
    {
        return new GlobalpaymentsClient('app-id', self::APP_KEY, true);
    }

    protected function set_country_index(?array $index): void
    {
        $property = new \ReflectionProperty(CountryData::class, 'index');
        $property->setAccessible(true);
        $property->setValue(null, $index);
    }

    protected function bind_fakes(): void
    {
        $test = $this;

        $http = function () use ($test) {
            return new class($test) {
                protected $test;
                protected $headers = [];
                protected $timeout = null;

                public function __construct($test)
                {
                    $this->test = $test;
                }

                public function with_headers(array $headers)
                {
                    $this->headers = $headers;

                    return $this;
                }

                public function timeout($seconds)
                {
                    $this->timeout = $seconds;

                    return $this;
                }

                public function as_json()
                {
                    return $this;
                }

                public function get(string $url, $query = [])
                {
                    $this->test->record_http_call('GET', $url, $this->headers, $this->timeout, (array) $query);

                    return $this->test->respond_to($url);
                }

                public function post(string $url, $data = [])
                {
                    $this->test->record_http_call('POST', $url, $this->headers, $this->timeout, $data);

                    return $this->test->respond_to($url);
                }
            };
        };

        $cache = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function get($key, $default = null)
            {
                return $this->test->cache[$key] ?? $default;
            }

            public function put($key, $value, $ttl = null)
            {
                $this->test->cache[$key] = $value;

                return true;
            }

            public function forget($key)
            {
                unset($this->test->cache[$key]);

                return true;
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
                $this->test->db_calls[] = $method;
            }
        };

        $this->bind_money_dependencies('GBP');

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', $http);
        $container->bind('cache', fn() => $cache);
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

    protected function make_provider(?array $settings = null, bool $enabled = true): Globalpayments
    {
        $provider = new class($this) extends Globalpayments {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = 'global-payments';
            }

            public function webhook_url()
            {
                return GlobalpaymentsTest::WEBHOOK_URL;
            }

            protected function browser_url(string $action): string
            {
                return 'https://store.test/webhook?globalpayments_action=' . $action;
            }

            protected function asset_url(string $file): string
            {
                return 'https://shop.test/assets/' . $file;
            }

            protected function raw_body(): string
            {
                return $this->test->raw_body;
            }

            protected function send_reply(string $content_type, string $body): void
            {
                $this->test->replies[] = [$content_type, $body];
            }

            protected function dispatch_payment_check(int $order_id, string $attempt, int $check, int $delay): void
            {
                if ($this->test->queue_fails) {
                    throw new Exception('Queue is down.');
                }

                $this->test->scheduled_payment_checks[] = [$order_id, $attempt, $check, $delay];
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void
            {
                $this->test->scheduled_refund_checks[] = [$order_id, $refund_id, $check, $delay];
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

        foreach (['settings' => $settings ?? $this->settings(), 'is_enabled' => $enabled, 'order_service' => $order_service] as $name => $value) {
            $property = new \ReflectionProperty(PaymentProvider::class, $name);
            $property->setAccessible(true);
            $property->setValue($provider, $value);
        }

        return $provider;
    }

    protected function make_order(): Order
    {
        $order = new class($this) extends Order {
            protected $globalpayments_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->globalpayments_test = $test;
            }

            public function refunds()
            {
                return new class($this->globalpayments_test) {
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
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'GBP';
        $order->invoiced_total = 2500;
        $order->billing_first_name = 'Ada';
        $order->billing_last_name = 'Byron';
        $order->billing_email = 'ada@example.com';
        $order->billing_address_line1 = 'Road 1';
        $order->billing_city = 'London';
        $order->billing_postal_code = 'N1';
        $order->billing_country = 'GB';
        $order->items = [(object) ['product_name' => 'Shirt', 'quantity' => 1]];
        $order->payment_metadata = ['gateway' => ['attempt' => self::ATTEMPT]];

        return $order;
    }

    protected function make_refund(int $minor): Refund
    {
        $refund = new class($this) extends Refund {
            protected $globalpayments_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->globalpayments_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->globalpayments_test->refund_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = 1;
        $refund->invoiced_amount = $minor;

        return $refund;
    }
}
