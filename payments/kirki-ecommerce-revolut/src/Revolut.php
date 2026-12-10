<?php

namespace Kirki\Ecommerce\Payments;

use Exception;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Payment\PaymentActionType;
use Kirki\Ecommerce\App\DTO\Payment\PaymentActionDTO;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Facades\Order as OrderManager;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Payment\PaymentProvider;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\Framework\Http\RedirectResponse;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Http\Superglobals;
use Kirki\Ecommerce\Framework\Sanitizer;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;
use Kirki\Ecommerce\Framework\Validation\Validator;
use Throwable;

use function Kirki\Ecommerce\Framework\redirect;
use function Kirki\Ecommerce\Framework\throw_anyway;

defined('ABSPATH') || exit;

/**
 * Revolut payment gateway, using the Merchant API and the Hosted Checkout Page.
 *
 * The browser return, a webhook, and a scheduled check are only hints. An order becomes paid only
 * after the Revolut API reports the attempt's Revolut order as completed, for the order's amount
 * and currency.
 */
class Revolut extends PaymentProvider
{
    /** @var RevolutClient|null */
    protected ?RevolutClient $client = null;

    public function __construct()
    {
        $this->id = 'revolut';
        $this->settings_key = 'revolut';
        $this->title = __('Revolut', 'kirki-ecommerce-revolut');
        $this->description = __('Revolut Payment Gateway', 'kirki-ecommerce-revolut');
        $this->icon = $this->icon_url('revolut');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    /**
     * Get the currencies that Revolut accepts.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        return RevolutConstant::SUPPORTED_CURRENCIES;
    }

    // -------------------------------------------------------------------------
    // Settings and webhook registration
    // -------------------------------------------------------------------------

    /**
     * Save the settings, and register the store webhook with Revolut when the key, the mode or the
     * webhook URL changed.
     *
     * A merchant who created the webhook in Revolut Business enters its signing secret in the
     * Webhook Secret field. Then the store registers nothing.
     *
     * @param array $settings
     * @return bool
     * @throws Exception If Revolut does not register the webhook. Nothing is saved then.
     */
    public function save_settings(array $settings)
    {
        $settings = array_diff_key($settings, array_flip(RevolutConstant::WEBHOOK_SETTING_KEYS));
        $sanitized = $this->sanitize_settings($settings);
        $secret_key = (string) ($sanitized['secret_key'] ?? '');
        $manual_webhook_secret = (string) ($sanitized['webhook_secret'] ?? '');

        if ($secret_key === '' || $manual_webhook_secret !== '') {
            return parent::save_settings($settings);
        }

        $sandbox = (bool) ($sanitized['sandbox'] ?? true);
        $fingerprint = $this->webhook_fingerprint($secret_key, $sandbox);
        $webhook = array_intersect_key($this->settings, array_flip(RevolutConstant::WEBHOOK_SETTING_KEYS));

        if (($webhook['webhook_fingerprint'] ?? '') !== $fingerprint || empty($webhook['webhook_signing_secret'])) {
            $webhook = $this->register_webhook($this->make_client($secret_key, $sandbox), $fingerprint);
        }

        return parent::save_settings(array_merge($settings, $webhook));
    }

    /**
     * Define the admin settings fields.
     *
     * @return void
     */
    protected function init_admin_fields()
    {
        $this->set_admin_fields([
            [
                'name' => 'secret_key',
                'label' => __('Secret Key', 'kirki-ecommerce-revolut'),
                'placeholder' => __('Enter your Revolut Merchant API secret key', 'kirki-ecommerce-revolut'),
                'type' => 'password',
                'required' => true,
                'description' => __('Revolut Business, then APIs, then Merchant API. Create the key without request signing.', 'kirki-ecommerce-revolut'),
            ],
            [
                'name' => 'webhook_secret',
                'label' => __('Webhook Secret', 'kirki-ecommerce-revolut'),
                'placeholder' => __('Leave empty to register the webhook automatically', 'kirki-ecommerce-revolut'),
                'type' => 'password',
                'description' => __('Optional. Leave it empty, and the store registers its webhook with Revolut when you save. To create the webhook yourself, add the webhook URL below in Revolut Business with the ORDER_COMPLETED, ORDER_CANCELLED and ORDER_FAILED events, and paste the signing secret here.', 'kirki-ecommerce-revolut'),
            ],
            [
                'name' => 'sandbox',
                'label' => __('Sandbox Mode', 'kirki-ecommerce-revolut'),
                'type' => 'checkbox',
                'description' => __('Use a secret key from your Revolut Business sandbox account (sandbox-business.revolut.com) while Sandbox Mode is on.', 'kirki-ecommerce-revolut'),
            ],
        ]);
    }

    /**
     * Validate settings.
     *
     * @param array $settings
     * @return bool
     */
    protected function validate_settings(array $settings)
    {
        parent::validate_settings($settings);

        Validator::make($settings, [
            'secret_key' => 'sometimes|string',
            'sandbox' => 'sometimes|boolean',
            'webhook_secret' => 'sometimes|string',
        ])->validate();

        return true;
    }

    /**
     * Sanitize settings. The key and the secret keep every character, because a text sanitizer
     * removes sequences such as "<a" and changes them.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, [
            'secret_key' => Sanitizer::TRIM,
            'sandbox' => Sanitizer::BOOL,
            'webhook_secret' => Sanitizer::TRIM,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the Revolut API client of the saved settings.
     *
     * @return RevolutClient
     * @throws Exception If the secret key is missing.
     */
    protected function get_client(): RevolutClient
    {
        if ($this->client) {
            return $this->client;
        }

        $secret_key = $this->settings['secret_key'] ?? '';

        if (empty($secret_key) || !is_string($secret_key)) {
            throw_anyway(__('The Revolut secret key is missing.', 'kirki-ecommerce-revolut'));
        }

        return $this->client = $this->make_client($secret_key, $this->is_sandbox());
    }

    /**
     * Create a Revolut API client.
     *
     * @param string $secret_key The secret key.
     * @param bool   $sandbox    Whether to call the sandbox host.
     * @return RevolutClient
     */
    protected function make_client(string $secret_key, bool $sandbox): RevolutClient
    {
        return new RevolutClient($secret_key, $sandbox);
    }

    /**
     * Determine whether the gateway calls the sandbox. A missing value means sandbox, so no live
     * call happens before the merchant turns Sandbox Mode off.
     *
     * @return bool
     */
    protected function is_sandbox(): bool
    {
        return (bool) ($this->settings['sandbox'] ?? true);
    }

    /**
     * Get the value that tells whether the registered webhook still fits the settings.
     *
     * @param string $secret_key The secret key.
     * @param bool   $sandbox    Whether Sandbox Mode is on.
     * @return string
     */
    protected function webhook_fingerprint(string $secret_key, bool $sandbox): string
    {
        return hash('sha256', ($sandbox ? 'sandbox' : 'live') . '|' . $secret_key . '|' . $this->webhook_url());
    }

    /**
     * Register the store webhook with Revolut, after removing an older one for the same URL.
     *
     * @param RevolutClient $client      The client of the new key and mode.
     * @param string        $fingerprint The webhook fingerprint of the new settings.
     * @return array<string, string> The webhook settings to store.
     * @throws Exception If Revolut does not register the webhook.
     */
    protected function register_webhook(RevolutClient $client, string $fingerprint): array
    {
        $url = $this->webhook_url();

        try {
            foreach ($client->list_webhooks() as $webhook) {
                if (($webhook['url'] ?? '') === $url && is_scalar($webhook['id'] ?? null)) {
                    $client->delete_webhook((string) $webhook['id']);
                }
            }

            $webhook = $client->create_webhook($url, RevolutConstant::WEBHOOK_EVENTS);
        } catch (Exception $e) {
            Log::error(sprintf('Revolut did not register the webhook: %s', $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Revolut did not register the webhook: %s', 'kirki-ecommerce-revolut'), $e->getMessage()), Exception::class, RevolutConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        $webhook_id = $this->field($webhook, 'id');
        $signing_secret = is_string($webhook['signing_secret'] ?? null) ? $webhook['signing_secret'] : '';

        if ($webhook_id === '' || $signing_secret === '') {
            throw_anyway(__('Revolut did not return the webhook signing secret. Save the settings again.', 'kirki-ecommerce-revolut'));
        }

        return [
            'webhook_id' => $webhook_id,
            'webhook_signing_secret' => $signing_secret,
            'webhook_fingerprint' => $fingerprint,
        ];
    }

    // -------------------------------------------------------------------------
    // Starting a payment
    // -------------------------------------------------------------------------

    /**
     * Create a Revolut order and send the customer to the Revolut checkout page.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Revolut is disabled, the key is missing, or the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Revolut is not enabled.', 'kirki-ecommerce-revolut'));
            }

            if (!$this->supports_currency((string) $order->currency_code)) {
                throw_anyway($this->currency_unavailable_message((string) $order->currency_code));
            }

            $client = $this->get_client();
            $reference = $order->id . '-' . bin2hex(random_bytes(RevolutConstant::RANDOM_REFERENCE_BYTES));
            $payload = (new RevolutTransactionBuilder($order))->build_order($reference, $this->return_url_for($reference));
            $revolut_order = $client->create_order($payload);
            $revolut_order_id = $this->field($revolut_order, 'id');
            $checkout_url = is_string($revolut_order['checkout_url'] ?? null) ? $revolut_order['checkout_url'] : '';

            if ($revolut_order_id === '' || stripos($checkout_url, 'https://') !== 0) {
                throw_anyway(__('Revolut did not return a checkout page.', 'kirki-ecommerce-revolut'));
            }

            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'reference' => $reference,
                'revolut_order_id' => $revolut_order_id,
                'amount' => (int) $order->invoiced_total,
                'currency' => strtoupper((string) $order->currency_code),
                'sandbox' => $this->is_sandbox(),
            ]));
        } catch (Exception $e) {
            Log::error(sprintf('Revolut could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Revolut Payment Error: %s', 'kirki-ecommerce-revolut'), $e->getMessage()), Exception::class, RevolutConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        $this->schedule_payment_check($order->id, $reference, $revolut_order_id, 0);

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::REDIRECT,
            'value' => $checkout_url,
        ]);
    }

    /**
     * Get the URL that Revolut opens after a successful payment. Revolut opens no URL after a
     * decline, because the customer can try again on its page.
     *
     * @param string $reference The attempt reference.
     * @return string
     */
    protected function return_url_for(string $reference): string
    {
        return add_query_arg([
            RevolutConstant::RETURN_ARGUMENT => '1',
            RevolutConstant::REFERENCE_ARGUMENT => $reference,
        ], $this->webhook_url());
    }

    // -------------------------------------------------------------------------
    // Customer return and webhook
    // -------------------------------------------------------------------------

    /**
     * Handle a GET to the webhook URL: the customer returning from Revolut.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        if ((string) $request->text(RevolutConstant::RETURN_ARGUMENT) === '') {
            return null;
        }

        return $this->handle_browser_return($this->field(Superglobals::query(), RevolutConstant::REFERENCE_ARGUMENT));
    }

    /**
     * Confirm the payment of a browser return, and get the redirect that ends it.
     *
     * @param string $reference The attempt reference from the return URL.
     * @return RedirectResponse
     */
    public function handle_browser_return(string $reference): RedirectResponse
    {
        try {
            $order = $this->find_order_for_reference($reference);

            if (!$order) {
                Log::warning('Revolut return has no matching order.');

                return redirect(home_url(), 303);
            }

            $outcome = $this->confirm_attempt($order);

            if ($outcome === RevolutConstant::OUTCOME_UNKNOWN) {
                Log::critical(sprintf('Revolut payment of order %d has no confirmed result. The scheduled checks continue.', $order->id));
            }

            return redirect($this->url_for_outcome($order, $outcome), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Revolut browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Handle a POST to the webhook URL: a Revolut webhook.
     *
     * @return bool True if the webhook was handled or ignored on purpose. False gives a client
     *              error, so Revolut sends it again.
     */
    public function webhook()
    {
        return $this->handle_notification(
            (string) file_get_contents('php://input'),
            (string) Superglobals::server(RevolutConstant::SIGNATURE_HEADER, ''),
            (string) Superglobals::server(RevolutConstant::TIMESTAMP_HEADER, '')
        );
    }

    /**
     * Process a webhook. An order event can change an order only through the Revolut API answer.
     *
     * @param string $raw_body  The raw request body.
     * @param string $signature The Revolut-Signature header.
     * @param string $timestamp The Revolut-Request-Timestamp header.
     * @return bool True if the webhook was handled or ignored on purpose. False when the Revolut
     *              API gave no clear result, so Revolut sends it again.
     */
    public function handle_notification(string $raw_body, string $signature, string $timestamp): bool
    {
        $event = json_decode($raw_body, true);
        $event_type = is_array($event) ? $this->field($event, 'event') : '';

        if ($event_type === '') {
            Log::warning('Revolut webhook has no event.');

            return true;
        }

        if (!in_array($event_type, RevolutConstant::WEBHOOK_EVENTS, true)) {
            return true;
        }

        $this->check_signature($raw_body, $signature, $timestamp);

        // Refund orders, other integrations and older attempts carry no reference of a current attempt.
        $order = $this->find_order_for_reference($this->field($event, 'merchant_order_ext_ref'));

        if (!$order) {
            return true;
        }

        $stored_revolut_order_id = $this->stored_revolut_order_id($order);

        if ($stored_revolut_order_id === '' || !hash_equals($stored_revolut_order_id, $this->field($event, 'order_id'))) {
            Log::warning(sprintf('Revolut webhook names another Revolut order than order %d stores.', $order->id));

            return true;
        }

        return $this->confirm_attempt($order) !== RevolutConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Log a webhook whose signature does not match. The Revolut API answer decides in all cases.
     *
     * @param string $raw_body  The raw request body.
     * @param string $signature The Revolut-Signature header.
     * @param string $timestamp The Revolut-Request-Timestamp header.
     * @return void
     */
    protected function check_signature(string $raw_body, string $signature, string $timestamp): void
    {
        $secret = $this->signing_secret();

        if ($secret === '') {
            return;
        }

        if (!$this->signature_matches($secret, $raw_body, $signature, $timestamp)) {
            Log::warning('Revolut webhook has no valid signature.');
        }
    }

    /**
     * Get the webhook signing secret: the one that the merchant entered for a webhook created in
     * Revolut Business, else the one of the webhook that the store registered.
     *
     * @return string
     */
    protected function signing_secret(): string
    {
        foreach (['webhook_secret', 'webhook_signing_secret'] as $name) {
            $secret = $this->settings[$name] ?? '';

            if (is_string($secret) && $secret !== '') {
                return $secret;
            }
        }

        return '';
    }

    /**
     * Determine whether a webhook signature matches: "v1=" and the HMAC-SHA256 of
     * "v1.<timestamp>.<raw body>". During a secret rotation the header can hold several
     * comma-separated signatures, and one match is enough.
     *
     * @param string $secret    The signing secret.
     * @param string $raw_body  The raw request body.
     * @param string $signature The Revolut-Signature header.
     * @param string $timestamp The Revolut-Request-Timestamp header.
     * @return bool
     */
    protected function signature_matches(string $secret, string $raw_body, string $signature, string $timestamp): bool
    {
        if ($signature === '' || $timestamp === '') {
            return false;
        }

        $version = RevolutConstant::SIGNATURE_VERSION;
        $expected = $version . '=' . hash_hmac(RevolutConstant::SIGNATURE_ALGORITHM, $version . '.' . $timestamp . '.' . $raw_body, $secret);

        foreach (explode(',', $signature) as $candidate) {
            if (hash_equals($expected, trim($candidate))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Find the order of an attempt reference, which must equal the value that the order stores.
     *
     * @param string $reference
     * @return Order|null
     */
    protected function find_order_for_reference(string $reference): ?Order
    {
        if (!preg_match(RevolutConstant::REFERENCE_PATTERN, $reference, $matches)) {
            return null;
        }

        try {
            $order = $this->order_service->find_order_or_fail((int) $matches[1]);
        } catch (Exception $e) {
            return null;
        }

        if ($order->payment_provider !== $this->id()) {
            return null;
        }

        $stored_reference = $this->stored_reference($order);

        return $stored_reference !== '' && hash_equals($stored_reference, $reference) ? $order : null;
    }

    /**
     * Get the page to send the customer to for an outcome.
     *
     * @param Order  $order
     * @param string $outcome One of the RevolutConstant::OUTCOME_* values.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome): string
    {
        return in_array($outcome, RevolutConstant::SUCCESS_PAGE_OUTCOMES, true)
            ? Url::get_checkout_success_url($order->uuid)
            : Url::get_checkout_failed_url($order->uuid);
    }

    // -------------------------------------------------------------------------
    // Confirmation and settlement
    // -------------------------------------------------------------------------

    /**
     * Read the latest attempt's Revolut order from the API, and confirm it.
     *
     * @param Order $order
     * @return string One of the RevolutConstant::OUTCOME_* values.
     */
    protected function confirm_attempt(Order $order): string
    {
        $revolut_order_id = $this->stored_revolut_order_id($order);

        if ($revolut_order_id === '') {
            return RevolutConstant::OUTCOME_NOT_CONFIRMED;
        }

        try {
            $revolut_order = $this->get_client()->get_order($revolut_order_id);
        } catch (RevolutUnknownResultException $e) {
            return RevolutConstant::OUTCOME_UNKNOWN;
        } catch (Exception $e) {
            Log::warning(sprintf('Revolut order %s of order %d cannot be read: %s', $revolut_order_id, $order->id, $e->getMessage()));

            return RevolutConstant::OUTCOME_NOT_CONFIRMED;
        }

        return $this->confirm($order, $revolut_order);
    }

    /**
     * Confirm a Revolut order that the API returned, and settle or fail the store order.
     *
     * @param Order                $order
     * @param array<string, mixed> $revolut_order The Revolut order from the API.
     * @return string One of the RevolutConstant::OUTCOME_* values.
     */
    protected function confirm(Order $order, array $revolut_order): string
    {
        if (!$this->is_attempt_order($order, $revolut_order)) {
            Log::warning(sprintf('Revolut order %s is not the payment order of the latest attempt of order %d.', $this->field($revolut_order, 'id'), $order->id));

            return RevolutConstant::OUTCOME_NOT_CONFIRMED;
        }

        $state = $this->field($revolut_order, 'state');

        if ($state === RevolutConstant::STATE_COMPLETED) {
            try {
                return $this->apply_settlement($order->id, $revolut_order);
            } catch (Throwable $e) {
                Log::critical(sprintf('Revolut order %s is completed, but order %d did not update: %s', $this->field($revolut_order, 'id'), $order->id, $e->getMessage()));

                return RevolutConstant::OUTCOME_UNKNOWN;
            }
        }

        if (in_array($state, RevolutConstant::OPEN_STATES, true)) {
            return RevolutConstant::OUTCOME_PENDING;
        }

        // An expired or cancelled Revolut order is final: its checkout page takes no more payments.
        if (in_array($state, RevolutConstant::FAILED_STATES, true)) {
            return $this->fail_order($order);
        }

        Log::warning(sprintf('Revolut order %s of order %d has the state %s. The order does not change.', $this->field($revolut_order, 'id'), $order->id, $state));

        return RevolutConstant::OUTCOME_NOT_CONFIRMED;
    }

    /**
     * Determine whether a Revolut order is the payment order that the latest attempt created.
     *
     * @param Order                $order
     * @param array<string, mixed> $revolut_order
     * @return bool
     */
    protected function is_attempt_order(Order $order, array $revolut_order): bool
    {
        $stored_revolut_order_id = $this->stored_revolut_order_id($order);

        if ($stored_revolut_order_id === '' || !hash_equals($stored_revolut_order_id, $this->field($revolut_order, 'id'))) {
            return false;
        }

        if ($this->field($revolut_order, 'type') !== RevolutConstant::ORDER_TYPE_PAYMENT) {
            return false;
        }

        $merchant_order_data = is_array($revolut_order['merchant_order_data'] ?? null) ? $revolut_order['merchant_order_data'] : [];
        $reference = $this->field($merchant_order_data, 'reference');

        return $reference === '' || hash_equals($this->stored_reference($order), $reference);
    }

    /**
     * Apply a completed Revolut order to the store order under a row lock.
     *
     * The return, a webhook, and a check can run at the same time, so the state is read again
     * after the lock. The caller makes every Revolut call before this method.
     *
     * @param int                  $order_id
     * @param array<string, mixed> $revolut_order The completed Revolut order.
     * @return string One of the RevolutConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, array $revolut_order): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $outcome = $this->apply_settlement_to_locked_order($order, $revolut_order);

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();

            throw $e;
        }

        return $outcome;
    }

    /**
     * Decide and apply the settlement for an order that this request has locked.
     *
     * @param Order                $order
     * @param array<string, mixed> $revolut_order The completed Revolut order.
     * @return string One of the RevolutConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, array $revolut_order): string
    {
        $revolut_order_id = $this->field($revolut_order, 'id');

        if ($this->is_settled($order)) {
            if ((string) $order->payment_transaction_id !== $revolut_order_id) {
                Log::critical(sprintf('Revolut order %s is also completed for the settled order %d. Check for a double payment in Revolut Business.', $revolut_order_id, $order->id));
            }

            return RevolutConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('Revolut order %s is completed, but order %d is cancelled. Refund it in Revolut Business.', $revolut_order_id, $order->id));

            return RevolutConstant::OUTCOME_ORDER_CANCELLED;
        }

        $payment = $this->paid_payment($revolut_order);

        $this->store_gateway_data($order, $this->settlement_metadata($revolut_order, $payment));

        if (!$this->amount_matches_order($order, $revolut_order)) {
            $this->hold_order($order);
            Log::critical(sprintf(
                'Revolut order %s does not match order %d: expected %d %s, received %s %s (minor units). The order is on hold. Check it in Revolut Business.',
                $revolut_order_id,
                $order->id,
                (int) $order->invoiced_total,
                strtoupper((string) $order->currency_code),
                $this->field($revolut_order, 'amount'),
                $this->field($revolut_order, 'currency')
            ));

            return RevolutConstant::OUTCOME_HELD_CAPTURED;
        }

        OrderManager::set_transaction_id($order->id, $revolut_order_id);
        OrderManager::mark_payment_as_paid($order->id);

        $fee = $this->payment_fee($payment, strtoupper((string) $order->currency_code));

        if ($fee > 0) {
            OrderManager::set_payment_provider_fee($order->id, $fee);
        }

        return RevolutConstant::OUTCOME_PAID;
    }

    /**
     * Get the payment that paid a Revolut order: the last one that is completed or captured.
     *
     * @param array<string, mixed> $revolut_order
     * @return array<string, mixed> The payment, or an empty array when the order lists none.
     */
    protected function paid_payment(array $revolut_order): array
    {
        $payments = is_array($revolut_order['payments'] ?? null) ? $revolut_order['payments'] : [];
        $paid_payment = [];

        foreach ($payments as $payment) {
            if (is_array($payment) && in_array($this->field($payment, 'state'), RevolutConstant::PAYMENT_PAID_STATES, true)) {
                $paid_payment = $payment;
            }
        }

        return $paid_payment;
    }

    /**
     * Get the safe payment details to store on the order. No payer data and no card number.
     *
     * @param array<string, mixed> $revolut_order The completed Revolut order.
     * @param array<string, mixed> $payment       The payment that paid it.
     * @return array<string, string>
     */
    protected function settlement_metadata(array $revolut_order, array $payment): array
    {
        $payment_method = is_array($payment['payment_method'] ?? null) ? $payment['payment_method'] : [];

        return [
            'state' => $this->field($revolut_order, 'state'),
            'paid_amount' => $this->field($revolut_order, 'amount'),
            'paid_currency' => $this->field($revolut_order, 'currency'),
            'payment_id' => $this->field($payment, 'id'),
            'payment_state' => $this->field($payment, 'state'),
            'payment_method' => $this->field($payment_method, 'type'),
            'risk_level' => $this->field($payment, 'risk_level'),
        ];
    }

    /**
     * Determine whether a Revolut order has the store order's exact total and currency.
     *
     * @param Order                $order
     * @param array<string, mixed> $revolut_order
     * @return bool
     */
    protected function amount_matches_order(Order $order, array $revolut_order): bool
    {
        $amount = $revolut_order['amount'] ?? null;
        $currency = $revolut_order['currency'] ?? null;

        return is_int($amount)
            && $amount === (int) $order->invoiced_total
            && is_string($currency)
            && strtoupper($currency) === strtoupper((string) $order->currency_code);
    }

    /**
     * Get the sum of the payment fees in the order currency, in minor units. A fee in another
     * currency cannot be stored as the order fee, so it is left out.
     *
     * @param array<string, mixed> $payment  The payment that paid the order.
     * @param string               $currency The order currency.
     * @return int
     */
    protected function payment_fee(array $payment, string $currency): int
    {
        $fee = 0;

        foreach (is_array($payment['fees'] ?? null) ? $payment['fees'] : [] as $payment_fee) {
            if (is_array($payment_fee) && is_int($payment_fee['amount'] ?? null) && strtoupper($this->field($payment_fee, 'currency')) === $currency) {
                $fee += $payment_fee['amount'];
            }
        }

        return $fee;
    }

    /**
     * Put an order on hold, unless it is on hold already. A repeat would log a second activity.
     *
     * @param Order $order
     * @return void
     */
    protected function hold_order(Order $order): void
    {
        if (!in_array($order->order_status, [OrderStatus::ON_HOLD_UNPAID, OrderStatus::FAILED_ON_HOLD, OrderStatus::ON_HOLD_PAID], true)) {
            OrderManager::mark_as_on_hold($order->id);
        }
    }

    /**
     * Mark the order payment as failed under the lock, unless another request settled it first.
     *
     * @param Order $order
     * @return string One of the RevolutConstant::OUTCOME_* values.
     */
    protected function fail_order(Order $order): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order->id);
            $is_settled = $this->is_settled($this->order_service->find_order_or_fail($order->id));

            if (!$is_settled) {
                OrderManager::mark_payment_as_failed($order->id);
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            Log::critical(sprintf('Revolut could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return RevolutConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? RevolutConstant::OUTCOME_ALREADY_PAID : RevolutConstant::OUTCOME_FAILED;
    }

    /**
     * Determine whether an order has a confirmed payment, including a refund of it.
     *
     * @param Order $order
     * @return bool
     */
    protected function is_settled(Order $order): bool
    {
        return in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::REFUNDING, PaymentStatus::REFUNDED], true);
    }

    // -------------------------------------------------------------------------
    // Scheduled payment checks
    // -------------------------------------------------------------------------

    /**
     * Run one scheduled payment check, and schedule the next one if the payment is still open.
     *
     * @param int    $order_id
     * @param string $reference        The attempt reference.
     * @param string $revolut_order_id The Revolut order ID of the attempt.
     * @param int    $check            The number of this check, from zero.
     * @return void
     */
    public function run_payment_check(int $order_id, string $reference, string $revolut_order_id, int $check): void
    {
        if (!$this->check_payment($order_id, $reference, $revolut_order_id)) {
            return;
        }

        $next_check = $check + 1;

        if ($next_check >= count(RevolutConstant::PAYMENT_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Revolut order %s of order %d has no final state. The scheduled checks have ended.', $revolut_order_id, $order_id));

            return;
        }

        $this->schedule_payment_check($order_id, $reference, $revolut_order_id, $next_check);
    }

    /**
     * Check one attempt with the Revolut API.
     *
     * @param int    $order_id
     * @param string $reference        The attempt reference.
     * @param string $revolut_order_id The Revolut order ID of the attempt.
     * @return bool True if the payment is still open.
     */
    protected function check_payment(int $order_id, string $reference, string $revolut_order_id): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Revolut scheduled check found no order %d.', $order_id));

            return false;
        }

        if ($this->is_settled($order)) {
            return false;
        }

        if (!hash_equals($this->stored_reference($order), $reference)) {
            $this->report_older_attempt($order_id, $revolut_order_id);

            return false;
        }

        return !in_array($this->confirm_attempt($order), RevolutConstant::FINAL_OUTCOMES, true);
    }

    /**
     * Log a completed Revolut order of an older attempt, which the order no longer stores.
     *
     * @param int    $order_id
     * @param string $revolut_order_id The Revolut order ID of the older attempt.
     * @return void
     */
    protected function report_older_attempt(int $order_id, string $revolut_order_id): void
    {
        try {
            $revolut_order = $this->get_client()->get_order($revolut_order_id);
        } catch (Exception $e) {
            return;
        }

        if ($this->field($revolut_order, 'state') === RevolutConstant::STATE_COMPLETED) {
            Log::critical(sprintf('Revolut order %s of an older attempt of order %d is completed. Refund it in Revolut Business.', $revolut_order_id, $order_id));
        }
    }

    /**
     * Schedule a payment check. A queue error must not stop the payment, so it only writes a log entry.
     *
     * @param int    $order_id
     * @param string $reference        The attempt reference.
     * @param string $revolut_order_id The Revolut order ID of the attempt.
     * @param int    $check            The number of the check, from zero.
     * @return void
     */
    protected function schedule_payment_check(int $order_id, string $reference, string $revolut_order_id, int $check): void
    {
        try {
            $this->dispatch_payment_check($order_id, $reference, $revolut_order_id, $check, RevolutConstant::PAYMENT_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Revolut could not schedule a check for order %d: %s', $order_id, $e->getMessage()));
        }
    }

    /**
     * Put a payment check on the queue.
     *
     * @param int    $order_id
     * @param string $reference        The attempt reference.
     * @param string $revolut_order_id The Revolut order ID of the attempt.
     * @param int    $check            The number of the check, from zero.
     * @param int    $delay            Seconds to wait.
     * @return void
     */
    protected function dispatch_payment_check(int $order_id, string $reference, string $revolut_order_id, int $check, int $delay): void
    {
        RevolutPaymentCheckJob::dispatch($order_id, $reference, $revolut_order_id, $check)->delay($delay);
    }

    // -------------------------------------------------------------------------
    // Refunds
    // -------------------------------------------------------------------------

    /**
     * Send a refund to Revolut. An accepted refund stays pending until a check completes it,
     * because Revolut can take up to 2 days to finish a refund.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when Revolut accepted the refund.
     * @throws Exception If Revolut did not accept the refund. CreateRefundAction ignores the return value, so only an exception stops the local refund.
     */
    public function refund(Order $order, Refund $refund)
    {
        $revolut_order_id = (string) $order->payment_transaction_id;

        if (!preg_match(RevolutConstant::UUID_PATTERN, $revolut_order_id)) {
            throw_anyway(__('This order has no Revolut payment to refund.', 'kirki-ecommerce-revolut'));
        }

        $reference = $this->refund_reference($order, $refund);

        try {
            $refund_order = $this->get_client()->create_refund($revolut_order_id, $this->refund_payload($order, $refund, $reference), $reference);
        } catch (RevolutUnknownResultException $e) {
            throw_anyway($this->unknown_refund_message(), Exception::class, RevolutConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (Exception $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Revolut Refund Error: %s', 'kirki-ecommerce-revolut'), $e->getMessage()), Exception::class, RevolutConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        if ($this->is_declined_refund($refund_order)) {
            /* translators: %s: Revolut decline reason. */
            throw_anyway(sprintf(__('Revolut declined the refund: %s', 'kirki-ecommerce-revolut'), $this->decline_reason($refund_order)));
        }

        $refund_order_id = $this->field($refund_order, 'id');

        if (!preg_match(RevolutConstant::UUID_PATTERN, $refund_order_id)) {
            throw_anyway($this->unknown_refund_message());
        }

        $refund->update(['refund_id' => $refund_order_id]);
        $this->schedule_refund_check($order->id, (int) $refund->id, 0);

        return true;
    }

    /**
     * Run one scheduled refund check, and schedule the next one if the refund has no final state.
     *
     * @param int $order_id
     * @param int $refund_id The ID of the refund row.
     * @param int $check     The number of this check, from zero.
     * @return void
     */
    public function run_refund_check(int $order_id, int $refund_id, int $check): void
    {
        if (!$this->check_refund($order_id, $refund_id)) {
            return;
        }

        $next_check = $check + 1;

        if ($next_check >= count(RevolutConstant::REFUND_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Revolut refund %d of order %d has no final state. Check it in Revolut Business.', $refund_id, $order_id));

            return;
        }

        $this->schedule_refund_check($order_id, $refund_id, $next_check);
    }

    /**
     * Build the refund request body.
     *
     * @param Order  $order
     * @param Refund $refund
     * @param string $reference The refund reference.
     * @return array<string, mixed>
     */
    protected function refund_payload(Order $order, Refund $refund, string $reference): array
    {
        return [
            'amount' => (int) $refund->invoiced_amount,
            'currency' => strtoupper((string) $order->currency_code),
            /* translators: %s: order number. */
            'description' => sprintf(__('Refund for order #%s', 'kirki-ecommerce-revolut'), (string) $order->order_number),
            'merchant_order_data' => ['reference' => $reference],
        ];
    }

    /**
     * Get the refund reference, which is also the idempotency key.
     *
     * It is the same when an admin repeats a refund in the same hour after a refund with no clear
     * result, because a thrown exception removes the refund row. Revolut then does not refund
     * twice. A refused refund can be tried again in the next hour, or at once with another amount.
     * Its shape differs from an attempt reference, so a refund-order webhook matches no order.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string
     */
    protected function refund_reference(Order $order, Refund $refund): string
    {
        $seed = sprintf('%d|%d|%d|%s', $order->id, $this->earlier_refund_count($order, $refund), (int) $refund->invoiced_amount, $this->refund_key_window());

        return $order->id . RevolutConstant::REFUND_REFERENCE_INFIX . substr(hash('sha256', $seed), 0, RevolutConstant::REFUND_HASH_LENGTH);
    }

    /**
     * Get the time window of the refund reference: the current hour in UTC.
     *
     * @return string
     */
    protected function refund_key_window(): string
    {
        return gmdate('YmdH');
    }

    /**
     * Get the number of the order's refunds other than this one.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return int
     */
    protected function earlier_refund_count(Order $order, Refund $refund): int
    {
        $count = 0;

        foreach ($order->refunds()->get() as $earlier) {
            if ((int) $earlier->id !== (int) $refund->id) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Determine whether Revolut declined a refund order. A declined Revolut Pay refund comes back
     * as a refund order whose payment is declined, while the order itself can still be processing.
     *
     * @param array<string, mixed> $refund_order
     * @return bool
     */
    protected function is_declined_refund(array $refund_order): bool
    {
        return in_array($this->field($refund_order, 'state'), RevolutConstant::FAILED_STATES, true)
            || $this->declined_payment($refund_order) !== [];
    }

    /**
     * Get the first declined payment of a refund order.
     *
     * @param array<string, mixed> $refund_order
     * @return array<string, mixed> The payment, or an empty array when none is declined.
     */
    protected function declined_payment(array $refund_order): array
    {
        foreach (is_array($refund_order['payments'] ?? null) ? $refund_order['payments'] : [] as $payment) {
            if (is_array($payment) && in_array($this->field($payment, 'state'), RevolutConstant::PAYMENT_DECLINED_STATES, true)) {
                return $payment;
            }
        }

        return [];
    }

    /**
     * Get the reason that Revolut gives for a declined refund, or the refund order state.
     *
     * @param array<string, mixed> $refund_order
     * @return string
     */
    protected function decline_reason(array $refund_order): string
    {
        $reason = $this->field($this->declined_payment($refund_order), 'decline_reason');

        return $reason !== '' ? $reason : $this->field($refund_order, 'state');
    }

    /**
     * Check one refund, and update it if Revolut reports a final state.
     *
     * @param int $order_id
     * @param int $refund_id The ID of the refund row.
     * @return bool True if the refund still has no final state.
     */
    protected function check_refund(int $order_id, int $refund_id): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            return false;
        }

        $refund = OrderManager::get_refund($order, $refund_id);

        if (!$refund || $refund->status !== RefundStatus::PENDING || empty($refund->refund_id)) {
            return false;
        }

        try {
            $refund_order = $this->get_client()->get_order((string) $refund->refund_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Revolut refund check for refund %d has no result: %s', $refund_id, $e->getMessage()));

            return true;
        }

        return !$this->apply_refund_state($order, $refund, $refund_order);
    }

    /**
     * Complete or cancel a pending refund from the state that Revolut reports.
     *
     * @param Order                $order
     * @param Refund               $refund
     * @param array<string, mixed> $refund_order The Revolut refund order.
     * @return bool True if the refund now has a final state.
     */
    protected function apply_refund_state(Order $order, Refund $refund, array $refund_order): bool
    {
        if ($this->field($refund_order, 'state') === RevolutConstant::STATE_COMPLETED) {
            $this->update_refund_status($refund, RefundStatus::COMPLETED);

            return true;
        }

        if ($this->is_declined_refund($refund_order)) {
            $this->update_refund_status($refund, RefundStatus::CANCELLED);
            Log::warning(sprintf('Revolut declined refund %d of order %d: %s. Check it in Revolut Business.', (int) $refund->id, $order->id, $this->decline_reason($refund_order)));

            return true;
        }

        return false;
    }

    /**
     * Update a refund row through the core refund path.
     *
     * @param Refund $refund
     * @param string $status One of the RefundStatus values.
     * @return void
     */
    protected function update_refund_status(Refund $refund, string $status): void
    {
        OrderManager::update_refund(UpdateRefundPayloadDTO::from_array(array_merge($refund->to_array(), [
            'invoiced_amount' => $refund->invoiced_amount,
            'status' => $status,
        ])));
    }

    /**
     * Get the message for a refund with no clear result.
     *
     * @return string
     */
    protected function unknown_refund_message(): string
    {
        return __('Revolut did not confirm the refund. Try again in the same hour: a repeat does not refund twice. After that, check Revolut Business first.', 'kirki-ecommerce-revolut');
    }

    /**
     * Schedule a refund check. A queue error must not stop the refund, so it only writes a log entry.
     *
     * @param int $order_id
     * @param int $refund_id The ID of the refund row.
     * @param int $check     The number of the check, from zero.
     * @return void
     */
    protected function schedule_refund_check(int $order_id, int $refund_id, int $check): void
    {
        try {
            $this->dispatch_refund_check($order_id, $refund_id, $check, RevolutConstant::REFUND_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Revolut could not schedule a check for refund %d: %s', $refund_id, $e->getMessage()));
        }
    }

    /**
     * Put a refund check on the queue.
     *
     * @param int $order_id
     * @param int $refund_id The ID of the refund row.
     * @param int $check     The number of the check, from zero.
     * @param int $delay     Seconds to wait.
     * @return void
     */
    protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void
    {
        RevolutRefundCheckJob::dispatch($order_id, $refund_id, $check)->delay($delay);
    }

    // -------------------------------------------------------------------------
    // Stored data
    // -------------------------------------------------------------------------

    /**
     * Read one sanitized text value from raw data.
     *
     * @param array<string, mixed> $data The raw values.
     * @param string               $name The field name.
     * @return string
     */
    protected function field(array $data, string $name): string
    {
        $value = $data[$name] ?? '';

        return is_scalar($value) ? (string) Sanitizer::apply_rule((string) $value, Sanitizer::TEXT) : '';
    }

    /**
     * Merge fields into the gateway data on the order, because set_payment_metadata replaces the key.
     *
     * @param Order                $order
     * @param array<string, mixed> $fields
     * @return void
     */
    protected function store_gateway_data(Order $order, array $fields): void
    {
        OrderManager::set_payment_metadata($order->id, wp_json_encode(array_merge($this->stored_gateway_data($order), $fields)));
    }

    /**
     * Get the gateway data that the order stores.
     *
     * @param Order $order
     * @return array<string, mixed>
     */
    protected function stored_gateway_data(Order $order): array
    {
        $metadata = is_array($order->payment_metadata) ? $order->payment_metadata : [];

        return is_array($metadata['gateway'] ?? null) ? $metadata['gateway'] : [];
    }

    /**
     * Get the attempt reference that the order stores.
     *
     * @param Order $order
     * @return string
     */
    protected function stored_reference(Order $order): string
    {
        return (string) ($this->stored_gateway_data($order)['reference'] ?? '');
    }

    /**
     * Get the Revolut order ID of the latest attempt that the order stores.
     *
     * @param Order $order
     * @return string
     */
    protected function stored_revolut_order_id(Order $order): string
    {
        return (string) ($this->stored_gateway_data($order)['revolut_order_id'] ?? '');
    }
}
