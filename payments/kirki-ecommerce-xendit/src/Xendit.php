<?php

namespace Kirki\Ecommerce\Payments;

use Exception;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Payment\PaymentActionType;
use Kirki\Ecommerce\App\DTO\Payment\PaymentActionDTO;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Facades\Money;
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
 * Xendit payment gateway, using the Payment Sessions API and the hosted payment page.
 *
 * The browser return and a webhook are only hints. An order becomes paid only after the Xendit
 * API reports the attempt's payment session as completed, for the order's amount and currency.
 */
class Xendit extends PaymentProvider
{
    /** @var XenditClient|null */
    protected ?XenditClient $client = null;

    public function __construct()
    {
        $this->id = 'xendit';
        $this->settings_key = 'xendit';
        $this->title = __('Xendit', 'kirki-ecommerce-xendit');
        $this->description = __('Xendit Payment Gateway', 'kirki-ecommerce-xendit');
        $this->icon = $this->icon_url('xendit');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    // -------------------------------------------------------------------------
    // Settings
    // -------------------------------------------------------------------------

    /**
     * Get the currency of the account country. Xendit accepts one currency per account country.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        $country = $this->country();

        return $country === '' ? [] : [XenditConstant::COUNTRY_CURRENCIES[$country]];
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
                'label' => __('Secret Key', 'kirki-ecommerce-xendit'),
                'placeholder' => __('Enter your Xendit secret API key', 'kirki-ecommerce-xendit'),
                'type' => 'password',
                'required' => true,
                'description' => __('Xendit Dashboard, then Settings, then API keys. A test-mode key tests, and a live key takes real payments. In Settings, then Webhooks, add the webhook URL below for the Payment Session and the Refund events.', 'kirki-ecommerce-xendit'),
            ],
            [
                'name' => 'country',
                'label' => __('Account Country', 'kirki-ecommerce-xendit'),
                'type' => 'select',
                'required' => true,
                'placeholder' => __('Select the country of your Xendit account', 'kirki-ecommerce-xendit'),
                'options' => [
                    ['label' => __('Indonesia (IDR)', 'kirki-ecommerce-xendit'), 'value' => 'ID'],
                    ['label' => __('Philippines (PHP)', 'kirki-ecommerce-xendit'), 'value' => 'PH'],
                    ['label' => __('Vietnam (VND)', 'kirki-ecommerce-xendit'), 'value' => 'VN'],
                    ['label' => __('Thailand (THB)', 'kirki-ecommerce-xendit'), 'value' => 'TH'],
                    ['label' => __('Singapore (SGD)', 'kirki-ecommerce-xendit'), 'value' => 'SG'],
                    ['label' => __('Malaysia (MYR)', 'kirki-ecommerce-xendit'), 'value' => 'MY'],
                ],
                'description' => __('Xendit accepts only the currency of your account country.', 'kirki-ecommerce-xendit'),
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
            'country' => 'sometimes|string|in:' . implode(',', array_keys(XenditConstant::COUNTRY_CURRENCIES)),
        ])->validate();

        return true;
    }

    /**
     * Sanitize settings. The key keeps every character, because a text sanitizer removes sequences
     * such as "<a" and changes them.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, [
            'secret_key' => Sanitizer::TRIM,
            'country' => Sanitizer::TEXT,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the Xendit API client of the saved settings.
     *
     * @return XenditClient
     * @throws Exception If the secret key is missing.
     */
    protected function get_client(): XenditClient
    {
        if ($this->client) {
            return $this->client;
        }

        $secret_key = $this->settings['secret_key'] ?? '';

        if (empty($secret_key) || !is_string($secret_key)) {
            throw_anyway(__('The Xendit secret key is missing.', 'kirki-ecommerce-xendit'));
        }

        return $this->client = $this->make_client($secret_key);
    }

    /**
     * Create a Xendit API client.
     *
     * @param string $secret_key The secret key.
     * @return XenditClient
     */
    protected function make_client(string $secret_key): XenditClient
    {
        return new XenditClient($secret_key);
    }

    /**
     * Get the saved account country code, or an empty string when none is saved.
     *
     * @return string
     */
    protected function country(): string
    {
        $country = (string) ($this->settings['country'] ?? '');

        return isset(XenditConstant::COUNTRY_CURRENCIES[$country]) ? $country : '';
    }

    /**
     * Get the current Unix time.
     *
     * @return int
     */
    protected function now(): int
    {
        return time();
    }

    // -------------------------------------------------------------------------
    // Starting a payment
    // -------------------------------------------------------------------------

    /**
     * Create a Xendit payment session and send the customer to the Xendit payment page.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Xendit is disabled, a setting is missing, or the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Xendit is not enabled.', 'kirki-ecommerce-xendit'));
            }

            if ($this->country() === '') {
                throw_anyway(__('Select the country of your Xendit account in the settings.', 'kirki-ecommerce-xendit'));
            }

            if (!$this->supports_currency((string) $order->currency_code)) {
                throw_anyway($this->currency_unavailable_message((string) $order->currency_code));
            }

            $client = $this->get_client();
            $reference = $order->id . '-' . bin2hex(random_bytes(XenditConstant::RANDOM_REFERENCE_BYTES));
            $expires_at = gmdate('Y-m-d\TH:i:s\Z', $this->now() + XenditConstant::EXPIRES_AFTER_SECONDS);
            $payload = (new XenditTransactionBuilder($order))->build_session($reference, $this->return_urls($reference), $this->country(), $expires_at);
            $session = $client->create_session($payload);
            $session_id = $this->field($session, 'payment_session_id');
            $page_url = is_string($session['payment_link_url'] ?? null) ? $session['payment_link_url'] : '';

            if ($session_id === '' || stripos($page_url, 'https://') !== 0) {
                throw_anyway(__('Xendit did not return a payment page.', 'kirki-ecommerce-xendit'));
            }

            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'reference' => $reference,
                'session_id' => $session_id,
                'amount' => (int) $order->invoiced_total,
                'currency' => strtoupper((string) $order->currency_code),
            ]));
        } catch (Exception $e) {
            Log::error(sprintf('Xendit could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Xendit Payment Error: %s', 'kirki-ecommerce-xendit'), $e->getMessage()), Exception::class, XenditConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::REDIRECT,
            'value' => $page_url,
        ]);
    }

    /**
     * Get the URLs that Xendit opens after the payment page ends: one for a finished session, one
     * for a customer who stops. Both carry the attempt reference.
     *
     * @param string $reference The attempt reference.
     * @return array<string, string>
     */
    protected function return_urls(string $reference): array
    {
        $url = fn(string $kind) => add_query_arg([
            XenditConstant::RETURN_ARGUMENT => $kind,
            XenditConstant::REFERENCE_ARGUMENT => $reference,
        ], $this->webhook_url());

        return [
            'success' => $url(XenditConstant::RETURN_SUCCESS),
            'cancel' => $url(XenditConstant::RETURN_CANCEL),
        ];
    }

    // -------------------------------------------------------------------------
    // Customer return and webhook
    // -------------------------------------------------------------------------

    /**
     * Handle a GET to the webhook URL: the customer returning from Xendit.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        $kind = (string) $request->text(XenditConstant::RETURN_ARGUMENT);

        if (!in_array($kind, [XenditConstant::RETURN_SUCCESS, XenditConstant::RETURN_CANCEL], true)) {
            return null;
        }

        return $this->handle_browser_return($this->field(Superglobals::query(), XenditConstant::REFERENCE_ARGUMENT), $kind);
    }

    /**
     * Confirm the payment of a browser return, and get the redirect that ends it.
     *
     * @param string $reference The attempt reference from the return URL.
     * @param string $kind      XenditConstant::RETURN_SUCCESS or RETURN_CANCEL.
     * @return RedirectResponse
     */
    public function handle_browser_return(string $reference, string $kind = XenditConstant::RETURN_SUCCESS): RedirectResponse
    {
        try {
            $order = $this->find_order_for_reference($reference);

            if (!$order) {
                Log::warning('Xendit return has no matching order.');

                return redirect(home_url(), 303);
            }

            $outcome = $this->confirm_attempt($order);

            if ($outcome === XenditConstant::OUTCOME_UNKNOWN) {
                Log::critical(sprintf('Xendit payment of order %d has no confirmed result. The webhook will settle it.', $order->id));
            }

            return redirect($this->url_for_outcome($order, $outcome, $kind), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Xendit browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Handle a POST to the webhook URL: a Xendit webhook.
     *
     * @return bool True if the webhook was handled or ignored on purpose. False gives a client
     *              error, so Xendit sends it again.
     */
    public function webhook()
    {
        return $this->handle_notification((string) file_get_contents('php://input'));
    }

    /**
     * Process a webhook. An event can change an order only through the Xendit API answer, so the
     * x-callback-token header is not needed: a forged event can only cause one read.
     *
     * @param string $raw_body The raw request body.
     * @return bool True if the webhook was handled or ignored on purpose. False when the Xendit
     *              API gave no clear result, so Xendit sends it again.
     */
    public function handle_notification(string $raw_body): bool
    {
        $event = json_decode($raw_body, true);
        $name = is_array($event) ? $this->field($event, 'event') : '';

        if ($name === '') {
            Log::warning('Xendit webhook has no event.');

            return true;
        }

        $is_session_event = in_array($name, XenditConstant::SESSION_EVENTS, true);

        if (!$is_session_event && !in_array($name, XenditConstant::REFUND_EVENTS, true)) {
            return true;
        }

        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        $reference = $this->field($data, 'reference_id');

        if (!$is_session_event) {
            if (preg_match(XenditConstant::REFUND_REFERENCE_PATTERN, $reference, $matches)) {
                return $this->confirm_refund((int) $matches[1], $this->field($data, 'refund_id'));
            }

            // A refund from the Xendit dashboard has no reference of this store.
            $payment_id = $this->field($data, 'payment_id');
            $order = $payment_id !== '' ? OrderManager::find_by_transaction_id($payment_id) : null;

            return $order ? $this->confirm_refund((int) $order->id, $this->field($data, 'refund_id')) : true;
        }

        // Other integrations and older attempts carry no reference of a current attempt.
        $order = $this->find_order_for_reference($reference);

        if (!$order) {
            return true;
        }

        $stored_session_id = $this->stored_session_id($order);

        if ($stored_session_id === '' || !hash_equals($stored_session_id, $this->field($data, 'payment_session_id'))) {
            Log::warning(sprintf('Xendit webhook names another session than order %d stores.', $order->id));

            return true;
        }

        return $this->confirm_attempt($order) !== XenditConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Complete, fail or record a refund from a refund webhook. The webhook only names the
     * refund. The status comes from the Xendit API.
     *
     * @param int    $order_id  The store order ID from the refund reference.
     * @param string $refund_id The Xendit ID of the refund.
     * @return bool False when the Xendit API gave no clear result, so Xendit sends the webhook again.
     */
    protected function confirm_refund(int $order_id, string $refund_id): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            return true;
        }

        if ($order->payment_provider !== $this->id() || !preg_match(XenditConstant::REFUND_ID_PATTERN, $refund_id)) {
            return true;
        }

        $refund = null;

        foreach ($order->refunds()->get() as $stored_refund) {
            if (hash_equals((string) $stored_refund->refund_id, $refund_id)) {
                $refund = $stored_refund;
            }
        }

        try {
            $xendit_refund = $this->get_client()->get_refund($refund_id);
        } catch (XenditUnknownResultException $e) {
            return false;
        } catch (Exception $e) {
            Log::warning(sprintf('Xendit refund %s of order %d cannot be read: %s', $refund_id, $order_id, $e->getMessage()));

            return true;
        }

        if ($refund) {
            $this->apply_refund_status($order, $refund, $xendit_refund);
        } else {
            $this->record_unknown_refund($order, $refund_id, $xendit_refund);
        }

        return true;
    }

    /**
     * Record a completed refund that the store does not have, for example one made in the Xendit dashboard.
     *
     * @param Order                $order
     * @param string               $refund_id     The Xendit refund ID.
     * @param array<string, mixed> $xendit_refund The refund from the Xendit API.
     * @return void
     */
    protected function record_unknown_refund(Order $order, string $refund_id, array $xendit_refund): void
    {
        if ($this->field($xendit_refund, 'status') !== XenditConstant::REFUND_STATUS_SUCCEEDED) {
            return;
        }

        $amount = $this->field($xendit_refund, 'amount');
        $currency = strtoupper($this->field($xendit_refund, 'currency'));
        $is_order_payment = $this->field($xendit_refund, 'payment_id') === (string) $order->payment_transaction_id;

        if (!$is_order_payment || !is_numeric($amount) || $currency !== strtoupper((string) $order->currency_code)) {
            Log::warning(sprintf('Xendit refund %s does not match the payment of order %d. Check it in the Xendit dashboard.', $refund_id, $order->id));

            return;
        }

        OrderManager::record_gateway_refund($order, $refund_id, Money::to_minor($amount, $currency));
    }

    /**
     * Find the order of an attempt reference, which must equal the value that the order stores.
     *
     * @param string $reference
     * @return Order|null
     */
    protected function find_order_for_reference(string $reference): ?Order
    {
        if (!preg_match(XenditConstant::REFERENCE_PATTERN, $reference, $matches)) {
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
     * Get the page to send the customer to for an outcome. A session that is still open goes to
     * the success page after a success return, and to the failed page after a cancel return.
     *
     * @param Order  $order
     * @param string $outcome One of the XenditConstant::OUTCOME_* values.
     * @param string $kind    XenditConstant::RETURN_SUCCESS or RETURN_CANCEL.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome, string $kind): string
    {
        $is_success = in_array($outcome, XenditConstant::SUCCESS_PAGE_OUTCOMES, true)
            || ($outcome === XenditConstant::OUTCOME_PENDING && $kind === XenditConstant::RETURN_SUCCESS);

        return $is_success ? Url::get_checkout_success_url($order->uuid) : Url::get_checkout_failed_url($order->uuid);
    }

    // -------------------------------------------------------------------------
    // Confirmation and settlement
    // -------------------------------------------------------------------------

    /**
     * Read the latest attempt's session from the API, and confirm it.
     *
     * @param Order $order
     * @return string One of the XenditConstant::OUTCOME_* values.
     */
    protected function confirm_attempt(Order $order): string
    {
        $session_id = $this->stored_session_id($order);

        if ($session_id === '') {
            return XenditConstant::OUTCOME_NOT_CONFIRMED;
        }

        try {
            $session = $this->get_client()->get_session($session_id);
        } catch (XenditUnknownResultException $e) {
            return XenditConstant::OUTCOME_UNKNOWN;
        } catch (Exception $e) {
            Log::warning(sprintf('Xendit session %s of order %d cannot be read: %s', $session_id, $order->id, $e->getMessage()));

            return XenditConstant::OUTCOME_NOT_CONFIRMED;
        }

        return $this->confirm($order, $session);
    }

    /**
     * Confirm a session that the API returned, and settle or fail the store order.
     *
     * @param Order                $order
     * @param array<string, mixed> $session The Xendit session from the API.
     * @return string One of the XenditConstant::OUTCOME_* values.
     */
    protected function confirm(Order $order, array $session): string
    {
        if (!$this->is_attempt_session($order, $session)) {
            Log::warning(sprintf('Xendit session %s is not the session of the latest attempt of order %d.', $this->field($session, 'payment_session_id'), $order->id));

            return XenditConstant::OUTCOME_NOT_CONFIRMED;
        }

        $status = $this->field($session, 'status');

        if ($status === XenditConstant::STATUS_COMPLETED) {
            try {
                return $this->apply_settlement($order->id, $session);
            } catch (Throwable $e) {
                Log::critical(sprintf('Xendit session %s is completed, but order %d did not update: %s', $this->field($session, 'payment_session_id'), $order->id, $e->getMessage()));

                return XenditConstant::OUTCOME_UNKNOWN;
            }
        }

        if ($status === XenditConstant::STATUS_ACTIVE) {
            return XenditConstant::OUTCOME_PENDING;
        }

        // An expired session is final: its payment page takes no more payments.
        if ($status === XenditConstant::STATUS_EXPIRED) {
            return $this->fail_order($order);
        }

        Log::warning(sprintf('Xendit session %s of order %d has the status %s. The order does not change.', $this->field($session, 'payment_session_id'), $order->id, $status));

        return XenditConstant::OUTCOME_NOT_CONFIRMED;
    }

    /**
     * Determine whether a session is the one that the latest attempt created.
     *
     * @param Order                $order
     * @param array<string, mixed> $session
     * @return bool
     */
    protected function is_attempt_session(Order $order, array $session): bool
    {
        $stored_session_id = $this->stored_session_id($order);

        if ($stored_session_id === '' || !hash_equals($stored_session_id, $this->field($session, 'payment_session_id'))) {
            return false;
        }

        $reference = $this->field($session, 'reference_id');

        return $reference === '' || hash_equals($this->stored_reference($order), $reference);
    }

    /**
     * Apply a completed session to the store order under a row lock.
     *
     * The return and the webhook can run at the same time, so the state is read again after the
     * lock. The caller makes every Xendit call before this method.
     *
     * @param int                  $order_id
     * @param array<string, mixed> $session The completed session.
     * @return string One of the XenditConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, array $session): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $outcome = $this->apply_settlement_to_locked_order($order, $session);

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
     * @param array<string, mixed> $session The completed session.
     * @return string One of the XenditConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, array $session): string
    {
        $session_id = $this->field($session, 'payment_session_id');
        $payment_id = $this->field($session, 'payment_id');

        if ($this->is_settled($order)) {
            if ($payment_id !== '' && (string) $order->payment_transaction_id !== $payment_id) {
                Log::critical(sprintf('Xendit session %s is also completed for the settled order %d. Check for a double payment in the Xendit dashboard.', $session_id, $order->id));
            }

            return XenditConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('Xendit session %s is completed, but order %d is cancelled. Refund it in the Xendit dashboard.', $session_id, $order->id));

            return XenditConstant::OUTCOME_ORDER_CANCELLED;
        }

        $this->store_gateway_data($order, $this->settlement_metadata($session));

        if (!$this->amount_matches_order($order, $session)) {
            $this->hold_order($order);
            Log::critical(sprintf(
                'Xendit session %s does not match order %d: expected %s %s, received %s %s. The order is on hold. Check it in the Xendit dashboard.',
                $session_id,
                $order->id,
                (string) XenditTransactionBuilder::decimal_amount((int) $order->invoiced_total, (string) $order->currency_code),
                strtoupper((string) $order->currency_code),
                $this->field($session, 'amount'),
                $this->field($session, 'currency')
            ));

            return XenditConstant::OUTCOME_HELD;
        }

        // The refund API needs the payment ID. Without it the store cannot refund this payment.
        if (!preg_match(XenditConstant::PAYMENT_ID_PATTERN, $payment_id)) {
            $this->hold_order($order);
            Log::critical(sprintf('Xendit session %s is completed for order %d but has no payment ID. The order is on hold. Check it in the Xendit dashboard.', $session_id, $order->id));

            return XenditConstant::OUTCOME_HELD;
        }

        OrderManager::set_transaction_id($order->id, $payment_id);
        OrderManager::mark_payment_as_paid($order->id);

        return XenditConstant::OUTCOME_PAID;
    }

    /**
     * Get the safe session details to store on the order. No payer data.
     *
     * @param array<string, mixed> $session The completed session.
     * @return array<string, string>
     */
    protected function settlement_metadata(array $session): array
    {
        $fields = [
            'status' => $this->field($session, 'status'),
            'payment_id' => $this->field($session, 'payment_id'),
            'payment_request_id' => $this->field($session, 'payment_request_id'),
            'paid_amount' => $this->field($session, 'amount'),
            'paid_currency' => $this->field($session, 'currency'),
        ];

        return array_intersect_key($fields, array_flip(XenditConstant::STORED_PAYMENT_FIELDS));
    }

    /**
     * Determine whether a session has the store order's total and currency. A session that reports
     * no amount or no currency is compared with the values that the attempt stored, which are the
     * values that the session was created with.
     *
     * @param Order                $order
     * @param array<string, mixed> $session
     * @return bool
     */
    protected function amount_matches_order(Order $order, array $session): bool
    {
        $stored = $this->stored_gateway_data($order);
        $amount = $session['amount'] ?? null;
        $currency = $session['currency'] ?? null;
        $order_currency = strtoupper((string) $order->currency_code);

        if (!is_numeric($amount) || !is_string($currency)) {
            return is_int($stored['amount'] ?? null)
                && $stored['amount'] === (int) $order->invoiced_total
                && strtoupper((string) ($stored['currency'] ?? '')) === $order_currency;
        }

        $expected = XenditTransactionBuilder::decimal_amount((int) $order->invoiced_total, $order_currency);

        return (float) $amount === $expected && strtoupper($currency) === $order_currency;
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
     * @return string One of the XenditConstant::OUTCOME_* values.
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
            Log::critical(sprintf('Xendit could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return XenditConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? XenditConstant::OUTCOME_ALREADY_PAID : XenditConstant::OUTCOME_FAILED;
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
    // Refunds
    // -------------------------------------------------------------------------

    /**
     * Send a refund to Xendit. An accepted refund stays pending until the refund webhook completes
     * it, because Xendit finishes a refund at the payment channel later.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when Xendit accepted the refund.
     * @throws Exception If Xendit did not accept the refund. The refund then gets the status failed.
     */
    public function refund(Order $order, Refund $refund)
    {
        $payment_id = (string) $order->payment_transaction_id;

        if (!preg_match(XenditConstant::PAYMENT_ID_PATTERN, $payment_id)) {
            throw_anyway(__('This order has no Xendit payment to refund.', 'kirki-ecommerce-xendit'));
        }

        try {
            $xendit_refund = $this->get_client()->create_refund($this->refund_payload($order, $refund, $payment_id));
        } catch (XenditUnknownResultException $e) {
            throw_anyway($this->unknown_refund_message(), Exception::class, XenditConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (Exception $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Xendit Refund Error: %s', 'kirki-ecommerce-xendit'), $e->getMessage()), Exception::class, XenditConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        if ($this->field($xendit_refund, 'status') === XenditConstant::REFUND_STATUS_FAILED) {
            /* translators: %s: Xendit failure code. */
            throw_anyway(sprintf(__('Xendit could not process the refund: %s', 'kirki-ecommerce-xendit'), $this->field($xendit_refund, 'failure_code')));
        }

        $refund_id = $this->field($xendit_refund, 'id') ?: $this->field($xendit_refund, 'refund_id');

        if (!preg_match(XenditConstant::REFUND_ID_PATTERN, $refund_id)) {
            throw_anyway($this->unknown_refund_message());
        }

        $refund->update(['refund_id' => $refund_id]);

        return true;
    }

    /**
     * Build the refund request body.
     *
     * @param Order  $order
     * @param Refund $refund
     * @param string $payment_id The Xendit payment ID.
     * @return array<string, mixed>
     */
    protected function refund_payload(Order $order, Refund $refund, string $payment_id): array
    {
        return [
            'reference_id' => $this->refund_reference($order, $refund),
            'payment_id' => $payment_id,
            'amount' => XenditTransactionBuilder::decimal_amount((int) $refund->invoiced_amount, (string) $order->currency_code),
            'reason' => XenditConstant::REFUND_REASON,
            'metadata' => ['order_number' => (string) $order->order_number],
        ];
    }

    /**
     * Get the refund reference. Xendit refuses a reference that it has seen (409), so a repeat of
     * the same refund in the same hour cannot refund twice. A refused refund can be tried again in
     * the next hour, or at once with another amount. Its shape differs from an attempt reference,
     * so a refund webhook matches no attempt.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string
     */
    protected function refund_reference(Order $order, Refund $refund): string
    {
        $seed = sprintf('%d|%d|%d|%s', $order->id, $this->earlier_refund_count($order, $refund), (int) $refund->invoiced_amount, $this->refund_key_window());

        return $order->id . XenditConstant::REFUND_REFERENCE_INFIX . substr(hash('sha256', $seed), 0, XenditConstant::REFUND_HASH_LENGTH);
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
     * Get the number of the order's refunds other than this one. A failed refund is not counted.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return int
     */
    protected function earlier_refund_count(Order $order, Refund $refund): int
    {
        $count = 0;

        foreach ($order->refunds()->get() as $earlier) {
            if ((int) $earlier->id !== (int) $refund->id && $earlier->status !== RefundStatus::FAILED) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Complete or fail a refund from the status that Xendit reports.
     *
     * @param Order                $order
     * @param Refund               $refund
     * @param array<string, mixed> $xendit_refund The Xendit refund.
     * @return bool True if the refund now has a final status.
     */
    protected function apply_refund_status(Order $order, Refund $refund, array $xendit_refund): bool
    {
        $status = $this->field($xendit_refund, 'status');

        if ($status === XenditConstant::REFUND_STATUS_SUCCEEDED) {
            $this->update_refund_status($refund, RefundStatus::COMPLETED);

            return true;
        }

        if ($status === XenditConstant::REFUND_STATUS_FAILED) {
            $this->update_refund_status($refund, RefundStatus::FAILED);
            Log::warning(sprintf('Xendit failed refund %d of order %d: %s. Check it in the Xendit dashboard.', (int) $refund->id, $order->id, $this->field($xendit_refund, 'failure_code')));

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
        if ($refund->status === $status) {
            return;
        }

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
        return __('Xendit did not confirm the refund. Check the Xendit dashboard before you try again. A repeat in the same hour is refused as a duplicate if Xendit already accepted the refund.', 'kirki-ecommerce-xendit');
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
     * Get the session ID of the latest attempt that the order stores.
     *
     * @param Order $order
     * @return string
     */
    protected function stored_session_id(Order $order): string
    {
        return (string) ($this->stored_gateway_data($order)['session_id'] ?? '');
    }
}
