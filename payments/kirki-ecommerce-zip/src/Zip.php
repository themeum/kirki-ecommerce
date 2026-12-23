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

defined('ABSPATH') || exit;

/**
 * Zip payment gateway.
 *
 * This class holds the payment rules and nothing that is particular to one Zip API: it talks to a
 * ZipGateway. The browser return and a scheduled check are only hints. An order becomes paid only
 * after Zip reports an approved checkout, the charge is captured, and the amount and currency match
 * the order.
 */
class Zip extends PaymentProvider
{
    /** @var ZipGateway|null */
    protected ?ZipGateway $gateway = null;

    public function __construct()
    {
        $this->id = ZipConstant::PROVIDER_ID;
        $this->settings_key = ZipConstant::PROVIDER_ID;
        $this->title = __('Zip', 'kirki-ecommerce-zip');
        $this->description = __('Zip Payment Gateway', 'kirki-ecommerce-zip');
        $this->icon = $this->icon_url('zip');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    /**
     * Get the currencies of the selected Zip API. The Merchant API lists its own currencies, and the
     * US gateway takes USD.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        return $this->api() === ZipConstant::API_US ? ZipConstant::US_CURRENCIES : ZipConstant::CURRENCIES;
    }

    /**
     * Zip needs no URL in its dashboard: the return URL goes with each checkout.
     *
     * @return bool
     */
    public function has_webhook()
    {
        return false;
    }

    /**
     * Create a Zip checkout and send the customer to the Zip page.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Zip is disabled, the key is missing, or the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Zip is not enabled.', 'kirki-ecommerce-zip'));
            }

            if (!$this->supports_currency((string) $order->currency_code)) {
                throw_anyway($this->currency_unavailable_message((string) $order->currency_code));
            }

            $gateway = $this->get_gateway();
            $attempt = $order->id . '-' . bin2hex(random_bytes(ZipConstant::RANDOM_REFERENCE_BYTES));
            $start = $gateway->start($order, $attempt, $this->urls($attempt));

            if (stripos($start->url, 'https://') !== 0) {
                throw_anyway(__('Zip did not return a checkout page.', 'kirki-ecommerce-zip'));
            }

            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'attempt' => $attempt,
                'handle' => $start->handle,
                'amount' => (int) $order->invoiced_total,
                'currency' => strtoupper((string) $order->currency_code),
            ]));

            // A return that names only the Zip checkout finds the order by it, so the order keeps it as a
            // provisional transaction id. Settlement replaces it with the Zip transaction id. An API
            // whose return carries our attempt reference has no id yet and needs no provisional one.
            if ($start->handle !== '') {
                OrderManager::set_transaction_id($order->id, ZipConstant::CHECKOUT_ID_PREFIX . $this->normalize_handle($start->handle));
            }
        } catch (Exception $e) {
            Log::error(sprintf('Zip could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Zip Payment Error: %s', 'kirki-ecommerce-zip'), $e->getMessage()), Exception::class, ZipConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        if ($gateway->polls()) {
            $this->schedule_payment_check($order->id, $attempt, 0);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::REDIRECT,
            'value' => $start->url,
        ]);
    }

    /**
     * Handle a POST to the webhook URL: a Zip callback.
     *
     * Only an API that sends a callback changes an order here, and only after the signature of the
     * callback matched and Zip's own status call confirmed the order. The Merchant API sends none.
     *
     * @return bool True if the callback was handled or ignored on purpose. False when Zip gave no
     *              clear result, so Zip sends it again.
     */
    public function webhook()
    {
        try {
            $gateway = $this->get_gateway();

            if ($gateway->polls()) {
                return true;
            }

            $signal = $gateway->read_notification(
                (string) file_get_contents('php://input'),
                (string) Superglobals::server(ZipConstant::US_SIGNATURE_SERVER_KEY, '')
            );
        } catch (ZipRejectedException $e) {
            Log::warning(sprintf('A Zip callback was refused: %s', $e->getMessage()));

            return true;
        } catch (Throwable $e) {
            Log::warning(sprintf('A Zip callback could not be read: %s', $e->getMessage()));

            return true;
        }

        if (!$signal) {
            return true;
        }

        $order = $this->find_order($signal);

        if (!$order) {
            Log::info('A Zip callback belongs to no order of this store.');

            return true;
        }

        return $this->process($order, $signal) !== ZipConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Handle a GET to the webhook URL: the customer returning from Zip.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        return $this->handle_browser_return(Superglobals::query(), (string) Superglobals::server(ZipConstant::QUERY_STRING_SERVER_KEY, ''));
    }

    /**
     * Process a browser return, and get the redirect that ends it.
     *
     * @param array<string, mixed> $query     The raw query values of the request.
     * @param string               $raw_query The raw query string, for a signature over the exact names.
     * @return RedirectResponse
     */
    public function handle_browser_return(array $query, string $raw_query = ''): RedirectResponse
    {
        try {
            if ((string) ($query[ZipConstant::RETURN_ARGUMENT] ?? '') === ZipConstant::RETURN_CANCEL) {
                return $this->handle_cancel($query);
            }

            $signal = $this->get_gateway()->read_return($query, $raw_query);
            $order = $this->find_order($signal);

            if (!$order) {
                Log::warning('Zip return has no matching order.');

                return redirect(home_url(), 303);
            }

            $outcome = $this->process($order, $signal);

            if ($outcome === ZipConstant::OUTCOME_UNKNOWN) {
                Log::critical(sprintf('Zip payment of order %d has no confirmed result. The scheduled checks continue.', $order->id));
            }

            return redirect($this->url_for_outcome($order, $outcome), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Zip browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Send a customer who left the Zip page to the failed page. A cancel can be forged, so it changes nothing.
     *
     * @param array<string, mixed> $query The query values of the request.
     * @return RedirectResponse
     */
    protected function handle_cancel(array $query): RedirectResponse
    {
        $attempt = (string) Sanitizer::apply_rule((string) ($query[ZipConstant::ATTEMPT_ARGUMENT] ?? ''), Sanitizer::TEXT);
        $order = $this->find_order_for_attempt($attempt);

        if (!$order) {
            return redirect(home_url(), 303);
        }

        return redirect($this->url_for_outcome($order, $this->is_settled($order) ? ZipConstant::OUTCOME_ALREADY_PAID : ZipConstant::OUTCOME_NOT_CONFIRMED), 303);
    }

    /**
     * Run one scheduled payment check, and schedule the next one if the payment is still open.
     *
     * Zip sends no notification, so these checks recover a return that never arrived.
     *
     * @param int    $order_id
     * @param string $attempt The attempt reference.
     * @param int    $check   The number of this check, from zero.
     * @return void
     */
    public function run_payment_check(int $order_id, string $attempt, int $check): void
    {
        if (!$this->check_payment($order_id, $attempt)) {
            return;
        }

        $next_check = $check + 1;

        if ($next_check >= count(ZipConstant::PAYMENT_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Zip payment %s of order %d is not approved. The scheduled checks have ended.', $attempt, $order_id));

            return;
        }

        $this->schedule_payment_check($order_id, $attempt, $next_check);
    }

    /**
     * Send a refund to Zip. An accepted refund stays pending until the refund job completes it.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when Zip accepted the refund.
     * @throws Exception If Zip did not accept the refund. CreateRefundAction ignores the return value, so only an exception stops the local refund.
     */
    public function refund(Order $order, Refund $refund)
    {
        $transaction_id = (string) $order->payment_transaction_id;

        if ($transaction_id === '' || strpos($transaction_id, ZipConstant::CHECKOUT_ID_PREFIX) === 0) {
            throw_anyway(__('This order has no Zip payment to refund.', 'kirki-ecommerce-zip'));
        }

        $reference = $this->refund_reference($order, $refund);

        try {
            $result = $this->get_gateway()->refund($order, $refund, $reference, ZipConstant::IDEMPOTENCY_PREFIX . substr(hash('sha256', $reference), 0, ZipConstant::IDEMPOTENCY_HASH_LENGTH));
        } catch (ZipUnknownResultException $e) {
            throw_anyway($this->unknown_refund_message(), Exception::class, ZipConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (Exception $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Zip Refund Error: %s', 'kirki-ecommerce-zip'), $e->getMessage()), Exception::class, ZipConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        $refund->update(['refund_id' => $result->id]);
        $this->schedule_refund_check($order->id, (int) $refund->id);

        return true;
    }

    /**
     * Complete a pending refund that Zip accepted.
     *
     * Core sets the order status after refund() returns, so refund() cannot complete the row. Zip
     * has no refund query, so Zip's answer to the refund request is the result.
     *
     * @param int $order_id
     * @param int $refund_id The ID of the refund row.
     * @return void
     */
    public function run_refund_check(int $order_id, int $refund_id): void
    {
        try {
            Cache::lock('zip_refund_' . $refund_id, ZipConstant::REFUND_LOCK_SECONDS)->get(function () use ($order_id, $refund_id) {
                $pending = $this->with_locked_order($order_id, function (Order $order) use ($refund_id) {
                    $refund = OrderManager::get_refund($order, $refund_id);

                    return $refund && $refund->status === RefundStatus::PENDING && !empty($refund->refund_id) ? $refund : null;
                });

                if ($pending) {
                    // update_refund() opens its own transaction, so it runs after the lock is released.
                    OrderManager::update_refund(UpdateRefundPayloadDTO::from_array(array_merge($pending->to_array(), [
                        'invoiced_amount' => $pending->invoiced_amount,
                        'status' => RefundStatus::COMPLETED,
                    ])));
                }

                return true;
            });
        } catch (Throwable $e) {
            Log::critical(sprintf('Zip could not complete refund %d of order %d: %s', $refund_id, $order_id, $e->getMessage()));
        }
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
                'name' => 'api',
                'label' => __('Zip Account Type', 'kirki-ecommerce-zip'),
                'type' => 'select',
                'required' => true,
                'placeholder' => __('Select the type of your Zip account', 'kirki-ecommerce-zip'),
                'options' => [
                    ['label' => __('Zip Merchant API (Australia, New Zealand and other regions)', 'kirki-ecommerce-zip'), 'value' => ZipConstant::API_MERCHANT],
                    ['label' => __('Zip US (United States, USD)', 'kirki-ecommerce-zip'), 'value' => ZipConstant::API_US],
                ],
                'description' => __('Zip gave you either an API key, or a merchant id and a secret key. Select Zip US only if you have a merchant id and a secret key.', 'kirki-ecommerce-zip'),
            ],
            [
                'name' => 'api_key',
                'label' => __('API Key', 'kirki-ecommerce-zip'),
                'placeholder' => __('Enter your Zip API key', 'kirki-ecommerce-zip'),
                'type' => 'password',
                'description' => __('Zip Merchant API only. The private key of your Zip merchant account. Use the sandbox key with Sandbox Mode on, and the live key with it off. Your Zip account must be set up for the currency of your store.', 'kirki-ecommerce-zip'),
            ],
            [
                'name' => 'merchant_id',
                'label' => __('Merchant ID', 'kirki-ecommerce-zip'),
                'placeholder' => __('Enter your Zip merchant id', 'kirki-ecommerce-zip'),
                'type' => 'text',
                'description' => __('Zip US only. The merchant id that Zip gave you.', 'kirki-ecommerce-zip'),
            ],
            [
                'name' => 'secret_key',
                'label' => __('Secret Key', 'kirki-ecommerce-zip'),
                'placeholder' => __('Enter your Zip secret key', 'kirki-ecommerce-zip'),
                'type' => 'password',
                'description' => __('Zip US only. The secret that signs requests and checks the messages of Zip.', 'kirki-ecommerce-zip'),
            ],
            [
                'name' => 'sandbox',
                'label' => __('Sandbox Mode', 'kirki-ecommerce-zip'),
                'type' => 'checkbox',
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
            'api' => 'sometimes|string|in:' . ZipConstant::API_MERCHANT . ',' . ZipConstant::API_US,
            'api_key' => 'sometimes|string',
            'merchant_id' => 'sometimes|string',
            'secret_key' => 'sometimes|string',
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
            'api' => Sanitizer::TEXT,
            'api_key' => Sanitizer::TRIM,
            'merchant_id' => Sanitizer::TRIM,
            'secret_key' => Sanitizer::TRIM,
            'sandbox' => Sanitizer::BOOL,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the Zip API for the saved settings.
     *
     * @return ZipGateway
     * @throws Exception If the API key is missing.
     */
    protected function get_gateway(): ZipGateway
    {
        if (!$this->gateway) {
            $this->gateway = $this->make_gateway();
        }

        return $this->gateway;
    }

    /**
     * Build the gateway that talks to Zip. Tests replace this method.
     *
     * @return ZipGateway
     * @throws Exception If the API key is missing.
     */
    protected function make_gateway(): ZipGateway
    {
        // A missing value means sandbox, so no live call happens before the merchant turns it off.
        $sandbox = (bool) ($this->settings['sandbox'] ?? true);

        if ($this->api() === ZipConstant::API_US) {
            $merchant_id = $this->setting('merchant_id');
            $secret = $this->setting('secret_key');

            if ($merchant_id === '' || $secret === '') {
                throw_anyway(__('Zip credentials are missing.', 'kirki-ecommerce-zip'));
            }

            return new ZipUsGateway(new ZipUsClient($secret, $sandbox), $merchant_id, $secret, $this->webhook_url());
        }

        $api_key = $this->setting('api_key');

        if ($api_key === '') {
            throw_anyway(__('Zip credentials are missing.', 'kirki-ecommerce-zip'));
        }

        return new ZipMerchantGateway(new ZipMerchantClient($api_key, $sandbox));
    }

    /**
     * Get the selected Zip API. A store that never saved the choice uses the Merchant API.
     *
     * @return string One of the ZipConstant::API_* values.
     */
    protected function api(): string
    {
        return ($this->settings['api'] ?? '') === ZipConstant::API_US ? ZipConstant::API_US : ZipConstant::API_MERCHANT;
    }

    /**
     * Get a saved text setting, or an empty string.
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
     * Get the store addresses for one payment. The return address and the callback address are the
     * webhook address: a GET is the customer, and a POST is Zip. The cancel address names the attempt,
     * because the docs do not say what a cancel carries.
     *
     * @param string $attempt The attempt reference.
     * @return ZipUrls
     */
    protected function urls(string $attempt): ZipUrls
    {
        $url = $this->webhook_url();

        return new ZipUrls($url, add_query_arg([ZipConstant::RETURN_ARGUMENT => ZipConstant::RETURN_CANCEL, ZipConstant::ATTEMPT_ARGUMENT => $attempt], $url), $url);
    }

    /**
     * Find the order of a verified signal: by the attempt reference when the signal carries one,
     * otherwise by the Zip checkout id.
     *
     * @param ZipSignal $signal
     * @return Order|null
     */
    protected function find_order(ZipSignal $signal): ?Order
    {
        return $signal->attempt !== '' ? $this->find_order_for_attempt($signal->attempt) : $this->find_order_for_handle($signal->handle);
    }

    /**
     * Find the order of an attempt reference, which must equal the value that the order stores.
     *
     * @param string $attempt
     * @return Order|null
     */
    protected function find_order_for_attempt(string $attempt): ?Order
    {
        if (!preg_match(ZipConstant::REFERENCE_PATTERN, $attempt, $matches)) {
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

        $stored = (string) ($this->stored_gateway_data($order)['attempt'] ?? '');

        return $stored !== '' && hash_equals($stored, $attempt) ? $order : null;
    }

    /**
     * Find the order of a Zip checkout id in a browser return.
     *
     * The order keeps the checkout id as its provisional transaction id and in its payment data.
     * Both must match, so a made-up id finds no order and makes no Zip call.
     *
     * @param string $handle The checkout id in the return.
     * @return Order|null
     */
    protected function find_order_for_handle(string $handle): ?Order
    {
        $handle = $this->normalize_handle($handle);

        if ($handle === '') {
            return null;
        }

        $order = OrderManager::find_by_transaction_id(ZipConstant::CHECKOUT_ID_PREFIX . $handle);

        if (!$order || $order->payment_provider !== $this->id()) {
            return null;
        }

        $stored_handle = $this->normalize_handle((string) ($this->stored_gateway_data($order)['handle'] ?? ''));

        return $stored_handle !== '' && hash_equals($stored_handle, $handle) ? $order : null;
    }

    /**
     * Remove the region prefix of a checkout id ("au-co_..." becomes "co_..."), because the return
     * may leave it out.
     *
     * @param string $handle
     * @return string
     */
    protected function normalize_handle(string $handle): string
    {
        return (string) preg_replace(ZipConstant::REGION_PREFIX_PATTERN, '', $handle);
    }

    /**
     * Read the state of the stored attempt from Zip, and settle or fail the order.
     *
     * @param Order          $order
     * @param ZipSignal|null $signal The browser return, or null for a scheduled check.
     * @return string One of the ZipConstant::OUTCOME_* values.
     */
    protected function process(Order $order, ?ZipSignal $signal): string
    {
        if ($this->is_settled($order)) {
            return ZipConstant::OUTCOME_ALREADY_PAID;
        }

        $data = $this->stored_gateway_data($order);
        $attempt = (string) ($data['attempt'] ?? '');
        $handle = (string) ($data['handle'] ?? '');

        // An API that tells its order id only in a signal has no stored id.
        if ($handle === '' && $signal) {
            $handle = $signal->handle;
        }

        if ($attempt === '' || $handle === '') {
            return ZipConstant::OUTCOME_NOT_CONFIRMED;
        }

        $gateway = $this->get_gateway();

        try {
            $payment = $gateway->lookup($attempt, $handle, $signal);
        } catch (ZipUnknownResultException $e) {
            return ZipConstant::OUTCOME_UNKNOWN;
        } catch (ZipRejectedException $e) {
            Log::warning(sprintf('Zip checkout %s of order %d cannot be read: %s', $handle, $order->id, $e->getMessage()));

            return ZipConstant::OUTCOME_NOT_CONFIRMED;
        }

        if (!hash_equals($attempt, $payment->attempt)) {
            Log::warning(sprintf('Zip checkout %s does not belong to attempt %s of order %d.', $handle, $attempt, $order->id));

            return ZipConstant::OUTCOME_NOT_CONFIRMED;
        }

        if ($payment->state === ZipPayment::STATE_EXPIRED) {
            return $this->fail_order($order);
        }

        if ($payment->state === ZipPayment::STATE_DECLINED) {
            return ZipConstant::OUTCOME_NOT_CONFIRMED;
        }

        if ($payment->state === ZipPayment::STATE_PENDING) {
            return $signal && $signal->is_negative() ? ZipConstant::OUTCOME_NOT_CONFIRMED : ZipConstant::OUTCOME_PENDING;
        }

        if ($payment->state === ZipPayment::STATE_APPROVED) {
            // The charge moves the money, so compare the approved amount with the order first.
            if (!$this->payment_matches_order($order, $payment)) {
                return $this->hold_unmatched($order, $payment, ZipConstant::OUTCOME_HELD);
            }

            $payment = $this->charge($order, $gateway, $payment, $attempt);

            if (!$payment) {
                return ZipConstant::OUTCOME_UNKNOWN;
            }
        }

        if ($payment->state !== ZipPayment::STATE_PAID) {
            Log::critical(sprintf('Zip did not capture the payment of order %d (state %s). Check it in the Zip dashboard.', $order->id, (string) ($payment->fields['state'] ?? '')));

            return ZipConstant::OUTCOME_UNKNOWN;
        }

        try {
            return $this->apply_settlement($order->id, $payment);
        } catch (Throwable $e) {
            Log::critical(sprintf('Zip payment %s is captured, but order %d did not update: %s', $payment->transaction_id, $order->id, $e->getMessage()));

            return ZipConstant::OUTCOME_UNKNOWN;
        }
    }

    /**
     * Charge an approved checkout.
     *
     * @param Order      $order
     * @param ZipGateway $gateway
     * @param ZipPayment $payment The approved payment.
     * @param string     $attempt The attempt reference.
     * @return ZipPayment|null The charged payment, or null when the result is not clear.
     */
    protected function charge(Order $order, ZipGateway $gateway, ZipPayment $payment, string $attempt): ?ZipPayment
    {
        try {
            return $gateway->complete($payment, $attempt);
        } catch (ZipUnknownResultException $e) {
            Log::critical(sprintf('Zip did not confirm the charge of order %d. The scheduled checks continue.', $order->id));
        } catch (ZipRejectedException $e) {
            Log::critical(sprintf('Zip refused the charge of the approved checkout of order %d: %s Check it in the Zip dashboard.', $order->id, $e->getMessage()));
        }

        return null;
    }

    /**
     * Apply a captured payment to the order under a row lock.
     *
     * The return and a check can run at the same time, so the state is read again after the lock.
     * The caller makes every Zip call before this method.
     *
     * @param int        $order_id
     * @param ZipPayment $payment The captured payment.
     * @return string One of the ZipConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, ZipPayment $payment): string
    {
        return $this->with_locked_order($order_id, function (Order $order) use ($payment) {
            if ($this->is_settled($order)) {
                if ((string) $order->payment_transaction_id !== $payment->transaction_id) {
                    Log::critical(sprintf('Zip payment %s is also captured for the settled order %d. Check for a double payment in the Zip dashboard.', $payment->transaction_id, $order->id));
                }

                return ZipConstant::OUTCOME_ALREADY_PAID;
            }

            if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
                Log::critical(sprintf('Zip payment %s is captured, but order %d is cancelled. Refund it in the Zip dashboard.', $payment->transaction_id, $order->id));

                return ZipConstant::OUTCOME_ORDER_CANCELLED;
            }

            $this->store_gateway_data($order, array_intersect_key($payment->fields, array_flip(ZipConstant::STORED_PAYMENT_FIELDS)));

            if (!$this->payment_matches_order($order, $payment)) {
                $this->hold_order($order);
                Log::critical($this->mismatch_message($order, $payment, 'The order is on hold. Check it in the Zip dashboard.'));

                return ZipConstant::OUTCOME_HELD_CAPTURED;
            }

            OrderManager::set_transaction_id($order->id, $payment->transaction_id);
            OrderManager::mark_payment_as_paid($order->id);

            return ZipConstant::OUTCOME_PAID;
        });
    }

    /**
     * Put an order on hold because the approved amount differs, before any money moved.
     *
     * @param Order      $order
     * @param ZipPayment $payment
     * @param string     $outcome The outcome to return.
     * @return string
     */
    protected function hold_unmatched(Order $order, ZipPayment $payment, string $outcome): string
    {
        try {
            $this->with_locked_order($order->id, function (Order $locked) {
                $this->hold_order($locked);
            });
        } catch (Throwable $e) {
            Log::critical(sprintf('Zip could not put order %d on hold: %s', $order->id, $e->getMessage()));
        }

        Log::critical($this->mismatch_message($order, $payment, 'No money moved. The order is on hold.'));

        return $outcome;
    }

    /**
     * Mark the order payment as failed under the lock, unless another request settled it first.
     *
     * Zip ended the checkout without a payment, so this is final.
     *
     * @param Order $order
     * @return string One of the ZipConstant::OUTCOME_* values.
     */
    protected function fail_order(Order $order): string
    {
        try {
            $is_settled = $this->with_locked_order($order->id, function (Order $locked) {
                $settled = $this->is_settled($locked);

                if (!$settled) {
                    OrderManager::mark_payment_as_failed($locked->id);
                }

                return $settled;
            });
        } catch (Throwable $e) {
            Log::critical(sprintf('Zip could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return ZipConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? ZipConstant::OUTCOME_ALREADY_PAID : ZipConstant::OUTCOME_FAILED;
    }

    /**
     * Run a change on an order under a row lock, inside a transaction.
     *
     * @param int      $order_id
     * @param callable $change Gets the order read again after the lock.
     * @return mixed What the change returns.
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
     * Determine whether a payment has the order's exact total and currency.
     *
     * @param Order      $order
     * @param ZipPayment $payment
     * @return bool
     */
    protected function payment_matches_order(Order $order, ZipPayment $payment): bool
    {
        return $payment->currency === strtoupper((string) $order->currency_code) && $payment->amount_minor === (int) $order->invoiced_total;
    }

    /**
     * Get the log message for a payment that does not match its order.
     *
     * @param Order      $order
     * @param ZipPayment $payment
     * @param string     $consequence What happened to the order.
     * @return string
     */
    protected function mismatch_message(Order $order, ZipPayment $payment, string $consequence): string
    {
        $currency = strtoupper((string) $order->currency_code);

        return sprintf(
            'Zip payment %s does not match order %d: expected %s %s, received %s %s. %s',
            $payment->handle,
            $order->id,
            (string) Money::from_minor((int) $order->invoiced_total, $currency)->getAmount(),
            $currency,
            $payment->amount_minor >= 0 ? (string) Money::from_minor($payment->amount_minor, $payment->currency ?: $currency)->getAmount() : 'no amount',
            $payment->currency !== '' ? $payment->currency : 'no currency',
            $consequence
        );
    }

    /**
     * Get the page to send the customer to for an outcome.
     *
     * @param Order  $order
     * @param string $outcome One of the ZipConstant::OUTCOME_* values.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome): string
    {
        return in_array($outcome, ZipConstant::SUCCESS_PAGE_OUTCOMES, true)
            ? Url::get_checkout_success_url($order->uuid)
            : Url::get_checkout_failed_url($order->uuid);
    }

    /**
     * Check one attempt with Zip, and settle the order if the customer approved it.
     *
     * @param int    $order_id
     * @param string $attempt The attempt reference.
     * @return bool True if the payment is still open.
     */
    protected function check_payment(int $order_id, string $attempt): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Zip scheduled check found no order %d.', $order_id));

            return false;
        }

        // A newer attempt replaced this one. Zip charges only when the store asks, so the older
        // checkout is never charged and expires on its own.
        if ($this->is_settled($order) || !hash_equals((string) ($this->stored_gateway_data($order)['attempt'] ?? ''), $attempt)) {
            return false;
        }

        try {
            $outcome = $this->process($order, null);
        } catch (Throwable $e) {
            Log::warning(sprintf('Zip scheduled check for %s has no result: %s', $attempt, $e->getMessage()));

            return true;
        }

        return in_array($outcome, [ZipConstant::OUTCOME_PENDING, ZipConstant::OUTCOME_UNKNOWN, ZipConstant::OUTCOME_NOT_CONFIRMED], true);
    }

    /**
     * Get the refund reference. It is the same when an admin repeats a refund in the same hour after
     * a refund with no clear result, because a thrown exception removes the refund row. Zip then
     * returns its first answer and does not refund twice. A refused refund can be tried again in
     * the next hour, or at once with another amount.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string
     */
    protected function refund_reference(Order $order, Refund $refund): string
    {
        $earlier = 0;

        foreach ($order->refunds()->get() as $row) {
            if ((int) $row->id !== (int) $refund->id) {
                $earlier++;
            }
        }

        return sprintf('%d-%d-%d-%s', $order->id, $earlier, (int) $refund->invoiced_amount, gmdate('YmdH'));
    }

    /**
     * Get the message for a refund with no clear result.
     *
     * @return string
     */
    protected function unknown_refund_message(): string
    {
        return __('Zip did not confirm the refund. Try again in the same hour: a repeat does not refund twice. After that, check the Zip dashboard first.', 'kirki-ecommerce-zip');
    }

    /**
     * Schedule a payment check. A queue error must not stop the payment, so it only writes a log entry.
     *
     * @param int    $order_id
     * @param string $attempt The attempt reference.
     * @param int    $check   The number of the check, from zero.
     * @return void
     */
    protected function schedule_payment_check(int $order_id, string $attempt, int $check): void
    {
        try {
            $this->dispatch_payment_check($order_id, $attempt, $check, ZipConstant::PAYMENT_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Zip could not schedule a check for payment %s: %s', $attempt, $e->getMessage()));
        }
    }

    /**
     * Put a payment check on the queue.
     *
     * @param int    $order_id
     * @param string $attempt The attempt reference.
     * @param int    $check   The number of the check, from zero.
     * @param int    $delay   Seconds to wait.
     * @return void
     */
    protected function dispatch_payment_check(int $order_id, string $attempt, int $check, int $delay): void
    {
        ZipPaymentCheckJob::dispatch($order_id, $attempt, $check)->delay($delay);
    }

    /**
     * Schedule the job that completes an accepted refund. A queue error only writes a log entry.
     *
     * @param int $order_id
     * @param int $refund_id The ID of the refund row.
     * @return void
     */
    protected function schedule_refund_check(int $order_id, int $refund_id): void
    {
        try {
            $this->dispatch_refund_check($order_id, $refund_id, ZipConstant::REFUND_FINISH_DELAY_SECONDS);
        } catch (Throwable $e) {
            Log::error(sprintf('Zip could not schedule the completion of refund %d: %s', $refund_id, $e->getMessage()));
        }
    }

    /**
     * Put the refund job on the queue.
     *
     * @param int $order_id
     * @param int $refund_id The ID of the refund row.
     * @param int $delay     Seconds to wait.
     * @return void
     */
    protected function dispatch_refund_check(int $order_id, int $refund_id, int $delay): void
    {
        ZipRefundCheckJob::dispatch($order_id, $refund_id)->delay($delay);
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
}
