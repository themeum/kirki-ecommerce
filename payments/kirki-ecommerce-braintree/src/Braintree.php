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
 * Braintree payment gateway, on the GraphQL API and the braintree-web components.
 *
 * After the order is placed, a payment dialog collects a one-time payment method nonce (card,
 * PayPal, Venmo, Apple Pay, Google Pay, local payment, ACH) and posts it to the webhook URL. The
 * store charges it with capture. The charge answer, a webhook and a scheduled check are all read
 * through the same confirmation, and an order becomes paid only when Braintree reports a captured
 * (or, for a bank debit, settled) transaction that matches the order.
 */
class Braintree extends PaymentProvider
{
    /** @var BraintreeClient|null */
    protected ?BraintreeClient $client = null;

    public function __construct()
    {
        $this->id = BraintreeConstant::PROVIDER_ID;
        $this->settings_key = BraintreeConstant::PROVIDER_ID;
        $this->title = __('Braintree', 'kirki-ecommerce-braintree');
        $this->description = __('Braintree payment gateway', 'kirki-ecommerce-braintree');
        $this->icon = $this->icon_url(BraintreeConstant::PROVIDER_ID);
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    /**
     * Get the currencies of the active merchant accounts. An empty list (no credentials, or the
     * lookup failed) means no restriction.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        $accounts = $this->merchant_accounts();

        if ($accounts === null) {
            return [];
        }

        return array_values(array_unique(array_map(fn($account) => $account['currencyCode'], $accounts)));
    }

    /**
     * Start a payment: create a client token and return the payment dialog.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Braintree is disabled, a credential is missing, the currency has no
     *                   merchant account, or Braintree refuses the client token.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Braintree is not enabled.', 'kirki-ecommerce-braintree'));
            }

            $currency = strtoupper((string) $order->currency_code);

            if (!$this->supports_currency($currency)) {
                throw_anyway($this->currency_unavailable_message($currency));
            }

            $client = $this->get_client();
            $merchant_account_id = $this->merchant_account_for($currency);
            $attempt = $this->new_attempt($order);
            $builder = new BraintreeTransactionBuilder($order);
            $payment_data = [
                'attempt' => $attempt,
                'amount' => $builder->amount(),
                'currency' => $currency,
                'merchant_account_id' => $merchant_account_id,
            ];

            if ($currency === BraintreeConstant::USD) {
                $payment_data['ach_mandate'] = BraintreeCheckout::ach_mandate_text(BraintreeCheckout::store_name());
            }

            OrderManager::set_payment_metadata($order->id, wp_json_encode($payment_data));

            $checkout = new BraintreeCheckout($order);
            $config = $checkout->config(
                $client->create_client_token($merchant_account_id),
                $attempt,
                $this->webhook_url(),
                $this->is_sandbox(),
                (string) ($this->settings['google_merchant_id'] ?? '')
            );
            $markup = $checkout->markup($config, $this->asset_url('checkout.js'), $this->asset_url('checkout.css'));
        } catch (Exception $e) {
            Log::error(sprintf('Braintree could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Braintree Payment Error: %s', 'kirki-ecommerce-braintree'), $e->getMessage()), Exception::class, BraintreeConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::HTML,
            'value' => $markup,
        ]);
    }

    /**
     * Handle a webhook under the method name that Kirki eCommerce 1.0.4 calls.
     *
     * @deprecated 1.0.5 Use handle_webhook().
     *
     * @return bool
     */
    public function webhook()
    {
        return $this->handle_webhook();
    }

    /**
     * Handle a POST to the webhook URL: the dialog's charge, a local payment start, or a
     * Braintree webhook. Any other POST is acknowledged and changes nothing.
     *
     * @return bool True when handled or ignored on purpose. False gives a client error.
     */
    public function handle_webhook()
    {
        $return_type = (string) Superglobals::query(BraintreeConstant::RETURN_ARGUMENT, '');

        if ($return_type === BraintreeConstant::RETURN_CHARGE) {
            $this->handle_charge(Superglobals::post())->send();
        }

        if ($return_type === BraintreeConstant::RETURN_LOCAL_START) {
            return $this->handle_local_start(Superglobals::post());
        }

        $post = Superglobals::post();
        $signature = $post[BraintreeConstant::FIELD_SIGNATURE] ?? null;
        $payload = $post[BraintreeConstant::FIELD_PAYLOAD] ?? null;

        if (is_string($signature) && is_string($payload)) {
            return $this->handle_notification($signature, $payload);
        }

        return true;
    }

    /**
     * Handle a GET to the webhook URL: a customer who returns from a local payment through the
     * fallback URL.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        if ((string) $request->text(BraintreeConstant::RETURN_ARGUMENT) !== BraintreeConstant::RETURN_LOCAL_FALLBACK) {
            return null;
        }

        return $this->handle_local_fallback(Superglobals::query());
    }

    /**
     * Charge the nonce that the dialog posts, and get the redirect that ends the request.
     *
     * @param array<string, mixed> $data The raw POST values.
     * @return RedirectResponse
     */
    public function handle_charge(array $data): RedirectResponse
    {
        $order = null;

        try {
            $attempt = $this->field($data, BraintreeConstant::FIELD_ATTEMPT);
            $order = $this->order_for_attempt($attempt);

            if (!$order) {
                Log::warning('Braintree charge request has no valid payment attempt.');

                return redirect(home_url(), 303);
            }

            $method = $this->field($data, BraintreeConstant::FIELD_METHOD);
            $nonce = $this->field($data, BraintreeConstant::FIELD_NONCE);

            if (!in_array($method, BraintreeConstant::METHODS, true) || !preg_match(BraintreeConstant::NONCE_PATTERN, $nonce)) {
                Log::warning(sprintf('Braintree charge request for order %d has no valid payment method.', $order->id));

                return redirect(Url::get_checkout_failed_url($order->uuid), 303);
            }

            $risk_data = BraintreeTransactionBuilder::risk_data(
                mb_substr($this->field($data, BraintreeConstant::FIELD_DEVICE_DATA), 0, BraintreeConstant::MAX_DEVICE_DATA_LENGTH),
                (string) Superglobals::server('REMOTE_ADDR', ''),
                (string) Superglobals::server('HTTP_USER_AGENT', '')
            );
            $outcome = $this->charge($order, $attempt, $method, $nonce, $risk_data);

            return redirect($this->url_for_outcome($order, $outcome), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Braintree charge request failed: %s', $e->getMessage()));

            // The money may have moved, so a known order goes to the success page.
            return redirect($order ? Url::get_checkout_success_url($order->uuid) : home_url(), 303);
        }
    }

    /**
     * Record the payment ID of a local payment before the bank page opens, so a webhook can find
     * the order.
     *
     * @param array<string, mixed> $data The raw POST values.
     * @return bool False for an unknown attempt, a settled or failed order, or an invalid payment ID.
     */
    public function handle_local_start(array $data): bool
    {
        try {
            $order = $this->order_for_attempt($this->field($data, BraintreeConstant::FIELD_ATTEMPT));
            $payment_id = $this->field($data, BraintreeConstant::FIELD_PAYMENT_ID);

            if (!$order || $this->is_settled($order) || $order->payment_status === PaymentStatus::FAILED || !preg_match(BraintreeConstant::PAYMENT_ID_PATTERN, $payment_id)) {
                Log::warning('Braintree local payment start has no valid order or payment ID.');

                return false;
            }

            $is_first_start = ($this->stored_gateway_data($order)['local_payment_id'] ?? '') === '';

            OrderManager::set_transaction_id($order->id, BraintreeConstant::LOCAL_PAYMENT_ID_PREFIX . $payment_id);
            $this->store_gateway_data($order, [
                'method' => BraintreeConstant::METHOD_LOCAL,
                'local_payment_id' => $payment_id,
            ]);

            if ($is_first_start) {
                $this->schedule_payment_check($order->id, $this->stored_attempt($order), 0, true);
            }

            return true;
        } catch (Throwable $e) {
            Log::error(sprintf('Braintree could not record a local payment start: %s', $e->getMessage()));

            return false;
        }
    }

    /**
     * Handle a customer who returns from a local payment through the fallback URL. The webhook or
     * a check settles the order; this return only checks once.
     *
     * @param array<string, mixed> $data The raw query values.
     * @return RedirectResponse
     */
    public function handle_local_fallback(array $data): RedirectResponse
    {
        try {
            $attempt = $this->field($data, BraintreeConstant::FIELD_ATTEMPT);
            $order = $this->order_for_attempt($attempt);

            if (!$order) {
                return redirect(home_url(), 303);
            }

            $outcome = $this->is_settled($order) ? BraintreeConstant::OUTCOME_ALREADY_PAID : $this->confirm_from_search($order, $attempt);

            return redirect($this->url_for_outcome($order, $outcome ?? BraintreeConstant::OUTCOME_PENDING), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Braintree local payment return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Process a Braintree webhook. A webhook is only a hint: every change comes from an API read.
     *
     * @param string $signature The raw bt_signature value.
     * @param string $payload   The raw bt_payload value.
     * @return bool False for a bad signature, an unreadable payload, or an unknown API result.
     */
    public function handle_notification(string $signature, string $payload): bool
    {
        try {
            $verifier = $this->get_verifier();

            if (!$verifier->verify($signature, $payload)) {
                Log::warning('Braintree webhook has no valid signature.');

                return false;
            }

            $notification = $verifier->parse($payload);

            if ($notification === null) {
                Log::warning('Braintree webhook payload cannot be read.');

                return false;
            }

            $kind = (string) $notification['kind'];
            $subject = is_array($notification['subject']) ? $notification['subject'] : [];

            if ($kind === BraintreeConstant::WEBHOOK_LOCAL_COMPLETED) {
                return $this->handle_local_payment_completed($this->subject_part($subject, 'local-payment'));
            }

            if (in_array($kind, BraintreeConstant::WEBHOOK_TRANSACTION_KINDS, true)) {
                return $this->handle_transaction_notification($this->notification_transaction($subject));
            }

            if (in_array($kind, BraintreeConstant::WEBHOOK_LOCAL_ENDED_KINDS, true)) {
                return $this->handle_local_payment_ended($this->local_payment_id_of($subject));
            }

            if ($kind !== BraintreeConstant::WEBHOOK_KIND_CHECK) {
                Log::info(sprintf('Braintree webhook of kind %s needs no action.', $kind));
            }

            return true;
        } catch (Throwable $e) {
            Log::error(sprintf('Braintree webhook failed: %s', $e->getMessage()));

            return false;
        }
    }

    /**
     * Run one scheduled payment check, and schedule the next one while the payment is unresolved.
     *
     * @param int    $order_id
     * @param string $attempt  The payment attempt.
     * @param int    $check    The number of this check, from zero.
     * @param bool   $delayed  Whether the method settles later, which uses the longer delays.
     * @return void
     */
    public function run_payment_check(int $order_id, string $attempt, int $check, bool $delayed): void
    {
        if (!$this->check_payment($order_id, $attempt)) {
            return;
        }

        $next_check = $check + 1;

        if ($next_check >= count($this->payment_check_delays($delayed))) {
            Log::warning(sprintf('Braintree payment %s of order %d has no final result. The scheduled checks have ended. Check it in the Braintree Control Panel.', $attempt, $order_id));

            return;
        }

        $this->schedule_payment_check($order_id, $attempt, $next_check, $delayed);
    }

    /**
     * Send a refund to Braintree. An accepted refund stays pending until a check completes it.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when Braintree accepted the refund.
     * @throws Exception If Braintree did not accept the refund. CreateRefundAction ignores the return value, so only an exception stops the local refund.
     */
    public function refund(Order $order, Refund $refund)
    {
        $transaction_id = (string) $order->payment_transaction_id;

        if ($transaction_id === '' || strpos($transaction_id, BraintreeConstant::LOCAL_PAYMENT_ID_PREFIX) === 0) {
            throw_anyway(__('This order has no Braintree payment to refund.', 'kirki-ecommerce-braintree'));
        }

        $earlier_refunds = $this->earlier_refund_count($order, $refund);
        $is_full_refund = $earlier_refunds === 0 && (int) $refund->invoiced_amount === (int) $order->invoiced_total;
        $reference = $order->id . '-r' . $earlier_refunds;
        $amount = BraintreeTransactionBuilder::format_amount((int) $refund->invoiced_amount, (string) $order->currency_code);
        $request_key = $this->request_key(sprintf('kirki-braintree-refund|%d|%d|%d|%s', $order->id, $earlier_refunds, (int) $refund->invoiced_amount, $this->refund_key_window()));

        try {
            $braintree_refund_id = $is_full_refund
                ? (string) $this->get_client()->reverse_transaction(['transactionId' => $transaction_id, 'apiRequestKey' => $request_key])['id']
                : (string) $this->get_client()->refund_transaction([
                    'transactionId' => $transaction_id,
                    'apiRequestKey' => $request_key,
                    'refund' => ['amount' => $amount, 'orderId' => $reference],
                ])['id'];
        } catch (BraintreeRejectedException $e) {
            throw_anyway($this->rejected_refund_message($e, $is_full_refund), Exception::class, BraintreeConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (BraintreeUnknownResultException $e) {
            $braintree_refund_id = $this->find_refund_after_unknown_result($transaction_id, $reference, $amount, $is_full_refund);

            if ($braintree_refund_id === '') {
                throw_anyway(__('Braintree did not confirm the refund. Check the Braintree Control Panel before you try again.', 'kirki-ecommerce-braintree'), Exception::class, BraintreeConstant::DEFAULT_EXCEPTION_CODE, $e);
            }
        }

        $refund->update(['refund_id' => $braintree_refund_id]);
        $this->schedule_refund_check($order->id, (int) $refund->id, 0);

        return true;
    }

    /**
     * Run one scheduled refund check, and schedule the next one while the refund is pending.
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

        if ($next_check >= count(BraintreeConstant::REFUND_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Braintree refund %d of order %d has no final state. Check it in the Braintree Control Panel.', $refund_id, $order_id));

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
                'name' => 'public_key',
                'label' => __('Public Key', 'kirki-ecommerce-braintree'),
                'placeholder' => __('Enter your Braintree public key', 'kirki-ecommerce-braintree'),
                'type' => 'text',
                'required' => true,
                'description' => __('Braintree Control Panel: Settings, then API, then API Keys.', 'kirki-ecommerce-braintree'),
            ],
            [
                'name' => 'private_key',
                'label' => __('Private Key', 'kirki-ecommerce-braintree'),
                'placeholder' => __('Enter your Braintree private key', 'kirki-ecommerce-braintree'),
                'type' => 'password',
                'required' => true,
                'description' => __('Shown next to the public key. It also verifies the Braintree webhooks.', 'kirki-ecommerce-braintree'),
            ],
            [
                'name' => 'google_merchant_id',
                'label' => __('Google Merchant ID', 'kirki-ecommerce-braintree'),
                'placeholder' => __('Optional', 'kirki-ecommerce-braintree'),
                'type' => 'text',
                'required' => false,
                'description' => __('Needed for Google Pay only when Sandbox Mode is off. Get it from the Google Pay & Wallet Console.', 'kirki-ecommerce-braintree'),
            ],
            [
                'name' => 'sandbox',
                'label' => __('Sandbox Mode', 'kirki-ecommerce-braintree'),
                'type' => 'checkbox',
                'description' => __('Use sandbox keys while Sandbox Mode is on. Customers see each payment method that you turn on in the Braintree Control Panel. For local payment methods and ACH, add the webhook URL in the Control Panel under Settings, then Webhooks.', 'kirki-ecommerce-braintree'),
            ],
        ]);
    }

    /**
     * Validate settings. Every rule allows a partial save.
     *
     * @param array $settings
     * @return bool
     */
    protected function validate_settings(array $settings)
    {
        parent::validate_settings($settings);

        Validator::make($settings, [
            'public_key' => 'sometimes|string',
            'private_key' => 'sometimes|string',
            'google_merchant_id' => 'sometimes|string',
            'sandbox' => 'sometimes|boolean',
        ])->validate();

        return true;
    }

    /**
     * Sanitize settings. The private key keeps every character, because a text sanitizer can
     * change a key.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, [
            'public_key' => Sanitizer::TEXT,
            'private_key' => Sanitizer::TRIM,
            'google_merchant_id' => Sanitizer::TEXT,
            'sandbox' => Sanitizer::BOOL,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the Braintree API client.
     *
     * @return BraintreeClient
     * @throws Exception If a credential is missing.
     */
    protected function get_client(): BraintreeClient
    {
        if ($this->client) {
            return $this->client;
        }

        if (!$this->has_credentials()) {
            throw_anyway(__('Braintree credentials are missing.', 'kirki-ecommerce-braintree'));
        }

        return $this->client = new BraintreeClient((string) $this->settings['public_key'], (string) $this->settings['private_key'], $this->is_sandbox());
    }

    /**
     * Get the webhook verifier.
     *
     * @return BraintreeWebhookVerifier
     */
    protected function get_verifier(): BraintreeWebhookVerifier
    {
        return new BraintreeWebhookVerifier((string) ($this->settings['public_key'] ?? ''), (string) ($this->settings['private_key'] ?? ''));
    }

    /**
     * Determine whether both API keys are set.
     *
     * @return bool
     */
    protected function has_credentials(): bool
    {
        foreach (['public_key', 'private_key'] as $name) {
            if (empty($this->settings[$name]) || !is_string($this->settings[$name])) {
                return false;
            }
        }

        return true;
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
     * Get the URL of a file in the add-on's assets folder. The file time is the version, so a
     * new release never loads a cached old file.
     *
     * @param string $file The file name, for example checkout.js.
     * @return string
     */
    protected function asset_url(string $file): string
    {
        $plugin_file = dirname(__DIR__) . '/kirki-ecommerce-braintree.php';
        $path = dirname(__DIR__) . '/assets/' . $file;

        return add_query_arg('ver', file_exists($path) ? (string) filemtime($path) : '1', plugins_url('assets/' . $file, $plugin_file));
    }

    /**
     * Get the active merchant accounts, cached for 12 hours. A failed lookup is cached for
     * 5 minutes.
     *
     * @return array<int, array<string, mixed>>|null Null without credentials or when the lookup failed.
     */
    protected function merchant_accounts(): ?array
    {
        if (!$this->has_credentials()) {
            return null;
        }

        $cache_key = BraintreeConstant::CURRENCY_CACHE_KEY_PREFIX . md5(($this->is_sandbox() ? 'sandbox' : 'live') . '|' . $this->settings['public_key']);
        $cached = Cache::get($cache_key);

        if (is_array($cached)) {
            return is_array($cached['accounts'] ?? null) ? $cached['accounts'] : null;
        }

        try {
            $accounts = [];

            foreach ($this->get_client()->merchant_accounts() as $account) {
                $currency = strtoupper((string) ($account['currencyCode'] ?? ''));

                if (($account['status'] ?? '') === BraintreeConstant::MERCHANT_ACCOUNT_ACTIVE && $currency !== '' && !empty($account['id'])) {
                    $accounts[] = ['id' => (string) $account['id'], 'currencyCode' => $currency, 'isDefault' => !empty($account['isDefault'])];
                }
            }
        } catch (Exception $e) {
            Log::warning(sprintf('Braintree merchant accounts cannot be read: %s', $e->getMessage()));
            Cache::put($cache_key, ['failed' => true], BraintreeConstant::CURRENCY_FAILURE_CACHE_SECONDS);

            return null;
        }

        Cache::put($cache_key, ['accounts' => $accounts], BraintreeConstant::CURRENCY_CACHE_SECONDS);

        return $accounts;
    }

    /**
     * Get the merchant account for a currency: the default account when it has the currency,
     * otherwise the first active one.
     *
     * @param string $currency
     * @return string The merchant account ID, or empty for the default account when the lookup failed.
     * @throws Exception If no active merchant account has the currency.
     */
    protected function merchant_account_for(string $currency): string
    {
        $accounts = $this->merchant_accounts();

        if ($accounts === null) {
            return '';
        }

        $matches = array_values(array_filter($accounts, fn($account) => $account['currencyCode'] === $currency));

        if ($matches === []) {
            /* translators: %s: currency code. */
            throw_anyway(sprintf(__('Braintree has no merchant account for %s.', 'kirki-ecommerce-braintree'), $currency));
        }

        foreach ($matches as $account) {
            if ($account['isDefault']) {
                return $account['id'];
            }
        }

        return $matches[0]['id'];
    }

    /**
     * Make a payment attempt: the order ID and a random part. It is the transaction order ID, so
     * Braintree echoes it and a search finds the transaction by it.
     *
     * @param Order $order
     * @return string
     */
    protected function new_attempt(Order $order): string
    {
        return $order->id . '-' . bin2hex(random_bytes(BraintreeConstant::ATTEMPT_RANDOM_BYTES));
    }

    /**
     * Get the order of a payment attempt, if it is the attempt that a Braintree order stores.
     *
     * @param string $attempt
     * @return Order|null
     */
    protected function order_for_attempt(string $attempt): ?Order
    {
        if (!preg_match(BraintreeConstant::ATTEMPT_PATTERN, $attempt, $matches)) {
            return null;
        }

        try {
            $order = $this->order_service->find_order_or_fail((int) $matches[1]);
        } catch (Exception $e) {
            return null;
        }

        if (!$order || $order->payment_provider !== $this->id()) {
            return null;
        }

        $stored_attempt = $this->stored_attempt($order);

        return $stored_attempt !== '' && hash_equals($stored_attempt, $attempt) ? $order : null;
    }

    /**
     * Get the order of a local payment from its provisional transaction ID.
     *
     * @param string $payment_id The local payment ID.
     * @return Order|null
     */
    protected function local_payment_order(string $payment_id): ?Order
    {
        if (!preg_match(BraintreeConstant::PAYMENT_ID_PATTERN, $payment_id)) {
            return null;
        }

        $order = OrderManager::find_by_transaction_id(BraintreeConstant::LOCAL_PAYMENT_ID_PREFIX . $payment_id);

        return $order && $order->payment_provider === $this->id() ? $order : null;
    }

    /**
     * Charge a payment method nonce for an order, and confirm the result.
     *
     * @param Order                $order
     * @param string               $attempt   The payment attempt.
     * @param string               $method    One of the BraintreeConstant::METHOD_* values.
     * @param string               $nonce     The payment method nonce.
     * @param array<string, string> $risk_data The risk data of the customer's request.
     * @return string One of the BraintreeConstant::OUTCOME_* values.
     */
    protected function charge(Order $order, string $attempt, string $method, string $nonce, array $risk_data): string
    {
        if ($this->is_settled($order)) {
            return BraintreeConstant::OUTCOME_ALREADY_PAID;
        }

        if ($order->payment_status === PaymentStatus::FAILED || $this->is_cancelled($order)) {
            return BraintreeConstant::OUTCOME_NOT_CONFIRMED;
        }

        $payment_data = $this->stored_gateway_data($order);

        if (!$this->stored_amount_matches_order($order, $payment_data)) {
            Log::critical(sprintf('Braintree payment of order %d is not charged: the order total changed after the payment started. Expected %s %s.', $order->id, (string) ($payment_data['amount'] ?? ''), (string) ($payment_data['currency'] ?? '')));

            return $this->hold_unpaid_order($order);
        }

        // A local payment is checked from its start, so only the other methods schedule here.
        if ($method !== BraintreeConstant::METHOD_LOCAL) {
            $this->schedule_payment_check($order->id, $attempt, 0, in_array($method, BraintreeConstant::DELAYED_METHODS, true));
        }

        try {
            $transaction = $method === BraintreeConstant::METHOD_ACH
                ? $this->charge_bank_account($order, $payment_data, $nonce, $risk_data)
                : $this->charge_nonce($order, $payment_data, $method, $nonce, $risk_data);
        } catch (BraintreeRejectedException $e) {
            return $this->resolve_rejected_charge($order, $attempt, $e);
        } catch (BraintreeUnknownResultException $e) {
            return $this->resolve_unknown_charge($order, $attempt);
        }

        if ($transaction === null) {
            return BraintreeConstant::OUTCOME_NOT_CONFIRMED;
        }

        $outcome = $this->confirm_transaction($order, $attempt, $transaction);

        // A transaction that is not captured yet (AUTHORIZED) leaves the order unpaid on the success page.
        if ($outcome === BraintreeConstant::OUTCOME_UNKNOWN) {
            Log::critical(sprintf('Braintree charge of order %d has no clear result. A check is scheduled. Check it in the Braintree Control Panel.', $order->id));
        }

        return $outcome;
    }

    /**
     * Charge a card, wallet, PayPal, Venmo or local payment nonce.
     *
     * @param Order                 $order
     * @param array<string, mixed>  $payment_data The payment data that pay() stored.
     * @param string                $method       One of the BraintreeConstant::METHOD_* values.
     * @param string                $nonce        The payment method nonce.
     * @param array<string, string> $risk_data    The risk data of the customer's request.
     * @return array<string, mixed> The transaction.
     * @throws BraintreeRejectedException      If Braintree refuses the charge.
     * @throws BraintreeUnknownResultException If the charge has no clear result.
     */
    protected function charge_nonce(Order $order, array $payment_data, string $method, string $nonce, array $risk_data): array
    {
        $input = [
            'paymentMethodId' => $nonce,
            'apiRequestKey' => $this->charge_request_key((string) $payment_data['attempt']),
            'transaction' => $this->transaction_input($order, $payment_data, $risk_data),
        ];

        if ($method !== BraintreeConstant::METHOD_CARD) {
            return $this->get_client()->charge_payment_method($input);
        }

        $billing_address = (new BraintreeTransactionBuilder($order))->billing_address();

        if ($billing_address !== []) {
            $input['options'] = ['billingAddress' => $billing_address];
        }

        return $this->get_client()->charge_credit_card($input);
    }

    /**
     * Vault and verify a US bank account nonce with an instant network check, then charge it.
     *
     * Braintree has no idempotency key for the vault call. A repeat of a used nonce is refused,
     * and the charge keeps the attempt's key, so the account is never charged twice.
     *
     * @param Order                 $order
     * @param array<string, mixed>  $payment_data The payment data that pay() stored.
     * @param string                $nonce        The bank account nonce.
     * @param array<string, string> $risk_data    The risk data of the customer's request.
     * @return array<string, mixed>|null The transaction, or null when the account is not verified.
     * @throws BraintreeRejectedException      If Braintree refuses a request.
     * @throws BraintreeUnknownResultException If a request has no clear result.
     */
    protected function charge_bank_account(Order $order, array $payment_data, string $nonce, array $risk_data): ?array
    {
        $mandate = (string) ($payment_data['ach_mandate'] ?? BraintreeCheckout::ach_mandate_text(BraintreeCheckout::store_name()));
        $accepted_at = gmdate('Y-m-d\TH:i:s\Z');
        $vault_input = [
            'paymentMethodId' => $nonce,
            'verificationMethod' => BraintreeConstant::ACH_VERIFICATION_METHOD,
            'achMandate' => $mandate,
            'achMandateAcceptedAt' => $accepted_at,
        ];

        if (!empty($payment_data['merchant_account_id'])) {
            $vault_input['verificationMerchantAccountId'] = (string) $payment_data['merchant_account_id'];
        }

        $vaulted = $this->get_client()->vault_us_bank_account($vault_input);
        $payment_method_id = (string) ($vaulted['paymentMethod']['id'] ?? '');
        $is_verified = ($vaulted['paymentMethod']['details']['verified'] ?? false) === true
            || ($vaulted['verification']['status'] ?? '') === BraintreeConstant::ACH_VERIFIED_STATUS;

        if ($payment_method_id === '' || !$is_verified) {
            Log::warning(sprintf('Braintree could not verify the bank account of order %d with a network check. It is not charged.', $order->id));

            return null;
        }

        return $this->get_client()->charge_us_bank_account([
            'paymentMethodId' => $payment_method_id,
            'apiRequestKey' => $this->charge_request_key((string) $payment_data['attempt']),
            'achType' => BraintreeConstant::ACH_TYPE,
            'options' => [
                'standardEntryClassCode' => BraintreeConstant::ACH_ENTRY_CLASS,
                'achMandate' => $mandate,
                'achMandateAcceptedAt' => $accepted_at,
            ],
            'transaction' => $this->transaction_input($order, $payment_data, $risk_data),
        ]);
    }

    /**
     * Build the transaction input of a charge: the amount that pay() stored, the merchant account,
     * the attempt as the order ID, the customer and the risk data.
     *
     * @param Order                 $order
     * @param array<string, mixed>  $payment_data The payment data that pay() stored.
     * @param array<string, string> $risk_data    The risk data of the customer's request.
     * @return array<string, mixed>
     */
    protected function transaction_input(Order $order, array $payment_data, array $risk_data): array
    {
        $input = [
            'amount' => (string) $payment_data['amount'],
            'orderId' => (string) $payment_data['attempt'],
        ];

        if (!empty($payment_data['merchant_account_id'])) {
            $input['merchantAccountId'] = (string) $payment_data['merchant_account_id'];
        }

        $customer_details = (new BraintreeTransactionBuilder($order))->customer_details();

        if ($customer_details !== []) {
            $input['customerDetails'] = $customer_details;
        }

        if ($risk_data !== []) {
            $input['riskData'] = $risk_data;
        }

        return $input;
    }

    /**
     * Get the outcome of a refused charge. A refusal made no transaction, but a second request
     * for the same attempt (a double submit, or a dialog and a webhook together) is refused while
     * the first one charged, so the attempt is searched first.
     *
     * @param Order                      $order
     * @param string                     $attempt
     * @param BraintreeRejectedException $error
     * @return string One of the BraintreeConstant::OUTCOME_* values.
     */
    protected function resolve_rejected_charge(Order $order, string $attempt, BraintreeRejectedException $error): string
    {
        $outcome = $this->confirm_from_search($order, $attempt);

        if ($outcome !== null && $outcome !== BraintreeConstant::OUTCOME_UNKNOWN) {
            return $outcome;
        }

        Log::warning(sprintf('Braintree refused the charge of order %d: %s', $order->id, $error->getMessage()));

        return BraintreeConstant::OUTCOME_NOT_CONFIRMED;
    }

    /**
     * Get the outcome of a charge with no clear result: search once, else leave it to the checks.
     *
     * @param Order  $order
     * @param string $attempt
     * @return string One of the BraintreeConstant::OUTCOME_* values.
     */
    protected function resolve_unknown_charge(Order $order, string $attempt): string
    {
        $outcome = $this->confirm_from_search($order, $attempt);

        if ($outcome !== null && $outcome !== BraintreeConstant::OUTCOME_UNKNOWN) {
            return $outcome;
        }

        Log::critical(sprintf('Braintree charge of order %d has no clear result. A check is scheduled. Check it in the Braintree Control Panel.', $order->id));

        return BraintreeConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Search Braintree for the transactions of an attempt, and confirm the most advanced one.
     *
     * @param Order  $order
     * @param string $attempt
     * @return string|null One of the BraintreeConstant::OUTCOME_* values, or null when Braintree has
     *                     no transaction for the attempt.
     */
    protected function confirm_from_search(Order $order, string $attempt): ?string
    {
        try {
            $transactions = $this->get_client()->find_transactions_by_order_id($attempt);
        } catch (Exception $e) {
            Log::warning(sprintf('Braintree search for payment %s of order %d has no result: %s', $attempt, $order->id, $e->getMessage()));

            return BraintreeConstant::OUTCOME_UNKNOWN;
        }

        $transaction = $this->most_advanced_transaction($attempt, $transactions);

        return $transaction === null ? null : $this->confirm_transaction($order, $attempt, $transaction);
    }

    /**
     * Get the transaction of an attempt that is furthest on: captured first, then open, then failed.
     *
     * @param string                           $attempt
     * @param array<int, array<string, mixed>> $transactions
     * @return array<string, mixed>|null
     */
    protected function most_advanced_transaction(string $attempt, array $transactions): ?array
    {
        $best = null;
        $best_rank = PHP_INT_MAX;

        foreach ($transactions as $transaction) {
            if ((string) ($transaction['orderId'] ?? '') !== $attempt) {
                continue;
            }

            $status = (string) ($transaction['status'] ?? '');
            $rank = in_array($status, BraintreeConstant::CAPTURED_STATUSES, true) ? 0 : (in_array($status, BraintreeConstant::FAILED_STATUSES, true) ? 2 : 1);

            if ($rank < $best_rank) {
                $best = $transaction;
                $best_rank = $rank;
            }
        }

        return $best;
    }

    /**
     * Confirm one transaction of an attempt, and settle, hold or fail the order.
     *
     * A bank debit is paid only when it settles. Its type comes from the transaction, not from
     * the method that the browser posted.
     *
     * @param Order                $order
     * @param string               $attempt
     * @param array<string, mixed> $transaction
     * @return string One of the BraintreeConstant::OUTCOME_* values.
     */
    protected function confirm_transaction(Order $order, string $attempt, array $transaction): string
    {
        if ((string) ($transaction['orderId'] ?? '') !== $attempt) {
            Log::critical(sprintf('Braintree transaction %s does not belong to payment %s of order %d.', (string) ($transaction['id'] ?? ''), $attempt, $order->id));

            return BraintreeConstant::OUTCOME_NOT_CONFIRMED;
        }

        $status = (string) ($transaction['status'] ?? '');

        if ($status === BraintreeConstant::STATUS_SETTLEMENT_DECLINED) {
            return $this->resolve_settlement_declined($order, $transaction);
        }

        if (in_array($status, BraintreeConstant::FAILED_STATUSES, true)) {
            return $this->fail_order($order, $transaction);
        }

        if ($this->is_bank_debit($transaction) && $status !== BraintreeConstant::STATUS_SETTLED) {
            if (!in_array($status, BraintreeConstant::BANK_DEBIT_PENDING_STATUSES, true)) {
                return BraintreeConstant::OUTCOME_UNKNOWN;
            }

            if (!$this->is_settled($order)) {
                $this->store_gateway_data($order, $this->transaction_metadata($transaction));
            }

            return BraintreeConstant::OUTCOME_PENDING;
        }

        if (!in_array($status, BraintreeConstant::CAPTURED_STATUSES, true)) {
            return BraintreeConstant::OUTCOME_UNKNOWN;
        }

        try {
            return $this->apply_settlement($order->id, $transaction);
        } catch (Throwable $e) {
            Log::critical(sprintf('Braintree transaction %s is captured, but order %d did not update: %s', (string) $transaction['id'], $order->id, $e->getMessage()));

            return BraintreeConstant::OUTCOME_UNKNOWN;
        }
    }

    /**
     * Apply a captured transaction to the order under a row lock.
     *
     * The charge, a webhook and a check can run at the same time, so the state is read again after
     * the lock. The caller makes every Braintree call before this method.
     *
     * @param int                  $order_id
     * @param array<string, mixed> $transaction
     * @return string One of the BraintreeConstant::OUTCOME_* values.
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
     * @param array<string, mixed> $transaction
     * @return string One of the BraintreeConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, array $transaction): string
    {
        $transaction_id = (string) $transaction['id'];

        if ($this->is_settled($order)) {
            if ((string) $order->payment_transaction_id !== $transaction_id) {
                Log::critical(sprintf('Braintree transaction %s also captured money for the settled order %d. Check for a double payment in the Braintree Control Panel.', $transaction_id, $order->id));
            }

            return BraintreeConstant::OUTCOME_ALREADY_PAID;
        }

        if ($this->is_cancelled($order)) {
            Log::critical(sprintf('Braintree transaction %s is captured, but order %d is cancelled. Refund it in the Braintree Control Panel.', $transaction_id, $order->id));

            return BraintreeConstant::OUTCOME_ORDER_CANCELLED;
        }

        $this->store_gateway_data($order, $this->transaction_metadata($transaction));

        if (!$this->amount_matches_order($order, $transaction['amount'] ?? null)) {
            $this->hold_order($order);
            Log::critical(sprintf(
                'Braintree transaction %s does not match order %d: expected %s %s, received %s %s.',
                $transaction_id,
                $order->id,
                BraintreeTransactionBuilder::format_amount((int) $order->invoiced_total, (string) $order->currency_code),
                strtoupper((string) $order->currency_code),
                (string) ($transaction['amount']['value'] ?? 'no amount'),
                (string) ($transaction['amount']['currencyCode'] ?? 'no currency')
            ));

            return BraintreeConstant::OUTCOME_HELD_CAPTURED;
        }

        OrderManager::set_transaction_id($order->id, $transaction_id);

        if (($transaction['riskData']['decision'] ?? '') === BraintreeConstant::RISK_DECISION_REVIEW) {
            $this->mark_reviewed_payment_as_paid($order, $transaction_id);
        } else {
            OrderManager::mark_payment_as_paid($order->id);
        }

        $this->record_payment_provider_fee($order, $transaction);

        return BraintreeConstant::OUTCOME_PAID;
    }

    /**
     * Put the order in the paid and on-hold state for a transaction under fraud review.
     *
     * From a failed payment, hold and then paid gives paid_processing, so that order goes paid and
     * then hold.
     *
     * @param Order  $order
     * @param string $transaction_id
     * @return void
     */
    protected function mark_reviewed_payment_as_paid(Order $order, string $transaction_id): void
    {
        if ($order->payment_status === PaymentStatus::FAILED) {
            OrderManager::mark_payment_as_paid($order->id);
            OrderManager::mark_as_on_hold($order->id);
        } else {
            $this->hold_order($order);
            OrderManager::mark_payment_as_paid($order->id);
        }

        Log::warning(sprintf('Braintree transaction %s of order %d is under fraud review. The order is on hold. Do not ship before you check it in the Braintree Control Panel.', $transaction_id, $order->id));
    }

    /**
     * Store the PayPal fee as the payment provider fee, when Braintree reports it in the order
     * currency. A fee in another currency stays only in the payment data.
     *
     * @param Order                $order
     * @param array<string, mixed> $transaction
     * @return void
     */
    protected function record_payment_provider_fee(Order $order, array $transaction): void
    {
        $fee = $transaction['paymentMethodSnapshot']['transactionFee'] ?? null;
        $currency = strtoupper((string) $order->currency_code);

        if (!is_array($fee) || !is_numeric($fee['value'] ?? null) || strtoupper((string) ($fee['currencyCode'] ?? '')) !== $currency) {
            return;
        }

        try {
            OrderManager::set_payment_provider_fee($order->id, Money::to_minor((string) $fee['value'], $currency));
        } catch (Throwable $e) {
            Log::warning(sprintf('Braintree fee of order %d is not stored: %s', $order->id, $e->getMessage()));
        }
    }

    /**
     * Get the safe fields of a transaction for the payment data. No nonce, BIN or account number.
     *
     * @param array<string, mixed> $transaction
     * @return array<string, mixed>
     */
    protected function transaction_metadata(array $transaction): array
    {
        $snapshot = is_array($transaction['paymentMethodSnapshot'] ?? null) ? $transaction['paymentMethodSnapshot'] : [];
        $card = is_array($snapshot['creditCard'] ?? null) ? $snapshot['creditCard'] : (($snapshot['__typename'] ?? '') === 'CreditCardDetails' ? $snapshot : []);
        $metadata = [
            'transaction_id' => (string) ($transaction['id'] ?? ''),
            'legacy_transaction_id' => (string) ($transaction['legacyId'] ?? ''),
            'status' => (string) ($transaction['status'] ?? ''),
            'amount' => (string) ($transaction['amount']['value'] ?? ''),
            'currency_code' => (string) ($transaction['amount']['currencyCode'] ?? ''),
            'merchant_account_id' => (string) ($transaction['merchantAccountId'] ?? ''),
            'payment_type' => (string) ($snapshot['__typename'] ?? ''),
            'risk_decision' => (string) ($transaction['riskData']['decision'] ?? ''),
            'processor_message' => (string) ($transaction['processorAuthorizationResponse']['message'] ?? ''),
            'card_brand' => (string) ($card['brandCode'] ?? ''),
            'card_last4' => (string) ($card['last4'] ?? ''),
            'wallet' => (string) ($card['origin']['type'] ?? ''),
            'liability_shifted' => $card['threeDSecure']['authentication']['liabilityShifted'] ?? null,
            'paypal_payer_email' => (string) ($snapshot['payer']['email'] ?? ''),
            'paypal_fee' => $snapshot['transactionFee'] ?? null,
            'venmo_username' => (string) ($snapshot['username'] ?? ''),
            'local_payment_type' => (string) ($snapshot['type'] ?? ''),
            'bank_account_last4' => $this->is_bank_debit($transaction) ? (string) ($snapshot['usBankAccount']['last4'] ?? $snapshot['last4'] ?? '') : '',
        ];

        return array_filter($metadata, fn($value) => $value !== '' && $value !== null);
    }

    /**
     * Determine whether a transaction is a bank debit, which is paid only when it settles.
     *
     * @param array<string, mixed> $transaction
     * @return bool
     */
    protected function is_bank_debit(array $transaction): bool
    {
        return in_array((string) ($transaction['paymentMethodSnapshot']['__typename'] ?? ''), BraintreeConstant::BANK_DEBIT_SNAPSHOT_TYPES, true);
    }

    /**
     * Handle a settlement decline: fail an unpaid order, or hold a paid one (a bank return after
     * settlement), under the lock.
     *
     * @param Order                $order
     * @param array<string, mixed> $transaction
     * @return string One of the BraintreeConstant::OUTCOME_* values.
     */
    protected function resolve_settlement_declined(Order $order, array $transaction): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order->id);
            $locked = $this->order_service->find_order_or_fail($order->id);
            $is_settled = $this->is_settled($locked);
            $is_this_payment = (string) $locked->payment_transaction_id === (string) ($transaction['id'] ?? '');

            if ($is_settled && $is_this_payment) {
                $this->hold_order($locked);
            } elseif (!$is_settled) {
                $this->store_gateway_data($locked, $this->transaction_metadata($transaction));
                OrderManager::mark_payment_as_failed($locked->id);
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            Log::critical(sprintf('Braintree could not apply the settlement decline of order %d: %s', $order->id, $e->getMessage()));

            return BraintreeConstant::OUTCOME_UNKNOWN;
        }

        if ($is_settled) {
            if ($is_this_payment) {
                Log::critical(sprintf('The bank returned Braintree payment %s of the paid order %d. The order is on hold. Check it in the Braintree Control Panel.', (string) $transaction['id'], $order->id));
            }

            return BraintreeConstant::OUTCOME_ALREADY_PAID;
        }

        return BraintreeConstant::OUTCOME_FAILED;
    }

    /**
     * Mark the order payment as failed under the lock, unless another request settled it first.
     *
     * @param Order                     $order
     * @param array<string, mixed>|null $transaction The failed transaction, or null when there is none.
     * @return string One of the BraintreeConstant::OUTCOME_* values.
     */
    protected function fail_order(Order $order, ?array $transaction = null): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order->id);
            $locked = $this->order_service->find_order_or_fail($order->id);
            $is_settled = $this->is_settled($locked);

            if (!$is_settled && $locked->payment_status !== PaymentStatus::FAILED) {
                if ($transaction !== null) {
                    $this->store_gateway_data($locked, $this->transaction_metadata($transaction));
                }

                OrderManager::mark_payment_as_failed($locked->id);
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            Log::critical(sprintf('Braintree could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return BraintreeConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? BraintreeConstant::OUTCOME_ALREADY_PAID : BraintreeConstant::OUTCOME_FAILED;
    }

    /**
     * Put an unpaid order on hold under the lock, unless another request settled it first.
     *
     * @param Order $order
     * @return string One of the BraintreeConstant::OUTCOME_* values.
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
            Log::critical(sprintf('Braintree could not put order %d on hold: %s', $order->id, $e->getMessage()));

            return BraintreeConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? BraintreeConstant::OUTCOME_ALREADY_PAID : BraintreeConstant::OUTCOME_HELD;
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
     * Determine whether an order is cancelled.
     *
     * @param Order $order
     * @return bool
     */
    protected function is_cancelled(Order $order): bool
    {
        return in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true);
    }

    /**
     * Determine whether a Braintree amount is the order's exact total and currency.
     *
     * @param Order $order
     * @param mixed $amount A Braintree MonetaryAmount: value and currencyCode.
     * @return bool
     */
    protected function amount_matches_order(Order $order, $amount): bool
    {
        if (!is_array($amount)) {
            return false;
        }

        return $this->decimal_matches_order($order, $amount['value'] ?? null, (string) ($amount['currencyCode'] ?? ''));
    }

    /**
     * Determine whether the amount that pay() stored is still the order's total and currency.
     *
     * @param Order                $order
     * @param array<string, mixed> $payment_data
     * @return bool
     */
    protected function stored_amount_matches_order(Order $order, array $payment_data): bool
    {
        return $this->decimal_matches_order($order, $payment_data['amount'] ?? null, (string) ($payment_data['currency'] ?? ''));
    }

    /**
     * Compare a decimal amount and a currency with the order total, in minor units.
     *
     * @param Order  $order
     * @param mixed  $value    A decimal amount.
     * @param string $currency A currency code.
     * @return bool
     */
    protected function decimal_matches_order(Order $order, $value, string $currency): bool
    {
        $order_currency = strtoupper((string) $order->currency_code);

        if (!is_numeric($value) || strtoupper($currency) !== $order_currency) {
            return false;
        }

        try {
            return Money::to_minor((string) $value, $order_currency) === (int) $order->invoiced_total;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Get the page to send the customer to for an outcome.
     *
     * @param Order  $order
     * @param string $outcome One of the BraintreeConstant::OUTCOME_* values.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome): string
    {
        return in_array($outcome, BraintreeConstant::SUCCESS_PAGE_OUTCOMES, true)
            ? Url::get_checkout_success_url($order->uuid)
            : Url::get_checkout_failed_url($order->uuid);
    }

    /**
     * Charge a local payment from a local_payment_completed webhook, for a customer who did not
     * come back from the bank. The attempt's idempotency key stops a second charge when the dialog
     * charged it too.
     *
     * @param array<string, mixed> $local_payment The local-payment element of the webhook.
     * @return bool False when Braintree gave no clear result, so the webhook comes again.
     */
    protected function handle_local_payment_completed(array $local_payment): bool
    {
        $order = $this->local_payment_order($this->text_value($local_payment, 'payment-id'));

        if (!$order) {
            // The provisional ID is replaced when the payment settles, so a repeat finds no order.
            Log::info('Braintree local payment webhook has no unpaid order. It needs no action.');

            return true;
        }

        $attempt = $this->stored_attempt($order);
        $transaction = is_array($local_payment['transaction'] ?? null) ? $local_payment['transaction'] : [];

        if ($this->is_settled($order) || $this->text_value($transaction, 'order-id') !== '') {
            return $this->confirm_from_search($order, $attempt) !== BraintreeConstant::OUTCOME_UNKNOWN;
        }

        $nonce = $this->text_value($local_payment, 'payment-method-nonce');

        if (!preg_match(BraintreeConstant::NONCE_PATTERN, $nonce)) {
            Log::warning(sprintf('Braintree local payment webhook for order %d has no valid nonce.', $order->id));

            return true;
        }

        return $this->charge($order, $attempt, BraintreeConstant::METHOD_LOCAL, $nonce, []) !== BraintreeConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Confirm the attempt of a transaction webhook (ACH settlement, local payment funds).
     *
     * @param array<string, mixed> $transaction The transaction element of the webhook.
     * @return bool False when Braintree gave no clear result, so the webhook comes again.
     */
    protected function handle_transaction_notification(array $transaction): bool
    {
        $attempt = $this->text_value($transaction, 'order-id');
        $order = $this->order_for_attempt($attempt);

        if (!$order) {
            Log::info('Braintree transaction webhook belongs to no Braintree order of this store. It needs no action.');

            return true;
        }

        return $this->confirm_from_search($order, $attempt) !== BraintreeConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Handle a local payment that Braintree reversed or that expired: fail the unpaid order when
     * Braintree has no transaction for the attempt.
     *
     * @param string $payment_id The local payment ID.
     * @return bool False when Braintree gave no clear result, so the webhook comes again.
     */
    protected function handle_local_payment_ended(string $payment_id): bool
    {
        $order = $this->local_payment_order($payment_id);

        if (!$order || $this->is_settled($order)) {
            return true;
        }

        $outcome = $this->confirm_from_search($order, $this->stored_attempt($order));

        if ($outcome === BraintreeConstant::OUTCOME_UNKNOWN) {
            return false;
        }

        if ($outcome === null) {
            Log::warning(sprintf('Braintree local payment %s of order %d ended without a payment.', $payment_id, $order->id));
            $this->fail_order($order);
        }

        return true;
    }

    /**
     * Get the transaction element of a transaction webhook: at the top of the subject, or inside
     * the local-payment-funded element.
     *
     * @param array<string, mixed> $subject
     * @return array<string, mixed>
     */
    protected function notification_transaction(array $subject): array
    {
        if (is_array($subject['transaction'] ?? null)) {
            return $subject['transaction'];
        }

        $funded = $this->subject_part($subject, 'local-payment-funded');

        return is_array($funded['transaction'] ?? null) ? $funded['transaction'] : [];
    }

    /**
     * Get the payment ID of a local payment reversed or expired webhook.
     *
     * @param array<string, mixed> $subject
     * @return string
     */
    protected function local_payment_id_of(array $subject): string
    {
        foreach (['local-payment-reversed', 'local-payment-expired'] as $element) {
            $payment_id = $this->text_value($this->subject_part($subject, $element), 'payment-id');

            if ($payment_id !== '') {
                return $payment_id;
            }
        }

        return '';
    }

    /**
     * Get one element of a webhook subject as an array.
     *
     * @param array<string, mixed> $subject
     * @param string               $element
     * @return array<string, mixed>
     */
    protected function subject_part(array $subject, string $element): array
    {
        return is_array($subject[$element] ?? null) ? $subject[$element] : [];
    }

    /**
     * Get one text value of a parsed webhook element.
     *
     * @param array<string, mixed> $element
     * @param string               $name
     * @return string
     */
    protected function text_value(array $element, string $name): string
    {
        return is_string($element[$name] ?? null) ? trim($element[$name]) : '';
    }

    /**
     * Check one payment attempt, and settle or fail the order if Braintree gives a final answer.
     *
     * @param int    $order_id
     * @param string $attempt
     * @return bool True if the payment is still unresolved.
     */
    protected function check_payment(int $order_id, string $attempt): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Braintree scheduled check found no order %d.', $order_id));

            return false;
        }

        if ($this->is_settled($order) || $order->payment_status === PaymentStatus::FAILED) {
            return false;
        }

        $stored_attempt = $this->stored_attempt($order);

        if ($stored_attempt === '' || !hash_equals($stored_attempt, $attempt)) {
            return false;
        }

        $outcome = $this->confirm_from_search($order, $attempt);

        return $outcome === null || !in_array($outcome, BraintreeConstant::FINAL_OUTCOMES, true);
    }

    /**
     * Get the delays of the payment checks.
     *
     * @param bool $delayed Whether the method settles later.
     * @return int[]
     */
    protected function payment_check_delays(bool $delayed): array
    {
        return $delayed ? BraintreeConstant::DELAYED_PAYMENT_CHECK_DELAYS_SECONDS : BraintreeConstant::PAYMENT_CHECK_DELAYS_SECONDS;
    }

    /**
     * Count the refunds of an order other than this one.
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
     * Get the message of a refused refund. Braintree refunds part of a payment only after it settles.
     *
     * @param BraintreeRejectedException $error
     * @param bool                       $is_full_refund
     * @return string
     */
    protected function rejected_refund_message(BraintreeRejectedException $error, bool $is_full_refund): string
    {
        /* translators: %s: error message. */
        $message = sprintf(__('Braintree Refund Error: %s', 'kirki-ecommerce-braintree'), $error->getMessage());

        if (!$is_full_refund && $error->legacy_code() === BraintreeConstant::LEGACY_CODE_NOT_SETTLED) {
            $message .= ' ' . __('Braintree can refund part of a payment only after it settles, usually within one day. Refund the full amount, or try again later.', 'kirki-ecommerce-braintree');
        }

        return $message;
    }

    /**
     * Look for a refund that Braintree may have made after a refund call with no clear result.
     *
     * @param string $transaction_id The payment transaction ID.
     * @param string $reference      The refund order ID that a partial refund sends.
     * @param string $amount         The refund amount.
     * @param bool   $is_full_refund Whether the call was a full reversal.
     * @return string The refund ID, the payment ID for a void, or empty when no refund is found.
     */
    protected function find_refund_after_unknown_result(string $transaction_id, string $reference, string $amount, bool $is_full_refund): string
    {
        try {
            $transaction = $this->get_client()->get_node($transaction_id);
        } catch (Exception $e) {
            return '';
        }

        if (!is_array($transaction)) {
            return '';
        }

        if ($is_full_refund && ($transaction['status'] ?? '') === BraintreeConstant::STATUS_VOIDED) {
            return $transaction_id;
        }

        foreach ((array) ($transaction['refunds'] ?? []) as $braintree_refund) {
            $is_same_reference = ($braintree_refund['orderId'] ?? '') === $reference;
            $is_same_amount = (string) ($braintree_refund['amount']['value'] ?? '') === $amount;

            if (!empty($braintree_refund['id']) && $is_same_amount && ($is_same_reference || $is_full_refund)) {
                return (string) $braintree_refund['id'];
            }
        }

        return '';
    }

    /**
     * Check one refund, and complete or cancel it if Braintree reports a final state.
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
            $braintree_object = $this->get_client()->get_node((string) $refund->refund_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Braintree refund check for refund %d has no result: %s', $refund_id, $e->getMessage()));

            return true;
        }

        if (!is_array($braintree_object)) {
            Log::warning(sprintf('Braintree has no refund for refund %d of order %d.', $refund_id, $order_id));

            return true;
        }

        return !$this->apply_refund_state($order, $refund, $braintree_object);
    }

    /**
     * Complete or cancel a pending refund from the state that Braintree reports. A refund is done
     * when it settles, and a void when the payment is voided.
     *
     * @param Order                $order
     * @param Refund               $refund
     * @param array<string, mixed> $braintree_object The Braintree refund, or the voided payment transaction.
     * @return bool True if the refund now has a final state.
     */
    protected function apply_refund_state(Order $order, Refund $refund, array $braintree_object): bool
    {
        $status = (string) ($braintree_object['status'] ?? '');

        if (($braintree_object['__typename'] ?? '') === 'Transaction') {
            if ($status !== BraintreeConstant::STATUS_VOIDED) {
                return false;
            }

            $this->update_refund_status($refund, RefundStatus::COMPLETED);

            return true;
        }

        if (in_array($status, BraintreeConstant::REFUND_DONE_STATUSES, true)) {
            $this->update_refund_status($refund, RefundStatus::COMPLETED);

            return true;
        }

        if (in_array($status, BraintreeConstant::REFUND_FAILED_STATUSES, true)) {
            $this->update_refund_status($refund, RefundStatus::CANCELLED);
            Log::warning(sprintf('Braintree refund %d of order %d failed with status %s. Check it in the Braintree Control Panel.', (int) $refund->id, $order->id, $status));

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
     * Get the charge idempotency key of an attempt. One attempt allows one charge.
     *
     * @param string $attempt
     * @return string
     */
    protected function charge_request_key(string $attempt): string
    {
        return $this->request_key('kirki-braintree-charge|' . $attempt);
    }

    /**
     * Get the time window of the refund idempotency key: the current hour in UTC. A refund that
     * Braintree refused can be sent again in the next hour.
     *
     * @return string
     */
    protected function refund_key_window(): string
    {
        return gmdate('YmdH');
    }

    /**
     * Make a UUID-shaped idempotency key from a seed, so the same seed always gives the same key.
     *
     * @param string $seed
     * @return string
     */
    protected function request_key(string $seed): string
    {
        $hash = hash('sha256', $seed);

        return sprintf('%s-%s-%s-%s-%s', substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 4), substr($hash, 16, 4), substr($hash, 20, 12));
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
     * Schedule a payment check. A queue error must not stop the charge, so it only writes a log entry.
     *
     * @param int    $order_id
     * @param string $attempt
     * @param int    $check    The number of the check, from zero.
     * @param bool   $delayed  Whether the method settles later.
     * @return void
     */
    protected function schedule_payment_check(int $order_id, string $attempt, int $check, bool $delayed): void
    {
        try {
            $this->dispatch_payment_check($order_id, $attempt, $check, $delayed, $this->payment_check_delays($delayed)[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Braintree could not schedule a check for payment %s: %s', $attempt, $e->getMessage()));
        }
    }

    /**
     * Put a payment check on the queue.
     *
     * @param int    $order_id
     * @param string $attempt
     * @param int    $check    The number of the check, from zero.
     * @param bool   $delayed  Whether the method settles later.
     * @param int    $delay    Seconds to wait.
     * @return void
     */
    protected function dispatch_payment_check(int $order_id, string $attempt, int $check, bool $delayed, int $delay): void
    {
        BraintreePaymentCheckJob::dispatch($order_id, $attempt, $check, $delayed)->delay($delay);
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
            $this->dispatch_refund_check($order_id, $refund_id, $check, BraintreeConstant::REFUND_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Braintree could not schedule a check for refund %d: %s', $refund_id, $e->getMessage()));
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
        BraintreeRefundCheckJob::dispatch($order_id, $refund_id, $check)->delay($delay);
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
     * Get the payment attempt that the order stores.
     *
     * @param Order $order
     * @return string
     */
    protected function stored_attempt(Order $order): string
    {
        return (string) ($this->stored_gateway_data($order)['attempt'] ?? '');
    }
}
