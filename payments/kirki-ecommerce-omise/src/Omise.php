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
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\RedirectResponse;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Http\Superglobals;
use Kirki\Ecommerce\Framework\Route;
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
 * Omise payment gateway, using Omise.js for the card form and the Charges API.
 *
 * The card submission, the browser return, a webhook, and the delayed check are only hints. An
 * order becomes paid only after Omise reports a successful, captured charge that matches the order.
 */
class Omise extends PaymentProvider
{
    /** @var OmiseClient|null */
    protected ?OmiseClient $client = null;

    /** @var array<string, string>|null The QR code of the charge that this request created. */
    protected ?array $qr_payment = null;

    public function __construct()
    {
        $this->id = 'omise';
        $this->settings_key = 'omise';
        $this->title = __('Omise', 'kirki-ecommerce-omise');
        $this->description = __('Omise Payment Gateway', 'kirki-ecommerce-omise');
        $this->icon = $this->icon_url('omise');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    /**
     * Get the currencies that the Omise account accepts for card charges. An empty list means
     * that the account cannot be read, and Omise then decides.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        if (empty($this->settings['secret_key']) || !is_string($this->settings['secret_key'])) {
            return [];
        }

        return $this->account($this->settings['secret_key'])['currencies'];
    }

    /**
     * Read the currencies and the live mode of the account of a Secret Key. A `livemode` of null means
     * that Omise did not tell it.
     *
     * @param string $secret_key
     * @param bool   $fresh      True to skip the cached answer.
     * @return array{currencies: string[], livemode: bool|null}
     */
    protected function account(string $secret_key, bool $fresh = false): array
    {
        $key = 'omise_account_' . md5($secret_key);
        $cached = $fresh ? null : Cache::get($key);

        if (is_array($cached) && array_key_exists('livemode', $cached)) {
            return $cached;
        }

        $account = ['currencies' => [], 'livemode' => null];

        try {
            $response = (new OmiseClient($secret_key))->get_account();
            $account['currencies'] = array_values(array_filter(array_map(function ($currency) {
                return is_string($currency) ? strtoupper($currency) : '';
            }, (array) ($response['supported_currencies'] ?? []))));
            $account['livemode'] = is_bool($response['livemode'] ?? null) ? $response['livemode'] : null;
        } catch (Exception $e) {
            Log::warning(sprintf('Omise could not read the account: %s', $e->getMessage()));
        }

        Cache::put($key, $account, empty($account['currencies']) || $account['livemode'] === null ? OmiseConstant::ACCOUNT_FAILURE_CACHE_SECONDS : OmiseConstant::ACCOUNT_CACHE_SECONDS);

        return $account;
    }

    /**
     * Compare Sandbox Mode with the live mode that Omise reports.
     *
     * @param bool      $sandbox  The Sandbox Mode setting.
     * @param bool|null $livemode The answer of Omise, or null when there is none.
     * @return string The reason to refuse, or an empty string.
     */
    protected function sandbox_error(bool $sandbox, ?bool $livemode): string
    {
        if ($sandbox && $livemode === true) {
            return __('Sandbox Mode is on, but Omise reports a live account. Use your test keys, or turn Sandbox Mode off.', 'kirki-ecommerce-omise');
        }

        if ($sandbox && $livemode === null) {
            return __('Sandbox Mode is on, but Omise cannot confirm that this is a test account. Check the Secret Key and try again.', 'kirki-ecommerce-omise');
        }

        if (!$sandbox && $livemode === false) {
            return __('Sandbox Mode is off, but Omise reports a test account. Turn Sandbox Mode on, or use your live keys.', 'kirki-ecommerce-omise');
        }

        return '';
    }

    /**
     * Start the Omise card form for an order.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Omise is disabled, a key is missing, or the currency is not accepted.
     */
    public function pay(Order $order)
    {
        try {
            $this->assert_can_pay($order);

            $builder = new OmiseTransactionBuilder($order);
            $markup = $this->checkout_markup($order, $this->start_attempt($order, $builder), $builder);
        } catch (Exception $e) {
            Log::error(sprintf('Omise could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Omise Payment Error: %s', 'kirki-ecommerce-omise'), $e->getMessage()), Exception::class, OmiseConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::HTML,
            'value' => $markup,
        ]);
    }

    /**
     * Stop a payment that cannot work: disabled, wrong currency, missing keys, or a Sandbox Mode
     * that does not match the keys.
     *
     * @param Order $order
     * @return void
     * @throws Exception With the reason.
     */
    protected function assert_can_pay(Order $order): void
    {
        if (!$this->enabled()) {
            /* translators: %s: payment method name. */
            throw_anyway(sprintf(__('%s is not enabled.', 'kirki-ecommerce-omise'), $this->title()));
        }

        if (!$this->supports_currency((string) $order->currency_code)) {
            throw_anyway($this->currency_unavailable_message((string) $order->currency_code));
        }

        $this->get_client();

        $mode_error = $this->sandbox_error(!empty($this->settings['sandbox']), $this->account((string) $this->settings['secret_key'])['livemode']);

        if ($mode_error !== '') {
            throw_anyway($mode_error);
        }
    }

    /**
     * Store a new private attempt token on the order, with the amount to pay.
     *
     * @param Order                   $order
     * @param OmiseTransactionBuilder $builder
     * @return string The attempt token.
     */
    protected function start_attempt(Order $order, OmiseTransactionBuilder $builder): string
    {
        $attempt = bin2hex(random_bytes(OmiseConstant::ATTEMPT_BYTES));

        OrderManager::set_payment_metadata($order->id, wp_json_encode([
            'attempt' => $attempt,
            'amount' => $builder->charge_amount(),
            'currency' => $builder->charge_currency(),
        ]));

        return $attempt;
    }

    /**
     * Handle a POST to the webhook URL: the card submission from the checkout page, or an Omise event.
     *
     * @return bool True if the event was handled or ignored on purpose. False gives a client
     *              error, so Omise may send it again.
     */
    public function webhook()
    {
        $return_type = (string) Superglobals::query(OmiseConstant::RETURN_ARGUMENT, '');

        if ($return_type === OmiseConstant::RETURN_CARD) {
            $data = array_merge(Superglobals::query(), Superglobals::post());

            if ($this->field($data, OmiseConstant::SCRIPT_ARGUMENT) !== '') {
                wp_send_json($this->handle_script_submission($data));
            }

            $this->handle_card_submission($data)->send();
        }

        if ($return_type === OmiseConstant::RETURN_STATUS) {
            [$status, $body] = $this->handle_status_request(Superglobals::post());

            wp_send_json($body, $status);
        }

        if ($return_type === OmiseConstant::RETURN_APPLEPAY) {
            $body = json_decode((string) file_get_contents('php://input'), true);
            $validation_url = is_string($body[OmiseConstant::APPLEPAY_URL_FIELD] ?? null)
                ? $body[OmiseConstant::APPLEPAY_URL_FIELD]
                : (string) Superglobals::post(OmiseConstant::APPLEPAY_URL_FIELD, '', Sanitizer::URL);

            [$status, $session] = $this->handle_applepay_validation($validation_url);

            wp_send_json($session, $status);
        }

        if ($return_type !== '') {
            redirect(home_url(), 303)->send();
        }

        $raw_body = (string) file_get_contents('php://input');

        if (!$this->has_valid_signature($raw_body, (string) Superglobals::server(OmiseConstant::SIGNATURE_HEADER, ''), (string) Superglobals::server(OmiseConstant::SIGNATURE_TIMESTAMP_HEADER, ''))) {
            Log::warning('Omise webhook rejected: the signature does not match the Webhook Secret.');

            return false;
        }

        return $this->handle_webhook_event($raw_body);
    }

