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
use Kirki\Ecommerce\Framework\Supports\Facades\Cache;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;
use Kirki\Ecommerce\Framework\Validation\Validator;
use Throwable;

use function Kirki\Ecommerce\Framework\redirect;
use function Kirki\Ecommerce\Framework\throw_anyway;
use function Kirki\Ecommerce\Framework\throw_if;

defined('ABSPATH') || exit;

/**
 * PayTabs payment gateway, using the PT2 Hosted Payment Page.
 *
 * The browser return and a webhook are only hints. An order becomes paid only after the PayTabs
 * Query API reports an authorised sale of the latest attempt, for the order's amount and currency.
 */
class Paytabs extends PaymentProvider
{
    /** The seconds that one request may hold the lock of a refund. */
    const REFUND_LOCK_SECONDS = 30;

    /** @var PaytabsClient|null */
    protected ?PaytabsClient $client = null;

    public function __construct()
    {
        $this->id = 'paytabs';
        $this->settings_key = 'paytabs';
        $this->title = __('PayTabs', 'kirki-ecommerce-paytabs');
        $this->description = __('PayTabs Payment Gateway', 'kirki-ecommerce-paytabs');
        $this->icon = $this->icon_url('paytabs');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    /**
     * Define the admin settings fields. There is no sandbox switch, because test and live profiles
     * use the same host, and the profile selects the mode.
     *
     * @return void
     */
    protected function init_admin_fields()
    {
        $this->set_admin_fields([
            [
                'name' => 'region',
                'label' => __('Region', 'kirki-ecommerce-paytabs'),
                'type' => 'select',
                'required' => true,
                'options' => $this->region_options(),
                'description' => __('The region where your PayTabs account is registered. A server key works only in its own region.', 'kirki-ecommerce-paytabs'),
            ],
            [
                'name' => 'profile_id',
                'label' => __('Profile ID', 'kirki-ecommerce-paytabs'),
                'placeholder' => __('Enter your PayTabs profile ID', 'kirki-ecommerce-paytabs'),
                'type' => 'text',
                'required' => true,
                'description' => __('PayTabs dashboard, then Profile. Use a test profile to test, and a live profile to take real payments.', 'kirki-ecommerce-paytabs'),
            ],
            [
                'name' => 'server_key',
                'label' => __('Server Key', 'kirki-ecommerce-paytabs'),
                'placeholder' => __('Enter your PayTabs server key', 'kirki-ecommerce-paytabs'),
                'type' => 'password',
                'required' => true,
                'description' => __('PayTabs dashboard, then Developers, then Key management. Use the server key of the same profile. Then set up the IPN: in Developers, Payment Notification, add the webhook URL below, select the Default Web format, and select Enable Callback.', 'kirki-ecommerce-paytabs'),
            ],
        ]);
    }

    /**
     * Get the region choices.
     *
     * @return array<int, array{label: string, value: string}>
     */
    protected function region_options(): array
    {
        $labels = [
            'ARE' => __('United Arab Emirates', 'kirki-ecommerce-paytabs'),
            'SAU' => __('Saudi Arabia', 'kirki-ecommerce-paytabs'),
            'EGY' => __('Egypt', 'kirki-ecommerce-paytabs'),
            'OMN' => __('Oman', 'kirki-ecommerce-paytabs'),
            'JOR' => __('Jordan', 'kirki-ecommerce-paytabs'),
            'KWT' => __('Kuwait', 'kirki-ecommerce-paytabs'),
            'QAT' => __('Qatar', 'kirki-ecommerce-paytabs'),
            'IRQ' => __('Iraq', 'kirki-ecommerce-paytabs'),
            'MAR' => __('Morocco', 'kirki-ecommerce-paytabs'),
            'GLOBAL' => __('Global', 'kirki-ecommerce-paytabs'),
        ];

        $options = [];

        foreach ($labels as $value => $label) {
            $options[] = ['label' => $label, 'value' => $value];
        }

        return $options;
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
            'region' => 'sometimes|string',
            'profile_id' => 'sometimes|string',
            'server_key' => 'sometimes|string',
        ])->validate();

