<?php

namespace Kirki\Ecommerce\Payments;

use Exception;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Payment\PaymentActionType;
use Kirki\Ecommerce\App\DTO\Payment\PaymentActionDTO;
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
 * Billplz payment gateway, using the Bill API (v3) and the hosted bill page.
 *
 * The browser return and the callback are only hints. An order becomes paid only after the Billplz
 * API reports the bill as paid, for the order's amount, in the configured collection.
 */
class Billplz extends PaymentProvider
{
    /** @var BillplzClient|null */
    protected ?BillplzClient $client = null;

    public function __construct()
    {
        $this->id = 'billplz';
        $this->settings_key = 'billplz';
        $this->title = __('Billplz', 'kirki-ecommerce-billplz');
        $this->description = __('Billplz Payment Gateway', 'kirki-ecommerce-billplz');
        $this->icon = $this->icon_url('billplz');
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
                'name' => 'secret_key',
                'label' => __('Secret Key', 'kirki-ecommerce-billplz'),
                'placeholder' => __('Enter your Billplz API secret key', 'kirki-ecommerce-billplz'),
                'type' => 'password',
                'required' => true,
                'description' => __('Billplz dashboard, then Settings, then Keys & Integration.', 'kirki-ecommerce-billplz'),
            ],
            [
                'name' => 'collection_id',
                'label' => __('Collection ID', 'kirki-ecommerce-billplz'),
                'placeholder' => __('Enter your Billplz collection ID', 'kirki-ecommerce-billplz'),
                'type' => 'text',
                'required' => true,
                'description' => __('Billplz dashboard, then Collections. The bills of the store are created in this collection.', 'kirki-ecommerce-billplz'),
            ],
            [
                'name' => 'sandbox',
                'label' => __('Sandbox Mode', 'kirki-ecommerce-billplz'),
                'type' => 'checkbox',
                'description' => __('Use a secret key and a collection from your Billplz sandbox account (billplz-sandbox.com) while Sandbox Mode is on.', 'kirki-ecommerce-billplz'),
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
            'collection_id' => 'sometimes|string',
            'sandbox' => 'sometimes|boolean',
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
            'collection_id' => Sanitizer::TEXT,
            'sandbox' => Sanitizer::BOOL,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the currencies of Billplz. Billplz bills are in Malaysian ringgit only.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        return [BillplzConstant::CURRENCY];
    }

    /**
     * Billplz sets the callback URL on each bill, so the merchant has no webhook to set up.
     *
     * @return bool
     */
    public function has_webhook()
    {
        return false;
    }

    /**
     * Get the Billplz API client of the saved settings.
     *
     * @return BillplzClient
     * @throws Exception If the secret key is missing.
     */
    protected function get_client(): BillplzClient
    {
        if ($this->client) {
            return $this->client;
        }

        $secret_key = $this->settings['secret_key'] ?? '';

        if (empty($secret_key) || !is_string($secret_key)) {
            throw_anyway(__('The Billplz secret key is missing.', 'kirki-ecommerce-billplz'));
        }

        return $this->client = $this->make_client($secret_key, $this->is_sandbox());
    }

