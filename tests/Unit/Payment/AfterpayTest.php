<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Payment\PaymentActionType;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Payments\AfterpayConstant;
use Kirki\Ecommerce\Payments\AfterpayTransactionBuilder;

class AfterpayTest extends AfterpayTestCase
{
    const CAPTURE_PATH = '/v2/payments/capture';
    const TOKEN_PATH = '/v2/payments/token:' . self::TOKEN;
    const PAYMENT_PATH = '/v2/payments/' . self::AFTERPAY_ORDER_ID;
    const ACCEPTED_REFUNDS_PATH = self::TOKEN_PATH . '?successfulRefundsOnly=true';
    const REFUND_PATH = '/v2/payments/' . self::AFTERPAY_ORDER_ID . '/refund';

    // Provider and settings.

    public function test_provider_is_online_with_id_afterpay(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('afterpay', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * @dataProvider regions
     */
    public function test_region_sets_currency_and_brand(string $region, string $currency, string $brand): void
    {
        $provider = $this->make_provider(array_merge($this->settings(), ['region' => $region]));

        $this->assertSame([$currency], $provider->supported_currencies());
        $this->assertSame($brand, $provider->brand_name());
    }

    public function regions(): array
    {
        return [
            'AU' => ['AU', 'AUD', 'Afterpay'],
            'NZ' => ['NZ', 'NZD', 'Afterpay'],
            'CA' => ['CA', 'CAD', 'Afterpay'],
            'US' => ['US', 'USD', 'Cash App Afterpay'],
        ];
    }

    public function test_us_region_title_is_cash_app_afterpay(): void
    {
        $provider = $this->make_provider(array_merge($this->settings(), ['region' => 'US']));

        $this->assertSame('Cash App Afterpay', $provider->title_name());
    }

    public function test_no_region_accepts_the_currency_of_every_region(): void
    {
        $settings = $this->settings();
        unset($settings['region']);
        $provider = $this->make_provider($settings);

        $this->assertSame(['AUD', 'NZD', 'CAD', 'USD'], $provider->supported_currencies());
        $this->assertSame('Afterpay', $provider->brand_name());
        $this->assertSame('Afterpay', $provider->title_name());
    }

    public function test_an_unknown_region_counts_as_no_region(): void
    {
        $provider = $this->make_provider(array_merge($this->settings(), ['region' => 'FR']));

        $this->assertSame(['AUD', 'NZD', 'CAD', 'USD'], $provider->supported_currencies());
        $this->assertSame('Afterpay', $provider->brand_name());
    }

    public function test_a_saved_gb_region_counts_as_no_region(): void
    {
        $provider = $this->make_provider(array_merge($this->settings(), ['region' => 'GB']));

        $this->assertSame(['AUD', 'NZD', 'CAD', 'USD'], $provider->supported_currencies());
        $this->assertSame('Afterpay', $provider->title_name());
    }

    public function test_missing_sandbox_value_uses_the_sandbox_host(): void
    {
        $settings = $this->settings();
        unset($settings['sandbox']);
        $this->respond('/v2/configuration', 200, $this->configuration());

        $this->call($this->make_provider($settings), 'amount_limits', []);

        $this->assertStringStartsWith(static::SANDBOX_HOST . '/', $this->http_calls[0]['url']);
    }

    public function test_sandbox_off_uses_the_live_host(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration());

        $this->call($this->make_provider(array_merge($this->settings(), ['sandbox' => false])), 'amount_limits', []);

        $this->assertStringStartsWith('https://global-api.afterpay.com/', $this->http_calls[0]['url']);
    }

    public function test_admin_fields_define_region_credentials_and_sandbox(): void
    {
        $fields = [];

        foreach ($this->make_provider()->admin_fields() as $field) {
            $fields[$field['name']] = $field;
        }

        $this->assertSame(['region', 'merchant_id', 'secret_key', 'sandbox'], array_keys($fields));
        $this->assertSame('select', $fields['region']['type']);
        $this->assertSame(['AU', 'NZ', 'CA', 'US'], array_column($fields['region']['options'], 'value'));
        $this->assertSame('password', $fields['secret_key']['type']);
        $this->assertSame('checkbox', $fields['sandbox']['type']);
    }

    public function test_sanitize_keeps_every_character_of_the_secret(): void
    {
        $settings = $this->settings();
        unset($settings['sandbox']);

        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [array_merge($settings, ['secret_key' => '  ' . static::SECRET . ' '])]);

        $this->assertSame(static::SECRET, $sanitized['secret_key']);
        $this->assertSame('AU', $sanitized['region']);
    }