        return true;
    }

    /**
     * Sanitize settings. The server key keeps every character, because a text sanitizer removes
     * sequences such as "<a" and changes it.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, [
            'region' => Sanitizer::TEXT,
            'profile_id' => Sanitizer::TEXT,
            'server_key' => Sanitizer::TRIM,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the PayTabs API client of the saved settings.
     *
     * @return PaytabsClient
     * @throws Exception If the region, profile ID or server key is missing.
     */
    protected function get_client(): PaytabsClient
    {
        if ($this->client) {
            return $this->client;
        }

        $region = (string) ($this->settings['region'] ?? '');
        $profile_id = trim((string) ($this->settings['profile_id'] ?? ''));
        $server_key = $this->server_key();

        throw_if(!isset(PaytabsConstant::HOSTS[$region]), __('The PayTabs region is missing.', 'kirki-ecommerce-paytabs'));
        throw_if(!ctype_digit($profile_id), __('The PayTabs profile ID is missing or is not a number.', 'kirki-ecommerce-paytabs'));
        throw_if($server_key === '', __('The PayTabs server key is missing.', 'kirki-ecommerce-paytabs'));

        return $this->client = $this->make_client($region, (int) $profile_id, $server_key);
    }

    /**
     * Create a PayTabs API client.
     *
     * @param string $region     The region.
     * @param int    $profile_id The profile ID.
     * @param string $server_key The server key.
     * @return PaytabsClient
     */
    protected function make_client(string $region, int $profile_id, string $server_key): PaytabsClient
    {
        return new PaytabsClient($region, $profile_id, $server_key);
    }

    /**
     * Get the saved server key, which also signs every message from PayTabs.
     *
     * @return string
     */
    protected function server_key(): string
    {
        $server_key = $this->settings['server_key'] ?? '';

        return is_string($server_key) ? $server_key : '';
    }

    // -------------------------------------------------------------------------
    // Starting a payment
    // -------------------------------------------------------------------------

    /**
     * Create a PayTabs hosted payment page and send the customer to it.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If PayTabs is disabled, a setting is missing, or the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            throw_if(!$this->enabled(), __('PayTabs is not enabled.', 'kirki-ecommerce-paytabs'));

            $client = $this->get_client();
            $reference = $order->id . '-' . bin2hex(random_bytes(PaytabsConstant::RANDOM_REFERENCE_BYTES));
            $page = $client->request((new PaytabsTransactionBuilder($order))->build_sale($reference, $this->return_url_with_argument(), $this->webhook_url()));
            $tran_ref = $this->field($page, 'tran_ref');
            $redirect_url = is_string($page['redirect_url'] ?? null) ? $page['redirect_url'] : '';

            throw_if($tran_ref === '' || stripos($redirect_url, 'https://') !== 0, __('PayTabs did not return a payment page.', 'kirki-ecommerce-paytabs'));

            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'reference' => $reference,
                'tran_ref' => $tran_ref,
                'amount' => (int) $order->invoiced_total,
                'currency' => strtoupper((string) $order->currency_code),
                'region' => (string) $this->settings['region'],
            ]));
        } catch (Exception $e) {
            Log::error(sprintf('PayTabs could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('PayTabs Payment Error: %s', 'kirki-ecommerce-paytabs'), $e->getMessage()), Exception::class, PaytabsConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::REDIRECT,
            'value' => $redirect_url,
        ]);
    }

    /**
     * Get the URL that PayTabs posts the customer back to. The argument tells the browser return
     * from a webhook, because both are a POST to the webhook URL.
     *
     * @return string
     */
    protected function return_url_with_argument(): string
    {
        return add_query_arg([PaytabsConstant::RETURN_ARGUMENT => '1'], $this->webhook_url());
    }

    // -------------------------------------------------------------------------
    // Customer return and webhook
    // -------------------------------------------------------------------------

    /**
     * Handle a POST to the webhook URL: the customer returning from PayTabs, or a webhook.
     *
     * @return bool True if the webhook was handled or ignored on purpose. False gives a client
     *              error, so PayTabs sends it again.
     */
    public function webhook()
    {
        if ((string) Superglobals::query(PaytabsConstant::RETURN_ARGUMENT, '') !== '') {
            // send() ends the request.
            $this->handle_browser_return((array) Superglobals::post())->send();

            return true;
        }

        return $this->handle_notification(
            (string) file_get_contents('php://input'),
            (string) Superglobals::server(PaytabsConstant::SIGNATURE_HEADER, '')
        );
    }

    /**
     * Handle a GET to the webhook URL: a customer returning from PayTabs without a POST.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        if ((string) $request->text(PaytabsConstant::RETURN_ARGUMENT) === '') {
            return null;
        }

        return $this->handle_browser_return((array) Superglobals::query());
    }

    /**
     * Confirm the payment of a browser return, and get the redirect that ends it.
     *
     * A signature that does not match only logs, because the return changes nothing without the
     * answer of the Query API.
     *
     * @param array<string, mixed> $fields The fields that PayTabs posted, not sanitized.
     * @return RedirectResponse
     */
    public function handle_browser_return(array $fields): RedirectResponse
    {
        try {
            $order = $this->find_order_for_reference($this->field($fields, 'cartId'));

            if (!$order) {
                Log::warning('PayTabs return has no matching order.');

                return redirect(home_url(), 303);
            }

            if (!$this->has_valid_return_signature($fields)) {
                Log::warning(sprintf('PayTabs return of order %d has no valid signature.', $order->id));
            }

            $tran_ref = $this->field($fields, 'tranRef');

            if (!preg_match(PaytabsConstant::TRAN_REF_PATTERN, $tran_ref)) {
                $tran_ref = (string) ($this->stored_gateway_data($order)['tran_ref'] ?? '');
            }

            $outcome = $this->confirm_transaction($order, $tran_ref);

            if ($outcome === PaytabsConstant::OUTCOME_UNKNOWN) {
                Log::critical(sprintf('PayTabs payment of order %d has no confirmed result. Check it in the PayTabs dashboard if no webhook arrives.', $order->id));
            }

            return redirect($this->url_for_outcome($order, $outcome), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('PayTabs browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Process a webhook: the IPN, which PayTabs retries, or the callback of a request, which is the
     * fallback for a store with no IPN set up. Both can change an order only through the answer of
     * the Query API.
     *
     * @param string $raw_body  The raw request body.
     * @param string $signature The Signature header.
     * @return bool True if the webhook was handled or ignored on purpose. False when the signature
     *              does not match, or when PayTabs gave no clear result, so PayTabs sends it again.
     */
    public function handle_notification(string $raw_body, string $signature): bool
    {
        $server_key = $this->server_key();

        if ($server_key === '' || !hash_equals(hash_hmac(PaytabsConstant::SIGNATURE_ALGORITHM, $raw_body, $server_key), $signature)) {
            Log::warning('PayTabs webhook has no valid signature.');

            return false;
        }

        $message = json_decode($raw_body, true);
        $message = is_array($message) ? $message : [];
        $reference = $this->field($message, 'cart_id');
        $tran_ref = $this->field($message, 'tran_ref');

        if (!preg_match(PaytabsConstant::TRAN_REF_PATTERN, $tran_ref)) {
            Log::warning('PayTabs webhook has no transaction reference.');

            return true;
        }

        if (preg_match(PaytabsConstant::REFUND_REFERENCE_PATTERN, $reference, $matches)) {
            return $this->confirm_refund((int) $matches[1], $reference, $tran_ref);
        }

        // A refund from the PayTabs dashboard has no refund reference of this store.
        if (strtolower($this->field($message, 'tran_type')) === PaytabsConstant::TRAN_TYPE_REFUND) {
            return $this->confirm_dashboard_refund($tran_ref);
        }

        // Other integrations and older attempts carry no reference of a current attempt.
        $order = $this->find_order_for_reference($reference);

        if (!$order) {
            return true;
        }

        return $this->confirm_transaction($order, $tran_ref) !== PaytabsConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Determine whether the signature of a browser return matches: the HMAC-SHA256 of the other
     * fields that have a value, sorted by name and URL encoded.
     *
     * @param array<string, mixed> $fields The posted fields.
     * @return bool
     */
    protected function has_valid_return_signature(array $fields): bool
    {
        $signature = $fields[PaytabsConstant::SIGNATURE_FIELD] ?? '';
        unset($fields[PaytabsConstant::SIGNATURE_FIELD], $fields[PaytabsConstant::RETURN_ARGUMENT]);
        $fields = array_filter($fields);
        ksort($fields);

        return is_string($signature) && hash_equals(hash_hmac(PaytabsConstant::SIGNATURE_ALGORITHM, http_build_query($fields), $this->server_key()), $signature);
    }

    /**
     * Find the order of an attempt reference, which must equal the value that the order stores.
     *
     * @param string $reference
     * @return Order|null
     */
    protected function find_order_for_reference(string $reference): ?Order
    {
        if (!preg_match(PaytabsConstant::REFERENCE_PATTERN, $reference, $matches)) {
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
     * @param string $outcome One of the PaytabsConstant::OUTCOME_* values.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome): string
    {
        return in_array($outcome, PaytabsConstant::SUCCESS_PAGE_OUTCOMES, true)
            ? Url::get_checkout_success_url($order->uuid)
            : Url::get_checkout_failed_url($order->uuid);
    }

    // -------------------------------------------------------------------------
    // Confirmation and settlement
    // -------------------------------------------------------------------------

    /**
     * Read a transaction from the Query API, and apply its status to the order.
     *
     * @param Order  $order
     * @param string $tran_ref The transaction reference from a return or a webhook.
     * @return string One of the PaytabsConstant::OUTCOME_* values.
     */
    protected function confirm_transaction(Order $order, string $tran_ref): string
    {
        try {
            $transaction = $this->get_client()->query_transaction($tran_ref);
        } catch (PaytabsUnknownResultException $e) {
            return PaytabsConstant::OUTCOME_UNKNOWN;
        } catch (Exception $e) {
            Log::warning(sprintf('PayTabs transaction %s of order %d cannot be read: %s', $tran_ref, $order->id, $e->getMessage()));

            return PaytabsConstant::OUTCOME_NOT_CONFIRMED;
        }

        if (!$this->is_attempt_sale($order, $transaction)) {
            Log::warning(sprintf('PayTabs transaction %s is not the sale of the latest attempt of order %d.', $tran_ref, $order->id));

            return PaytabsConstant::OUTCOME_NOT_CONFIRMED;
        }

        $status = $this->status_of($transaction);

        if ($status === PaytabsConstant::STATUS_AUTHORISED) {
            return $this->settle($order, $transaction);
        }

        if ($status === PaytabsConstant::STATUS_HOLD) {
            return $this->hold_payment($order, $transaction);
        }

        if ($status === PaytabsConstant::STATUS_PENDING) {
            return PaytabsConstant::OUTCOME_PENDING;
        }

        if (in_array($status, PaytabsConstant::FAILED_STATUSES, true)) {
            return $this->resolve_failure($order);
        }

        Log::warning(sprintf('PayTabs transaction %s of order %d has the status %s. The order does not change.', $tran_ref, $order->id, $status));

        return PaytabsConstant::OUTCOME_NOT_CONFIRMED;
    }

    /**
     * Decide a failed payment from every transaction of the attempt, because the customer can have
     * tried again on the PayTabs page.
     *
     * @param Order $order
     * @return string One of the PaytabsConstant::OUTCOME_* values.
     */
    protected function resolve_failure(Order $order): string
    {
        try {
            $transactions = $this->get_client()->query_cart($this->stored_reference($order));
        } catch (PaytabsUnknownResultException $e) {
            return PaytabsConstant::OUTCOME_UNKNOWN;
        } catch (Exception $e) {
            Log::warning(sprintf('PayTabs transactions of order %d cannot be read: %s', $order->id, $e->getMessage()));

            return PaytabsConstant::OUTCOME_NOT_CONFIRMED;
        }

        $sales = array_filter($transactions, fn($transaction) => $this->is_attempt_sale($order, $transaction));
        $is_open = false;
        $has_failed = false;

        foreach ($sales as $sale) {
            $status = $this->status_of($sale);

            if ($status === PaytabsConstant::STATUS_AUTHORISED) {
                return $this->settle($order, $sale);
            }

            if (in_array($status, PaytabsConstant::FAILED_STATUSES, true)) {
                $has_failed = true;
            } else {
                $is_open = true;
            }
        }

        if ($is_open) {
            return PaytabsConstant::OUTCOME_PENDING;
        }

        return $has_failed ? $this->fail_order($order) : PaytabsConstant::OUTCOME_NOT_CONFIRMED;
    }

    /**
     * Determine whether a transaction is a sale of the latest attempt.
     *
     * @param Order                $order
     * @param array<string, mixed> $transaction
     * @return bool
     */
    protected function is_attempt_sale(Order $order, array $transaction): bool
    {
        $reference = $this->stored_reference($order);

        return $reference !== ''
            && hash_equals($reference, $this->field($transaction, 'cart_id'))
            && strtolower($this->field($transaction, 'tran_type')) === PaytabsConstant::TRAN_TYPE_SALE;
    }

    /**
     * Get the status of a transaction.
     *
     * @param array<string, mixed> $transaction
     * @return string
     */
    protected function status_of(array $transaction): string
    {
        $result = is_array($transaction['payment_result'] ?? null) ? $transaction['payment_result'] : [];

        return strtoupper($this->field($result, 'response_status'));
    }

    /**
     * Settle an authorised sale, and report an order that did not update as an unknown result.
     *
     * @param Order                $order
     * @param array<string, mixed> $transaction The authorised sale from the Query API.
     * @return string One of the PaytabsConstant::OUTCOME_* values.
     */
    protected function settle(Order $order, array $transaction): string
    {
        try {
            return $this->apply_settlement($order->id, $transaction);
        } catch (Throwable $e) {
            Log::critical(sprintf('PayTabs transaction %s is authorised, but order %d did not update: %s', $this->field($transaction, 'tran_ref'), $order->id, $e->getMessage()));

            return PaytabsConstant::OUTCOME_UNKNOWN;
        }
    }

    /**
     * Apply an authorised sale to the store order under a row lock.
     *
     * The return and the webhooks can run at the same time, so the state is read again after the
     * lock. The caller makes every PayTabs call before this method.
     *
     * @param int                  $order_id
     * @param array<string, mixed> $transaction The authorised sale.
     * @return string One of the PaytabsConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, array $transaction): string
    {
        return $this->with_locked_order($order_id, function (Order $order) use ($transaction) {
            $tran_ref = $this->field($transaction, 'tran_ref');

            if ($this->is_settled($order)) {
                if ((string) $order->payment_transaction_id !== $tran_ref) {
                    Log::critical(sprintf('PayTabs transaction %s is also authorised for the settled order %d. Check for a double payment in the PayTabs dashboard.', $tran_ref, $order->id));
                }

                return PaytabsConstant::OUTCOME_ALREADY_PAID;
            }

            if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
                Log::critical(sprintf('PayTabs transaction %s is authorised, but order %d is cancelled. Refund it in the PayTabs dashboard.', $tran_ref, $order->id));

                return PaytabsConstant::OUTCOME_ORDER_CANCELLED;
            }

            $this->store_gateway_data($order, $this->settlement_metadata($transaction));

            if (!$this->amount_matches_order($order, $transaction)) {
                $this->hold_order($order);
                Log::critical(sprintf(
                    'PayTabs transaction %s does not match order %d: expected %d %s (minor units), received %s %s. The order is on hold. Check it in the PayTabs dashboard.',
                    $tran_ref,
                    $order->id,
                    (int) $order->invoiced_total,
                    strtoupper((string) $order->currency_code),
                    $this->field($transaction, 'cart_amount'),
                    $this->field($transaction, 'cart_currency')
                ));

                return PaytabsConstant::OUTCOME_HELD;
            }

            OrderManager::set_transaction_id($order->id, $tran_ref);
            OrderManager::mark_payment_as_paid($order->id);

            return PaytabsConstant::OUTCOME_PAID;
        });
    }

    /**
     * Put an order on hold while PayTabs reviews the payment. A later webhook reports the result.
     *
     * @param Order                $order
     * @param array<string, mixed> $transaction The held sale.
     * @return string One of the PaytabsConstant::OUTCOME_* values.
     */
    protected function hold_payment(Order $order, array $transaction): string
    {
        try {
            return $this->with_locked_order($order->id, function (Order $order) use ($transaction) {
                if ($this->is_settled($order)) {
                    return PaytabsConstant::OUTCOME_ALREADY_PAID;
                }

                $this->hold_order($order);
                Log::warning(sprintf('PayTabs holds transaction %s of order %d for review. Check it in the PayTabs dashboard.', $this->field($transaction, 'tran_ref'), $order->id));

                return PaytabsConstant::OUTCOME_HELD;
            });
        } catch (Throwable $e) {
            Log::critical(sprintf('PayTabs could not put order %d on hold: %s', $order->id, $e->getMessage()));

            return PaytabsConstant::OUTCOME_UNKNOWN;
        }
    }

    /**
     * Mark the order payment as failed under the lock, unless another request settled it first.
     *
     * @param Order $order
     * @return string One of the PaytabsConstant::OUTCOME_* values.
     */
    protected function fail_order(Order $order): string
    {
        try {
            return $this->with_locked_order($order->id, function (Order $order) {
                if ($this->is_settled($order)) {
                    return PaytabsConstant::OUTCOME_ALREADY_PAID;
                }

                OrderManager::mark_payment_as_failed($order->id);

                return PaytabsConstant::OUTCOME_FAILED;
            });
        } catch (Throwable $e) {
            Log::critical(sprintf('PayTabs could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return PaytabsConstant::OUTCOME_UNKNOWN;
        }
    }

    /**
     * Run a change on an order inside a transaction that holds its row lock.
     *
     * @param int      $order_id
     * @param callable $change   Gets the order that was read after the lock.
     * @return mixed The return value of the change.
     * @throws Throwable If the change fails. It is rolled back.
     */
    protected function with_locked_order(int $order_id, callable $change)
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $result = $change($this->order_service->find_order_or_fail($order_id));

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();

            throw $e;
        }

        return $result;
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

    /**
     * Get the safe payment details to store on the order. No payer data and no card number.
     *
     * @param array<string, mixed> $transaction The authorised sale.
     * @return array<string, string>
     */
    protected function settlement_metadata(array $transaction): array
    {
        $result = is_array($transaction['payment_result'] ?? null) ? $transaction['payment_result'] : [];
        $info = is_array($transaction['payment_info'] ?? null) ? $transaction['payment_info'] : [];

        return [
            'paid_tran_ref' => $this->field($transaction, 'tran_ref'),
            'status' => $this->field($result, 'response_status'),
            'response_code' => $this->field($result, 'response_code'),
            'paid_amount' => $this->field($transaction, 'cart_amount'),
            'paid_currency' => $this->field($transaction, 'cart_currency'),
            'payment_method' => $this->field($info, 'payment_method'),
            'card_scheme' => $this->field($info, 'card_scheme'),
        ];
    }

    /**
     * Determine whether a transaction has the store order's exact total and currency.
     *
     * @param Order                $order
     * @param array<string, mixed> $transaction
     * @return bool
     */
    protected function amount_matches_order(Order $order, array $transaction): bool
    {
        $amount = $this->field($transaction, 'cart_amount');
        $currency = strtoupper((string) $order->currency_code);

        return is_numeric($amount)
            && strtoupper($this->field($transaction, 'cart_currency')) === $currency
            && Money::to_minor($amount, $currency) === (int) $order->invoiced_total;
    }

    // -------------------------------------------------------------------------
    // Refunds
    // -------------------------------------------------------------------------

    /**
     * Send a refund to PayTabs. An accepted refund stays pending until its webhook completes it.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when PayTabs accepted the refund.
     * @throws Exception If PayTabs did not accept the refund. The refund then gets the status failed.
     */
    public function refund(Order $order, Refund $refund)
    {
        $payment_tran_ref = (string) $order->payment_transaction_id;

        throw_if(!preg_match(PaytabsConstant::TRAN_REF_PATTERN, $payment_tran_ref), __('This order has no PayTabs payment to refund.', 'kirki-ecommerce-paytabs'));

        $minor = (int) $refund->invoiced_amount;
        $reference = sprintf(PaytabsConstant::REFUND_REFERENCE_FORMAT, $order->id, $this->earlier_refund_count($order, $refund), $minor);

        try {
            $transaction = $this->get_client()->request((new PaytabsTransactionBuilder($order))->build_refund($reference, $payment_tran_ref, $minor, $this->webhook_url()));
        } catch (PaytabsUnknownResultException $e) {
            $transaction = $this->find_accepted_refund($reference);
        } catch (PaytabsRejectedException $e) {
            // A duplicate means that an earlier request with this reference reached PayTabs.
            throw_if(
                $e->getCode() !== PaytabsConstant::DUPLICATE_REQUEST_CODE,
                /* translators: %s: error message. */
                sprintf(__('PayTabs Refund Error: %s', 'kirki-ecommerce-paytabs'), $e->getMessage()),
                Exception::class,
                PaytabsConstant::DEFAULT_EXCEPTION_CODE,
                $e
            );

            $transaction = $this->find_accepted_refund($reference);
        }

        $status = $this->status_of($transaction);
        $refund_tran_ref = $this->field($transaction, 'tran_ref');

        $result = (array) ($transaction['payment_result'] ?? []);

        throw_if(
            $status !== '' && !in_array($status, PaytabsConstant::ACCEPTED_REFUND_STATUSES, true),
            /* translators: %s: PayTabs decline reason. */
            sprintf(__('PayTabs declined the refund: %s', 'kirki-ecommerce-paytabs'), $this->field($result, 'response_message'))
        );
        throw_if(
            $status === '' || !preg_match(PaytabsConstant::TRAN_REF_PATTERN, $refund_tran_ref),
            __('PayTabs did not confirm the refund. Check the PayTabs dashboard before you try again.', 'kirki-ecommerce-paytabs')
        );

        $refund->update(['refund_id' => $refund_tran_ref]);

        return true;
    }

    /**
     * Find the accepted refund of a reference, after a refund request with no clear result.
     *
     * @param string $reference The refund reference.
     * @return array<string, mixed> The transaction, or an empty array when none is found.
     */
    protected function find_accepted_refund(string $reference): array
    {
        try {
            $transactions = $this->get_client()->query_cart($reference);
        } catch (Exception $e) {
            return [];
        }

        foreach ($transactions as $transaction) {
            if ($this->is_refund_of_reference($transaction, $reference) && in_array($this->status_of($transaction), PaytabsConstant::ACCEPTED_REFUND_STATUSES, true)) {
                return $transaction;
            }
        }

        return [];
    }

    /**
     * Determine whether a transaction is the refund of a reference.
     *
     * @param array<string, mixed> $transaction
     * @param string               $reference
     * @return bool
     */
    protected function is_refund_of_reference(array $transaction, string $reference): bool
    {
        return hash_equals($reference, $this->field($transaction, 'cart_id'))
            && strtolower($this->field($transaction, 'tran_type')) === PaytabsConstant::TRAN_TYPE_REFUND;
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
     * Complete, fail or record a refund from a refund webhook. The webhook only names the
     * transaction. The status comes from the Query API.
     *
     * The callback and the IPN of one refund can arrive together, so a lock lets only one of them
     * finish it.
     *
     * @param int    $order_id  The store order ID from the refund reference.
     * @param string $reference The refund reference.
     * @param string $tran_ref  The PayTabs reference of the refund.
     * @return bool False when the result is not known yet, so PayTabs sends the webhook again.
     */
    protected function confirm_refund(int $order_id, string $reference, string $tran_ref): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            return true;
        }

        if ($order->payment_provider !== $this->id()) {
            return true;
        }

        try {
            $transaction = $this->get_client()->query_transaction($tran_ref);
        } catch (PaytabsUnknownResultException $e) {
            return false;
        } catch (Exception $e) {
            Log::warning(sprintf('PayTabs refund %s of order %d cannot be read: %s', $tran_ref, $order_id, $e->getMessage()));

            return true;
        }

        if (!$this->is_refund_of_reference($transaction, $reference)) {
            return true;
        }

        $status = $this->status_of($transaction);

        if ($status === PaytabsConstant::STATUS_AUTHORISED) {
            $refund_status = RefundStatus::COMPLETED;
        } elseif (in_array($status, PaytabsConstant::FAILED_STATUSES, true)) {
            $refund_status = RefundStatus::FAILED;
        } else {
            return true;
        }

        try {
            return (bool) Cache::lock('paytabs_refund_' . $tran_ref, static::REFUND_LOCK_SECONDS)->get(function () use ($order_id, $tran_ref, $refund_status, $transaction) {
                $this->finish_refund($order_id, $tran_ref, $refund_status, $transaction);

                return true;
            });
        } catch (Throwable $e) {
            Log::critical(sprintf('PayTabs could not update the refund %s of order %d: %s', $tran_ref, $order_id, $e->getMessage()));

            return false;
        }
    }

    /**
     * Give the refund row of a PayTabs refund the status that PayTabs reports.
     *
     * PayTabs can send the webhook while the request that created the refund is still open. The
     * order lock waits for that request to commit, so the row is there to read. The core refund
     * update opens its own transaction, so it runs after this one.
     *
     * @param int    $order_id
     * @param string $tran_ref      The PayTabs reference of the refund.
     * @param string $refund_status One of the RefundStatus values.
     * @return void
     * @throws Throwable If the update fails.
     */
    protected function finish_refund(int $order_id, string $tran_ref, string $refund_status, array $transaction = []): void
    {
        $refund = $this->with_locked_order($order_id, function (Order $order) use ($tran_ref) {
            foreach ($order->refunds()->get() as $refund) {
                if (hash_equals((string) $refund->refund_id, $tran_ref)) {
                    return $refund;
                }
            }

            return null;
        });

        if ($refund && $refund->status === $refund_status) {
            return;
        }

        if (!$refund) {
            if ($refund_status === RefundStatus::COMPLETED) {
                $this->record_unknown_refund($this->order_service->find_order_or_fail($order_id), $tran_ref, $transaction);
            }

            return;
        }

        OrderManager::update_refund(UpdateRefundPayloadDTO::from_array(array_merge($refund->to_array(), [
            'invoiced_amount' => $refund->invoiced_amount,
            'status' => $refund_status,
        ])));

        if ($refund_status === RefundStatus::FAILED) {
            Log::warning(sprintf('PayTabs declined refund %s of order %d. Check it in the PayTabs dashboard.', $tran_ref, $order_id));
        }
    }

    /**
     * Record a refund that was made in the PayTabs dashboard. The webhook only names the transaction.
     * The order, the amount and the status come from the Query API.
     *
     * @param string $tran_ref The PayTabs reference of the refund.
     * @return bool False when the result is not known yet, so PayTabs sends the webhook again.
     */
    protected function confirm_dashboard_refund(string $tran_ref): bool
    {
        try {
            $transaction = $this->get_client()->query_transaction($tran_ref);
        } catch (PaytabsUnknownResultException $e) {
            return false;
        } catch (Exception $e) {
            Log::warning(sprintf('PayTabs refund %s cannot be read: %s', $tran_ref, $e->getMessage()));

            return true;
        }

        $payment_tran_ref = $this->field($transaction, 'previous_tran_ref');
        $is_done = strtolower($this->field($transaction, 'tran_type')) === PaytabsConstant::TRAN_TYPE_REFUND
            && $this->status_of($transaction) === PaytabsConstant::STATUS_AUTHORISED;
        $order = $is_done && $payment_tran_ref !== '' ? OrderManager::find_by_transaction_id($payment_tran_ref) : null;

        if ($order && $order->payment_provider === $this->id()) {
            $this->record_unknown_refund($order, $tran_ref, $transaction);
        }

        return true;
    }

    /**
     * Record a completed refund that the store does not have.
     *
     * @param Order                $order
     * @param string               $tran_ref    The PayTabs reference of the refund.
     * @param array<string, mixed> $transaction The refund from the Query API.
     * @return void
     */
    protected function record_unknown_refund(Order $order, string $tran_ref, array $transaction): void
    {
        $amount = $this->field($transaction, 'cart_amount');
        $currency = strtoupper($this->field($transaction, 'cart_currency'));

        if (!is_numeric($amount) || $currency !== strtoupper((string) $order->currency_code)) {
            Log::warning(sprintf('PayTabs refund %s of order %d has no amount in the order currency. Check it in the PayTabs dashboard.', $tran_ref, $order->id));

            return;
        }

        OrderManager::record_gateway_refund($order, $tran_ref, Money::to_minor($amount, $currency));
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
}