    /**
     * Create a Billplz API client.
     *
     * @param string $secret_key The secret key.
     * @param bool   $sandbox    Whether to call the sandbox host.
     * @return BillplzClient
     */
    protected function make_client(string $secret_key, bool $sandbox): BillplzClient
    {
        return new BillplzClient($secret_key, $sandbox);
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
     * Get the ID of the collection that holds the bills of the store.
     *
     * @return string
     */
    protected function collection_id(): string
    {
        $collection_id = $this->settings['collection_id'] ?? '';

        return is_string($collection_id) ? $collection_id : '';
    }

    // -------------------------------------------------------------------------
    // Starting a payment
    // -------------------------------------------------------------------------

    /**
     * Create a Billplz bill and send the customer to its payment page.
     *
     * The bill ID is the only value that Billplz sends back on the callback and on the browser
     * return. The order keeps it as a provisional transaction ID until the bill is paid.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Billplz is disabled, a setting is missing, or the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Billplz is not enabled.', 'kirki-ecommerce-billplz'));
            }

            if (!$this->supports_currency((string) $order->currency_code)) {
                throw_anyway($this->currency_unavailable_message((string) $order->currency_code));
            }

            if ($this->collection_id() === '') {
                throw_anyway(__('The Billplz collection ID is missing.', 'kirki-ecommerce-billplz'));
            }

            $payload = (new BillplzTransactionBuilder($order))->build_bill($this->collection_id(), $this->webhook_url());
            $bill = $this->get_client()->create_bill($payload);
            $bill_id = $this->field($bill, BillplzConstant::BILL_ID_FIELD);
            $bill_url = is_string($bill['url'] ?? null) ? $bill['url'] : '';

            if (!preg_match(BillplzConstant::BILL_ID_PATTERN, $bill_id) || stripos($bill_url, 'https://') !== 0) {
                throw_anyway(__('Billplz did not return a payment page.', 'kirki-ecommerce-billplz'));
            }

            OrderManager::set_transaction_id($order->id, BillplzConstant::PENDING_TRANSACTION_PREFIX . $bill_id);
            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'bill_id' => $bill_id,
                'collection_id' => $this->collection_id(),
                'amount' => (int) $order->invoiced_total,
                'currency' => strtoupper((string) $order->currency_code),
                'sandbox' => $this->is_sandbox(),
            ]));
        } catch (Exception $e) {
            Log::error(sprintf('Billplz could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Billplz Payment Error: %s', 'kirki-ecommerce-billplz'), $e->getMessage()), Exception::class, BillplzConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::REDIRECT,
            'value' => $bill_url,
        ]);
    }

    // -------------------------------------------------------------------------
    // Customer return and callback
    // -------------------------------------------------------------------------

    /**
     * Handle a GET to the webhook URL: the customer returning from the Billplz page.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request)
    {
        $parameters = Superglobals::query(BillplzConstant::RETURN_PARAMETER, [], Sanitizer::ARRAY);
        $bill_id = is_array($parameters) ? $this->field($parameters, BillplzConstant::BILL_ID_FIELD) : '';

        if ($bill_id === '') {
            return null;
        }

        try {
            $order = $this->find_order_for_bill($bill_id);

            if (!$order) {
                Log::warning('Billplz return has no matching order.');

                return redirect(home_url(), 303);
            }

            $outcome = $this->confirm_bill($order);

            if ($outcome === BillplzConstant::OUTCOME_UNKNOWN) {
                Log::critical(sprintf('Billplz payment of order %d has no confirmed result. Check the bill in Billplz.', $order->id));
            }

            return redirect($this->url_for_outcome($order, $outcome), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Billplz browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Handle a POST to the webhook URL: the Billplz callback.
     *
     * @return bool True if the callback was handled or ignored on purpose. False gives a client
     *              error, so Billplz sends it again.
     */
    public function webhook()
    {
        $bill_id = $this->field(Superglobals::post(), BillplzConstant::BILL_ID_FIELD);
        $order = $bill_id === '' ? null : $this->find_order_for_bill($bill_id);

        if (!$order) {
            Log::warning('Billplz callback has no matching order.');

            return true;
        }

        return $this->confirm_bill($order) !== BillplzConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Find the order of a bill ID. The order holds the ID as a provisional transaction ID, or as
     * the transaction ID once the bill is paid, and its stored bill ID must equal the given one.
     *
     * @param string $bill_id
     * @return Order|null
     */
    protected function find_order_for_bill(string $bill_id): ?Order
    {
        if (!preg_match(BillplzConstant::BILL_ID_PATTERN, $bill_id)) {
            return null;
        }

        $order = OrderManager::find_by_transaction_id(BillplzConstant::PENDING_TRANSACTION_PREFIX . $bill_id)
            ?: OrderManager::find_by_transaction_id($bill_id);

        if (!$order || $order->payment_provider !== $this->id()) {
            return null;
        }

        $stored_bill_id = $this->stored_bill_id($order);

        return $stored_bill_id !== '' && hash_equals($stored_bill_id, $bill_id) ? $order : null;
    }

    /**
     * Get the page to send the customer to for an outcome.
     *
     * @param Order  $order
     * @param string $outcome One of the BillplzConstant::OUTCOME_* values.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome): string
    {
        return in_array($outcome, BillplzConstant::SUCCESS_PAGE_OUTCOMES, true)
            ? Url::get_checkout_success_url($order->uuid)
            : Url::get_checkout_failed_url($order->uuid);
    }

    // -------------------------------------------------------------------------
    // Confirmation and settlement
    // -------------------------------------------------------------------------

    /**
     * Read the stored bill from the API, and settle the order if the bill is paid.
     *
     * A bill that is not paid never fails the order, because the customer can pay it later on the
     * same Billplz page.
     *
     * @param Order $order
     * @return string One of the BillplzConstant::OUTCOME_* values.
     */
    protected function confirm_bill(Order $order): string
    {
        $bill_id = $this->stored_bill_id($order);

        try {
            $bill = $this->get_client()->get_bill($bill_id);
        } catch (BillplzUnknownResultException $e) {
            return BillplzConstant::OUTCOME_UNKNOWN;
        } catch (Exception $e) {
            Log::warning(sprintf('Billplz bill %s of order %d cannot be read: %s', $bill_id, $order->id, $e->getMessage()));

            return BillplzConstant::OUTCOME_NOT_CONFIRMED;
        }

        if (!$this->is_paid_bill_of_order($order, $bill)) {
            return BillplzConstant::OUTCOME_NOT_CONFIRMED;
        }

        try {
            return $this->apply_settlement($order->id, $bill);
        } catch (Throwable $e) {
            Log::critical(sprintf('Billplz bill %s is paid, but order %d did not update: %s', $bill_id, $order->id, $e->getMessage()));

            return BillplzConstant::OUTCOME_UNKNOWN;
        }
    }

    /**
     * Determine whether a bill from the API is a paid bill of the stored attempt, in the
     * configured collection.
     *
     * @param Order                $order
     * @param array<string, mixed> $bill The bill from the API.
     * @return bool
     */
    protected function is_paid_bill_of_order(Order $order, array $bill): bool
    {
        if (!hash_equals($this->stored_bill_id($order), $this->field($bill, BillplzConstant::BILL_ID_FIELD))) {
            Log::warning(sprintf('Billplz answered with another bill than the stored one for order %d.', $order->id));

            return false;
        }

        if (($bill['paid'] ?? false) !== true || $this->field($bill, 'state') !== BillplzConstant::STATE_PAID) {
            return false;
        }

        if ($this->field($bill, 'collection_id') !== $this->collection_id()) {
            Log::critical(sprintf('Billplz bill %s of order %d is paid in another collection. The order does not change.', $this->field($bill, 'id'), $order->id));

            return false;
        }

        return true;
    }

    /**
     * Apply a paid bill to the store order under a row lock.
     *
     * The return and the callback can run at the same time, so the state is read again after the
     * lock. The caller makes every Billplz call before this method.
     *
     * @param int                  $order_id
     * @param array<string, mixed> $bill The paid bill.
     * @return string One of the BillplzConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, array $bill): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $outcome = $this->apply_settlement_to_locked_order($order, $bill);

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
     * @param array<string, mixed> $bill The paid bill.
     * @return string One of the BillplzConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, array $bill): string
    {
        $bill_id = $this->field($bill, BillplzConstant::BILL_ID_FIELD);

        if ($this->is_settled($order)) {
            return BillplzConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('Billplz bill %s is paid, but order %d is cancelled. Refund it in the Billplz dashboard.', $bill_id, $order->id));

            return BillplzConstant::OUTCOME_ORDER_CANCELLED;
        }

        $this->store_gateway_data($order, $this->settlement_metadata($bill));

        if (!$this->amount_matches_order($order, $bill)) {
            $this->hold_order($order);
            Log::critical(sprintf(
                'Billplz bill %s does not match order %d: expected %d %s, received amount %s and paid amount %s (sen). The order is on hold. Check it in the Billplz dashboard.',
                $bill_id,
                $order->id,
                (int) $order->invoiced_total,
                strtoupper((string) $order->currency_code),
                $this->field($bill, 'amount'),
                $this->field($bill, 'paid_amount')
            ));

            return BillplzConstant::OUTCOME_HELD;
        }

        OrderManager::set_transaction_id($order->id, $bill_id);
        OrderManager::mark_payment_as_paid($order->id);

        return BillplzConstant::OUTCOME_PAID;
    }

    /**
     * Get the safe bill details to store on the order. No payer data.
     *
     * @param array<string, mixed> $bill The paid bill.
     * @return array<string, string>
     */
    protected function settlement_metadata(array $bill): array
    {
        $metadata = [];

        foreach (BillplzConstant::STORED_PAYMENT_FIELDS as $field) {
            $metadata[$field] = $this->field($bill, $field);
        }

        return $metadata;
    }

    /**
     * Determine whether a bill has the store order's exact total, paid in full, in the currency of
     * Billplz.
     *
     * @param Order                $order
     * @param array<string, mixed> $bill
     * @return bool
     */
    protected function amount_matches_order(Order $order, array $bill): bool
    {
        $expected = (int) $order->invoiced_total;

        return strtoupper((string) $order->currency_code) === BillplzConstant::CURRENCY
            && $this->field($bill, 'amount') === (string) $expected
            && $this->field($bill, 'paid_amount') === (string) $expected;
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
     * Tell core that Billplz has no refund API for bills. The merchant sends the money and completes the refund.
     *
     * @return bool
     */
    public function supports_refund()
    {
        return false;
    }

    /**
     * Refuse a refund. Core up to 1.1.0 does not ask supports_refund() and calls this method.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool
     * @throws Exception Always.
     */
    public function refund(Order $order, Refund $refund)
    {
        throw_anyway(__('Billplz cannot refund through the store. Refund the payment in the Billplz dashboard.', 'kirki-ecommerce-billplz'));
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
     * Get the bill ID of the latest attempt that the order stores.
     *
     * @param Order $order
     * @return string
     */
    protected function stored_bill_id(Order $order): string
    {
        return (string) ($this->stored_gateway_data($order)['bill_id'] ?? '');
    }
}