    public function test_partial_saves_and_unknown_region(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($this->call($provider, 'validate_settings', [[]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['sandbox' => true]]));
        $this->assertSame([], $this->http_calls);

        $this->expectException(ValidationException::class);
        $this->call($provider, 'validate_settings', [['region' => 'FR']]);
    }

    public function test_gb_region_stops_the_save_on_the_region(): void
    {
        try {
            $this->call($this->make_provider(), 'validate_settings', [['region' => 'GB']]);
            $this->fail('A GB region must not save.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('region', $e->get_errors());
        }

        $this->assertSame([], $this->http_calls);
    }

    // Credential check on save.

    public function test_unchanged_credentials_make_no_call(): void
    {
        $this->assertTrue($this->call($this->make_provider(), 'validate_settings', [$this->settings()]));
        $this->assertSame([], $this->http_calls);
    }

    public function test_valid_new_credentials_save_and_cache_the_limits(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration());

        $this->assertTrue($this->call($this->make_provider([]), 'validate_settings', [$this->settings()]));
        $this->assertCount(1, $this->http_calls);
        $this->assertSame(['currency' => 'AUD', 'minimum' => 100, 'maximum' => 200000], array_values($this->cache)[0]);
        $this->assertSame(DAY_IN_SECONDS, $this->cache_puts[0][2]);
    }

    public function test_rejected_credentials_stop_the_save_on_the_secret_key(): void
    {
        $this->respond('/v2/configuration', 401, $this->error('unauthorized', 401));

        try {
            $this->call($this->make_provider([]), 'validate_settings', [$this->settings()]);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('secret_key', $e->get_errors());
            $this->assertStringContainsString('Sandbox', $e->get_errors()['secret_key'][0]);
        }

        $this->assertSame([], $this->cache_puts);
    }

    public function test_us_account_in_another_currency_stops_the_save(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration('CAD'));

