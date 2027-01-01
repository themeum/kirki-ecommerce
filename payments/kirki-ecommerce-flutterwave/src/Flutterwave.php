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
 * Flutterwave payment gateway, using the v3 API and the hosted payment page.
 *
 * The browser return and a webhook are only hints. An order becomes paid only after the
 * Flutterwave API reports a successful transaction of the latest attempt, for the order's amount
 * and currency. No scheduled check runs.
 */
class Flutterwave extends PaymentProvider
{
    /** @var FlutterwaveClient|null */
    protected ?FlutterwaveClient $client = null;

    public function __construct()
    {
        $this->id = 'flutterwave';
        $this->settings_key = 'flutterwave';
        $this->title = __('Flutterwave', 'kirki-ecommerce-flutterwave');
        $this->description = __('Flutterwave Payment Gateway', 'kirki-ecommerce-flutterwave');
        $this->icon = $this->icon_url('flutterwave');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    // -------------------------------------------------------------------------
    // Settings
    // -------------------------------------------------------------------------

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
                'label' => __('Secret Key', 'kirki-ecommerce-flutterwave'),
                'placeholder' => __('Enter your Flutterwave secret key', 'kirki-ecommerce-flutterwave'),
                'type' => 'password',
                'required' => true,
                'description' => __('Flutterwave dashboard, then Settings, then API Keys. A key that starts with FLWSECK_TEST takes test payments only.', 'kirki-ecommerce-flutterwave'),
            ],
            [
                'name' => 'webhook_secret',
                'label' => __('Secret Hash', 'kirki-ecommerce-flutterwave'),
                'placeholder' => __('Enter your webhook secret hash', 'kirki-ecommerce-flutterwave'),
                'type' => 'password',
                'required' => true,
                'description' => __('Flutterwave dashboard, then Settings, then Webhooks. Add the webhook URL below, make up a long random secret hash, enter the same value here, and turn webhook retries on.', 'kirki-ecommerce-flutterwave'),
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
            'webhook_secret' => 'sometimes|string',
        ])->validate();

        return true;
    }

    /**
     * Sanitize settings. The key and the hash keep every character, because a text sanitizer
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
            'webhook_secret' => Sanitizer::TRIM,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the Flutterwave API client of the saved settings.
     *
     * @return FlutterwaveClient
     * @throws Exception If the secret key is missing.
     */
    protected function get_client(): FlutterwaveClient
    {
        if ($this->client) {
            return $this->client;
        }

        $secret_key = $this->setting('secret_key');

        if ($secret_key === '') {
            throw_anyway(__('The Flutterwave secret key is missing.', 'kirki-ecommerce-flutterwave'));
        }

        return $this->client = $this->make_client($secret_key);
    }

    /**
     * Create a Flutterwave API client.
     *
     * @param string $secret_key The secret key.
     * @return FlutterwaveClient
     */
    protected function make_client(string $secret_key): FlutterwaveClient
    {
        return new FlutterwaveClient($secret_key);
    }

    // -------------------------------------------------------------------------
    // Starting a payment
    // -------------------------------------------------------------------------

    /**
     * Create a hosted payment and send the customer to the Flutterwave page.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Flutterwave is disabled, the key is missing, or the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Flutterwave is not enabled.', 'kirki-ecommerce-flutterwave'));
            }

            $client = $this->get_client();
            $reference = $order->id . '-' . bin2hex(random_bytes(FlutterwaveConstant::RANDOM_REFERENCE_BYTES));
            $return_url = add_query_arg([FlutterwaveConstant::RETURN_ARGUMENT => '1'], $this->webhook_url());
            $payment = $client->create_payment((new FlutterwaveTransactionBuilder($order))->build_payment($reference, $return_url));
            $checkout_url = is_string($payment['link'] ?? null) ? $payment['link'] : '';

            if (stripos($checkout_url, 'https://') !== 0) {
                throw_anyway(__('Flutterwave did not return a payment page.', 'kirki-ecommerce-flutterwave'));
            }

            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'reference' => $reference,
                'amount' => (int) $order->invoiced_total,
                'currency' => strtoupper((string) $order->currency_code),
            ]));
        } catch (Exception $e) {
            Log::error(sprintf('Flutterwave could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Flutterwave Payment Error: %s', 'kirki-ecommerce-flutterwave'), $e->getMessage()), Exception::class, FlutterwaveConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::REDIRECT,
            'value' => $checkout_url,
        ]);
    }

    // -------------------------------------------------------------------------
    // Customer return and webhook
    // -------------------------------------------------------------------------

    /**
     * Handle a GET to the webhook URL: the customer returning from Flutterwave.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        if ((string) $request->text(FlutterwaveConstant::RETURN_ARGUMENT) === '') {
            return null;
        }

        $query = Superglobals::query();

        return $this->handle_browser_return(
            $this->field($query, FlutterwaveConstant::REFERENCE_ARGUMENT),
            $this->field($query, FlutterwaveConstant::TRANSACTION_ARGUMENT)
        );
    }

    /**
     * Confirm the payment of a browser return at once, and get the redirect that ends it. The
     * status in the return URL is not read.
     *
     * @param string $reference      The attempt reference from the return URL.
     * @param string $transaction_id The transaction ID from the return URL, empty after a cancel.
     * @return RedirectResponse
     */
    public function handle_browser_return(string $reference, string $transaction_id): RedirectResponse
    {
        try {
            $order = $this->find_order_for_reference($reference);

            if (!$order) {
                Log::warning('Flutterwave return has no matching order.');

                return redirect(home_url(), 303);
            }

            $outcome = $this->confirm($order, $transaction_id, true);

            if ($outcome === FlutterwaveConstant::OUTCOME_UNKNOWN) {
                Log::critical(sprintf('Flutterwave payment of order %d has no confirmed result. Check it in the Flutterwave dashboard.', $order->id));
            }

            $url = in_array($outcome, FlutterwaveConstant::SUCCESS_PAGE_OUTCOMES, true)
                ? Url::get_checkout_success_url($order->uuid)
                : Url::get_checkout_failed_url($order->uuid);

            return redirect($url, 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Flutterwave browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Handle a POST to the webhook URL: a Flutterwave webhook.
     *
     * @return bool True if the webhook was handled or ignored on purpose. False gives a client
     *              error, so Flutterwave sends it again.
     */
    public function webhook()
    {
        return $this->handle_notification(
            (string) file_get_contents('php://input'),
            (string) Superglobals::server(FlutterwaveConstant::SIGNATURE_HEADER, '')
        );
    }

    /**
     * Process a webhook: a charge or a refund.
     *
     * @param string $raw_body The raw request body.
     * @param string $hash     The verif-hash header.
     * @return bool False when the secret hash does not match, or when the Flutterwave API gave no
     *              clear result.
     */
    public function handle_notification(string $raw_body, string $hash): bool
    {
        $secret = $this->setting('webhook_secret');

        if ($secret === '' || !hash_equals($secret, $hash)) {
            Log::warning('Flutterwave webhook has no valid secret hash.');

            return false;
        }

        $body = json_decode($raw_body, true);

        if (!is_array($body)) {
            return true;
        }

        // The documented refund payload has no "data" wrapper; a charge has one.
        $data = is_array($body['data'] ?? null) ? $body['data'] : $body;

        if (isset($data[FlutterwaveConstant::REFUND_TRANSACTION_FIELD])) {
            return $this->confirm_refund($data);
        }

        // A failed charge changes nothing, because the customer can try again on the payment page.
        if ($this->field($body, 'event') !== FlutterwaveConstant::EVENT_CHARGE_COMPLETED
            || $this->field($data, 'status') !== FlutterwaveConstant::STATUS_SUCCESSFUL) {
            return true;
        }

        $order = $this->find_order_for_reference($this->field($data, 'tx_ref'));

        if (!$order) {
            return true;
        }

        return $this->confirm($order, $this->field($data, 'id'), false) !== FlutterwaveConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Find the order of an attempt reference, which must equal the value that the order stores.
     *
     * @param string $reference
     * @return Order|null
     */
    protected function find_order_for_reference(string $reference): ?Order
    {
        if (!preg_match(FlutterwaveConstant::REFERENCE_PATTERN, $reference, $matches)) {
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

    // -------------------------------------------------------------------------
    // Confirmation and settlement
    // -------------------------------------------------------------------------

    /**
     * Read the transaction from the Flutterwave API, and settle or fail the store order.
     *
     * @param Order  $order
     * @param string $transaction_id The transaction ID, or an empty string to search by reference.
     * @param bool   $may_fail       Whether a failed transaction fails the order. Only the browser
     *                               return does, because it ends the payment page.
     * @return string One of the FlutterwaveConstant::OUTCOME_* values.
     */
    protected function confirm(Order $order, string $transaction_id, bool $may_fail): string
    {
        $reference = $this->stored_reference($order);

        try {
            $transaction = preg_match(FlutterwaveConstant::ID_PATTERN, $transaction_id)
                ? $this->get_client()->verify_transaction($transaction_id)
                : $this->get_client()->verify_by_reference($reference);
        } catch (FlutterwaveUnknownResultException $e) {
            return FlutterwaveConstant::OUTCOME_UNKNOWN;
        } catch (Exception $e) {
            Log::warning(sprintf('Flutterwave transaction of order %d cannot be read: %s', $order->id, $e->getMessage()));

            return FlutterwaveConstant::OUTCOME_NOT_CONFIRMED;
        }

        if (!hash_equals($reference, $this->field($transaction, 'tx_ref'))) {
            Log::warning(sprintf('Flutterwave transaction %s is not of the latest attempt of order %d.', $this->field($transaction, 'id'), $order->id));

            return FlutterwaveConstant::OUTCOME_NOT_CONFIRMED;
        }

        $status = $this->field($transaction, 'status');

        if ($status === FlutterwaveConstant::STATUS_SUCCESSFUL) {
            try {
                return $this->apply_settlement($order->id, $transaction);
            } catch (Throwable $e) {
                Log::critical(sprintf('Flutterwave transaction %s is successful, but order %d did not update: %s', $this->field($transaction, 'id'), $order->id, $e->getMessage()));

                return FlutterwaveConstant::OUTCOME_UNKNOWN;
            }
        }

        if ($status === FlutterwaveConstant::STATUS_PENDING) {
            return FlutterwaveConstant::OUTCOME_PENDING;
        }

        if ($status === FlutterwaveConstant::STATUS_FAILED && $may_fail) {
            return $this->fail_order($order);
        }

        return FlutterwaveConstant::OUTCOME_NOT_CONFIRMED;
    }

    /**
     * Apply a successful transaction to the store order under a row lock.
     *
     * The return and a webhook can run at the same time, so the state is read again after the
     * lock. The caller makes every Flutterwave call before this method.
     *
     * @param int                  $order_id
     * @param array<string, mixed> $transaction The successful transaction.
     * @return string One of the FlutterwaveConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, array $transaction): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $outcome = $this->apply_settlement_to_locked_order($order, $transaction);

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
     * @param array<string, mixed> $transaction The successful transaction.
     * @return string One of the FlutterwaveConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, array $transaction): string
    {
        $transaction_id = $this->field($transaction, 'id');

        if ($this->is_settled($order)) {
            if ((string) $order->payment_transaction_id !== $transaction_id) {
                Log::critical(sprintf('Flutterwave transaction %s is also successful for the settled order %d. Check for a double payment in the Flutterwave dashboard.', $transaction_id, $order->id));
            }

            return FlutterwaveConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('Flutterwave transaction %s is successful, but order %d is cancelled. Refund it in the Flutterwave dashboard.', $transaction_id, $order->id));

            return FlutterwaveConstant::OUTCOME_ORDER_CANCELLED;
        }

        // set_payment_metadata replaces the gateway key, so the stored data is merged in.
        OrderManager::set_payment_metadata($order->id, wp_json_encode(array_merge($this->stored_gateway_data($order), [
            'transaction_id' => $transaction_id,
            'flw_ref' => $this->field($transaction, 'flw_ref'),
            'status' => $this->field($transaction, 'status'),
            'paid_amount' => $this->field($transaction, 'amount'),
            'paid_currency' => $this->field($transaction, 'currency'),
            'payment_type' => $this->field($transaction, 'payment_type'),
        ])));

        if (!$this->amount_matches_order($order, $transaction)) {
            if (!in_array($order->order_status, [OrderStatus::ON_HOLD_UNPAID, OrderStatus::FAILED_ON_HOLD, OrderStatus::ON_HOLD_PAID], true)) {
                OrderManager::mark_as_on_hold($order->id);
            }

            Log::critical(sprintf(
                'Flutterwave transaction %s does not match order %d: expected %d %s (minor units), received %s %s. The order is on hold. Check it in the Flutterwave dashboard.',
                $transaction_id,
                $order->id,
                (int) $order->invoiced_total,
                strtoupper((string) $order->currency_code),
                $this->field($transaction, 'amount'),
                $this->field($transaction, 'currency')
            ));

            return FlutterwaveConstant::OUTCOME_HELD_CAPTURED;
        }

        OrderManager::set_transaction_id($order->id, $transaction_id);
        OrderManager::mark_payment_as_paid($order->id);

        $fee = $this->field($transaction, 'app_fee');

        if (is_numeric($fee) && $fee > 0) {
            OrderManager::set_payment_provider_fee($order->id, Money::to_minor($fee, strtoupper((string) $order->currency_code)));
        }

        return FlutterwaveConstant::OUTCOME_PAID;
    }

    /**
     * Determine whether a transaction has the store order's exact total and currency. `amount` is
     * compared, not `charged_amount`, which can include a fee that the customer pays.
     *
     * @param Order                $order
     * @param array<string, mixed> $transaction
     * @return bool
     */
    protected function amount_matches_order(Order $order, array $transaction): bool
    {
        $amount = $this->field($transaction, 'amount');
        $currency = strtoupper((string) $order->currency_code);

        return is_numeric($amount)
            && strtoupper($this->field($transaction, 'currency')) === $currency
            && Money::to_minor($amount, $currency) === (int) $order->invoiced_total;
    }

    /**
     * Mark the order payment as failed under the lock, unless another request settled it first.
     *
     * @param Order $order
     * @return string One of the FlutterwaveConstant::OUTCOME_* values.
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
            Log::critical(sprintf('Flutterwave could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return FlutterwaveConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? FlutterwaveConstant::OUTCOME_ALREADY_PAID : FlutterwaveConstant::OUTCOME_FAILED;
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
     * Send a refund to Flutterwave. An accepted refund stays pending until the refund webhook
     * completes it.
     *
     * Flutterwave has no idempotency field for a refund, so a repeat after an unclear result can
     * refund twice. The error message tells the admin to check first.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when Flutterwave accepted the refund.
     * @throws Exception If Flutterwave did not accept the refund. The refund then gets the status failed.
     */
    public function refund(Order $order, Refund $refund)
    {
        $transaction_id = (string) $order->payment_transaction_id;

        if (!preg_match(FlutterwaveConstant::ID_PATTERN, $transaction_id)) {
            throw_anyway(__('This order has no Flutterwave payment to refund.', 'kirki-ecommerce-flutterwave'));
        }

        $amount = (string) Money::from_minor((int) $refund->invoiced_amount, strtoupper((string) $order->currency_code))->getAmount();
        $unknown_message = __('Flutterwave did not confirm the refund. Check the Flutterwave dashboard before you try again, so that you do not refund twice.', 'kirki-ecommerce-flutterwave');

        try {
            $answer = $this->get_client()->refund_transaction($transaction_id, $amount);
        } catch (FlutterwaveUnknownResultException $e) {
            Log::error(sprintf('Flutterwave refund of order %d has no clear result.', $order->id));

            throw_anyway($unknown_message, Exception::class, FlutterwaveConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (Exception $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Flutterwave Refund Error: %s', 'kirki-ecommerce-flutterwave'), $e->getMessage()), Exception::class, FlutterwaveConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        if (stripos($this->field($answer, 'status'), FlutterwaveConstant::REFUND_FAILED_PREFIX) === 0) {
            throw_anyway(__('Flutterwave could not refund the payment.', 'kirki-ecommerce-flutterwave'));
        }

        $refund_id = $this->field($answer, 'id');

        if (!preg_match(FlutterwaveConstant::ID_PATTERN, $refund_id)) {
            throw_anyway($unknown_message);
        }

        $refund->update(['refund_id' => $refund_id]);

        return true;
    }

    /**
     * Complete, fail or record a refund from the refund webhook. The secret hash is the proof,
     * because Flutterwave documents no request that reads one refund.
     *
     * @param array<string, mixed> $data The refund webhook fields.
     * @return bool
     */
    protected function confirm_refund(array $data): bool
    {
        $transaction_id = $this->field($data, FlutterwaveConstant::REFUND_TRANSACTION_FIELD);
        $refund_id = $this->field($data, 'id');
        $status = strtolower($this->field($data, 'status'));

        if (!preg_match(FlutterwaveConstant::ID_PATTERN, $transaction_id) || !preg_match(FlutterwaveConstant::ID_PATTERN, $refund_id)) {
            return true;
        }

        if (strpos($status, FlutterwaveConstant::REFUND_COMPLETED_PREFIX) === 0) {
            $new_status = RefundStatus::COMPLETED;
        } elseif (strpos($status, FlutterwaveConstant::REFUND_FAILED_PREFIX) === 0) {
            $new_status = RefundStatus::FAILED;
        } else {
            return true;
        }

        $order = OrderManager::find_by_transaction_id($transaction_id);

        if (!$order || $order->payment_provider !== $this->id()) {
            return true;
        }

        $this->wait_for_order_lock((int) $order->id);

        $order = $this->order_service->find_order_or_fail((int) $order->id);

        foreach ($order->refunds()->get() as $refund) {
            if ((string) $refund->refund_id !== $refund_id) {
                continue;
            }

            if ($refund->status === $new_status) {
                return true;
            }

            OrderManager::update_refund(UpdateRefundPayloadDTO::from_array(array_merge($refund->to_array(), [
                'invoiced_amount' => $refund->invoiced_amount,
                'status' => $new_status,
            ])));

            if ($new_status === RefundStatus::FAILED) {
                Log::warning(sprintf('Flutterwave could not complete refund %d of order %d. Check it in the Flutterwave dashboard.', (int) $refund->id, $order->id));
            }

            return true;
        }

        $amount = $this->field($data, FlutterwaveConstant::REFUND_AMOUNT_FIELD);

        // The store does not have this refund, for example because it was made in the Flutterwave dashboard.
        if ($new_status === RefundStatus::COMPLETED && is_numeric($amount)) {
            OrderManager::record_gateway_refund($order, $refund_id, Money::to_minor($amount, strtoupper((string) $order->currency_code)));
        }

        return true;
    }

    /**
     * Wait until an admin refund that is still running has saved its row, because the webhook can
     * arrive first. The lock is released at once: update_refund() starts its own transaction, and
     * a database transaction cannot hold another.
     *
     * @param int $order_id
     * @return void
     */
    protected function wait_for_order_lock(int $order_id): void
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();

            throw $e;
        }
    }

    // -------------------------------------------------------------------------
    // Stored data
    // -------------------------------------------------------------------------

    /**
     * Get one saved setting as text.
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
}