    /**
     * Get the Apple Pay merchant session that the payment form asks for.
     *
     * @param string $validation_url The URL that Apple gave to the browser.
     * @return array{0: int, 1: array<string, mixed>} The HTTP status and the response body.
     */
    public function handle_applepay_validation(string $validation_url): array
    {
        if (!$this->enabled() || !$this->is_applepay_ready()) {
            return [404, ['message' => __('Apple Pay is not set up.', 'kirki-ecommerce-omise')]];
        }

        if (!OmiseApplePay::is_gateway_url($validation_url)) {
            Log::warning('Omise Apple Pay validation refused: the URL is not an Apple Pay gateway.');

            return [400, ['message' => __('The validation URL is not valid.', 'kirki-ecommerce-omise')]];
        }

        try {
            return [200, $this->applepay()->request_session(
                $validation_url,
                [
                    'merchantIdentifier' => (string) $this->settings['applepay_merchant_id'],
                    'displayName' => (string) get_bloginfo('name'),
                    'initiative' => 'web',
                    'initiativeContext' => (string) wp_parse_url(home_url(), PHP_URL_HOST),
                ],
                OmiseApplePay::normalize_pem((string) $this->settings['applepay_certificate']),
                OmiseApplePay::normalize_pem((string) $this->settings['applepay_private_key'])
            )];
        } catch (Throwable $e) {
            Log::error(sprintf('Omise Apple Pay merchant validation failed: %s', $e->getMessage()));

            return [502, ['message' => __('Apple Pay could not be started.', 'kirki-ecommerce-omise')]];
        }
    }

    /**
     * Determine whether Apple Pay has everything that it needs.
     *
     * @return bool
     */
    protected function is_applepay_ready(): bool
    {
        foreach (['method_applepay', 'applepay_merchant_id', 'applepay_certificate', 'applepay_private_key'] as $name) {
            if (empty($this->settings[$name])) {
                return false;
            }
        }

        return OmiseApplePay::is_supported();
    }

    /**
     * Get the Apple Pay merchant validation client.
     *
     * @return OmiseApplePay
     */
    protected function applepay(): OmiseApplePay
    {
        return new OmiseApplePay();
    }

