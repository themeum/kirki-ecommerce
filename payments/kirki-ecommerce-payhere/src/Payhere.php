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
 * PayHere payment gateway, using the Checkout API and the hosted PayHere payment page.
 *
 * The store posts a signed form, and PayHere calls the notification URL with the result. The
 * notification carries an `md5sig` signature, which is the only proof of a payment here, so an order
 * becomes paid only from a notification whose signature, merchant, attempt, amount and currency match.
 * The browser return carries no payment state, so it never changes an order.
 */
class Payhere extends PaymentProvider
{
    /** @var PayhereClient|null */
    protected ?PayhereClient $client = null;

    public function __construct()
    {
        $this->id = 'payhere';
        $this->settings_key = 'payhere';
        $this->title = __('PayHere', 'kirki-ecommerce-payhere');
        $this->description = __('PayHere Payment Gateway', 'kirki-ecommerce-payhere');
        $this->icon = $this->icon_url('payhere');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    // -------------------------------------------------------------------------
    // Settings
    // -------------------------------------------------------------------------

    /**
     * Declare the admin fields.
     *
     * @return void
     */
    protected function init_admin_fields()
    {
        $this->set_admin_fields([
            [
                'name' => 'merchant_id',
                'label' => __('Merchant ID', 'kirki-ecommerce-payhere'),
                'placeholder' => __('Enter your PayHere Merchant ID', 'kirki-ecommerce-payhere'),
                'type' => 'text',
                'required' => true,
                'description' => __('PayHere merchant portal, then Integrations. PayHere needs a valid phone number for each payment, so make the phone number required at checkout.', 'kirki-ecommerce-payhere'),
            ],
            [
                'name' => 'merchant_secret',
                'label' => __('Merchant Secret', 'kirki-ecommerce-payhere'),
                'placeholder' => __('Enter the Merchant Secret of this store domain', 'kirki-ecommerce-payhere'),
                'type' => 'password',
                'required' => true,
                'description' => __('The secret belongs to a domain, not to your account. In PayHere Integrations, add the domain of this store (one record per domain), wait for the approval, then copy the secret that is shown next to it.', 'kirki-ecommerce-payhere'),
            ],
            [
                'name' => 'app_id',
                'label' => __('App ID', 'kirki-ecommerce-payhere'),
                'placeholder' => __('Only needed to refund', 'kirki-ecommerce-payhere'),
                'type' => 'text',
                'description' => __('Needed only to refund. PayHere Settings, then API Keys: create a key with the Automated Charging API permission. In live mode PayHere must also allow the IP address of this server: email the address to support@payhere.lk. In sandbox mode, set the allowed domain of the key to *.', 'kirki-ecommerce-payhere'),
            ],
            [
                'name' => 'app_secret',
                'label' => __('App Secret', 'kirki-ecommerce-payhere'),
                'placeholder' => __('Only needed to refund', 'kirki-ecommerce-payhere'),
                'type' => 'password',
                'description' => __('The App Secret of the API key above.', 'kirki-ecommerce-payhere'),
            ],
            [
                'name' => 'sandbox',
                'label' => __('Sandbox Mode', 'kirki-ecommerce-payhere'),
                'type' => 'checkbox',
                'description' => __('Use the Merchant ID, Merchant Secret and API key of your PayHere sandbox account (sandbox.payhere.lk) while Sandbox Mode is on.', 'kirki-ecommerce-payhere'),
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
            'merchant_id' => 'sometimes|string',
            'merchant_secret' => 'sometimes|string',
            'app_id' => 'sometimes|string',
            'app_secret' => 'sometimes|string',
            'sandbox' => 'sometimes|boolean',
        ])->validate();

        return true;
    }

    /**
     * Sanitize settings. The secrets keep every character, because a text sanitizer removes
     * sequences such as "<a" and changes them.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, [
            'merchant_id' => Sanitizer::TEXT,
            'merchant_secret' => Sanitizer::TRIM,
            'app_id' => Sanitizer::TEXT,
            'app_secret' => Sanitizer::TRIM,
            'sandbox' => Sanitizer::BOOL,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the currencies of PayHere. These five are the ones that PayHere publishes. A smaller plan
     * accepts fewer, and PayHere then refuses the rest on its own page.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        return PayhereConstant::CURRENCIES;
    }

    /**
     * PayHere gets the notification URL with each payment, so the merchant has no webhook to set up.
     *
     * @return bool
     */
    public function has_webhook()
    {
        return false;
    }

    /**
     * Get the PayHere API client of the saved settings. Only a refund and a refund check use it.
     *
     * @return PayhereClient
     * @throws Exception If the App ID or the App Secret is missing.
     */
    protected function get_client(): PayhereClient
    {
        if ($this->client) {
            return $this->client;
        }

        $app_id = $this->setting('app_id');
        $app_secret = $this->setting('app_secret');

        if ($app_id === '' || $app_secret === '') {
            throw_anyway(__('The PayHere App ID and App Secret are missing. Add them in the PayHere settings, or refund the payment in the PayHere dashboard.', 'kirki-ecommerce-payhere'));
        }

        return $this->client = $this->make_client($app_id, $app_secret, $this->is_sandbox());
    }

    /**
     * Create a PayHere API client.
     *
     * @param string $app_id     The App ID.
     * @param string $app_secret The App Secret.
     * @param bool   $sandbox    Whether to call the sandbox host.
     * @return PayhereClient
     */
    protected function make_client(string $app_id, string $app_secret, bool $sandbox): PayhereClient
    {
        return new PayhereClient($app_id, $app_secret, $sandbox);
    }

    /**
     * Determine whether the gateway uses the sandbox. A missing value means sandbox, so no live
     * payment starts before the merchant turns Sandbox Mode off.
     *
     * @return bool
     */
    protected function is_sandbox(): bool
    {
        return (bool) ($this->settings['sandbox'] ?? true);
    }

    /**
     * Get one saved text setting.
     *
     * @param string $name The setting name.
     * @return string
     */
    protected function setting(string $name): string
    {
        $value = $this->settings[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * Get the host of the selected mode.
     *
     * @return string
     */
    protected function base_url(): string
    {
        return $this->is_sandbox() ? PayhereConstant::SANDBOX_BASE_URL : PayhereConstant::LIVE_BASE_URL;
    }

    // -------------------------------------------------------------------------
    // Starting a payment
    // -------------------------------------------------------------------------

    /**
     * Build the signed PayHere checkout form. The storefront posts it, and the shopper pays on the PayHere page.
     *
     * The attempt ID is the only value that PayHere sends back that finds the order, so the order keeps
     * it before the shopper leaves the store.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If PayHere is disabled, a setting is missing, or the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('PayHere is not enabled.', 'kirki-ecommerce-payhere'));
            }

            if (!$this->supports_currency((string) $order->currency_code)) {
                throw_anyway($this->currency_unavailable_message((string) $order->currency_code));
            }

            $merchant_id = $this->setting('merchant_id');
            $merchant_secret = $this->setting('merchant_secret');

            if ($merchant_id === '' || $merchant_secret === '') {
                throw_anyway(__('The PayHere Merchant ID or Merchant Secret is missing.', 'kirki-ecommerce-payhere'));
            }

            $attempt_id = $this->make_attempt_id($order);
            $fields = (new PayhereTransactionBuilder($order))->build_checkout_fields($merchant_id, $attempt_id, $this->webhook_url());
            $fields['hash'] = PayhereSignature::checkout_hash($merchant_id, $attempt_id, $fields['amount'], $fields['currency'], $merchant_secret);

            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'order_id' => $attempt_id,
                'amount' => (int) $order->invoiced_total,
                'currency' => strtoupper((string) $order->currency_code),
                'sandbox' => $this->is_sandbox(),
            ]));
        } catch (Exception $e) {
            Log::error(sprintf('PayHere could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('PayHere Payment Error: %s', 'kirki-ecommerce-payhere'), $e->getMessage()), Exception::class, PayhereConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::HTML,
            'value' => $this->checkout_markup($fields),
        ]);
    }

    /**
     * Make an attempt ID. A second attempt for the same order gets another ID, so it cannot match the first.
     *
     * @param Order $order
     * @return string
     */
    protected function make_attempt_id(Order $order): string
    {
        return $order->id . '-' . bin2hex(random_bytes(PayhereConstant::ATTEMPT_RANDOM_BYTES));
    }

    /**
     * Build the markup of the checkout form.
     *
     * The storefront puts it in the page, runs its script, then posts the form. The script is the same
     * text for every order and sets the referrer policy that PayHere needs (see PayhereConstant).
     *
     * @param array<string, string> $fields The form fields, with the hash.
     * @return string
     */
    protected function checkout_markup(array $fields): string
    {
        $inputs = '';

        foreach ($fields as $name => $value) {
            $inputs .= '<input type="hidden" name="' . esc_attr((string) $name) . '" value="' . esc_attr((string) $value) . '" />';
        }

        return '<form method="post" action="' . esc_url($this->base_url() . PayhereConstant::CHECKOUT_PATH) . '">' . $inputs . '</form>'
            . '<script>' . PayhereConstant::REFERRER_SCRIPT . '</script>';
    }

    // -------------------------------------------------------------------------
    // Customer return and notification
    // -------------------------------------------------------------------------

    /**
     * Handle a POST to the webhook URL: a payment notification, or a browser return that arrives as a POST.
     *
     * A browser return ends here with a redirect, because the core route answers with JSON.
     *
     * @return bool True if the notification was handled or ignored on purpose. False gives a client
     *              error, so PayHere may send it again.
     */
    public function webhook()
    {
        $return_type = (string) Superglobals::query(PayhereConstant::RETURN_ARGUMENT, '');

        if ($return_type !== '') {
            $this->handle_browser_return($return_type, (string) Superglobals::query(PayhereConstant::ORDER_ARGUMENT, ''))->send();
        }

        return $this->handle_notification(Superglobals::post());
    }

    /**
     * Handle a GET to the webhook URL: the shopper returning from the PayHere page.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        $return_type = (string) Superglobals::query(PayhereConstant::RETURN_ARGUMENT, '');

        return $return_type === ''
            ? null
            : $this->handle_browser_return($return_type, (string) Superglobals::query(PayhereConstant::ORDER_ARGUMENT, ''));
    }

    /**
     * Process a browser return, and get the redirect that ends it.
     *
     * PayHere sends no payment state on the return, and the marker on the URL can be forged, so this
     * only sends the shopper to a page. The notification decides the order.
     *
     * @param string $return_type One of the PayhereConstant::RETURN_* values.
     * @param string $uuid        The order UUID that the return URL carries.
     * @return RedirectResponse
     */
    public function handle_browser_return(string $return_type, string $uuid): RedirectResponse
    {
        try {
            $uuid = (string) Sanitizer::apply_rule($uuid, Sanitizer::TEXT);
            $order = $uuid === '' ? null : OrderManager::find_by_uuid($uuid);

            if (!$order || (string) $order->payment_provider !== $this->id()) {
                return redirect(home_url(), 303);
            }

            if ($return_type === PayhereConstant::RETURN_SUCCESS) {
                return redirect(Url::get_checkout_success_url($order->uuid), 303);
            }

            if ($return_type === PayhereConstant::RETURN_CANCEL) {
                return redirect(Url::get_checkout_failed_url($order->uuid), 303);
            }
        } catch (Throwable $e) {
            Log::critical(sprintf('PayHere browser return failed: %s', $e->getMessage()));
        }

        return redirect(home_url(), 303);
    }

    /**
     * Process a payment notification.
     *
     * The signature is the only proof, so a notification without a valid signature changes nothing.
     *
     * @param array<string, mixed> $data The raw posted values.
     * @return bool True if the notification was handled or ignored on purpose. False when the signature
     *              is wrong or the result could not be recorded, so PayHere may send it again.
     */
    public function handle_notification(array $data): bool
    {
        $payment = [];

        foreach (['merchant_id', 'order_id', 'payment_id', 'payhere_amount', 'payhere_currency', 'status_code', 'md5sig', 'method'] as $name) {
            $payment[$name] = $this->field($data, $name);
        }

        if (!preg_match(PayhereConstant::ATTEMPT_PATTERN, $payment['order_id'])) {
            Log::warning('PayHere notification has no order ID that this store made.');

            return true;
        }

        if (!$this->has_valid_signature($payment)) {
            Log::warning(sprintf('PayHere notification for %s has no valid signature.', $payment['order_id']));

            return false;
        }

        $order = $this->order_of_attempt($payment['order_id']);

        if (!$order) {
            Log::warning(sprintf('PayHere notification for %s has no matching order.', $payment['order_id']));

            return true;
        }

        if (!hash_equals($this->stored_attempt_id($order), $payment['order_id'])) {
            $this->report_older_attempt($order, $payment);

            return true;
        }

        try {
            return $this->apply_status($order, $payment);
        } catch (Throwable $e) {
            Log::critical(sprintf('PayHere payment %s was reported for order %d, but the order did not update: %s', $payment['payment_id'], $order->id, $e->getMessage()));

            return false;
        }
    }

    /**
     * Read one sanitized text value from raw request values.
     *
     * @param array<string, mixed> $data The raw values of the request.
     * @param string               $name The field name.
     * @return string
     */
    protected function field(array $data, string $name): string
    {
        $value = $data[$name] ?? '';

        return is_scalar($value) ? (string) Sanitizer::apply_rule((string) $value, Sanitizer::TEXT) : '';
    }

    /**
     * Check the `md5sig` of a notification, and that the notification names our merchant.
     *
     * The amount is hashed as PayHere posted it.
     *
     * @param array<string, string> $payment The notification values.
     * @return bool
     */
    protected function has_valid_signature(array $payment): bool
    {
        $merchant_id = $this->setting('merchant_id');
        $merchant_secret = $this->setting('merchant_secret');

        if ($merchant_id === '' || $merchant_secret === '' || !hash_equals($merchant_id, $payment['merchant_id'])) {
            return false;
        }

        return PayhereSignature::matches(
            PayhereSignature::notification_signature(
                $payment['merchant_id'],
                $payment['order_id'],
                $payment['payhere_amount'],
                $payment['payhere_currency'],
                $payment['status_code'],
                $merchant_secret
            ),
            $payment['md5sig']
        );
    }

    /**
     * Find the order of an attempt ID by the order ID in front of it. The caller compares the stored attempt ID.
     *
     * @param string $attempt_id
     * @return Order|null
     */
    protected function order_of_attempt(string $attempt_id): ?Order
    {
        if (!preg_match(PayhereConstant::ATTEMPT_PATTERN, $attempt_id, $matches)) {
            return null;
        }

        try {
            return $this->order_service->find_order_or_fail((int) $matches[1]);
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Report a notification for an attempt that is not the stored one. Only a success can matter,
     * because the shopper may have paid an older attempt.
     *
     * @param Order                 $order
     * @param array<string, string> $payment The notification values.
     * @return void
     */
    protected function report_older_attempt(Order $order, array $payment): void
    {
        if ($payment['status_code'] === PayhereConstant::STATUS_SUCCESS) {
            Log::critical(sprintf('PayHere payment %s was made for an older attempt of order %d. Check the PayHere dashboard, and refund it if the order is paid.', $payment['payment_id'], $order->id));

            return;
        }

        Log::warning(sprintf('PayHere notification for an older attempt of order %d changes nothing.', $order->id));
    }

    /**
     * Act on the status code of a verified notification of the current attempt.
     *
     * @param Order                 $order
     * @param array<string, string> $payment The notification values.
     * @return bool True if the notification was handled or ignored on purpose.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_status(Order $order, array $payment): bool
    {
        switch ($payment['status_code']) {
            case PayhereConstant::STATUS_SUCCESS:
                if (!preg_match(PayhereConstant::PAYMENT_ID_PATTERN, $payment['payment_id'])) {
                    Log::critical(sprintf('PayHere reported a payment for order %d without a usable payment ID. Check the PayHere dashboard.', $order->id));

                    return false;
                }

                $this->apply_settlement($order->id, $payment);

                return true;

            case PayhereConstant::STATUS_FAILED:
                $this->apply_failure($order->id);

                return true;

            case PayhereConstant::STATUS_CHARGEDBACK:
                Log::critical(sprintf('PayHere reports a chargeback for payment %s of order %d. Check the PayHere dashboard.', $payment['payment_id'], $order->id));

                return true;

            case PayhereConstant::STATUS_PENDING:
            case PayhereConstant::STATUS_CANCELED:
                Log::info(sprintf('PayHere reports status %s for order %d. The order does not change.', $payment['status_code'], $order->id));

                return true;
        }

        Log::warning(sprintf('PayHere reported the unknown status %s for order %d.', $payment['status_code'], $order->id));

        return true;
    }

    // -------------------------------------------------------------------------
    // Settlement and failure
    // -------------------------------------------------------------------------

    /**
     * Apply a verified success to the order under a row lock.
     *
     * Two notifications can arrive at the same time, so the state is read again after the lock.
     * PayHere has nothing to ask here, so no call comes before the lock.
     *
     * @param int                   $order_id
     * @param array<string, string> $payment The notification values.
     * @return string One of the PayhereConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, array $payment): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $outcome = $this->apply_settlement_to_locked_order($order, $payment);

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
     * @param Order                 $order
     * @param array<string, string> $payment The notification values.
     * @return string One of the PayhereConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, array $payment): string
    {
        if ($this->is_settled($order)) {
            if (($this->stored_gateway_data($order)['payment_id'] ?? '') !== $payment['payment_id']) {
                Log::critical(sprintf('PayHere payment %s also completed for the settled order %d. Check for a double payment in the PayHere dashboard.', $payment['payment_id'], $order->id));
            }

            return PayhereConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('PayHere payment %s completed, but order %d is cancelled. Refund it in the PayHere dashboard.', $payment['payment_id'], $order->id));

            return PayhereConstant::OUTCOME_ORDER_CANCELLED;
        }

        $this->store_gateway_data($order, array_intersect_key($payment, array_flip(PayhereConstant::STORED_PAYMENT_FIELDS)));

        if (!$this->matches_order($order, $payment)) {
            $this->hold_order($order);
            Log::critical(sprintf(
                'PayHere payment %s does not match order %d: expected %s %s, received %s %s.',
                $payment['payment_id'],
                $order->id,
                PayhereTransactionBuilder::format_amount((int) $order->invoiced_total, (string) $order->currency_code),
                strtoupper((string) $order->currency_code),
                $payment['payhere_amount'] === '' ? 'no amount' : $payment['payhere_amount'],
                $payment['payhere_currency'] === '' ? 'no currency' : $payment['payhere_currency']
            ));

            return PayhereConstant::OUTCOME_HELD;
        }

        OrderManager::set_transaction_id($order->id, $payment['payment_id']);
        OrderManager::mark_payment_as_paid($order->id);

        return PayhereConstant::OUTCOME_PAID;
    }

    /**
     * Mark an unpaid order failed under a row lock, from a verified failed notification.
     *
     * A later success for the same attempt still settles it, because the state matrix lets a failed
     * order become paid. A paid, refunded or cancelled order never changes.
     *
     * @param int $order_id
     * @return string One of the PayhereConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_failure(int $order_id): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $outcome = PayhereConstant::OUTCOME_IGNORED;

            $is_final = $this->is_settled($order)
                || $order->payment_status === PaymentStatus::FAILED
                || in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true);

            if (!$is_final) {
                OrderManager::mark_payment_as_failed($order->id);
                $outcome = PayhereConstant::OUTCOME_FAILED;
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();

            throw $e;
        }

        return $outcome;
    }

    /**
     * Determine whether a notification has the order's exact total and currency, and the amount that
     * the store sent.
     *
     * @param Order                 $order
     * @param array<string, string> $payment The notification values.
     * @return bool
     */
    protected function matches_order(Order $order, array $payment): bool
    {
        $currency = strtoupper((string) $order->currency_code);

        if (!is_numeric($payment['payhere_amount']) || strtoupper($payment['payhere_currency']) !== $currency) {
            return false;
        }

        try {
            $reported = Money::to_minor($payment['payhere_amount'], $currency);
        } catch (Throwable $e) {
            return false;
        }

        $sent = $this->stored_gateway_data($order)['amount'] ?? null;

        return $reported === (int) $order->invoiced_total && $sent !== null && (int) $sent === $reported;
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

    /**
     * Put an order on hold, unless it is on hold already. A repeat would log a second activity.
     *
     * @param Order $order
     * @return void
     */
    protected function hold_order(Order $order): void
    {
        if (!in_array($order->order_status, [OrderStatus::ON_HOLD_UNPAID, OrderStatus::FAILED_ON_HOLD], true)) {
            OrderManager::mark_as_on_hold($order->id);
        }
    }

    // -------------------------------------------------------------------------
    // Refunds
    // -------------------------------------------------------------------------

    /**
     * Refund a card payment through PayHere, in full or in part.
     *
     * PayHere sends no refund notification, so the row stays pending and a scheduled check completes it.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool
     * @throws Exception If PayHere did not accept the refund. CreateRefundAction ignores the return value, so only an exception stops the local refund.
     */
    public function refund(Order $order, Refund $refund)
    {
        $payment_id = (string) $order->payment_transaction_id;

        if ($payment_id === '') {
            throw_anyway(__('This order has no PayHere payment to refund. Refund it in the PayHere dashboard.', 'kirki-ecommerce-payhere'));
        }

        if (in_array(strtoupper((string) ($this->stored_gateway_data($order)['method'] ?? '')), PayhereConstant::NON_CARD_METHODS, true)) {
            throw_anyway(__('PayHere refunds only card payments. Refund this payment in the PayHere dashboard or by bank transfer.', 'kirki-ecommerce-payhere'));
        }

        $amount = $this->refund_amount($order, $refund);
        $description = mb_substr(trim((string) $refund->reason) ?: sprintf('Refund of order #%s', (string) $order->order_number), 0, PayhereConstant::MAX_REFUND_DESCRIPTION_LENGTH);

        try {
            $response = $this->get_client()->refund_payment($payment_id, $description, $amount);
        } catch (PayhereRejectedException $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('PayHere Refund Error: %s', 'kirki-ecommerce-payhere'), $e->getMessage()), Exception::class, PayhereConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (PayhereUnknownResultException $e) {
            // A full refund shows in the payment status. A partial refund may not, so nothing proves it.
            if ($amount !== null || !$this->payment_shows_refund($order, $payment_id)) {
                throw_anyway(__('PayHere did not confirm the refund. Check the PayHere dashboard before you try again.', 'kirki-ecommerce-payhere'), Exception::class, PayhereConstant::DEFAULT_EXCEPTION_CODE, $e);
            }

            $response = [];
        }

        $reference = is_scalar($response['data'] ?? null) ? (string) $response['data'] : '';

        if ($reference !== '') {
            $refund->update(['refund_id' => $reference]);
        }

        $this->schedule_refund_check($order->id, (int) $refund->id, 0);

        return true;
    }

    /**
     * Get the amount to send with a refund, or null for a full refund.
     *
     * A refund of the whole total, with no earlier refund, is the documented base call and has no amount.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string|null
     */
    protected function refund_amount(Order $order, Refund $refund): ?string
    {
        if ((int) $refund->invoiced_amount === (int) $order->invoiced_total && $this->earlier_refund_count($order, $refund) === 0) {
            return null;
        }

        return PayhereTransactionBuilder::format_amount((int) $refund->invoiced_amount, (string) $order->currency_code);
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
     * Determine whether PayHere shows the payment as refund requested, in process, or refunded.
     *
     * @param Order  $order
     * @param string $payment_id The PayHere payment ID.
     * @return bool
     */
    protected function payment_shows_refund(Order $order, string $payment_id): bool
    {
        try {
            $payment = $this->find_payment($this->get_client()->search_payments($this->stored_attempt_id($order)), $payment_id);
        } catch (Exception $e) {
            return false;
        }

        return $payment !== null && in_array($this->payment_status($payment), PayhereConstant::REFUND_TAKEN_STATUSES, true);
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

        if ($next_check >= count(PayhereConstant::REFUND_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('PayHere refund %d of order %d has no final state in the store. Check it in the PayHere dashboard, and complete it by hand if PayHere finished it.', $refund_id, $order_id));

            return;
        }

        $this->schedule_refund_check($order_id, $refund_id, $next_check);
    }

    /**
     * Read the payment from PayHere and complete the refund when PayHere reports it as refunded.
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
        $payment_id = (string) $order->payment_transaction_id;

        if (!$refund || $refund->status !== RefundStatus::PENDING || $payment_id === '') {
            return false;
        }

        try {
            $payment = $this->find_payment($this->get_client()->search_payments($this->stored_attempt_id($order)), $payment_id);
        } catch (Exception $e) {
            Log::warning(sprintf('PayHere refund check for refund %d has no result: %s', $refund_id, $e->getMessage()));

            return true;
        }

        $status = $payment === null ? '' : $this->payment_status($payment);

        if ($status === PayhereConstant::PAYMENT_REFUNDED) {
            $this->update_refund_status($refund, RefundStatus::COMPLETED);

            return false;
        }

        if ($status === PayhereConstant::PAYMENT_CHARGEBACKED) {
            Log::critical(sprintf('PayHere reports payment %s of order %d as chargebacked, so refund %d cannot finish. Check the PayHere dashboard.', $payment_id, $order_id, $refund_id));

            return false;
        }

        return true;
    }

    /**
     * Get the payment with a PayHere payment ID from a search answer. PayHere sends the ID as a number.
     *
     * @param array<int, array<string, mixed>> $payments   The payments of the search.
     * @param string                           $payment_id The PayHere payment ID.
     * @return array<string, mixed>|null
     */
    protected function find_payment(array $payments, string $payment_id): ?array
    {
        foreach ($payments as $payment) {
            if (is_scalar($payment['payment_id'] ?? null) && (string) $payment['payment_id'] === $payment_id) {
                return $payment;
            }
        }

        return null;
    }

    /**
     * Get the status of a payment of the search, in upper case.
     *
     * @param array<string, mixed> $payment
     * @return string
     */
    protected function payment_status(array $payment): string
    {
        return is_string($payment['status'] ?? null) ? strtoupper(trim($payment['status'])) : '';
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
            $this->dispatch_refund_check($order_id, $refund_id, $check, PayhereConstant::REFUND_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('PayHere could not schedule a check for refund %d: %s', $refund_id, $e->getMessage()));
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
        PayhereRefundCheckJob::dispatch($order_id, $refund_id, $check)->delay($delay);
    }

    // -------------------------------------------------------------------------
    // Stored data
    // -------------------------------------------------------------------------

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
     * Get the attempt ID that the order stores.
     *
     * @param Order $order
     * @return string
     */
    protected function stored_attempt_id(Order $order): string
    {
        return (string) ($this->stored_gateway_data($order)['order_id'] ?? '');
    }
}
