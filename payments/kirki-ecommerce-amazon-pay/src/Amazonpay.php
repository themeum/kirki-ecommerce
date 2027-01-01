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
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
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
 * Amazon Pay payment gateway, using the API version 2 hosted checkout.
 *
 * The browser return, a notification, and a scheduled check are only hints. An order becomes
 * paid only after Amazon Pay reports a captured charge that matches the order.
 */
class Amazonpay extends PaymentProvider
{
    /** @var AmazonpayClient|null */
    protected ?AmazonpayClient $client = null;

    public function __construct()
    {
        $this->id = 'amazon-pay';
        $this->settings_key = 'amazon-pay';
        $this->title = __('Amazon Pay', 'kirki-ecommerce-amazon-pay');
        $this->description = __('Amazon Pay Payment Gateway', 'kirki-ecommerce-amazon-pay');
        $this->icon = $this->icon_url('amazon-pay');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    /**
     * Get the currencies of the merchant region: the ledger currency, or the multi-currency list
     * in the UK and EU regions.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        $region = $this->region();

        if (in_array($region, AmazonpayConstant::MULTI_CURRENCY_REGIONS, true)) {
            return AmazonpayConstant::MULTI_CURRENCIES;
        }

        return [AmazonpayConstant::REGIONS[$region]['ledger_currency']];
    }

    /**
     * Start the Amazon Pay hosted checkout for an order.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Amazon Pay is disabled, a setting is missing, or the currency is not accepted.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Amazon Pay is not enabled.', 'kirki-ecommerce-amazon-pay'));
            }

            if (!$this->supports_currency((string) $order->currency_code)) {
                throw_anyway($this->currency_unavailable_message((string) $order->currency_code));
            }

            $signer = $this->get_signer();
            $attempt = bin2hex(random_bytes(AmazonpayConstant::ATTEMPT_TOKEN_BYTES));
            $builder = new AmazonpayTransactionBuilder($order);
            $payload = AmazonpayTransactionBuilder::to_json($builder->build_payload(
                (string) $this->settings['store_id'],
                $attempt,
                $this->amazon_return_url(AmazonpayConstant::RETURN_RESULT, $order),
                $this->amazon_return_url(AmazonpayConstant::RETURN_CANCEL, $order),
                AmazonpayTransactionBuilder::clean_store_name((string) get_bloginfo('name'))
            ));
            $charge_amount = $builder->charge_amount();

            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'attempt' => $attempt,
                'amount' => $charge_amount['amount'],
                'currency' => $charge_amount['currencyCode'],
            ]));

            $markup = $this->checkout_markup($payload, $signer->sign_payload($payload));
        } catch (Exception $e) {
            Log::error(sprintf('Amazon Pay could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Amazon Pay Payment Error: %s', 'kirki-ecommerce-amazon-pay'), $e->getMessage()), Exception::class, AmazonpayConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::HTML,
            'value' => $markup,
        ]);
    }

    /**
     * Handle a POST to the webhook URL: a notification, or a return that arrives as a POST.
     *
     * @return bool True if the notification was handled or ignored on purpose. False gives a
     *              client error, so Amazon Pay sends it again.
     */
    public function webhook()
    {
        $return_type = (string) Superglobals::query(AmazonpayConstant::RETURN_ARGUMENT, '');

        if ($return_type !== '') {
            $this->handle_browser_return($return_type, array_merge(Superglobals::query(), Superglobals::post()))->send();
        }

        return $this->handle_notification((string) file_get_contents('php://input'));
    }

    /**
     * Handle a GET to the webhook URL: the customer returning from Amazon Pay.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        $return_type = (string) $request->text(AmazonpayConstant::RETURN_ARGUMENT);

        return $return_type === '' ? null : $this->handle_browser_return($return_type, Superglobals::query());
    }

    /**
     * Process a browser return, and get the redirect that ends it.
     *
     * @param string               $return_type One of the AmazonpayConstant::RETURN_* values.
     * @param array<string, mixed> $data        The raw values of the request.
     * @return RedirectResponse
     */
    public function handle_browser_return(string $return_type, array $data): RedirectResponse
    {
        try {
            $uuid = $this->field($data, AmazonpayConstant::ORDER_ARGUMENT);

            if ($return_type !== AmazonpayConstant::RETURN_RESULT) {
                return redirect($this->cancel_return_url($uuid), 303);
            }

            $session_id = $this->field($data, AmazonpayConstant::SESSION_ID_ARGUMENT);

            if (!preg_match(AmazonpayConstant::SESSION_ID_PATTERN, $session_id)) {
                Log::warning('Amazon Pay return has no valid checkout session ID.');

                return redirect(home_url(), 303);
            }

            try {
                $session = $this->get_client()->get_checkout_session($session_id);
                $order = $this->order_for_session($session, $uuid);
            } catch (AmazonpayUnknownResultException $e) {
                return redirect($this->unknown_session_url($uuid, $session_id), 303);
            }

            if (!$order) {
                return redirect(home_url(), 303);
            }

            $outcome = $this->confirm($order, $session_id, $session);

            if ($outcome === AmazonpayConstant::OUTCOME_UNKNOWN) {
                Log::critical(sprintf('Amazon Pay payment of order %d has no confirmed result. A check is scheduled.', $order->id));
                $this->schedule_payment_check($order->id, $session_id, 0);
            }

            return redirect($this->url_for_outcome($order, $outcome), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Amazon Pay browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Process a notification.
     *
     * @param string $raw_body The raw request body: an AWS SNS message.
     * @return bool
     */
    public function handle_notification(string $raw_body): bool
    {
        $message = json_decode($raw_body, true);

        if (!is_array($message) || !$this->get_verifier()->verify($message)) {
            Log::warning('Amazon Pay notification has no valid signature.');

            return false;
        }

        if (($message['Type'] ?? '') !== AmazonpayConstant::NOTIFICATION) {
            Log::info(sprintf('Amazon Pay notification of type %s needs no action.', (string) ($message['Type'] ?? '')));

            return true;
        }

        $notification = json_decode((string) ($message['Message'] ?? ''), true);
        $object_type = is_array($notification) ? (string) ($notification['ObjectType'] ?? '') : '';
        $object_id = is_array($notification) ? (string) ($notification['ObjectId'] ?? '') : '';

        if ($object_type === AmazonpayConstant::OBJECT_REFUND && $object_id !== '') {
            return $this->handle_refund_notification($object_id);
        }

        if ($object_type === AmazonpayConstant::OBJECT_CHARGEBACK) {
            Log::warning(sprintf('Amazon Pay reports a chargeback %s. Check it in Seller Central.', $object_id));
        }

        return true;
    }

    /**
     * Run one scheduled payment check, and schedule the next one if the payment is still unresolved.
     *
     * @param int    $order_id
     * @param string $session_id The checkout session ID.
     * @param int    $check      The number of this check, from zero.
     * @return void
     */
    public function run_payment_check(int $order_id, string $session_id, int $check): void
    {
        if (!$this->check_payment($order_id, $session_id)) {
            return;
        }

        $next_check = $check + 1;

        if ($next_check >= count(AmazonpayConstant::PAYMENT_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Amazon Pay checkout session %s of order %d has no final result. The scheduled checks have ended. Check it in Seller Central.', $session_id, $order_id));

            return;
        }

        $this->schedule_payment_check($order_id, $session_id, $next_check);
    }

    /**
     * Send a refund to Amazon Pay. An accepted refund stays pending until a check completes it.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when Amazon Pay accepted the refund.
     * @throws Exception If Amazon Pay did not accept the refund. The refund then gets the status failed.
     */
    public function refund(Order $order, Refund $refund)
    {
        $charge_id = (string) $order->payment_transaction_id;

        if ($charge_id === '') {
            throw_anyway(__('This order has no Amazon Pay payment to refund.', 'kirki-ecommerce-amazon-pay'));
        }

        $currency = strtoupper((string) $order->currency_code);

        try {
            $response = $this->get_client()->create_refund([
                'chargeId' => $charge_id,
                'refundAmount' => [
                    'amount' => AmazonpayTransactionBuilder::format_amount((int) $refund->invoiced_amount, $currency),
                    'currencyCode' => $currency,
                ],
            ], $this->refund_idempotency_key($order, $refund));
        } catch (AmazonpayRejectedException $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Amazon Pay Refund Error: %s', 'kirki-ecommerce-amazon-pay'), $e->getMessage()), Exception::class, AmazonpayConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (AmazonpayUnknownResultException $e) {
            throw_anyway($this->unknown_refund_message(), Exception::class, AmazonpayConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        $refund_id = (string) ($response['refundId'] ?? '');
        $state = (string) ($response['statusDetails']['state'] ?? '');

        if ($state === AmazonpayConstant::REFUND_DECLINED) {
            /* translators: %s: Amazon Pay reason code. */
            throw_anyway(sprintf(__('Amazon Pay declined the refund: %s', 'kirki-ecommerce-amazon-pay'), (string) ($response['statusDetails']['reasonCode'] ?? '')));
        }

        if ($refund_id === '' || !in_array($state, [AmazonpayConstant::REFUND_INITIATED, AmazonpayConstant::REFUND_REFUNDED], true)) {
            throw_anyway($this->unknown_refund_message());
        }

        $refund->update(['refund_id' => $refund_id]);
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

        if ($next_check >= count(AmazonpayConstant::REFUND_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Amazon Pay refund %d of order %d has no final state. Check it in Seller Central.', $refund_id, $order_id));

            return;
        }

        $this->schedule_refund_check($order_id, $refund_id, $next_check);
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
                'name' => 'region',
                'label' => __('Region', 'kirki-ecommerce-amazon-pay'),
                'type' => 'select',
                'required' => true,
                'placeholder' => __('Select your Amazon Pay region', 'kirki-ecommerce-amazon-pay'),
                'options' => [
                    ['label' => __('United States', 'kirki-ecommerce-amazon-pay'), 'value' => AmazonpayConstant::REGION_US],
                    ['label' => __('United Kingdom', 'kirki-ecommerce-amazon-pay'), 'value' => AmazonpayConstant::REGION_UK],
                    ['label' => __('Europe', 'kirki-ecommerce-amazon-pay'), 'value' => AmazonpayConstant::REGION_EU],
                    ['label' => __('Japan', 'kirki-ecommerce-amazon-pay'), 'value' => AmazonpayConstant::REGION_JP],
                ],
                'description' => __('The region where your Amazon Pay merchant account is registered. It sets the API host and the currencies that Amazon Pay accepts.', 'kirki-ecommerce-amazon-pay'),
            ],
            [
                'name' => 'merchant_id',
                'label' => __('Merchant ID', 'kirki-ecommerce-amazon-pay'),
                'placeholder' => __('Enter your Amazon Pay merchant ID', 'kirki-ecommerce-amazon-pay'),
                'type' => 'text',
                'required' => true,
                'description' => __('Seller Central: Integration, then Integration Central.', 'kirki-ecommerce-amazon-pay'),
            ],
            [
                'name' => 'store_id',
                'label' => __('Store ID', 'kirki-ecommerce-amazon-pay'),
                'placeholder' => 'amzn1.application-oa2-client.…',
                'type' => 'text',
                'required' => true,
                'description' => __('Seller Central: Integration Central. The value starts with amzn1.application-oa2-client.', 'kirki-ecommerce-amazon-pay'),
            ],
            [
                'name' => 'public_key_id',
                'label' => __('Public Key ID', 'kirki-ecommerce-amazon-pay'),
                'placeholder' => __('Enter your Amazon Pay public key ID', 'kirki-ecommerce-amazon-pay'),
                'type' => 'text',
                'required' => true,
                'description' => __('Integration Central: API keys. A key that starts with SANDBOX- works only with Sandbox Mode on, and a key that starts with LIVE- only with Sandbox Mode off.', 'kirki-ecommerce-amazon-pay'),
            ],
            [
                'name' => 'private_key',
                'label' => __('Private Key', 'kirki-ecommerce-amazon-pay'),
                'placeholder' => __('Paste the content of your .pem file', 'kirki-ecommerce-amazon-pay'),
                'type' => 'password',
                'required' => true,
                'description' => __('Paste all of the .pem file that you downloaded when you created the API key, with the BEGIN and END lines.', 'kirki-ecommerce-amazon-pay'),
            ],
            [
                'name' => 'sandbox',
                'label' => __('Sandbox Mode', 'kirki-ecommerce-amazon-pay'),
                'type' => 'checkbox',
                'description' => __('Use sandbox credentials while Sandbox Mode is on. For live payments, add your store domain to the allowed JavaScript origins in Integration Central.', 'kirki-ecommerce-amazon-pay'),
            ],
        ]);
    }

    /**
     * Validate settings, including the private key and the key environment.
     *
     * @param array $settings
     * @return bool
     * @throws ValidationException When a setting is invalid.
     */
    protected function validate_settings(array $settings)
    {
        parent::validate_settings($settings);

        Validator::make($settings, [
            'region' => 'sometimes|string|in:' . implode(',', array_keys(AmazonpayConstant::REGIONS)),
            'merchant_id' => 'sometimes|string',
            'store_id' => 'sometimes|string',
            'public_key_id' => 'sometimes|string',
            'private_key' => 'sometimes|string',
            'sandbox' => 'sometimes|boolean',
        ])->validate();

        $private_key = (string) ($settings['private_key'] ?? '');

        if ($private_key !== '' && !AmazonpaySigner::is_valid_key($private_key)) {
            throw ValidationException::with_errors([
                'private_key' => [__('The private key is not a valid RSA private key. Paste all of the .pem file.', 'kirki-ecommerce-amazon-pay')], // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught centrally in Route.php; ApiExceptionHandler puts the message into a JSON response (HTML-escaping would corrupt it) and SiteExceptionHandler already calls esc_html() once before wp_die().
            ]);
        }

        $public_key_id = (string) ($settings['public_key_id'] ?? '');
        $sandbox = (bool) ($settings['sandbox'] ?? true);

        if ((strpos($public_key_id, AmazonpayConstant::KEY_PREFIX_SANDBOX) === 0 && !$sandbox) || (strpos($public_key_id, AmazonpayConstant::KEY_PREFIX_LIVE) === 0 && $sandbox)) {
            throw ValidationException::with_errors([
                'public_key_id' => [__('This Public Key ID is for another environment. Turn Sandbox Mode on for a SANDBOX- key, and off for a LIVE- key.', 'kirki-ecommerce-amazon-pay')], // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught centrally in Route.php; ApiExceptionHandler puts the message into a JSON response (HTML-escaping would corrupt it) and SiteExceptionHandler already calls esc_html() once before wp_die().
            ]);
        }

        return true;
    }

    /**
     * Sanitize settings. The private key keeps every character, because a text sanitizer changes
     * a key, and its PEM layout is rebuilt.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, [
            'region' => Sanitizer::TEXT,
            'merchant_id' => Sanitizer::TEXT,
            'store_id' => Sanitizer::TEXT,
            'public_key_id' => Sanitizer::TEXT,
            'private_key' => Sanitizer::TRIM,
            'sandbox' => Sanitizer::BOOL,
        ])->get_sanitized_data();

        if (isset($data['private_key']) && is_string($data['private_key'])) {
            $data['private_key'] = AmazonpaySigner::normalize_key($data['private_key']);
        }

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the Amazon Pay API client.
     *
     * @return AmazonpayClient
     * @throws Exception If a credential is missing.
     */
    protected function get_client(): AmazonpayClient
    {
        if ($this->client) {
            return $this->client;
        }

        return $this->client = new AmazonpayClient(
            $this->get_signer(),
            $this->region(),
            $this->is_sandbox(),
            (string) $this->settings['public_key_id']
        );
    }

    /**
     * Get the request signer.
     *
     * @return AmazonpaySigner
     * @throws Exception If a credential is missing.
     */
    protected function get_signer(): AmazonpaySigner
    {
        foreach (['merchant_id', 'store_id', 'public_key_id', 'private_key'] as $name) {
            if (empty($this->settings[$name]) || !is_string($this->settings[$name])) {
                throw_anyway(__('Amazon Pay credentials are missing.', 'kirki-ecommerce-amazon-pay'));
            }
        }

        return new AmazonpaySigner((string) $this->settings['public_key_id'], (string) $this->settings['private_key']);
    }

    /**
     * Get the notification verifier.
     *
     * @return AmazonpayNotificationVerifier
     */
    protected function get_verifier(): AmazonpayNotificationVerifier
    {
        return new AmazonpayNotificationVerifier();
    }

    /**
     * Get the merchant region, or the default region when none is saved.
     *
     * @return string
     */
    protected function region(): string
    {
        $region = (string) ($this->settings['region'] ?? '');

        return isset(AmazonpayConstant::REGIONS[$region]) ? $region : AmazonpayConstant::DEFAULT_REGION;
    }

    /**
     * Determine whether Sandbox Mode is on. A missing value means on.
     *
     * @return bool
     */
    protected function is_sandbox(): bool
    {
        return (bool) ($this->settings['sandbox'] ?? true);
    }

    /**
     * Get a return URL. The return type argument lets the webhook tell a return from a notification.
     *
     * @param string $return_type One of the AmazonpayConstant::RETURN_* values.
     * @param Order  $order
     * @return string
     */
    protected function amazon_return_url(string $return_type, Order $order): string
    {
        return add_query_arg([
            AmazonpayConstant::RETURN_ARGUMENT => $return_type,
            AmazonpayConstant::ORDER_ARGUMENT => (string) $order->uuid,
        ], $this->webhook_url());
    }

    /**
     * Build the markup that loads the Amazon Pay script and starts the checkout.
     *
     * @param string $payload   The exact payload JSON.
     * @param string $signature The payload signature.
     * @return string
     */
    protected function checkout_markup(string $payload, string $signature): string
    {
        $region = AmazonpayConstant::REGIONS[$this->region()];
        $config = [
            'merchantId' => (string) $this->settings['merchant_id'],
            'ledgerCurrency' => $region['ledger_currency'],
            'checkoutLanguage' => $this->checkout_language(),
            'productType' => AmazonpayConstant::PRODUCT_TYPE,
            'placement' => AmazonpayConstant::PLACEMENT,
            'buttonColor' => AmazonpayConstant::BUTTON_COLOR,
            'createCheckoutSessionConfig' => [
                'payloadJSON' => $payload,
                'signature' => $signature,
                'algorithm' => AmazonpayConstant::ALGORITHM,
                'publicKeyId' => (string) $this->settings['public_key_id'],
            ],
        ];

        // Checked in the sandbox: amazon.Pay.initCheckout takes the environment only from the
        // sandbox flag, also for a SANDBOX- key, and requires publicKeyId inside
        // createCheckoutSessionConfig. A top-level publicKeyId (as for renderButton) is ignored,
        // and without the flag the script opens live checkout. validate_settings() keeps a key
        // prefix and Sandbox Mode in line.
        $config['sandbox'] = $this->is_sandbox();

        return sprintf(
            '<script src="%s"></script><script>try { amazon.Pay.initCheckout(%s); } catch (error) { console.error("Amazon Pay: " + (error && error.message ? error.message : error)); }</script>',
            esc_url($region['script']),
            wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * Get the checkout language: the site locale when the region allows it, otherwise the region default.
     *
     * @return string
     */
    protected function checkout_language(): string
    {
        $languages = AmazonpayConstant::REGIONS[$this->region()]['languages'];
        $locale = (string) get_locale();

        return in_array($locale, $languages, true) ? $locale : $languages[0];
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
     * Get the order that a checkout session belongs to, if the session carries the order's
     * reference and its stored attempt token.
     *
     * @param array<string, mixed> $session The checkout session.
     * @param string               $uuid    The order UUID that the return URL or the check names.
     * @return Order|null
     * @throws AmazonpayUnknownResultException If the charge of a completed session has no clear result.
     * @throws AmazonpayRejectedException      If Amazon Pay refuses to read that charge.
     */
    protected function order_for_session(array $session, string $uuid): ?Order
    {
        $metadata = $this->session_metadata($session);
        $reference = (string) ($metadata['merchantReferenceId'] ?? '');
        $attempt = (string) ($metadata['customInformation'] ?? '');

        if ($uuid === '' || $reference === '' || !hash_equals($reference, $uuid)) {
            Log::warning('Amazon Pay checkout session does not belong to the order in the return.');

            return null;
        }

        $order = OrderManager::find_by_uuid($reference);

        if (!$order || $order->payment_provider !== $this->id()) {
            Log::warning('Amazon Pay checkout session has no matching Amazon Pay order.');

            return null;
        }

        $stored_attempt = $this->stored_attempt($order);

        if ($stored_attempt === '' || !hash_equals($stored_attempt, $attempt)) {
            Log::warning(sprintf('Amazon Pay checkout session for order %d belongs to another payment attempt.', $order->id));

            return null;
        }

        return $order;
    }

    /**
     * Get the merchant metadata of a checkout session.
     *
     * Checked in the sandbox: once a session is completed, Get Checkout Session returns no
     * merchant metadata, so it comes from the session's charge, which keeps it.
     *
     * @param array<string, mixed> $session The checkout session.
     * @return array<string, mixed>
     * @throws AmazonpayUnknownResultException If the charge has no clear result.
     * @throws AmazonpayRejectedException      If Amazon Pay refuses to read the charge.
     */
    protected function session_metadata(array $session): array
    {
        if (is_array($session['merchantMetadata'] ?? null)) {
            return $session['merchantMetadata'];
        }

        $charge_id = (string) ($session['chargeId'] ?? '');

        if (($session['statusDetails']['state'] ?? '') !== AmazonpayConstant::SESSION_COMPLETED || $charge_id === '') {
            return [];
        }

        $charge = $this->get_client()->get_charge($charge_id);

        return is_array($charge['merchantMetadata'] ?? null) ? $charge['merchantMetadata'] : [];
    }

    /**
     * Confirm a checkout session with Amazon Pay, and settle or fail the order.
     *
     * @param Order                $order
     * @param string               $session_id The checkout session ID.
     * @param array<string, mixed> $session    The checkout session.
     * @return string One of the AmazonpayConstant::OUTCOME_* values.
     */
    protected function confirm(Order $order, string $session_id, array $session): string
    {
        if ($this->is_settled($order)) {
            return AmazonpayConstant::OUTCOME_ALREADY_PAID;
        }

        $state = (string) ($session['statusDetails']['state'] ?? '');

        if ($state !== AmazonpayConstant::SESSION_OPEN) {
            return $this->resolve_session_state($order, $session_id, $session);
        }

        $charge_amount = (new AmazonpayTransactionBuilder($order))->charge_amount();

        if (!$this->price_matches_order($order, $session['paymentDetails']['chargeAmount'] ?? null)) {
            Log::critical(sprintf('Amazon Pay checkout session %s does not match order %d: expected %s %s. It is not completed.', $session_id, $order->id, $charge_amount['amount'], $charge_amount['currencyCode']));

            return $this->hold_unpaid_order($order);
        }

        try {
            $completed = $this->get_client()->complete_checkout_session($session_id, $charge_amount);
        } catch (AmazonpayRejectedException $e) {
            return $this->resolve_complete_error($order, $session_id, $e);
        } catch (AmazonpayUnknownResultException $e) {
            Log::warning(sprintf('Amazon Pay completion of checkout session %s has no result: %s', $session_id, $e->getMessage()));

            return AmazonpayConstant::OUTCOME_UNKNOWN;
        }

        if (($completed['statusDetails']['state'] ?? '') !== AmazonpayConstant::SESSION_COMPLETED) {
            return AmazonpayConstant::OUTCOME_UNKNOWN;
        }

        return $this->confirm_charge($order, $session_id, (string) ($completed['chargeId'] ?? ''));
    }

    /**
     * Get the outcome of a checkout session that is not open.
     *
     * @param Order                $order
     * @param string               $session_id The checkout session ID.
     * @param array<string, mixed> $session    The checkout session.
     * @return string One of the AmazonpayConstant::OUTCOME_* values.
     */
    protected function resolve_session_state(Order $order, string $session_id, array $session): string
    {
        $state = (string) ($session['statusDetails']['state'] ?? '');

        if ($state === AmazonpayConstant::SESSION_COMPLETED) {
            return $this->confirm_charge($order, $session_id, (string) ($session['chargeId'] ?? ''));
        }

        if ($state === AmazonpayConstant::SESSION_CANCELED) {
            $reason = (string) ($session['statusDetails']['reasonCode'] ?? '');

            return in_array($reason, AmazonpayConstant::SESSION_FAILED_REASONS, true)
                ? $this->fail_order($order)
                : AmazonpayConstant::OUTCOME_CANCELLED;
        }

        return AmazonpayConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Get the outcome of a Complete Checkout Session refusal.
     *
     * @param Order                      $order
     * @param string                     $session_id The checkout session ID.
     * @param AmazonpayRejectedException $error
     * @return string One of the AmazonpayConstant::OUTCOME_* values.
     */
    protected function resolve_complete_error(Order $order, string $session_id, AmazonpayRejectedException $error): string
    {
        if ($error->reason_code() === AmazonpayConstant::REASON_AMOUNT_MISMATCH) {
            Log::critical(sprintf('Amazon Pay refused to complete checkout session %s of order %d: the amount does not match.', $session_id, $order->id));

            return $this->hold_unpaid_order($order);
        }

        if (!in_array($error->reason_code(), AmazonpayConstant::SESSION_REREAD_REASONS, true)) {
            Log::warning(sprintf('Amazon Pay refused to complete checkout session %s of order %d: %s', $session_id, $order->id, $error->getMessage()));

            return AmazonpayConstant::OUTCOME_NOT_CONFIRMED;
        }

        try {
            $session = $this->get_client()->get_checkout_session($session_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Amazon Pay checkout session %s has no result after %s: %s', $session_id, $error->reason_code(), $e->getMessage()));

            return AmazonpayConstant::OUTCOME_UNKNOWN;
        }

        if (($session['statusDetails']['state'] ?? '') === AmazonpayConstant::SESSION_OPEN) {
            return AmazonpayConstant::OUTCOME_UNKNOWN;
        }

        return $this->resolve_session_state($order, $session_id, $session);
    }

    /**
     * Confirm the charge of a completed checkout session, and settle the order if it is captured.
     *
     * @param Order  $order
     * @param string $session_id The checkout session ID.
     * @param string $charge_id  The charge ID.
     * @return string One of the AmazonpayConstant::OUTCOME_* values.
     */
    protected function confirm_charge(Order $order, string $session_id, string $charge_id): string
    {
        if ($charge_id === '') {
            return AmazonpayConstant::OUTCOME_UNKNOWN;
        }

        try {
            $charge = $this->get_client()->get_charge($charge_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Amazon Pay charge %s of order %d has no result: %s', $charge_id, $order->id, $e->getMessage()));

            return AmazonpayConstant::OUTCOME_UNKNOWN;
        }

        $state = (string) ($charge['statusDetails']['state'] ?? '');

        if (in_array($state, AmazonpayConstant::CHARGE_FAILED_STATES, true)) {
            return $this->fail_order($order);
        }

        if ($state !== AmazonpayConstant::CHARGE_CAPTURED || (string) ($charge['chargeId'] ?? '') !== $charge_id) {
            return AmazonpayConstant::OUTCOME_UNKNOWN;
        }

        try {
            return $this->apply_settlement($order->id, $session_id, $charge);
        } catch (Throwable $e) {
            Log::critical(sprintf('Amazon Pay charge %s is captured, but order %d did not update: %s', $charge_id, $order->id, $e->getMessage()));

            return AmazonpayConstant::OUTCOME_UNKNOWN;
        }
    }

    /**
     * Apply a captured charge to the order under a row lock.
     *
     * The return and a check can run at the same time, so the state is read again after the
     * lock. The caller makes every Amazon Pay call before this method.
     *
     * @param int                  $order_id
     * @param string               $session_id The checkout session ID.
     * @param array<string, mixed> $charge     The captured charge.
     * @return string One of the AmazonpayConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, string $session_id, array $charge): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $outcome = $this->apply_settlement_to_locked_order($order, $session_id, $charge);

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
     * @param string               $session_id The checkout session ID.
     * @param array<string, mixed> $charge     The captured charge.
     * @return string One of the AmazonpayConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, string $session_id, array $charge): string
    {
        $charge_id = (string) $charge['chargeId'];

        if ($this->is_settled($order)) {
            if (($this->stored_gateway_data($order)['chargeId'] ?? '') !== $charge_id) {
                Log::critical(sprintf('Amazon Pay charge %s also completed for the settled order %d. Check for a double payment in Seller Central.', $charge_id, $order->id));
            }

            return AmazonpayConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('Amazon Pay charge %s is captured, but order %d is cancelled. Refund it in Seller Central.', $charge_id, $order->id));

            return AmazonpayConstant::OUTCOME_ORDER_CANCELLED;
        }

        $this->store_gateway_data($order, [
            'checkoutSessionId' => $session_id,
            'chargeId' => $charge_id,
            'chargePermissionId' => (string) ($charge['chargePermissionId'] ?? ''),
            'chargeState' => (string) ($charge['statusDetails']['state'] ?? ''),
            'captureAmount' => $charge['captureAmount'] ?? null,
            'releaseEnvironment' => (string) ($charge['releaseEnvironment'] ?? ''),
        ]);

        if (!$this->price_matches_order($order, $charge['captureAmount'] ?? null)) {
            $this->hold_order($order);
            Log::critical(sprintf(
                'Amazon Pay charge %s does not match order %d: expected %s %s, received %s %s.',
                $charge_id,
                $order->id,
                AmazonpayTransactionBuilder::format_amount((int) $order->invoiced_total, (string) $order->currency_code),
                strtoupper((string) $order->currency_code),
                (string) ($charge['captureAmount']['amount'] ?? 'no amount'),
                (string) ($charge['captureAmount']['currencyCode'] ?? 'no currency')
            ));

            return AmazonpayConstant::OUTCOME_HELD_CAPTURED;
        }

        OrderManager::set_transaction_id($order->id, $charge_id);

        if (($charge['statusDetails']['reasonCode'] ?? '') === AmazonpayConstant::REASON_ATYPICAL_AUTHORIZATION) {
            $this->mark_atypical_payment_as_paid($order, $charge_id);
        } else {
            OrderManager::mark_payment_as_paid($order->id);
        }

        return AmazonpayConstant::OUTCOME_PAID;
    }

    /**
     * Put the order in the paid and on-hold state for a charge that Amazon Pay flags as atypical.
     *
     * From a failed payment, hold and then paid gives paid_processing, so that order goes paid and
     * then hold.
     *
     * @param Order  $order
     * @param string $charge_id
     * @return void
     */
    protected function mark_atypical_payment_as_paid(Order $order, string $charge_id): void
    {
        if ($order->payment_status === PaymentStatus::FAILED) {
            OrderManager::mark_payment_as_paid($order->id);
            OrderManager::mark_as_on_hold($order->id);
        } else {
            $this->hold_order($order);
            OrderManager::mark_payment_as_paid($order->id);
        }

        Log::warning(sprintf('Amazon Pay flags charge %s of order %d as atypical (StopShipmentAtypicalAuth). The order is on hold. Do not ship before you check it in Seller Central.', $charge_id, $order->id));
    }

    /**
     * Put an unpaid order on hold under the lock, unless another request settled it first.
     *
     * @param Order $order
     * @return string One of the AmazonpayConstant::OUTCOME_* values.
     */
    protected function hold_unpaid_order(Order $order): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order->id);
            $locked = $this->order_service->find_order_or_fail($order->id);
            $is_settled = $this->is_settled($locked);

            if (!$is_settled) {
                $this->hold_order($locked);
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            Log::critical(sprintf('Amazon Pay could not put order %d on hold: %s', $order->id, $e->getMessage()));

            return AmazonpayConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? AmazonpayConstant::OUTCOME_ALREADY_PAID : AmazonpayConstant::OUTCOME_HELD;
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
     * @return string One of the AmazonpayConstant::OUTCOME_* values.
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
            Log::critical(sprintf('Amazon Pay could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return AmazonpayConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? AmazonpayConstant::OUTCOME_ALREADY_PAID : AmazonpayConstant::OUTCOME_FAILED;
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
     * Determine whether an Amazon Pay price has the order's exact total and currency.
     *
     * @param Order $order
     * @param mixed $price An Amazon Pay price: amount and currencyCode.
     * @return bool
     */
    protected function price_matches_order(Order $order, $price): bool
    {
        $currency = strtoupper((string) $order->currency_code);

        if (!is_array($price) || strtoupper((string) ($price['currencyCode'] ?? '')) !== $currency || !is_numeric($price['amount'] ?? null)) {
            return false;
        }

        try {
            return Money::to_minor((string) $price['amount'], $currency) === (int) $order->invoiced_total;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Get the page to send the customer to for an outcome.
     *
     * @param Order  $order
     * @param string $outcome One of the AmazonpayConstant::OUTCOME_* values.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome): string
    {
        return in_array($outcome, AmazonpayConstant::SUCCESS_PAGE_OUTCOMES, true)
            ? Url::get_checkout_success_url($order->uuid)
            : Url::get_checkout_failed_url($order->uuid);
    }

    /**
     * Get the page for a cancel return. A cancel changes nothing.
     *
     * @param string $uuid The order UUID in the cancel URL.
     * @return string
     */
    protected function cancel_return_url(string $uuid): string
    {
        $order = $uuid === '' ? null : OrderManager::find_by_uuid($uuid);

        if (!$order || $order->payment_provider !== $this->id()) {
            return home_url();
        }

        return $this->is_settled($order) ? Url::get_checkout_success_url($order->uuid) : Url::get_checkout_failed_url($order->uuid);
    }

    /**
     * Schedule a check for a return whose checkout session had no clear result, and get the page
     * to send the customer to.
     *
     * The check confirms the session's order and attempt before it changes anything.
     *
     * @param string $uuid       The order UUID in the return URL.
     * @param string $session_id The checkout session ID.
     * @return string
     */
    protected function unknown_session_url(string $uuid, string $session_id): string
    {
        $order = $uuid === '' ? null : OrderManager::find_by_uuid($uuid);

        if (!$order || $order->payment_provider !== $this->id() || $this->stored_attempt($order) === '') {
            return home_url();
        }

        if (!$this->is_settled($order)) {
            Log::critical(sprintf('Amazon Pay checkout session %s of order %d has no result. A check is scheduled.', $session_id, $order->id));
            $this->schedule_payment_check($order->id, $session_id, 0);
        }

        return Url::get_checkout_success_url($order->uuid);
    }

    /**
     * Check one checkout session, and settle or fail the order if Amazon Pay gives a final answer.
     *
     * @param int    $order_id
     * @param string $session_id The checkout session ID.
     * @return bool True if the payment is still unresolved.
     */
    protected function check_payment(int $order_id, string $session_id): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Amazon Pay scheduled check found no order %d.', $order_id));

            return false;
        }

        if ($this->is_settled($order) || $order->payment_status === PaymentStatus::FAILED) {
            return false;
        }

        try {
            $session = $this->get_client()->get_checkout_session($session_id);
            $session_order = $this->order_for_session($session, (string) $order->uuid);
        } catch (AmazonpayUnknownResultException $e) {
            Log::warning(sprintf('Amazon Pay scheduled check for checkout session %s has no result.', $session_id));

            return true;
        } catch (Exception $e) {
            Log::warning(sprintf('Amazon Pay scheduled check for checkout session %s failed: %s', $session_id, $e->getMessage()));

            return false;
        }

        if (!$session_order) {
            return false;
        }

        return $this->confirm($order, $session_id, $session) === AmazonpayConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Handle a refund notification by checking the refund with Amazon Pay.
     *
     * @param string $amazon_refund_id The Amazon Pay refund ID.
     * @return bool False when Amazon Pay gave no clear result, so the notification comes again.
     */
    protected function handle_refund_notification(string $amazon_refund_id): bool
    {
        try {
            $amazon_refund = $this->get_client()->get_refund($amazon_refund_id);
        } catch (AmazonpayUnknownResultException $e) {
            Log::warning(sprintf('Amazon Pay refund %s from a notification has no result.', $amazon_refund_id));

            return false;
        } catch (Exception $e) {
            Log::warning(sprintf('Amazon Pay refund %s from a notification cannot be read: %s', $amazon_refund_id, $e->getMessage()));

            return true;
        }

        $order = OrderManager::find_by_transaction_id((string) ($amazon_refund['chargeId'] ?? ''));

        if (!$order || $order->payment_provider !== $this->id()) {
            return true;
        }

        foreach ($order->refunds()->get() as $refund) {
            if ((string) $refund->refund_id !== $amazon_refund_id) {
                continue;
            }

            $this->apply_refund_state($order, $refund, $amazon_refund);

            return true;
        }

        $this->record_unknown_refund($order, $amazon_refund_id, $amazon_refund);

        return true;
    }

    /**
     * Record a completed refund that the store does not have, for example one made in Seller Central.
     *
     * @param Order                $order
     * @param string               $amazon_refund_id
     * @param array<string, mixed> $amazon_refund    The refund from the Amazon Pay API.
     * @return void
     */
    protected function record_unknown_refund(Order $order, string $amazon_refund_id, array $amazon_refund): void
    {
        $amount = $amazon_refund['refundAmount']['amount'] ?? null;
        $currency = strtoupper((string) ($amazon_refund['refundAmount']['currencyCode'] ?? ''));

        if (($amazon_refund['statusDetails']['state'] ?? '') !== AmazonpayConstant::REFUND_REFUNDED) {
            return;
        }

        if (!is_numeric($amount) || $currency !== strtoupper((string) $order->currency_code)) {
            Log::warning(sprintf('Amazon Pay refund %s of order %d has no amount in the order currency. Check it in Seller Central.', $amazon_refund_id, $order->id));

            return;
        }

        OrderManager::record_gateway_refund($order, $amazon_refund_id, Money::to_minor((string) $amount, $currency));
    }

    /**
     * Check one refund, and update it if Amazon Pay reports a final state.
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

        if (!$refund || !in_array($refund->status, [RefundStatus::PENDING, RefundStatus::CANCELLED], true) || empty($refund->refund_id)) {
            return false;
        }

        try {
            $amazon_refund = $this->get_client()->get_refund((string) $refund->refund_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Amazon Pay refund check for refund %d has no result: %s', $refund_id, $e->getMessage()));

            return true;
        }

        return !$this->apply_refund_state($order, $refund, $amazon_refund);
    }

    /**
     * Complete or fail a refund from the state that Amazon Pay reports.
     *
     * @param Order                $order
     * @param Refund               $refund
     * @param array<string, mixed> $amazon_refund The Amazon Pay refund.
     * @return bool True if the refund now has a final state.
     */
    protected function apply_refund_state(Order $order, Refund $refund, array $amazon_refund): bool
    {
        $state = (string) ($amazon_refund['statusDetails']['state'] ?? '');

        if ($state === AmazonpayConstant::REFUND_REFUNDED) {
            $this->update_refund_status($refund, RefundStatus::COMPLETED);

            return true;
        }

        if ($state === AmazonpayConstant::REFUND_DECLINED) {
            $this->update_refund_status($refund, RefundStatus::FAILED);
            Log::warning(sprintf('Amazon Pay declined refund %d of order %d: %s. Check it in Seller Central.', (int) $refund->id, $order->id, (string) ($amazon_refund['statusDetails']['reasonCode'] ?? 'no reason')));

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
     * Get the refund idempotency key.
     *
     * It is the same when an admin repeats a refund in the same hour after a refund with no clear
     * result, because a failed refund is not counted. Amazon Pay then returns its
     * first answer and does not refund twice. A refund that Amazon Pay refused can be tried again
     * in the next hour, or at once with another amount.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string 32 hex characters.
     */
    protected function refund_idempotency_key(Order $order, Refund $refund): string
    {
        $earlier_refunds = 0;

        foreach ($order->refunds()->get() as $earlier) {
            if ((int) $earlier->id !== (int) $refund->id && $earlier->status !== RefundStatus::FAILED) {
                $earlier_refunds++;
            }
        }

        $seed = sprintf('kirki-amazon-pay|%d|%d|%d|%s', $order->id, $earlier_refunds, (int) $refund->invoiced_amount, $this->refund_key_window());

        return substr(hash('sha256', $seed), 0, AmazonpayConstant::IDEMPOTENCY_KEY_LENGTH);
    }

    /**
     * Get the time window of the refund idempotency key: the current hour in UTC.
     *
     * @return string
     */
    protected function refund_key_window(): string
    {
        return gmdate('YmdH');
    }

    /**
     * Get the message for a refund with no clear result.
     *
     * @return string
     */
    protected function unknown_refund_message(): string
    {
        return __('Amazon Pay did not confirm the refund. Try again in the same hour: a repeat does not refund twice. After that, check Seller Central first.', 'kirki-ecommerce-amazon-pay');
    }

    /**
     * Schedule a payment check. A queue error must not stop the return, so it only writes a log entry.
     *
     * @param int    $order_id
     * @param string $session_id The checkout session ID.
     * @param int    $check      The number of the check, from zero.
     * @return void
     */
    protected function schedule_payment_check(int $order_id, string $session_id, int $check): void
    {
        try {
            $this->dispatch_payment_check($order_id, $session_id, $check, AmazonpayConstant::PAYMENT_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Amazon Pay could not schedule a check for checkout session %s: %s', $session_id, $e->getMessage()));
        }
    }

    /**
     * Put a payment check on the queue.
     *
     * @param int    $order_id
     * @param string $session_id The checkout session ID.
     * @param int    $check      The number of the check, from zero.
     * @param int    $delay      Seconds to wait.
     * @return void
     */
    protected function dispatch_payment_check(int $order_id, string $session_id, int $check, int $delay): void
    {
        AmazonpayPaymentCheckJob::dispatch($order_id, $session_id, $check)->delay($delay);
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
            $this->dispatch_refund_check($order_id, $refund_id, $check, AmazonpayConstant::REFUND_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Amazon Pay could not schedule a check for refund %d: %s', $refund_id, $e->getMessage()));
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
        AmazonpayRefundCheckJob::dispatch($order_id, $refund_id, $check)->delay($delay);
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
}