    /**
     * Check the Omise signature of a webhook. Without a Webhook Secret in the settings, every event passes,
     * because the charge is read from Omise anyway.
     *
     * @param string $raw_body  The raw request body.
     * @param string $signature The Omise-Signature header: one hex signature, or two separated by a comma.
     * @param string $timestamp The Omise-Signature-Timestamp header.
     * @return bool
     */
    public function has_valid_signature(string $raw_body, string $signature, string $timestamp): bool
    {
        $secret = (string) ($this->settings['webhook_secret'] ?? '');

        if ($secret === '') {
            return true;
        }

        $key = base64_decode($secret, true);

        if ($key === false || $signature === '' || $timestamp === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $raw_body, $key);

        foreach (explode(',', $signature) as $given) {
            if (hash_equals($expected, strtolower(trim($given)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Handle a GET to the webhook URL: the customer returning from 3-D Secure.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        if ((string) $request->text(OmiseConstant::RETURN_ARGUMENT) !== OmiseConstant::RETURN_RESULT) {
            return null;
        }

        return $this->handle_browser_return(Superglobals::query());
    }

    /**
     * Create the charge for a card token, and get the redirect that ends the request.
     *
     * @param array<string, mixed> $data The raw values of the request.
     * @return RedirectResponse
     */
    public function handle_card_submission(array $data): RedirectResponse
    {
        try {
            $order = $this->order_for_submission($data);

            if (!$order) {
                return redirect(home_url(), 303);
            }

            $stored_charge = $this->stored_charge_id($order);

            if ($stored_charge !== '' || $this->is_settled($order)) {
                return $this->return_for_stored_charge($order, $stored_charge);
            }

            $token = $this->field($data, OmiseConstant::TOKEN_ARGUMENT);

            $is_source = preg_match(OmiseConstant::SOURCE_PATTERN, $token) === 1;

            if (!$is_source && !preg_match(OmiseConstant::TOKEN_PATTERN, $token)) {
                Log::warning(sprintf('Omise card submission of order %d has no valid card token.', $order->id));

                return redirect(Url::get_checkout_failed_url($order->uuid), 303);
            }

            $source = $is_source ? $this->allowed_source($order, $token) : [];

            if ($source === null) {
                return redirect(Url::get_checkout_failed_url($order->uuid), 303);
            }

            return $this->create_charge_for_order($order, $token, $source);
        } catch (Throwable $e) {
            Log::critical(sprintf('Omise card submission failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Process a submission that the form script sent. It gets the QR code to show, or the page to go to.
     *
     * @param array<string, mixed> $data The raw values of the request.
     * @return array<string, string>
     */
    public function handle_script_submission(array $data): array
    {
        $this->qr_payment = null;
        $response = $this->handle_card_submission($data);

        return $this->qr_payment ?? ['redirect' => $response->get_url()];
    }

    /**
     * Tell the QR popup whether the payment of an order is paid, pending, or failed. Only a request
     * with the private attempt token of the order gets an answer.
     *
     * @param array<string, mixed> $data The raw values of the request.
     * @return array{0: int, 1: array<string, string>} The HTTP status and the response body.
     */
    public function handle_status_request(array $data): array
    {
        try {
            $order = $this->order_for_submission($data);
            $charge_id = $order ? $this->stored_charge_id($order) : '';

            if ($charge_id === '') {
                return [404, []];
            }

            $outcome = $this->is_settled($order)
                ? OmiseConstant::OUTCOME_ALREADY_PAID
                : $this->confirm($order, $this->get_client()->get_charge($charge_id));
        } catch (Throwable $e) {
            Log::warning(sprintf('Omise status request has no result: %s', $e->getMessage()));

            return [200, ['status' => OmiseConstant::POPUP_PENDING]];
        }

        if ($outcome === OmiseConstant::OUTCOME_UNKNOWN) {
            return [200, ['status' => OmiseConstant::POPUP_PENDING]];
        }

        return [200, [
            'status' => in_array($outcome, OmiseConstant::SUCCESS_PAGE_OUTCOMES, true) ? OmiseConstant::POPUP_PAID : OmiseConstant::POPUP_FAILED,
            'url' => $this->url_for_outcome($order, $outcome),
        ]];
    }

    /**
     * Process the return from 3-D Secure, and get the redirect that ends it.
     *
     * @param array<string, mixed> $data The raw values of the request.
     * @return RedirectResponse
     */
    public function handle_browser_return(array $data): RedirectResponse
    {
        try {
            $uuid = $this->field($data, OmiseConstant::ORDER_ARGUMENT);
            $order = $uuid === '' ? null : OrderManager::find_by_uuid($uuid);

            if (!$order || $order->payment_provider !== $this->id() || $this->stored_charge_id($order) === '') {
                return redirect(home_url(), 303);
            }

            return $this->return_for_stored_charge($order, $this->stored_charge_id($order));
        } catch (Throwable $e) {
            Log::critical(sprintf('Omise browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Process an Omise event. Only the charge ID of the event is used, and the charge itself is read from Omise.
     *
     * @param string $raw_body The raw request body.
     * @return bool
     */
    public function handle_webhook_event(string $raw_body): bool
    {
        $event = json_decode($raw_body, true);
        $key = is_array($event) && is_string($event['key'] ?? null) ? $event['key'] : '';
        $charge_id = is_array($event) && is_string($event['data']['id'] ?? null) ? $event['data']['id'] : '';

        if (strpos($key, OmiseConstant::EVENT_CHARGE_PREFIX) !== 0 || !preg_match(OmiseConstant::CHARGE_ID_PATTERN, $charge_id)) {
            return true;
        }

        try {
            $charge = $this->get_client()->get_charge($charge_id);
        } catch (OmiseUnknownResultException $e) {
            Log::warning(sprintf('Omise event %s for charge %s has no result: %s', $key, $charge_id, $e->getMessage()));

            return false;
        } catch (Exception $e) {
            return true;
        }

        $order = $this->order_for_charge($charge);

        if ($order) {
            $this->confirm($order, $charge);
        }

        return true;
    }

    /**
     * Run the delayed payment check. A charge that still has no final result is only logged,
     * because no other check follows.
     *
     * @param int    $order_id
     * @param string $charge_id The Omise charge ID.
     * @return void
     */
    public function run_payment_check(int $order_id, string $charge_id): void
    {
        if ($this->check_payment($order_id, $charge_id)) {
            Log::warning(sprintf('Omise charge %s of order %d has no final result. Check it in the Omise dashboard.', $charge_id, $order_id));
        }
    }

    /**
     * Send a refund to Omise. An accepted refund stays pending until a check completes it.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when Omise accepted the refund.
     * @throws Exception If Omise did not accept the refund. CreateRefundAction ignores the return value, so only an exception stops the local refund.
     */
    public function refund(Order $order, Refund $refund)
    {
        $charge_id = (string) $order->payment_transaction_id;

        if ($charge_id === '') {
            throw_anyway(__('This order has no Omise payment to refund.', 'kirki-ecommerce-omise'));
        }

        $payload = [
            'amount' => (int) $refund->invoiced_amount,
            'metadata' => [OmiseConstant::REFUND_METADATA_KEY => (string) $refund->id],
        ];

        try {
            $response = $this->get_client()->create_refund($charge_id, $payload);
        } catch (OmiseRejectedException $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Omise Refund Error: %s', 'kirki-ecommerce-omise'), $e->getMessage()), Exception::class, OmiseConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (OmiseUnknownResultException $e) {
            $response = $this->find_refund_for_row($charge_id, $refund);

            if ($response === null) {
                throw_anyway($this->unknown_refund_message(), Exception::class, OmiseConstant::DEFAULT_EXCEPTION_CODE, $e);
            }
        }

        $omise_refund_id = (string) ($response['id'] ?? '');

        if ($omise_refund_id === '') {
            throw_anyway($this->unknown_refund_message());
        }

        $refund->update(['refund_id' => $omise_refund_id]);
        $this->schedule_refund_check($order->id, (int) $refund->id, 0);

        return true;
    }

    /**
     * Run one scheduled refund check, and schedule the next one if the refund is not closed.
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

        if ($next_check >= count(OmiseConstant::REFUND_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Omise refund %d of order %d is not closed. Check it in the Omise dashboard.', $refund_id, $order_id));

            return;
        }

        $this->schedule_refund_check($order_id, $refund_id, $next_check);
    }

    /**
     * Get the Omise identifiers of the other payment methods that the form offers.
     *
     * @return string[]
     */
    protected function enabled_methods(): array
    {
        $methods = [];

        foreach (OmiseConstant::METHOD_SETTINGS as $setting => $method) {
            if (empty($this->settings[$setting]) || ($method === OmiseConstant::METHOD_APPLEPAY && !$this->is_applepay_ready())) {
                continue;
            }

            $methods[] = $method;
        }

        return $methods;
    }

    /**
     * Get the Omise.js options of the other payment methods. Empty when every method is off.
     *
     * @return array<string, string>
     */
    protected function method_options(): array
    {
        $methods = $this->enabled_methods();

        if ($methods === []) {
            return [];
        }

        $options = ['otherPaymentMethods' => implode(',', $methods)];
        $merchant_id = (string) ($this->settings['googlepay_merchant_id'] ?? '');

        if ($merchant_id !== '' && in_array(OmiseConstant::METHOD_GOOGLEPAY, $methods, true)) {
            $options['googlepayMerchantId'] = $merchant_id;
        }

        if (in_array(OmiseConstant::METHOD_APPLEPAY, $methods, true)) {
            $options['applepayMerchantId'] = (string) $this->settings['applepay_merchant_id'];
            $options['applepayValidationUrl'] = $this->omise_url(OmiseConstant::RETURN_APPLEPAY);
        }

        return $options;
    }

    /**
     * Read a source from Omise, and get it only if it is of a turned-on method and matches the order.
     *
     * @param Order  $order
     * @param string $source_id The source ID from the browser.
     * @return array<string, mixed>|null Null when the source must not be charged.
     */
    protected function allowed_source(Order $order, string $source_id): ?array
    {
        try {
            $source = $this->get_client()->get_source($source_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Omise could not read the source of order %d: %s', $order->id, $e->getMessage()));

            return null;
        }

        $builder = new OmiseTransactionBuilder($order);

        if (!$this->is_enabled_source_type((string) ($source['type'] ?? ''))) {
            Log::warning(sprintf('Omise source of order %d is of a payment method that is not turned on.', $order->id));

            return null;
        }

        if ((int) ($source['amount'] ?? 0) !== $builder->charge_amount() || strtoupper((string) ($source['currency'] ?? '')) !== $builder->charge_currency()) {
            Log::warning(sprintf('Omise source of order %d does not match the order amount and currency.', $order->id));

            return null;
        }

        return $source;
    }

    /**
     * Determine whether a source type belongs to a turned-on method. An installment source names
     * the bank, and the three Japanese methods share one source type.
     *
     * @param string $type The source type that Omise reports.
     * @return bool
     */
    protected function is_enabled_source_type(string $type): bool
    {
        $methods = array_diff($this->enabled_methods(), OmiseConstant::TOKEN_METHODS);

        if (strpos($type, OmiseConstant::INSTALLMENT_SOURCE_PREFIX) === 0) {
            return in_array(OmiseConstant::METHOD_INSTALLMENT, $methods, true);
        }

        if ($type === OmiseConstant::ECONTEXT_SOURCE) {
            return array_intersect(OmiseConstant::ECONTEXT_METHODS, $methods) !== [];
        }

        return in_array($type, $methods, true);
    }

    /**
     * Get the admin fields of the other payment methods.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function method_fields(): array
    {
        $labels = [
            'method_googlepay' => 'Google Pay',
            'method_applepay' => 'Apple Pay',
            'method_grabpay' => 'GrabPay',
            'method_truemoney' => 'TrueMoney',
            'method_shopeepay' => 'ShopeePay',
            'method_alipay_cn' => 'Alipay CN',
            'method_alipay_hk' => 'Alipay HK',
            'method_gcash' => 'GCash',
            'method_dana' => 'DANA',
            'method_kakaopay' => 'KakaoPay',
            'method_touch_n_go' => "Touch 'n Go",
            'method_rabbit_linepay' => 'Rabbit LINE Pay',
            'method_boost' => 'Boost',
            'method_duitnow_obw' => 'DuitNow Online Banking/Wallets',
            'method_duitnow_qr' => 'DuitNow QR',
            'method_fpx' => 'Malaysia FPX',
            'method_maybank_qr' => 'Maybank QR',
            'method_mobile_banking_bay' => 'Krungsri (KMA)',
            'method_mobile_banking_bbl' => 'Bangkok Bank (Bualuang mBanking)',
            'method_mobile_banking_kbank' => 'KBank (K PLUS)',
            'method_mobile_banking_ktb' => 'Krungthai (KTB NEXT)',
            'method_mobile_banking_scb' => 'SCB (SCB Easy)',
            'method_installment' => __('Installments', 'kirki-ecommerce-omise'),
            'method_konbini' => 'Konbini',
            'method_pay_easy' => 'Pay-easy',
            'method_net_banking' => __('Online Banking (Japan)', 'kirki-ecommerce-omise'),
            'method_promptpay' => 'PromptPay',
            'method_paynow' => 'PayNow',
        ];

        $currencies = [
            'method_boost' => 'MYR',
            'method_duitnow_obw' => 'MYR',
            'method_duitnow_qr' => 'MYR',
            'method_fpx' => 'MYR',
            'method_maybank_qr' => 'MYR',
            'method_mobile_banking_bay' => 'THB',
            'method_mobile_banking_bbl' => 'THB',
            'method_mobile_banking_kbank' => 'THB',
            'method_mobile_banking_ktb' => 'THB',
            'method_mobile_banking_scb' => 'THB',
            'method_installment' => 'THB, MYR',
            'method_konbini' => 'JPY',
            'method_pay_easy' => 'JPY',
            'method_net_banking' => 'JPY',
            'method_promptpay' => 'THB',
            'method_paynow' => 'SGD',
        ];

        $fields = [];

        foreach ($labels as $name => $label) {
            /* translators: %s: payment method name. */
            $description = sprintf(__('Show %s in the payment form. Your Omise account must have it enabled.', 'kirki-ecommerce-omise'), $label);

            if (isset($currencies[$name])) {
                /* translators: %s: currency codes. */
                $description .= ' ' . sprintf(__('Currency: %s.', 'kirki-ecommerce-omise'), $currencies[$name]);
            }

            $fields[] = [
                'name' => $name,
                'label' => $label,
                'type' => 'checkbox',
                'required' => false,
                'description' => $description,
            ];
        }

        return $fields;
    }

    /**
     * Define the admin settings fields.
     *
     * @return void
     */
    protected function init_admin_fields()
    {
        $fields = [
            [
                'name' => 'public_key',
                'label' => __('Public Key', 'kirki-ecommerce-omise'),
                'placeholder' => 'pkey_…',
                'type' => 'text',
                'required' => true,
                'description' => __('Omise dashboard: Keys. Use the test key with Sandbox Mode on, and the live key with it off.', 'kirki-ecommerce-omise'),
            ],
            [
                'name' => 'secret_key',
                'label' => __('Secret Key', 'kirki-ecommerce-omise'),
                'placeholder' => 'skey_…',
                'type' => 'password',
                'required' => true,
                'description' => __('Omise dashboard: Keys. Use the test pair or the live pair together. For 3-D Secure in test mode, ask Omise support to enable it for your account.', 'kirki-ecommerce-omise'),
            ],
            [
                'name' => 'webhook_secret',
                'label' => __('Webhook Secret', 'kirki-ecommerce-omise'),
                'placeholder' => '',
                'type' => 'password',
                'required' => false,
                'description' => __('Optional. Omise dashboard: Webhooks, then Webhook secret. When you set it, the store rejects a webhook that has no valid signature. The test mode and the live mode have different secrets.', 'kirki-ecommerce-omise'),
            ],
        ];

        $google_pay = [
            'name' => 'googlepay_merchant_id',
            'label' => __('Google Pay Merchant ID', 'kirki-ecommerce-omise'),
            'placeholder' => '',
            'type' => 'text',
            'required' => false,
            'description' => __('Needed for live Google Pay payments. Google Pay & Wallet Console shows it.', 'kirki-ecommerce-omise'),
        ];

        $apple_pay = [
            [
                'name' => 'applepay_merchant_id',
                'label' => __('Apple Pay Merchant ID', 'kirki-ecommerce-omise'),
                'placeholder' => 'merchant.…',
                'type' => 'text',
                'required' => false,
                'description' => __('Omise dashboard: Apple Pay. Apple Pay works only for Omise accounts in Singapore.', 'kirki-ecommerce-omise'),
            ],
            [
                'name' => 'applepay_certificate',
                'label' => __('Apple Pay Certificate', 'kirki-ecommerce-omise'),
                'placeholder' => '-----BEGIN CERTIFICATE-----',
                'type' => 'password',
                'required' => false,
                'description' => __('The merchant identity certificate in PEM format. Paste all of the file.', 'kirki-ecommerce-omise'),
            ],
            [
                'name' => 'applepay_private_key',
                'label' => __('Apple Pay Private Key', 'kirki-ecommerce-omise'),
                'placeholder' => '-----BEGIN PRIVATE KEY-----',
                'type' => 'password',
                'required' => false,
                'description' => OmiseApplePay::is_supported()
                    ? __('The private key of that certificate, in PEM format and without a password.', 'kirki-ecommerce-omise')
                    : __('This server has no PHP cURL, so Apple Pay cannot work.', 'kirki-ecommerce-omise'),
            ],
        ];

        $wallet_fields = [
            'method_googlepay' => [$google_pay],
            'method_applepay' => $apple_pay,
        ];

        foreach ($this->method_fields() as $method_field) {
            $fields[] = $method_field;

            foreach ($wallet_fields[$method_field['name']] ?? [] as $wallet_field) {
                $fields[] = $wallet_field + ['show_if' => $method_field['name']];
            }
        }

        foreach (OmiseConstant::OPTION_METHODS as $name => $method) {
            $fields[] = [
                'name' => $name,
                'label' => $method['title'],
                'type' => 'checkbox',
                'required' => false,
                /* translators: 1: payment method name, 2: currency codes. */
                'description' => sprintf(__('Show %1$s as its own option at checkout. Your Omise account must have it enabled. Currency: %2$s.', 'kirki-ecommerce-omise'), $method['title'], implode(', ', $method['currencies'])),
            ];
        }

        $fields[] = [
            'name' => 'sandbox',
            'label' => __('Sandbox Mode', 'kirki-ecommerce-omise'),
            'type' => 'checkbox',
            'required' => false,
            'description' => __('Turn on for test payments. The store asks Omise whether your keys are test keys, and refuses payments when this does not match.', 'kirki-ecommerce-omise'),
        ];

        $this->set_admin_fields($fields);
    }

    /**
     * Validate settings, including the key types.
     *
     * @param array $settings
     * @return bool
     * @throws ValidationException When a setting is invalid.
     */
    protected function validate_settings(array $settings)
    {
        parent::validate_settings($settings);

        Validator::make($settings, array_merge(array_fill_keys(array_keys(OmiseConstant::METHOD_SETTINGS + OmiseConstant::OPTION_METHODS), 'sometimes|boolean'), [
            'sandbox' => 'sometimes|boolean',
            'public_key' => 'sometimes|string',
            'secret_key' => 'sometimes|string',
            'webhook_secret' => 'sometimes|string',
            'googlepay_merchant_id' => 'sometimes|string',
            'applepay_merchant_id' => 'sometimes|string',
            'applepay_certificate' => 'sometimes|string',
            'applepay_private_key' => 'sometimes|string',
        ]))->validate();

        $applepay_on = !empty($settings['method_applepay'] ?? $this->settings['method_applepay'] ?? false);
        $certificate = (string) ($settings['applepay_certificate'] ?? '');
        $private_key = (string) ($settings['applepay_private_key'] ?? '');

        if ($applepay_on && $certificate !== '' && $private_key !== '' && !OmiseApplePay::key_matches(OmiseApplePay::normalize_pem($certificate), OmiseApplePay::normalize_pem($private_key))) {
            throw ValidationException::with_errors([
                'applepay_private_key' => [__('The Apple Pay Private Key does not match the certificate. Paste both PEM files again.', 'kirki-ecommerce-omise')], // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught centrally in Route.php; ApiExceptionHandler puts the message into a JSON response (HTML-escaping would corrupt it) and SiteExceptionHandler already calls esc_html() once before wp_die().
            ]);
        }

        $public_key = (string) ($settings['public_key'] ?? '');
        $secret_key = (string) ($settings['secret_key'] ?? '');
        $webhook_secret = (string) ($settings['webhook_secret'] ?? '');

        if ($webhook_secret !== '' && base64_decode($webhook_secret, true) === false) {
            throw ValidationException::with_errors([
                'webhook_secret' => [__('The Webhook Secret is not valid. Copy it again from the Omise dashboard.', 'kirki-ecommerce-omise')], // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught centrally in Route.php; ApiExceptionHandler puts the message into a JSON response (HTML-escaping would corrupt it) and SiteExceptionHandler already calls esc_html() once before wp_die().
            ]);
        }

        if ($public_key !== '' && strpos($public_key, OmiseConstant::KEY_PREFIX_PUBLIC) !== 0) {
            throw ValidationException::with_errors([
                'public_key' => [__('The Public Key must start with pkey_.', 'kirki-ecommerce-omise')], // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught centrally in Route.php; ApiExceptionHandler puts the message into a JSON response (HTML-escaping would corrupt it) and SiteExceptionHandler already calls esc_html() once before wp_die().
            ]);
        }

        if ($secret_key !== '' && strpos($secret_key, OmiseConstant::KEY_PREFIX_SECRET) !== 0) {
            throw ValidationException::with_errors([
                'secret_key' => [__('The Secret Key must start with skey_.', 'kirki-ecommerce-omise')], // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught centrally in Route.php; ApiExceptionHandler puts the message into a JSON response (HTML-escaping would corrupt it) and SiteExceptionHandler already calls esc_html() once before wp_die().
            ]);
        }

        $this->validate_sandbox_mode($settings);

        return true;
    }

    /**
     * Ask Omise whether the Secret Key matches Sandbox Mode. A value that is not in the save is read
     * from the stored settings.
     *
     * @param array $settings The settings to save.
     * @return void
     * @throws ValidationException When Sandbox Mode does not match the account.
     */
    protected function validate_sandbox_mode(array $settings): void
    {
        if (!array_key_exists('secret_key', $settings) && !array_key_exists('sandbox', $settings)) {
            return;
        }

        $secret_key = (string) ($settings['secret_key'] ?? $this->settings['secret_key'] ?? '');

        if ($secret_key === '') {
            return;
        }

        $error = $this->sandbox_error(!empty($settings['sandbox'] ?? $this->settings['sandbox'] ?? false), $this->account($secret_key, true)['livemode']);

        if ($error !== '') {
            throw ValidationException::with_errors([
                'sandbox' => [$error], // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught centrally in Route.php; ApiExceptionHandler puts the message into a JSON response (HTML-escaping would corrupt it) and SiteExceptionHandler already calls esc_html() once before wp_die().
            ]);
        }
    }

    /**
     * Sanitize settings. The keys keep every character, because a text sanitizer changes a key.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, array_merge(array_fill_keys(array_keys(OmiseConstant::METHOD_SETTINGS + OmiseConstant::OPTION_METHODS), Sanitizer::BOOL), [
            'sandbox' => Sanitizer::BOOL,
            'public_key' => Sanitizer::TRIM,
            'secret_key' => Sanitizer::TRIM,
            'webhook_secret' => Sanitizer::TRIM,
            'googlepay_merchant_id' => Sanitizer::TRIM,
            'applepay_merchant_id' => Sanitizer::TRIM,
            'applepay_certificate' => Sanitizer::TRIM,
            'applepay_private_key' => Sanitizer::TRIM,
        ]))->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the Omise API client.
     *
     * @return OmiseClient
     * @throws Exception If a key is missing.
     */
    protected function get_client(): OmiseClient
    {
        if ($this->client) {
            return $this->client;
        }

        foreach (['public_key', 'secret_key'] as $name) {
            if (empty($this->settings[$name]) || !is_string($this->settings[$name])) {
                throw_anyway(__('Omise keys are missing.', 'kirki-ecommerce-omise'));
            }
        }

        return $this->client = new OmiseClient((string) $this->settings['secret_key']);
    }

    /**
     * Get a URL on the webhook route with the return argument that tells the request type.
     *
     * @param string               $return_type One of the OmiseConstant::RETURN_* values.
     * @param array<string, mixed> $arguments   More query arguments.
     * @return string
     */
    protected function omise_url(string $return_type, array $arguments = []): string
    {
        return add_query_arg(array_merge([OmiseConstant::RETURN_ARGUMENT => $return_type], $arguments), $this->webhook_url());
    }

    /**
     * Get a URL for a request that the browser script sends. It stays on the store's own address,
     * unlike webhook_url(), which a development override can move to another host.
     *
     * @param string $return_type One of the OmiseConstant::RETURN_* values.
     * @return string
     */
    protected function script_url(string $return_type): string
    {
        return add_query_arg([OmiseConstant::RETURN_ARGUMENT => $return_type], Route::url('payment/webhook/' . $this->id()));
    }

    /**
     * Build the markup that loads Omise.js and opens the card form.
     *
     * @param Order                    $order
     * @param string                   $attempt The private attempt token of this payment.
     * @param OmiseTransactionBuilder  $builder
     * @return string
     */
    protected function checkout_markup(Order $order, string $attempt, OmiseTransactionBuilder $builder): string
    {
        $config = [
            'publicKey' => (string) $this->settings['public_key'],
            'amount' => $builder->charge_amount(),
            'currency' => $builder->charge_currency(),
            'locale' => $this->checkout_language(),
            'submitUrl' => $this->omise_url(OmiseConstant::RETURN_CARD),
            'failedUrl' => Url::get_checkout_failed_url($order->uuid),
            'fields' => [
                OmiseConstant::ORDER_ARGUMENT => (string) $order->uuid,
                OmiseConstant::ATTEMPT_ARGUMENT => $attempt,
            ],
            'tokenField' => OmiseConstant::TOKEN_ARGUMENT,
            'style' => OmiseConstant::FORM_STYLE,
        ];

        $method_options = $this->method_options();

        if ($method_options !== []) {
            $config['methodOptions'] = $method_options;
        }

        $has_qr = array_intersect(OmiseConstant::QR_METHODS, $this->enabled_methods()) !== [];

        if ($has_qr) {
            $config['qr'] = array_merge(OmiseQrPopup::settings($order, $attempt), [
                'submitUrl' => $this->script_url(OmiseConstant::RETURN_CARD),
                'scriptField' => OmiseConstant::SCRIPT_ARGUMENT,
            ]);
        }

        $script = 'try {'
            . 'var config = %s; var submitted = false;'
            . 'OmiseCard.configure({ publicKey: config.publicKey });'
            . 'OmiseCard.open(Object.assign({'
            . 'amount: config.amount, currency: config.currency, locale: config.locale, style: config.style,'
            . 'onCreateTokenSuccess: function (token) {'
            . 'submitted = true;'
            . 'var fields = Object.assign({}, config.fields); fields[config.tokenField] = token;'
            . 'if (config.qr && token.indexOf("src_") === 0) {'
            . 'fields[config.qr.scriptField] = "1";'
            . 'fetch(config.qr.submitUrl, { method: "POST", body: new URLSearchParams(fields) })'
            . '.then(function (response) { return response.json(); })'
            . '.then(function (payment) { if (payment.qr) { kirkiEcommerceOmiseQr(config.qr, payment); } else { window.location.href = payment.redirect || config.failedUrl; } })'
            . '.catch(function () { window.location.href = config.failedUrl; });'
            . 'return;'
            . '}'
            . 'var form = document.createElement("form"); form.method = "POST"; form.action = config.submitUrl;'
            . 'Object.keys(fields).forEach(function (name) {'
            . 'var input = document.createElement("input"); input.type = "hidden"; input.name = name; input.value = fields[name]; form.appendChild(input);'
            . '});'
            . 'document.body.appendChild(form); form.submit();'
            . '},'
            . 'onFormClosed: function () { if (!submitted) { window.location.href = config.failedUrl; } }'
            . '}, config.methodOptions));'
            . '} catch (error) { console.error("Omise: " + (error && error.message ? error.message : error)); }';

        return sprintf(
            '<script src="%s"></script><script>%s</script>',
            esc_url(OmiseConstant::SCRIPT_URL),
            ($has_qr ? OmiseQrPopup::script() : '') . sprintf($script, OmiseQrPopup::encode($config))
        );
    }

    /**
     * Get the Omise.js language: the site language when Omise.js has it, otherwise English.
     *
     * @return string
     */
    protected function checkout_language(): string
    {
        $language = substr((string) get_locale(), 0, 2);

        return in_array($language, OmiseConstant::LOCALES, true) ? $language : OmiseConstant::DEFAULT_LOCALE;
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
     * Get the order of a card submission, if it is an unsettled Omise order and the attempt token matches.
     *
     * @param array<string, mixed> $data The raw values of the request.
     * @return Order|null
     */
    protected function order_for_submission(array $data): ?Order
    {
        $uuid = $this->field($data, OmiseConstant::ORDER_ARGUMENT);
        $attempt = $this->field($data, OmiseConstant::ATTEMPT_ARGUMENT);
        $order = $uuid === '' ? null : OrderManager::find_by_uuid($uuid);
        $stored = $order ? $this->stored_attempt($order) : '';

        if (!$order || $order->payment_provider !== $this->id() || $stored === '' || !hash_equals($stored, $attempt)) {
            Log::warning('Omise card submission does not match an order and its attempt.');

            return null;
        }

        return $order;
    }

    /**
     * Create the charge of an order for a card token, and get the redirect for the result.
     *
     * @param Order                       $order
     * @param string|array<string, mixed> $payment The single-use card token, the source ID, or a new source.
     * @param array<string, mixed>        $source  The source of a source ID, as Omise reports it.
     * @return RedirectResponse
     */
    protected function create_charge_for_order(Order $order, $payment, array $source = []): RedirectResponse
    {
        $attempt = $this->stored_attempt($order);
        $webhook_url = $this->webhook_url();
        $fields = (new OmiseTransactionBuilder($order))->build_charge(
            $payment,
            $attempt,
            $this->omise_url(OmiseConstant::RETURN_RESULT, [OmiseConstant::ORDER_ARGUMENT => (string) $order->uuid]),
            strpos($webhook_url, 'https://') === 0 ? $webhook_url : null
        );

        if (strpos((string) ($source['type'] ?? ''), OmiseConstant::INSTALLMENT_SOURCE_PREFIX) === 0 && is_bool($source['zero_interest_installments'] ?? null)) {
            $fields['zero_interest_installments'] = $source['zero_interest_installments'];
        }

        try {
            $charge = $this->get_client()->create_charge($fields);
        } catch (OmiseRejectedException $e) {
            Log::warning(sprintf('Omise refused the charge of order %d: %s', $order->id, $e->getMessage()));
            $this->fail_order($order);

            return redirect(Url::get_checkout_failed_url($order->uuid), 303);
        } catch (OmiseUnknownResultException $e) {
            Log::critical(sprintf('Omise charge of order %d has no result. Check the Omise dashboard for the reference %s.', $order->id, OmiseTransactionBuilder::ref_id($order, $attempt)));

            return redirect(Url::get_checkout_success_url($order->uuid), 303);
        }

        $charge_id = (string) ($charge['id'] ?? '');

        if (!preg_match(OmiseConstant::CHARGE_ID_PATTERN, $charge_id)) {
            Log::critical(sprintf('Omise charge of order %d has no charge ID. Check the Omise dashboard for the reference %s.', $order->id, OmiseTransactionBuilder::ref_id($order, $attempt)));

            return redirect(Url::get_checkout_success_url($order->uuid), 303);
        }

        $this->store_gateway_data($order, ['charge_id' => $charge_id]);
        $this->schedule_payment_check($order->id, $charge_id);

        $authorize_uri = (string) ($charge['authorize_uri'] ?? '');
        $is_pending = ($charge['status'] ?? '') === OmiseConstant::STATUS_PENDING;
        $this->qr_payment = $is_pending ? OmiseQrPopup::payment($order, $charge, $this->script_url(OmiseConstant::RETURN_STATUS)) : null;

        if ($is_pending && $this->qr_payment === null && strpos($authorize_uri, 'https://') === 0) {
            $this->allow_redirect_to($authorize_uri);

            return redirect($authorize_uri, 303);
        }

        return redirect($this->url_for_outcome($order, $this->confirm($order, $charge)), 303);
    }

    /**
     * Let this request redirect to the host of the Omise payment page. The framework redirect uses
     * wp_safe_redirect(), which otherwise sends the shopper to wp-admin.
     *
     * @param string $url The `authorize_uri` that Omise returned.
     * @return void
     */
    protected function allow_redirect_to(string $url): void
    {
        $host = (string) wp_parse_url($url, PHP_URL_HOST);

        add_filter('allowed_redirect_hosts', function ($hosts) use ($host) {
            return array_merge((array) $hosts, [$host]);
        });
    }

    /**
     * Read the stored charge from Omise, confirm it, and get the redirect for the result.
     *
     * @param Order  $order
     * @param string $charge_id The stored charge ID. An empty value means no charge exists.
     * @return RedirectResponse
     */
    protected function return_for_stored_charge(Order $order, string $charge_id): RedirectResponse
    {
        if ($charge_id === '') {
            return redirect(Url::get_checkout_success_url($order->uuid), 303);
        }

        try {
            $charge = $this->get_client()->get_charge($charge_id);
        } catch (OmiseUnknownResultException $e) {
            Log::critical(sprintf('Omise charge %s of order %d has no result. A check is scheduled.', $charge_id, $order->id));
            $this->schedule_payment_check($order->id, $charge_id);

            return redirect(Url::get_checkout_success_url($order->uuid), 303);
        } catch (OmiseRejectedException $e) {
            Log::warning(sprintf('Omise could not read charge %s of order %d: %s', $charge_id, $order->id, $e->getMessage()));

            return redirect(home_url(), 303);
        }

        $outcome = $this->confirm($order, $charge);

        if ($outcome === OmiseConstant::OUTCOME_UNKNOWN) {
            Log::critical(sprintf('Omise charge %s of order %d has no final result. A check is scheduled.', $charge_id, $order->id));
            $this->schedule_payment_check($order->id, $charge_id);
        }

        return redirect($this->url_for_outcome($order, $outcome), 303);
    }

    /**
     * Get the order that a charge belongs to, from the metadata that the store sent with the charge.
     *
     * @param array<string, mixed> $charge The Omise charge.
     * @return Order|null
     */
    protected function order_for_charge(array $charge): ?Order
    {
        $order_id = $charge['metadata']['order_id'] ?? '';

        if (!is_scalar($order_id) || !ctype_digit((string) $order_id)) {
            return null;
        }

        try {
            $order = $this->order_service->find_order_or_fail((int) $order_id);
        } catch (Exception $e) {
            return null;
        }

        $is_own = $order->payment_provider === $this->id()
            || ($this->id() === OmiseConstant::PROVIDER_ID && in_array($order->payment_provider, array_column(OmiseConstant::OPTION_METHODS, 'id'), true));

        return $is_own ? $order : null;
    }

    /**
     * Confirm a charge against an order, and settle or fail the order. The charge must come
     * from a read of Omise, never from the browser.
     *
     * @param Order                $order
     * @param array<string, mixed> $charge The Omise charge.
     * @return string One of the OmiseConstant::OUTCOME_* values.
     */
    protected function confirm(Order $order, array $charge): string
    {
        $charge_attempt = is_string($charge['metadata']['attempt'] ?? null) ? $charge['metadata']['attempt'] : '';
        $stored_attempt = $this->stored_attempt($order);

        if ($stored_attempt === '' || !hash_equals($stored_attempt, $charge_attempt)) {
            Log::warning(sprintf('Omise charge %s does not belong to the payment attempt of order %d.', (string) ($charge['id'] ?? ''), $order->id));

            return OmiseConstant::OUTCOME_NOT_CONFIRMED;
        }

        $status = (string) ($charge['status'] ?? '');

        if ($status === OmiseConstant::STATUS_SUCCESSFUL && ($charge['paid'] ?? false) === true) {
            return $this->apply_settlement($order->id, $charge);
        }

        if (in_array($status, OmiseConstant::FINAL_FAILURE_STATUSES, true)) {
            return $this->fail_order($order);
        }

        return OmiseConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Settle an order under the lock, and re-read it first.
     *
     * @param int                  $order_id
     * @param array<string, mixed> $charge   The successful, paid charge.
     * @return string One of the OmiseConstant::OUTCOME_* values.
     * @throws Throwable If the settlement fails. The transaction is rolled back first.
     */
    protected function apply_settlement(int $order_id, array $charge): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $outcome = $this->apply_settlement_to_locked_order($order, $charge);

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
     * @param array<string, mixed> $charge The successful, paid charge.
     * @return string One of the OmiseConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, array $charge): string
    {
        $charge_id = (string) $charge['id'];

        if ($this->is_settled($order)) {
            if ((string) $order->payment_transaction_id !== $charge_id) {
                Log::critical(sprintf('Omise charge %s also succeeded for the settled order %d. Check for a double payment in the Omise dashboard.', $charge_id, $order->id));
            }

            return OmiseConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('Omise charge %s succeeded, but order %d is cancelled. Refund it in the Omise dashboard.', $charge_id, $order->id));

            return OmiseConstant::OUTCOME_CANCELLED;
        }

        $this->store_gateway_data($order, [
            'charge_id' => $charge_id,
            'amount' => (int) ($charge['amount'] ?? 0),
            'currency' => strtoupper((string) ($charge['currency'] ?? '')),
        ]);

        if (!$this->amount_matches_order($order, $charge)) {
            $this->hold_order($order);
            Log::critical(sprintf(
                'Omise charge %s does not match order %d: expected %d %s, received %s %s.',
                $charge_id,
                $order->id,
                (int) $order->invoiced_total,
                strtoupper((string) $order->currency_code),
                is_numeric($charge['amount'] ?? null) ? (string) $charge['amount'] : 'no amount',
                (string) ($charge['currency'] ?? 'no currency')
            ));

            return OmiseConstant::OUTCOME_HELD;
        }

        OrderManager::set_transaction_id($order->id, $charge_id);
        OrderManager::mark_payment_as_paid($order->id);

        return OmiseConstant::OUTCOME_PAID;
    }

    /**
     * Mark the order payment as failed under the lock, unless another request settled it first.
     *
     * @param Order $order
     * @return string One of the OmiseConstant::OUTCOME_* values.
     */
    protected function fail_order(Order $order): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order->id);
            $locked = $this->order_service->find_order_or_fail($order->id);
            $is_settled = $this->is_settled($locked);

            if (!$is_settled && $locked->payment_status !== PaymentStatus::FAILED) {
                OrderManager::mark_payment_as_failed($order->id);
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            Log::critical(sprintf('Omise could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return OmiseConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? OmiseConstant::OUTCOME_ALREADY_PAID : OmiseConstant::OUTCOME_FAILED;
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
     * Determine whether a charge has the exact total and currency of the order.
     *
     * @param Order                $order
     * @param array<string, mixed> $charge The Omise charge.
     * @return bool
     */
    protected function amount_matches_order(Order $order, array $charge): bool
    {
        return is_numeric($charge['amount'] ?? null)
            && (int) $charge['amount'] === (int) $order->invoiced_total
            && strtoupper((string) ($charge['currency'] ?? '')) === strtoupper((string) $order->currency_code);
    }

    /**
     * Get the page to send the customer to for an outcome.
     *
     * @param Order  $order
     * @param string $outcome One of the OmiseConstant::OUTCOME_* values.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome): string
    {
        return in_array($outcome, OmiseConstant::SUCCESS_PAGE_OUTCOMES, true)
            ? Url::get_checkout_success_url($order->uuid)
            : Url::get_checkout_failed_url($order->uuid);
    }

    /**
     * Check one charge, and settle or fail the order if Omise gives a final answer.
     *
     * @param int    $order_id
     * @param string $charge_id The Omise charge ID.
     * @return bool True if the payment is still unresolved.
     */
    protected function check_payment(int $order_id, string $charge_id): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            return false;
        }

        if ($this->is_settled($order) || $this->stored_charge_id($order) !== $charge_id) {
            return false;
        }

        try {
            $charge = $this->get_client()->get_charge($charge_id);
        } catch (OmiseRejectedException $e) {
            Log::warning(sprintf('Omise could not read charge %s of order %d: %s', $charge_id, $order_id, $e->getMessage()));

            return false;
        } catch (Exception $e) {
            Log::warning(sprintf('Omise check of charge %s has no result: %s', $charge_id, $e->getMessage()));

            return true;
        }

        return $this->confirm($order, $charge) === OmiseConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Find the refund that an unclear refund call may have made, from the refund row ID in its metadata.
     *
     * @param string $charge_id
     * @param Refund $refund
     * @return array<string, mixed>|null
     */
    protected function find_refund_for_row(string $charge_id, Refund $refund): ?array
    {
        try {
            $refunds = $this->get_client()->list_refunds($charge_id);
        } catch (Exception $e) {
            return null;
        }

        foreach ((array) ($refunds['data'] ?? []) as $candidate) {
            if (is_array($candidate) && (string) ($candidate['metadata'][OmiseConstant::REFUND_METADATA_KEY] ?? '') === (string) $refund->id) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Check one pending refund, and complete it when Omise reports it closed.
     *
     * @param int $order_id
     * @param int $refund_id The ID of the refund row.
     * @return bool True if the refund is still not closed.
     */
    protected function check_refund(int $order_id, int $refund_id): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            return false;
        }

        $refund = OrderManager::get_refund($order, $refund_id);

        if (!$refund || $refund->status !== RefundStatus::PENDING || empty($refund->refund_id) || (string) $order->payment_transaction_id === '') {
            return false;
        }

        try {
            $omise_refund = $this->get_client()->get_refund((string) $order->payment_transaction_id, (string) $refund->refund_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Omise refund check for refund %d has no result: %s', $refund_id, $e->getMessage()));

            return true;
        }

        if (($omise_refund['status'] ?? '') !== OmiseConstant::REFUND_STATUS_CLOSED) {
            return true;
        }

        OrderManager::update_refund(UpdateRefundPayloadDTO::from_array(array_merge($refund->to_array(), [
            'invoiced_amount' => $refund->invoiced_amount,
            'status' => RefundStatus::COMPLETED,
        ])));

        return false;
    }

    /**
     * Get the message for a refund with no clear result.
     *
     * @return string
     */
    protected function unknown_refund_message(): string
    {
        return __('Omise did not confirm the refund. Check the Omise dashboard before you try again.', 'kirki-ecommerce-omise');
    }

    /**
     * Schedule a payment check. A queue error must not stop the payment, so it only writes a log entry.
     *
     * @param int    $order_id
     * @param string $charge_id The Omise charge ID.
     * @return void
     */
    protected function schedule_payment_check(int $order_id, string $charge_id): void
    {
        try {
            $this->dispatch_payment_check($order_id, $charge_id, OmiseConstant::PAYMENT_CHECK_DELAY_SECONDS);
        } catch (Throwable $e) {
            Log::error(sprintf('Omise could not schedule a check for charge %s: %s', $charge_id, $e->getMessage()));
        }
    }

    /**
     * Put a payment check on the queue.
     *
     * @param int    $order_id
     * @param string $charge_id The Omise charge ID.
     * @param int    $delay     Seconds to wait.
     * @return void
     */
    protected function dispatch_payment_check(int $order_id, string $charge_id, int $delay): void
    {
        OmisePaymentCheckJob::dispatch($order_id, $charge_id, $this->id())->delay($delay);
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
            $this->dispatch_refund_check($order_id, $refund_id, $check, OmiseConstant::REFUND_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Omise could not schedule a check for refund %d: %s', $refund_id, $e->getMessage()));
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
        OmiseRefundCheckJob::dispatch($order_id, $refund_id, $check, $this->id())->delay($delay);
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
     * Get the attempt token that the order stores.
     *
     * @param Order $order
     * @return string
     */
    protected function stored_attempt(Order $order): string
    {
        return (string) ($this->stored_gateway_data($order)['attempt'] ?? '');
    }

    /**
     * Get the charge ID that the order stores.
     *
     * @param Order $order
     * @return string
     */
    protected function stored_charge_id(Order $order): string
    {
        return (string) ($this->stored_gateway_data($order)['charge_id'] ?? '');
    }
}