        try {
            $this->call($this->make_provider([]), 'validate_settings', [array_merge($this->settings(), ['region' => 'US'])]);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('region', $e->get_errors());
            $this->assertStringContainsString('CAD', $e->get_errors()['region'][0]);
        }
    }

    public function test_account_currency_that_differs_from_the_region_stops_the_save(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration('AUD'));

        try {
            $this->call($this->make_provider([]), 'validate_settings', [array_merge($this->settings(), ['region' => 'CA'])]);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('region', $e->get_errors());
            $this->assertStringContainsString('AUD', $e->get_errors()['region'][0]);
        }
    }

    public function test_credentials_without_a_region_are_checked_but_no_currency_is_compared(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration('NZD'));
        $settings = $this->settings();
        unset($settings['region']);

        $this->assertTrue($this->call($this->make_provider([]), 'validate_settings', [$settings]));
        $this->assertCount(1, $this->http_calls);
    }

    public function test_unclear_answer_saves_and_logs(): void
    {
        $this->respond('/v2/configuration', 0, null);

        $this->assertTrue($this->call($this->make_provider([]), 'validate_settings', [$this->settings()]));
        $this->assert_logged('warning', 'could not check the credentials');
        $this->assert_no_secret_anywhere();
    }

    public function test_empty_credential_makes_no_call(): void
    {
        $this->assertTrue($this->call($this->make_provider([]), 'validate_settings', [array_merge($this->settings(), ['secret_key' => ''])]));
        $this->assertSame([], $this->http_calls);
    }

    // Amount limits.

    public function test_limits_are_cached_for_a_day(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration());
        $provider = $this->make_provider();

        $this->call($provider, 'amount_limits', []);
        $limits = $this->call($provider, 'amount_limits', []);

        $this->assertCount(1, $this->http_calls);
        $this->assertSame(['currency' => 'AUD', 'minimum' => 100, 'maximum' => 200000], $limits);
        $this->assertSame(DAY_IN_SECONDS, $this->cache_puts[0][2]);
    }

    public function test_a_limits_failure_is_cached_for_five_minutes(): void
    {
        $this->respond('/v2/configuration', 500, null);

        $this->assertSame([], $this->call($this->make_provider(), 'amount_limits', []));
        $this->assertSame(5 * MINUTE_IN_SECONDS, $this->cache_puts[0][2]);
    }

    public function test_configuration_without_a_minimum(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration('AUD', null));

        $this->assertSame(['currency' => 'AUD', 'minimum' => null, 'maximum' => 200000], $this->call($this->make_provider(), 'amount_limits', []));
    }

    /**
     * @dataProvider totals
     */
    public function test_totals_against_the_limits(int $total, bool $accepted): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration('AUD', '1.00', '2000.00'));
        $this->order->invoiced_total = $total;

        try {
            $this->call($this->make_provider(), 'check_amount_limits', [$this->order]);
            $this->assertTrue($accepted);
        } catch (Exception $e) {
            $this->assertFalse($accepted);
            $this->assertStringContainsString('1.00 to 2000.00 AUD', $e->getMessage());
        }
    }

    public function totals(): array
    {
        return [
            'below minimum' => [99, false],
            'at minimum' => [100, true],
            'at maximum' => [200000, true],
            'above maximum' => [200001, false],
        ];
    }

    // Starting a payment.

    public function test_pay_creates_a_checkout_and_redirects_to_afterpay(): void
    {
        $this->respond_checkout();

        $action = $this->make_provider()->pay($this->order);
        $payload = $this->http_calls[1]['body'];
        $stored = $this->order->payment_metadata['gateway'];

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame('https://portal.sandbox.afterpay.com/au/checkout/?token=' . static::TOKEN, $action->value);
        $this->assertSame(['amount' => '250.00', 'currency' => 'AUD'], $payload['amount']);
        $this->assertSame(static::UUID, $payload['merchantReference']);
        $this->assertSame(['email' => 'ada@example.com', 'givenNames' => 'Ada', 'surname' => 'Lovelace', 'phoneNumber' => '+61400000000'], $payload['consumer']);
        $this->assertSame(static::WEBHOOK_URL . '?afterpay_return=confirm&order=uuid-1', $payload['merchant']['redirectConfirmUrl']);
        $this->assertSame(static::WEBHOOK_URL . '?afterpay_return=cancel&order=uuid-1', $payload['merchant']['redirectCancelUrl']);
        $this->assertSame(['amount' => '10.00', 'currency' => 'AUD'], $payload['shippingAmount']);
        $this->assertSame('AU', $payload['billing']['countryCode']);
        $this->assertArrayNotHasKey('shipping', $payload);
        $this->assertSame(static::TOKEN, $stored['token']);
        $this->assertSame('250.00', $stored['amount']);
        $this->assertSame('AUD', $stored['currency']);
        $this->assertSame(static::NOW, $stored['started']);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_return_urls_work_on_plain_permalinks(): void
    {
        $this->webhook_url = 'https://shop.test/?rest_route=/kirki/payment/webhook/afterpay';
        $this->respond_checkout();

        $this->make_provider()->pay($this->order);
        $merchant = $this->http_calls[1]['body']['merchant'];

        $this->assertSame($this->webhook_url . '&afterpay_return=confirm&order=uuid-1', $merchant['redirectConfirmUrl']);
        $this->assertSame($this->webhook_url . '&afterpay_return=cancel&order=uuid-1', $merchant['redirectCancelUrl']);
    }

    /**
     * @dataProvider region_orders
     */
    public function test_pay_sends_each_region_currency(string $region, string $currency): void
    {
        $this->bind_money_dependencies($currency);
        $this->bind_fakes();
        $this->order->currency_code = $currency;
        $this->respond_checkout($currency);

        $this->make_provider(array_merge($this->settings(), ['region' => $region]))->pay($this->order);

        $this->assertSame(['amount' => '250.00', 'currency' => $currency], $this->http_calls[1]['body']['amount']);
    }

    public function region_orders(): array
    {
        return [['AU', 'AUD'], ['NZ', 'NZD'], ['CA', 'CAD'], ['US', 'USD']];
    }

    public function test_builder_adds_shipping_contact_and_items(): void
    {
        $this->order->shipping_first_name = 'Grace';
        $this->order->shipping_last_name = 'Hopper';
        $this->order->shipping_address_line1 = '2 Pitt St';
        $this->order->shipping_address_line2 = 'Level 3';
        $this->order->shipping_city = 'Sydney';
        $this->order->shipping_state = 'NSW';
        $this->order->shipping_postal_code = '2000';
        $this->order->shipping_country = 'AU';
        $this->order->items = [
            (object) ['product_name' => 'Mug', 'quantity' => 2, 'invoiced_price' => 1250, 'sku' => 'MUG-1'],
            (object) ['product_name' => str_repeat('x', 300), 'quantity' => 1, 'invoiced_price' => 22500, 'sku' => ''],
        ];

        $payload = (new AfterpayTransactionBuilder($this->order))->build_checkout('https://c', 'https://x');

        $this->assertSame(['name' => 'Grace Hopper', 'line1' => '2 Pitt St', 'area1' => 'Sydney', 'region' => 'NSW', 'postcode' => '2000', 'countryCode' => 'AU', 'line2' => 'Level 3'], $payload['shipping']);
        $this->assertSame(['name' => 'Mug', 'quantity' => 2, 'price' => ['amount' => '12.50', 'currency' => 'AUD'], 'sku' => 'MUG-1'], $payload['items'][0]);
        $this->assertSame(255, mb_strlen($payload['items'][1]['name']));
        $this->assertArrayNotHasKey('sku', $payload['items'][1]);
    }

    public function test_builder_leaves_out_an_incomplete_address_and_keeps_100_items(): void
    {
        $this->order->billing_postal_code = '';
        $this->order->items = array_fill(0, 120, (object) ['product_name' => 'Pin', 'quantity' => 1, 'invoiced_price' => 100, 'sku' => '']);

        $payload = (new AfterpayTransactionBuilder($this->order))->build_checkout('https://c', 'https://x');

        $this->assertArrayNotHasKey('billing', $payload);
        $this->assertCount(100, $payload['items']);
    }

    public function test_builder_falls_back_to_customer_fields(): void
    {
        $this->order->billing_email = '';
        $this->order->billing_first_name = '';
        $this->order->customer_email = 'c@example.com';
        $this->order->customer_first_name = 'Cy';

        $consumer = (new AfterpayTransactionBuilder($this->order))->build_checkout('https://c', 'https://x')['consumer'];

        $this->assertSame('c@example.com', $consumer['email']);
        $this->assertSame('Cy', $consumer['givenNames']);
    }

    public function test_pay_stops_when_disabled(): void
    {
        $this->assert_pay_fails($this->make_provider(null, false), 'not enabled');
        $this->assertSame([], $this->http_calls);
    }

    public function test_pay_stops_when_a_credential_is_missing(): void
    {
        $this->assert_pay_fails($this->make_provider(array_merge($this->settings(), ['secret_key' => ''])), 'credentials are missing');
        $this->assertSame([], $this->http_calls);
    }

    public function test_pay_stops_for_another_currency(): void
    {
        $this->order->currency_code = 'USD';

        $this->assert_pay_fails($this->make_provider(), 'USD');
        $this->assertSame([], $this->http_calls);
    }

    public function test_pay_stops_for_a_gbp_order_with_no_region(): void
    {
        $settings = $this->settings();
        unset($settings['region']);
        $this->order->currency_code = 'GBP';

        $this->assert_pay_fails($this->make_provider($settings), 'GBP');
        $this->assertSame([], $this->http_calls);
    }

    public function test_pay_stops_outside_the_limits_before_a_checkout(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration('AUD', '1.00', '200.00'));

        $this->assert_pay_fails($this->make_provider(), 'accepts orders from 1.00 to 200.00 AUD');
        $this->assertCount(1, $this->http_calls);
    }

    public function test_pay_asks_afterpay_when_the_limits_are_unknown(): void
    {
        $this->respond('/v2/configuration', 503, null);
        $this->respond('/v2/checkouts', 201, $this->checkout());

        $this->assertSame(PaymentActionType::REDIRECT, $this->make_provider()->pay($this->order)->type);
    }

    /**
     * @dataProvider rejected_checkouts
     */
    public function test_rejected_checkout_is_logged_and_the_order_stays_unpaid(string $code): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration());
        $this->respond('/v2/checkouts', 422, $this->error($code, 422));

        $this->assert_pay_fails($this->make_provider(), $code);
        $this->assert_logged('error', $code);
        $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
        $this->assert_no_secret_anywhere();
    }

    public function rejected_checkouts(): array
    {
        return [['invalid_object'], ['unsupported_payment_type'], ['unsupported_currency']];
    }

    public function test_unknown_checkout_result_stops_the_payment(): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration());
        $this->respond('/v2/checkouts', 0, null);

        $this->assert_pay_fails($this->make_provider(), 'clear result');
    }

    /**
     * @dataProvider bad_checkouts
     */
    public function test_a_bad_checkout_answer_stops_the_payment(array $checkout): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration());
        $this->respond('/v2/checkouts', 201, $checkout);

        $this->assert_pay_fails($this->make_provider(), 'did not return a checkout page');
        $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
    }

    public function bad_checkouts(): array
    {
        return [
            'http URL' => [['token' => self::TOKEN, 'redirectCheckoutUrl' => 'http://portal.afterpay.com/x']],
            'no URL' => [['token' => self::TOKEN]],
            'empty token' => [['token' => '', 'redirectCheckoutUrl' => 'https://portal.afterpay.com/x']],
            'token with markup' => [['token' => '<script>', 'redirectCheckoutUrl' => 'https://portal.afterpay.com/x']],
        ];
    }

    // Return and confirmation.

    public function test_approved_capture_marks_the_order_paid(): void
    {
        $this->respond(static::CAPTURE_PATH, 201, $this->payment());

        $redirect = $this->make_provider()->handle_browser_return('confirm', $this->confirm_query());

        $this->assertSame(static::SUCCESS_URL, $redirect->get_url());
        $this->assertSame(303, $redirect->get_status());
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assertSame(static::AFTERPAY_ORDER_ID, $this->order->payment_transaction_id);
        $this->assertSame(['token' => static::TOKEN, 'merchantReference' => static::UUID], $this->http_calls[0]['body']);
        $this->assertSame([7], $this->locked_orders);
        $this->assertSame(['transaction', 'commit'], $this->db_calls);
    }

    public function test_settlement_merges_safe_fields_into_the_metadata(): void
    {
        $this->respond(static::CAPTURE_PATH, 201, $this->payment());

        $this->make_provider()->handle_browser_return('confirm', $this->confirm_query());
        $stored = $this->order->payment_metadata['gateway'];

        $this->assertSame(static::NOW - 60, $stored['started']);
        $this->assertSame(static::AFTERPAY_ORDER_ID, $stored['id']);
        $this->assertSame('CAPTURED', $stored['paymentState']);
        $this->assertArrayNotHasKey('orderDetails', $stored);
    }

    public function test_status_success_in_the_cancel_url_changes_nothing(): void
    {
        $redirect = $this->make_provider()->handle_browser_return('cancel', $this->confirm_query(['status' => 'SUCCESS']));

        $this->assertSame(static::FAILED_URL, $redirect->get_url());
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_unknown_order_goes_home_without_a_call(): void
    {
        $redirect = $this->make_provider()->handle_browser_return('confirm', $this->confirm_query(['order' => 'other']));

        $this->assertSame(static::HOME_URL, $redirect->get_url());
        $this->assertSame([], $this->http_calls);
    }

    public function test_order_of_another_provider_goes_home(): void
    {
        $this->order->payment_provider = 'stripe';

        $this->assertSame(static::HOME_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame([], $this->http_calls);
    }

    /**
     * @dataProvider bad_tokens
     */
    public function test_a_token_that_the_order_does_not_store_makes_no_call(string $token): void
    {
        $redirect = $this->make_provider()->handle_browser_return('confirm', $this->confirm_query(['orderToken' => $token]));

        $this->assertSame(static::FAILED_URL, $redirect->get_url());
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'does not store');
    }

    public function bad_tokens(): array
    {
        return ['other token' => ['002.other'], 'missing' => [''], 'markup' => ['<b>']];
    }

    public function test_reload_of_a_paid_order_makes_no_call(): void
    {
        $this->prepare_paid_order();

        $this->assertSame(static::SUCCESS_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame([], $this->http_calls);
    }

    public function test_declined_capture_fails_the_order(): void
    {
        $this->respond(static::CAPTURE_PATH, 201, $this->payment(['status' => 'DECLINED', 'paymentState' => 'AUTH_DECLINED']));

        $this->assertSame(static::FAILED_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame(PaymentStatus::FAILED, $this->order->payment_status);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_invalid_token_of_a_captured_payment_marks_it_paid(): void
    {
        $this->respond(static::CAPTURE_PATH, 402, $this->error('invalid_token', 402));
        $this->respond(static::TOKEN_PATH, 200, $this->payment());

        $this->assertSame(static::SUCCESS_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    public function test_invalid_token_without_a_payment_fails_the_order(): void
    {
        $this->respond(static::CAPTURE_PATH, 402, $this->error('invalid_token', 402));
        $this->respond(static::TOKEN_PATH, 404, $this->error('not_found', 404));

        $this->assertSame(static::FAILED_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame(PaymentStatus::FAILED, $this->order->payment_status);
    }

    public function test_not_confirmed_capture_changes_nothing(): void
    {
        $this->respond(static::CAPTURE_PATH, 412, $this->error('invalid_order_transaction_status', 412));

        $this->assertSame(static::FAILED_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame([], $this->order_calls);
    }

    public function test_unclear_capture_resolved_by_the_lookup(): void
    {
        $this->respond(static::CAPTURE_PATH, 0, null);
        $this->respond(static::TOKEN_PATH, 200, $this->payment());

        $this->assertSame(static::SUCCESS_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_unclear_capture_without_a_payment_schedules_a_check(): void
    {
        $this->respond(static::CAPTURE_PATH, 500, null);
        $this->respond(static::TOKEN_PATH, 404, $this->error('not_found', 404));

        $this->assertSame(static::SUCCESS_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame(PaymentStatus::UNPAID, $this->order->payment_status);
        $this->assertSame([[7, static::TOKEN, 0, 300]], $this->scheduled_checks);
        $this->assert_logged('critical', 'no confirmed result');
    }

    public function test_approved_payment_without_an_id_is_unknown(): void
    {
        $this->respond(static::CAPTURE_PATH, 201, $this->payment(['id' => '']));

        $this->assertSame(static::SUCCESS_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertCount(1, $this->scheduled_checks);
    }

    /**
     * @dataProvider mismatches
     */
    public function test_amount_or_currency_mismatch_holds_the_order(array $amount): void
    {
        $this->respond(static::CAPTURE_PATH, 201, $this->payment(['originalAmount' => $amount]));

        $this->assertSame(static::SUCCESS_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assert_logged('critical', 'expected 250.00 AUD');
    }

    public function mismatches(): array
    {
        return [
            'amount' => [['amount' => '249.99', 'currency' => 'AUD']],
            'currency' => [['amount' => '250.00', 'currency' => 'NZD']],
        ];
    }

    public function test_payment_for_another_token_holds_the_order(): void
    {
        $this->respond(static::CAPTURE_PATH, 201, $this->payment(['token' => '002.other']));

        $this->make_provider()->handle_browser_return('confirm', $this->confirm_query());

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(static::TOKEN, $this->order->payment_metadata['gateway']['token']);
    }

    public function test_cancelled_order_is_not_paid(): void
    {
        $this->order->order_status = OrderStatus::UNPAID_CANCELLED;
        $this->respond(static::CAPTURE_PATH, 201, $this->payment());

        $this->assertSame(static::FAILED_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'Refund it in the Afterpay Business Hub');
    }

    public function test_order_settled_by_another_request_is_not_paid_twice(): void
    {
        $this->respond(static::CAPTURE_PATH, 201, $this->payment());
        $this->after_lock = function () {
            $this->prepare_paid_order();
        };

        $this->assertSame(static::SUCCESS_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_second_payment_on_a_settled_order_is_logged(): void
    {
        $this->respond(static::CAPTURE_PATH, 201, $this->payment(['id' => '999']));
        $this->after_lock = function () {
            $this->prepare_paid_order();
        };

        $this->make_provider()->handle_browser_return('confirm', $this->confirm_query());

        $this->assert_logged('critical', 'double payment');
    }

    public function test_a_failed_order_update_rolls_back_and_schedules_a_check(): void
    {
        $this->respond(static::CAPTURE_PATH, 201, $this->payment());
        $this->after_lock = function () {
            throw new Exception('deadlock');
        };

        $this->assertSame(static::SUCCESS_URL, $this->make_provider()->handle_browser_return('confirm', $this->confirm_query())->get_url());
        $this->assertSame(['transaction', 'rollback'], $this->db_calls);
        $this->assertCount(1, $this->scheduled_checks);
    }

    public function test_webhook_post_is_rejected(): void
    {
        $_GET = [];

        $this->assertFalse($this->make_provider()->webhook());
        $this->assertSame([], $this->http_calls);
    }

    // Payment check job.

    public function test_check_of_a_settled_order_makes_no_call(): void
    {
        $this->prepare_paid_order();

        $this->make_provider()->run_payment_check(7, static::TOKEN, 0);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_settles_a_late_approval(): void
    {
        $this->respond(static::TOKEN_PATH, 200, $this->payment());

        $this->make_provider()->run_payment_check(7, static::TOKEN, 0);

        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_fails_a_declined_payment(): void
    {
        $this->respond(static::TOKEN_PATH, 200, $this->payment(['status' => 'DECLINED']));

        $this->make_provider()->run_payment_check(7, static::TOKEN, 1);

        $this->assertSame(PaymentStatus::FAILED, $this->order->payment_status);
    }

    public function test_check_captures_again_inside_the_window(): void
    {
        $this->respond(static::TOKEN_PATH, 404, $this->error('not_found', 404));
        $this->respond(static::CAPTURE_PATH, 201, $this->payment());

        $this->make_provider()->run_payment_check(7, static::TOKEN, 0);

        $this->assertSame('POST', $this->http_calls[1]['method']);
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    public function test_check_stops_after_the_capture_window(): void
    {
        $this->now = static::NOW + 181 * MINUTE_IN_SECONDS;
        $this->respond(static::TOKEN_PATH, 404, $this->error('not_found', 404));

        $this->make_provider()->run_payment_check(7, static::TOKEN, 2);

        $this->assertCount(1, $this->http_calls);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('warning', 'capture window has ended');
    }

    public function test_check_stops_for_a_stale_token(): void
    {
        $this->make_provider()->run_payment_check(7, '002.older', 0);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_unclear_checks_run_at_every_delay_and_the_last_one_logs(): void
    {
        $this->respond(static::TOKEN_PATH, 503, null);
        $provider = $this->make_provider();

        foreach ([0, 1, 2, 3, 4] as $check) {
            $provider->run_payment_check(7, static::TOKEN, $check);
        }

        $this->assertSame([600, 2700, 18000, 64800], array_column($this->scheduled_checks, 3));
        $this->assert_logged('warning', 'scheduled checks have ended');
    }

    public function test_queue_error_only_logs(): void
    {
        $this->dispatch_fails = true;
        $this->respond(static::CAPTURE_PATH, 500, null);
        $this->respond(static::TOKEN_PATH, 500, null);

        $redirect = $this->make_provider()->handle_browser_return('confirm', $this->confirm_query());

        $this->assertSame(static::SUCCESS_URL, $redirect->get_url());
        $this->assert_logged('error', 'could not schedule a check');
    }

    // Refunds.

    public function test_partial_refund_is_sent_and_stays_pending(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(1000);
        $this->respond(static::REFUND_PATH, 201, ['refundId' => 'R1', 'refundedAt' => '2026-12-03T10:00:00Z']);

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));

        $body = $this->http_calls[0]['body'];
        $this->assertSame(['amount' => '10.00', 'currency' => 'AUD'], $body['amount']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $body['requestId']);
        $this->assertSame(static::UUID, $body['merchantReference']);
        $this->assertSame('1007-1', $body['refundMerchantReference']);
        $this->assertSame([['refund_id' => 'R1']], $this->refund_updates);
        $this->assertSame([[7, 1, 0, 60]], $this->scheduled_refund_checks);
    }

    public function test_full_refund_sends_the_order_total(): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUND_PATH, 201, ['refundId' => 'R1']);

        $this->make_provider()->refund($this->order, $this->make_refund(25000));

        $this->assertSame('250.00', $this->http_calls[0]['body']['amount']['amount']);
    }

    /**
     * @dataProvider rejected_refunds
     */
    public function test_rejected_refund_throws_with_the_afterpay_message(string $code, int $status): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUND_PATH, $status, $this->error($code, $status, 'The amount requested exceeded the amount available'));

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(30000));
            $this->fail('An exception was expected.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Afterpay Refund Error: ' . $code, $e->getMessage());
        }

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function rejected_refunds(): array
    {
        return [['invalid_amount', 422], ['precondition_failed', 412], ['invalid_object', 422]];
    }

    public function test_unclear_refund_found_by_request_id_is_accepted(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(1000);
        $request_id = $this->call($this->make_provider(), 'refund_request_id', [$this->order, $refund]);
        $this->respond(static::REFUND_PATH, 0, null);
        $this->respond(static::ACCEPTED_REFUNDS_PATH, 200, $this->payment(['refunds' => [['refundId' => 'R9', 'requestId' => $request_id]]]));

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));
        $this->assertSame([['refund_id' => 'R9']], $this->refund_updates);
    }

    public function test_unclear_refund_without_a_token_is_not_accepted(): void
    {
        $this->prepare_paid_order();
        $this->order->payment_metadata = [];
        $this->respond(static::REFUND_PATH, 0, null);

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(1000));
            $this->fail('An exception was expected.');
        } catch (Exception $e) {
            $this->assertStringContainsString('a repeat does not refund twice', $e->getMessage());
        }

        $this->assertCount(1, $this->http_calls);
        $this->assertSame([], $this->refund_updates);
    }

    /**
     * @dataProvider unclear_refund_statuses
     */
    public function test_unclear_refund_not_found_throws_the_try_again_message(int $status): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUND_PATH, $status, $status === 0 ? null : $this->error('conflict', $status));
        $this->respond(static::ACCEPTED_REFUNDS_PATH, 200, $this->payment());

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(1000));
            $this->fail('An exception was expected.');
        } catch (Exception $e) {
            $this->assertStringContainsString('a repeat does not refund twice', $e->getMessage());
        }

        $this->assertSame([], $this->refund_updates);
    }

    public function unclear_refund_statuses(): array
    {
        return ['timeout' => [0], 'still processing' => [409], 'server error' => [500]];
    }

    public function test_repeat_in_the_same_hour_sends_the_same_request(): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUND_PATH, 201, ['refundId' => 'R1']);
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(1000, 1));
        $provider->refund($this->order, $this->make_refund(1000, 2));
        $this->key_window = '2026120311';
        $provider->refund($this->order, $this->make_refund(1000, 3));

        $this->assertSame($this->http_calls[0]['raw_body'], str_replace('1007-2', '1007-1', $this->http_calls[1]['raw_body']));
        $this->assertNotSame($this->http_calls[0]['body']['requestId'], $this->http_calls[2]['body']['requestId']);
    }

    public function test_second_partial_refund_gets_another_request_id(): void
    {
        $this->prepare_paid_order();
        $this->respond(static::REFUND_PATH, 201, ['refundId' => 'R1']);
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(1000, 1));
        $this->recorded_refunds = [$this->make_refund(1000, 1)];
        $provider->refund($this->order, $this->make_refund(1000, 2));

        $this->assertNotSame($this->http_calls[0]['body']['requestId'], $this->http_calls[1]['body']['requestId']);
    }

    public function test_refund_without_a_transaction_id_makes_no_call(): void
    {
        $this->expectExceptionMessage('no Afterpay payment to refund');

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(1000));
        } finally {
            $this->assertSame([], $this->http_calls);
        }
    }

    // Refund check job.

    public function test_refund_check_completes_a_listed_refund(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond(static::ACCEPTED_REFUNDS_PATH, 200, $this->payment(['refunds' => [['refundId' => 'R1']]]));

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::COMPLETED, $this->refund_updates[0]->status);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_refund_check_without_a_token_reads_the_payment_by_order_id(): void
    {
        $this->prepare_paid_order();
        $this->order->payment_metadata = [];
        $this->seed_pending_refund();
        $this->respond(static::PAYMENT_PATH, 200, $this->payment(['refunds' => [['refundId' => 'R1']]]));

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::COMPLETED, $this->refund_updates[0]->status);
    }

    /**
     * @dataProvider unlisted_refunds
     */
    public function test_refund_check_tries_again_when_the_refund_is_not_listed(int $status, $body): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond(static::ACCEPTED_REFUNDS_PATH, $status, $body);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([[7, 1, 1, 3600]], $this->scheduled_refund_checks);
    }

    public function unlisted_refunds(): array
    {
        return ['not listed' => [200, ['id' => self::AFTERPAY_ORDER_ID, 'refunds' => [['refundId' => 'R0']]]], 'unknown' => [500, null]];
    }

    public function test_refund_check_stops_for_a_missing_or_finished_row(): void
    {
        $this->prepare_paid_order();
        $provider = $this->make_provider();

        $provider->run_refund_check(7, 1, 0);
        $this->seed_pending_refund(RefundStatus::COMPLETED);
        $provider->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_last_refund_check_logs(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond(static::PAYMENT_PATH, 200, $this->payment());

        $this->make_provider()->run_refund_check(7, 1, 3);

        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'is not confirmed');
    }

    // Helpers.

    protected function respond_checkout(string $currency = 'AUD'): void
    {
        $this->respond('/v2/configuration', 200, $this->configuration($currency));
        $this->respond('/v2/checkouts', 201, $this->checkout());
    }

    protected function checkout(): array
    {
        return [
            'token' => static::TOKEN,
            'expires' => '2026-12-03T13:00:00.000Z',
            'redirectCheckoutUrl' => 'https://portal.sandbox.afterpay.com/au/checkout/?token=' . static::TOKEN,
        ];
    }

    protected function confirm_query(array $overrides = []): array
    {
        return array_merge(['order' => static::UUID, 'status' => 'SUCCESS', 'orderToken' => static::TOKEN], $overrides);
    }

    protected function assert_pay_fails($provider, string $text): void
    {
        try {
            $provider->pay($this->order);
            $this->fail('An exception was expected.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Afterpay Payment Error', $e->getMessage());
            $this->assertStringContainsString($text, $e->getMessage());
        }

        $this->assert_logged('error', 'could not start the payment of order 7');
    }
}
