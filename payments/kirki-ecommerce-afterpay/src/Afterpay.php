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
use Kirki\Ecommerce\Framework\Supports\Facades\Cache;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;
use Kirki\Ecommerce\Framework\Validation\Validator;
use Throwable;

use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\redirect;
use function Kirki\Ecommerce\Framework\throw_anyway;

defined('ABSPATH') || exit;

/**
 * Afterpay and Clearpay payment gateway, using the Afterpay Online API version 2 and the Immediate
 * Payment Flow.
 *
 * The customer return and a scheduled check are only hints. An order becomes paid only after
 * Afterpay reports an approved payment for the stored checkout token that matches the order.
 */
class Afterpay extends PaymentProvider
{
    /** @var AfterpayClient|null */
    protected ?AfterpayClient $client = null;

    public function __construct()
    {
        $this->id = 'afterpay';
        $this->settings_key = 'afterpay';
        $this->title = AfterpayConstant::TITLE_ANY_REGION;
        $this->description = __('Afterpay, Clearpay and Cash App Afterpay Payment Gateway', 'kirki-ecommerce-afterpay');
        $this->icon = $this->icon_url('afterpay');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();

        $this->title = $this->display_title();
        $this->icon = $this->brand_icon((string) $this->icon);
    }

    /**
     * Get the currency of the selected merchant region, or the currencies of all regions when none is selected.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        $region = $this->region();

        if ($region === '') {
            return array_values(array_column(AfterpayConstant::REGIONS, 'currency'));
        }

        return [AfterpayConstant::REGIONS[$region]['currency']];
    }

    /**
     * Create an Afterpay checkout and send the customer to the Afterpay hosted page.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Afterpay is disabled, a setting is missing, the order is not accepted, or the checkout cannot start.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Afterpay is not enabled.', 'kirki-ecommerce-afterpay'));
            }

            if (!$this->supports_currency((string) $order->currency_code)) {
                throw_anyway($this->currency_unavailable_message((string) $order->currency_code));
            }

            $client = $this->get_client();
            $builder = new AfterpayTransactionBuilder($order);
            $total = $builder->total();

            $this->check_amount_limits($order);

            $checkout = $client->create_checkout($builder->build_checkout(
                $this->afterpay_return_url(AfterpayConstant::RETURN_CONFIRM, $order),
                $this->afterpay_return_url(AfterpayConstant::RETURN_CANCEL, $order)
            ));

            $token = is_string($checkout['token'] ?? null) ? $checkout['token'] : '';
            $checkout_url = is_string($checkout['redirectCheckoutUrl'] ?? null) ? $checkout['redirectCheckoutUrl'] : '';

            if (!preg_match(AfterpayConstant::TOKEN_PATTERN, $token) || strpos($checkout_url, 'https://') !== 0) {
                throw_anyway(__('Afterpay did not return a checkout page.', 'kirki-ecommerce-afterpay'));
            }

            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'token' => $token,
                'amount' => $total['amount'],
                'currency' => $total['currency'],
                'expires' => is_string($checkout['expires'] ?? null) ? $checkout['expires'] : '',
                'started' => $this->now(),
            ]));
        } catch (Exception $e) {
            Log::error(sprintf('Afterpay could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Afterpay Payment Error: %s', 'kirki-ecommerce-afterpay'), $e->getMessage()), Exception::class, AfterpayConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::REDIRECT,
            'value' => $checkout_url,
        ]);
    }

    /**
     * Handle a POST to the webhook URL. Afterpay sends no webhooks, so only a return that arrives
     * as a POST does anything.
     *
     * @return bool Always true: nothing that Afterpay can send again needs a retry.
     */
    public function webhook()
    {
        $return_type = (string) Superglobals::query(AfterpayConstant::RETURN_ARGUMENT, '');

        if ($return_type !== '') {
            $this->handle_browser_return($return_type, array_merge(Superglobals::query(), Superglobals::post()))->send();
        }

        return true;
    }

    /**
     * Handle a GET to the webhook URL: the customer returning from Afterpay.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        $return_type = (string) $request->text(AfterpayConstant::RETURN_ARGUMENT);

        return $return_type === '' ? null : $this->handle_browser_return($return_type, Superglobals::query());
    }

    /**
     * Process a browser return, and get the redirect that ends it.
     *
     * @param string               $return_type One of the AfterpayConstant::RETURN_* values.
     * @param array<string, mixed> $data        The raw values of the request.
     * @return RedirectResponse
     */
    public function handle_browser_return(string $return_type, array $data): RedirectResponse
    {
        try {
            $uuid = $this->field($data, AfterpayConstant::ORDER_ARGUMENT);
            $order = $uuid === '' ? null : OrderManager::find_by_uuid($uuid);

            if (!$order || $order->payment_provider !== $this->id()) {
                Log::warning('Afterpay return names no Afterpay order of this store.');

                return redirect(home_url(), 303);
            }

            if ($return_type !== AfterpayConstant::RETURN_CONFIRM) {
                return redirect($this->is_settled($order) ? Url::get_checkout_success_url($order->uuid) : Url::get_checkout_failed_url($order->uuid), 303);
            }

            $token = $this->field($data, AfterpayConstant::TOKEN_ARGUMENT);
            $stored_token = $this->stored_token($order);

            if (!preg_match(AfterpayConstant::TOKEN_PATTERN, $token) || $stored_token === '' || !hash_equals($stored_token, $token)) {
                Log::warning(sprintf('Afterpay return for order %d has a token that the order does not store.', $order->id));

                return redirect($this->is_settled($order) ? Url::get_checkout_success_url($order->uuid) : Url::get_checkout_failed_url($order->uuid), 303);
            }

            $outcome = $this->confirm($order, $token);

            if ($outcome === AfterpayConstant::OUTCOME_UNKNOWN) {
                Log::critical(sprintf('Afterpay payment of order %d has no confirmed result. A check is scheduled.', $order->id));
                $this->schedule_payment_check($order->id, $token, 0);
            }

            return redirect($this->url_for_outcome($order, $outcome), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Afterpay browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Run one scheduled payment check, and schedule the next one if the payment is still unresolved.
     *
     * @param int    $order_id
     * @param string $token    The checkout token.
     * @param int    $check    The number of this check, from zero.
     * @return void
     */
    public function run_payment_check(int $order_id, string $token, int $check): void
    {
        if (!$this->check_payment($order_id, $token)) {
            return;
        }

        $next_check = $check + 1;

        if ($next_check >= count(AfterpayConstant::PAYMENT_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Afterpay payment of order %d has no final result. The scheduled checks have ended. Check it in the Afterpay Business Hub.', $order_id));

            return;
        }

        $this->schedule_payment_check($order_id, $token, $next_check);
    }

    /**
     * Send a refund to Afterpay. An accepted refund stays pending until a check completes it.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when Afterpay accepted the refund.
     * @throws Exception If Afterpay did not accept the refund. CreateRefundAction ignores the return value, so only an exception stops the local refund.
     */
    public function refund(Order $order, Refund $refund)
    {
        $afterpay_order_id = (string) $order->payment_transaction_id;

        if ($afterpay_order_id === '') {
            throw_anyway(__('This order has no Afterpay payment to refund.', 'kirki-ecommerce-afterpay'));
        }

        $request_id = $this->refund_request_id($order, $refund);
        $payload = [
            'amount' => AfterpayTransactionBuilder::money((int) $refund->invoiced_amount, (string) $order->currency_code),
            'requestId' => $request_id,
            'merchantReference' => mb_substr((string) $order->uuid, 0, AfterpayConstant::MAX_REFERENCE_LENGTH),
            'refundMerchantReference' => mb_substr($order->order_number . '-' . $refund->id, 0, AfterpayConstant::MAX_REFUND_REFERENCE_LENGTH),
        ];

        try {
            $response = $this->get_client()->create_refund($afterpay_order_id, $payload);
        } catch (AfterpayRejectedException $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Afterpay Refund Error: %s', 'kirki-ecommerce-afterpay'), $e->getMessage()), Exception::class, AfterpayConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (AfterpayUnknownResultException $e) {
            Log::warning(sprintf('Afterpay refund for order %d has no clear result. Checking the payment.', $order->id));
            $response = $this->find_refund($afterpay_order_id, $request_id);
        }

        $afterpay_refund_id = is_array($response) && is_string($response['refundId'] ?? null) ? $response['refundId'] : '';

        if ($afterpay_refund_id === '') {
            throw_anyway($this->unknown_refund_message());
        }

        $refund->update(['refund_id' => $afterpay_refund_id]);
        $this->schedule_refund_check($order->id, (int) $refund->id, 0);

        return true;
    }

    /**
     * Run one scheduled refund check, and schedule the next one if Afterpay does not list the refund yet.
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

        if ($next_check >= count(AfterpayConstant::REFUND_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Afterpay refund %d of order %d is not confirmed. Check it in the Afterpay Business Hub.', $refund_id, $order_id));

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
                'label' => __('Region', 'kirki-ecommerce-afterpay'),
                'type' => 'select',
                'required' => true,
                'placeholder' => __('Select your Afterpay region', 'kirki-ecommerce-afterpay'),
                'options' => [
                    ['label' => __('Australia (Afterpay, AUD)', 'kirki-ecommerce-afterpay'), 'value' => AfterpayConstant::REGION_AU],
                    ['label' => __('New Zealand (Afterpay, NZD)', 'kirki-ecommerce-afterpay'), 'value' => AfterpayConstant::REGION_NZ],
                    ['label' => __('Canada (Afterpay, CAD)', 'kirki-ecommerce-afterpay'), 'value' => AfterpayConstant::REGION_CA],
                    ['label' => __('United Kingdom (Clearpay, GBP)', 'kirki-ecommerce-afterpay'), 'value' => AfterpayConstant::REGION_GB],
                    ['label' => __('United States (Cash App Afterpay, USD)', 'kirki-ecommerce-afterpay'), 'value' => AfterpayConstant::REGION_US],
                ],
                'description' => __('The country of your Afterpay, Clearpay or Cash App Afterpay merchant account. It sets the currency and the name that shoppers see.', 'kirki-ecommerce-afterpay'),
            ],
            [
                'name' => 'merchant_id',
                'label' => __('Merchant ID', 'kirki-ecommerce-afterpay'),
                'placeholder' => __('Enter your Afterpay Merchant ID', 'kirki-ecommerce-afterpay'),
                'type' => 'text',
                'required' => true,
                'description' => __('Your Afterpay, Clearpay or Cash App Afterpay account manager gives you the Merchant ID and the Secret Key. Sandbox and live credentials are different.', 'kirki-ecommerce-afterpay'),
            ],
            [
                'name' => 'secret_key',
                'label' => __('Secret Key', 'kirki-ecommerce-afterpay'),
                'placeholder' => __('Enter your Afterpay Secret Key', 'kirki-ecommerce-afterpay'),
                'type' => 'password',
                'required' => true,
            ],
            [
                'name' => 'sandbox',
                'label' => __('Sandbox Mode', 'kirki-ecommerce-afterpay'),
                'type' => 'checkbox',
                'description' => __('Use sandbox credentials while Sandbox Mode is on. Afterpay gives live credentials after it certifies your store.', 'kirki-ecommerce-afterpay'),
            ],
        ]);
    }

    /**
     * Validate settings, and check new credentials with Afterpay.
     *
     * @param array $settings
     * @return bool
     * @throws ValidationException When a setting is invalid, or Afterpay refuses the credentials.
     */
    protected function validate_settings(array $settings)
    {
        parent::validate_settings($settings);

        Validator::make($settings, [
            'region' => 'sometimes|string|in:' . implode(',', array_keys(AfterpayConstant::REGIONS)),
            'merchant_id' => 'sometimes|string',
            'secret_key' => 'sometimes|string',
            'sandbox' => 'sometimes|boolean',
        ])->validate();

        $this->check_credentials($settings);

        return true;
    }

    /**
     * Sanitize settings. The Secret Key keeps every character, because a text sanitizer removes
     * sequences such as "<a" and changes the credential.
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
            'secret_key' => Sanitizer::TRIM,
            'sandbox' => Sanitizer::BOOL,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Check new credentials with Get Configuration. Wrong credentials or an account in another
     * currency stop the save. An unclear answer does not, because Afterpay may be down.
     *
     * @param array<string, mixed> $settings The settings to save.
     * @return void
     * @throws ValidationException When Afterpay refuses the credentials or the currency differs.
     */
    protected function check_credentials(array $settings): void
    {
        $merchant_id = is_string($settings['merchant_id'] ?? null) ? $settings['merchant_id'] : '';
        $secret_key = is_string($settings['secret_key'] ?? null) ? $settings['secret_key'] : '';

        if ($merchant_id === '' || $secret_key === '') {
            return;
        }

        $region = $this->valid_region((string) ($settings['region'] ?? ''));
        $sandbox = (bool) ($settings['sandbox'] ?? true);
        $unchanged = $merchant_id === ($this->settings['merchant_id'] ?? null)
            && $secret_key === ($this->settings['secret_key'] ?? null)
            && $region === $this->region()
            && $sandbox === $this->is_sandbox();

        if ($unchanged) {
            return;
        }

        try {
            $configuration = $this->make_client($merchant_id, $secret_key, $sandbox)->get_configuration();
        } catch (AfterpayRejectedException $e) {
            if ($e->http_status() === AfterpayConstant::STATUS_UNAUTHORIZED) {
                $message = sprintf(
                    /* translators: %s: Sandbox or Live. */
                    __('Afterpay did not accept the Merchant ID and Secret Key for %s. Check both values and Sandbox Mode.', 'kirki-ecommerce-afterpay'),
                    $sandbox ? __('Sandbox', 'kirki-ecommerce-afterpay') : __('Live', 'kirki-ecommerce-afterpay')
                );

                throw ValidationException::with_errors([
                    'secret_key' => [$message], // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught centrally in Route.php; ApiExceptionHandler puts the message into a JSON response (HTML-escaping would corrupt it) and SiteExceptionHandler already calls esc_html() once before wp_die().
                ]);
            }

            Log::warning(sprintf('Afterpay could not check the credentials: %s', $e->getMessage()));

            return;
        } catch (AfterpayUnknownResultException $e) {
            Log::warning('Afterpay could not check the credentials, because it gave no clear result. The settings are saved.');

            return;
        }

        $currency = $this->configuration_currency($configuration);

        if ($region !== '' && $currency !== '' && $currency !== AfterpayConstant::REGIONS[$region]['currency']) {
            $message = sprintf(
                /* translators: %s: currency code. */
                __('This Afterpay account uses %s. Select the matching region.', 'kirki-ecommerce-afterpay'),
                $currency
            );

            throw ValidationException::with_errors([
                'region' => [$message], // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught centrally in Route.php; ApiExceptionHandler puts the message into a JSON response (HTML-escaping would corrupt it) and SiteExceptionHandler already calls esc_html() once before wp_die().
            ]);
        }

        Cache::put($this->limits_cache_key($merchant_id, $sandbox), $this->parse_limits($configuration), AfterpayConstant::LIMITS_CACHE_SECONDS);
    }

    /**
     * Stop the payment when the order total is outside the merchant limits. When the limits are
     * unknown, Afterpay decides when it creates the checkout.
     *
     * @param Order $order
     * @return void
     * @throws Exception When the total is below the minimum or above the maximum.
     */
    protected function check_amount_limits(Order $order): void
    {
        $limits = $this->amount_limits();
        $currency = strtoupper((string) $order->currency_code);

        if (empty($limits) || $limits['currency'] !== $currency) {
            return;
        }

        $total = (int) $order->invoiced_total;
        $below = $limits['minimum'] !== null && $total < $limits['minimum'];
        $above = $limits['maximum'] !== null && $total > $limits['maximum'];

        if ($below || $above) {
            throw_anyway(sprintf(
                /* translators: 1: brand name, 2: minimum amount, 3: maximum amount, 4: currency code. */
                __('%1$s accepts orders from %2$s to %3$s %4$s.', 'kirki-ecommerce-afterpay'),
                $this->brand(),
                $limits['minimum'] === null ? '0.00' : AfterpayTransactionBuilder::money($limits['minimum'], $currency)['amount'],
                $limits['maximum'] === null ? '-' : AfterpayTransactionBuilder::money($limits['maximum'], $currency)['amount'],
                $currency
            ));
        }
    }

    /**
     * Get the merchant amount limits, cached for a day, or a failure for five minutes.
     *
     * @return array{currency: string, minimum: int|null, maximum: int|null}|array{} Empty when unknown.
     * @throws Exception If a credential is missing.
     */
    protected function amount_limits(): array
    {
        $key = $this->limits_cache_key((string) $this->settings['merchant_id'], $this->is_sandbox());
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $limits = $this->parse_limits($this->get_client()->get_configuration());
        } catch (AfterpayRejectedException $e) {
            Log::warning(sprintf('Afterpay could not read the amount limits: %s', $e->getMessage()));
            $limits = [];
        } catch (AfterpayUnknownResultException $e) {
            Log::warning('Afterpay could not read the amount limits, because it gave no clear result.');
            $limits = [];
        }

        Cache::put($key, $limits, empty($limits) ? AfterpayConstant::LIMITS_FAILURE_CACHE_SECONDS : AfterpayConstant::LIMITS_CACHE_SECONDS);

        return $limits;
    }

    /**
     * Read the amount limits from a Get Configuration answer.
     *
     * @param array<string, mixed> $configuration The Get Configuration answer.
     * @return array{currency: string, minimum: int|null, maximum: int|null}|array{} Empty when the answer has no limits.
     */
    protected function parse_limits(array $configuration): array
    {
        $currency = $this->configuration_currency($configuration);

        if ($currency === '') {
            return [];
        }

        return [
            'currency' => $currency,
            'minimum' => $this->money_to_minor($configuration['minimumAmount'] ?? null, $currency),
            'maximum' => $this->money_to_minor($configuration['maximumAmount'] ?? null, $currency),
        ];
    }

    /**
     * Get the currency of a Get Configuration answer.
     *
     * @param array<string, mixed> $configuration The Get Configuration answer.
     * @return string
     */
    protected function configuration_currency(array $configuration): string
    {
        foreach (['maximumAmount', 'minimumAmount'] as $field) {
            if (is_array($configuration[$field] ?? null) && is_string($configuration[$field]['currency'] ?? null)) {
                return strtoupper($configuration[$field]['currency']);
            }
        }

        return '';
    }

    /**
     * Convert Afterpay Money to minor units, if it is in the given currency.
     *
     * @param mixed  $money    Afterpay Money: amount and currency.
     * @param string $currency The currency code.
     * @return int|null
     */
    protected function money_to_minor($money, string $currency): ?int
    {
        if (!is_array($money) || strtoupper((string) ($money['currency'] ?? '')) !== $currency || !is_numeric($money['amount'] ?? null)) {
            return null;
        }

        try {
            return Money::to_minor((string) $money['amount'], $currency);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Get the cache key of the amount limits for one account and environment.
     *
     * @param string $merchant_id The Merchant ID.
     * @param bool   $sandbox     Whether the account is a sandbox account.
     * @return string
     */
    protected function limits_cache_key(string $merchant_id, bool $sandbox): string
    {
        return AfterpayConstant::LIMITS_CACHE_PREFIX . md5(($sandbox ? 'sandbox' : 'live') . '|' . $merchant_id);
    }

    /**
     * Get the Afterpay API client for the saved settings.
     *
     * @return AfterpayClient
     * @throws Exception If a credential is missing.
     */
    protected function get_client(): AfterpayClient
    {
        if ($this->client) {
            return $this->client;
        }

        foreach (['merchant_id', 'secret_key'] as $name) {
            if (empty($this->settings[$name]) || !is_string($this->settings[$name])) {
                throw_anyway(__('Afterpay credentials are missing.', 'kirki-ecommerce-afterpay'));
            }
        }

        return $this->client = $this->make_client((string) $this->settings['merchant_id'], (string) $this->settings['secret_key'], $this->is_sandbox());
    }

    /**
     * Make an Afterpay API client.
     *
     * @param string $merchant_id The Merchant ID.
     * @param string $secret_key  The Secret Key.
     * @param bool   $sandbox     Whether to use the sandbox host.
     * @return AfterpayClient
     */
    protected function make_client(string $merchant_id, string $secret_key, bool $sandbox): AfterpayClient
    {
        return new AfterpayClient($merchant_id, $secret_key, $sandbox, $this->user_agent($merchant_id));
    }

    /**
     * Get the User-Agent header that Afterpay requires: plugin, platform, PHP, Merchant ID and site.
     *
     * @param string $merchant_id The Merchant ID.
     * @return string
     */
    protected function user_agent(string $merchant_id): string
    {
        return sprintf(
            '%s/%s (%s/%s; PHP/%s; Merchant/%s) %s',
            AfterpayConstant::PLUGIN_NAME,
            AfterpayConstant::PLUGIN_VERSION,
            AfterpayConstant::PLATFORM_NAME,
            $this->core_version(),
            PHP_VERSION,
            $merchant_id,
            home_url()
        );
    }

    /**
     * Get the Kirki eCommerce version.
     *
     * @return string
     */
    protected function core_version(): string
    {
        try {
            return (string) app()->version();
        } catch (Throwable $e) {
            return '';
        }
    }

    /**
     * Get the selected merchant region, or an empty string when none is selected.
     *
     * @return string
     */
    protected function region(): string
    {
        return $this->valid_region((string) ($this->settings['region'] ?? ''));
    }

    /**
     * Get a known region, or an empty string.
     *
     * @param string $region The region code.
     * @return string
     */
    protected function valid_region(string $region): string
    {
        return isset(AfterpayConstant::REGIONS[$region]) ? $region : '';
    }

    /**
     * Get the brand name that the shopper sees: Clearpay in the United Kingdom, Cash App Afterpay in the United States, otherwise Afterpay.
     *
     * @return string
     */
    protected function brand(): string
    {
        $region = $this->region();

        return $region === '' ? AfterpayConstant::BRAND_AFTERPAY : AfterpayConstant::REGIONS[$region]['brand'];
    }

    /**
     * Get the title that the settings list and the checkout show: both names when no region is selected,
     * otherwise the brand of the selected region.
     *
     * @return string
     */
    protected function display_title(): string
    {
        return $this->region() === '' ? AfterpayConstant::TITLE_ANY_REGION : $this->brand();
    }

    /**
     * Get the icon of the brand. The Clearpay region uses the Clearpay logo when the plugin has it,
     * and no icon otherwise, so a UK shopper never sees the Afterpay mark.
     *
     * @param string $logo_url The URL of the Afterpay logo, or empty.
     * @return string
     */
    protected function brand_icon(string $logo_url): string
    {
        if ($this->brand() !== AfterpayConstant::BRAND_CLEARPAY) {
            return $logo_url;
        }

        if ($logo_url === '' || !file_exists(dirname(__DIR__) . '/assets/' . AfterpayConstant::CLEARPAY_LOGO_FILE)) {
            return '';
        }

        return substr($logo_url, 0, -strlen(AfterpayConstant::LOGO_FILE)) . AfterpayConstant::CLEARPAY_LOGO_FILE;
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
     * Get a return URL. The return type argument tells a confirm from a cancel.
     *
     * @param string $return_type One of the AfterpayConstant::RETURN_* values.
     * @param Order  $order
     * @return string
     */
    protected function afterpay_return_url(string $return_type, Order $order): string
    {
        return add_query_arg([
            AfterpayConstant::RETURN_ARGUMENT => $return_type,
            AfterpayConstant::ORDER_ARGUMENT => (string) $order->uuid,
        ], $this->webhook_url());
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
     * Capture the payment of a checkout token, and settle or fail the order from Afterpay's answer.
     *
     * @param Order  $order
     * @param string $token The checkout token that the order stores.
     * @return string One of the AfterpayConstant::OUTCOME_* values.
     */
    protected function confirm(Order $order, string $token): string
    {
        if ($this->is_settled($order)) {
            return AfterpayConstant::OUTCOME_ALREADY_PAID;
        }

        try {
            $payment = $this->get_client()->capture_payment($token, (string) $order->uuid);
        } catch (AfterpayRejectedException $e) {
            if ($e->error_code() === AfterpayConstant::ERROR_INVALID_TOKEN) {
                return $this->resolve_with_lookup($order, $token, true);
            }

            Log::warning(sprintf('Afterpay refused the capture of order %d: %s', $order->id, $e->getMessage()));

            return AfterpayConstant::OUTCOME_NOT_CONFIRMED;
        } catch (AfterpayUnknownResultException $e) {
            Log::warning(sprintf('Afterpay capture of order %d has no clear result. Checking the payment.', $order->id));

            return $this->resolve_with_lookup($order, $token, false);
        }

        return $this->apply_payment($order, $token, $payment);
    }

    /**
     * Resolve a capture with Get Payment By Token.
     *
     * A capture of a token that is already captured, or that expired, both give invalid_token. The
     * lookup tells them apart, so a captured payment is never failed.
     *
     * @param Order  $order
     * @param string $token           The checkout token.
     * @param bool   $not_found_fails Whether "no payment" is final: true after invalid_token.
     * @return string One of the AfterpayConstant::OUTCOME_* values.
     */
    protected function resolve_with_lookup(Order $order, string $token, bool $not_found_fails): string
    {
        try {
            $payment = $this->get_client()->get_payment_by_token($token);
        } catch (AfterpayRejectedException $e) {
            if ($e->error_code() === AfterpayConstant::ERROR_NOT_FOUND && $not_found_fails) {
                Log::warning(sprintf('Afterpay checkout of order %d is invalid or expired, and has no payment.', $order->id));

                return $this->fail_order($order);
            }

            Log::warning(sprintf('Afterpay payment lookup for order %d failed: %s', $order->id, $e->getMessage()));

            return AfterpayConstant::OUTCOME_UNKNOWN;
        } catch (AfterpayUnknownResultException $e) {
            return AfterpayConstant::OUTCOME_UNKNOWN;
        }

        return $this->apply_payment($order, $token, $payment);
    }

    /**
     * Settle or fail the order from an Afterpay Payment.
     *
     * @param Order                $order
     * @param string               $token   The checkout token.
     * @param array<string, mixed> $payment The Afterpay Payment.
     * @return string One of the AfterpayConstant::OUTCOME_* values.
     */
    protected function apply_payment(Order $order, string $token, array $payment): string
    {
        $status = (string) ($payment['status'] ?? '');

        if ($status === AfterpayConstant::STATUS_DECLINED) {
            Log::info(sprintf('Afterpay declined the payment of order %d.', $order->id));

            return $this->fail_order($order);
        }

        if ($status !== AfterpayConstant::STATUS_APPROVED || !is_string($payment['id'] ?? null) || $payment['id'] === '') {
            Log::warning(sprintf('Afterpay payment of order %d has an unexpected answer (status "%s").', $order->id, $status));

            return AfterpayConstant::OUTCOME_UNKNOWN;
        }

        try {
            return $this->apply_settlement($order->id, $token, $payment);
        } catch (Throwable $e) {
            Log::critical(sprintf('Afterpay payment %s is approved, but order %d did not update: %s', $payment['id'], $order->id, $e->getMessage()));

            return AfterpayConstant::OUTCOME_UNKNOWN;
        }
    }

    /**
     * Apply an approved payment to the order under a row lock.
     *
     * The return and a check can run at the same time, so the state is read again after the
     * lock. The caller makes every Afterpay call before this method.
     *
     * @param int                  $order_id
     * @param string               $token    The checkout token.
     * @param array<string, mixed> $payment  The approved Afterpay Payment.
     * @return string One of the AfterpayConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, string $token, array $payment): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $outcome = $this->apply_settlement_to_locked_order($order, $token, $payment);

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
     * @param string               $token   The checkout token.
     * @param array<string, mixed> $payment The approved Afterpay Payment.
     * @return string One of the AfterpayConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, string $token, array $payment): string
    {
        $payment_id = (string) $payment['id'];

        if ($this->is_settled($order)) {
            if ((string) $order->payment_transaction_id !== $payment_id) {
                Log::critical(sprintf('Afterpay payment %s is also approved for the settled order %d. Check for a double payment in the Afterpay Business Hub.', $payment_id, $order->id));
            }

            return AfterpayConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('Afterpay payment %s is approved, but order %d is cancelled. Refund it in the Afterpay Business Hub.', $payment_id, $order->id));

            return AfterpayConstant::OUTCOME_ORDER_CANCELLED;
        }

        $payment_token = is_string($payment['token'] ?? null) ? $payment['token'] : $token;

        if (!hash_equals($this->stored_token($order), $payment_token)) {
            $this->hold_order($order);
            Log::critical(sprintf('Afterpay payment %s is approved for a token that order %d does not store. Check it in the Afterpay Business Hub.', $payment_id, $order->id));

            return AfterpayConstant::OUTCOME_HELD_CAPTURED;
        }

        $this->store_gateway_data($order, array_intersect_key($payment, array_flip(AfterpayConstant::STORED_PAYMENT_FIELDS)));

        if (!$this->price_matches_order($order, $payment['originalAmount'] ?? null)) {
            $this->hold_order($order);
            Log::critical(sprintf(
                'Afterpay payment %s does not match order %d: expected %s %s, received %s %s.',
                $payment_id,
                $order->id,
                AfterpayTransactionBuilder::money((int) $order->invoiced_total, (string) $order->currency_code)['amount'],
                strtoupper((string) $order->currency_code),
                (string) ($payment['originalAmount']['amount'] ?? 'no amount'),
                (string) ($payment['originalAmount']['currency'] ?? 'no currency')
            ));

            return AfterpayConstant::OUTCOME_HELD_CAPTURED;
        }

        OrderManager::set_transaction_id($order->id, $payment_id);
        OrderManager::mark_payment_as_paid($order->id);

        return AfterpayConstant::OUTCOME_PAID;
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
     * @return string One of the AfterpayConstant::OUTCOME_* values.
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
            Log::critical(sprintf('Afterpay could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return AfterpayConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? AfterpayConstant::OUTCOME_ALREADY_PAID : AfterpayConstant::OUTCOME_FAILED;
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
     * Determine whether Afterpay Money has the order's exact total and currency.
     *
     * @param Order $order
     * @param mixed $money Afterpay Money: amount and currency.
     * @return bool
     */
    protected function price_matches_order(Order $order, $money): bool
    {
        return $this->money_to_minor($money, strtoupper((string) $order->currency_code)) === (int) $order->invoiced_total;
    }

    /**
     * Get the page to send the customer to for an outcome.
     *
     * @param Order  $order
     * @param string $outcome One of the AfterpayConstant::OUTCOME_* values.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome): string
    {
        return in_array($outcome, AfterpayConstant::SUCCESS_PAGE_OUTCOMES, true)
            ? Url::get_checkout_success_url($order->uuid)
            : Url::get_checkout_failed_url($order->uuid);
    }

    /**
     * Check one payment, and settle or fail the order if Afterpay gives a final answer.
     *
     * When Afterpay has no payment for the token, the capture is sent again while the capture
     * window is open. The store asked for this capture before, and Afterpay makes it idempotent on
     * the token.
     *
     * @param int    $order_id
     * @param string $token    The checkout token.
     * @return bool True if the payment is still unresolved.
     */
    protected function check_payment(int $order_id, string $token): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Afterpay scheduled check found no order %d.', $order_id));

            return false;
        }

        if ($this->is_settled($order) || $order->payment_status === PaymentStatus::FAILED) {
            return false;
        }

        $stored_token = $this->stored_token($order);

        if ($stored_token === '' || !hash_equals($stored_token, $token)) {
            Log::warning(sprintf('Afterpay scheduled check for order %d has a token that the order no longer stores.', $order_id));

            return false;
        }

        try {
            $payment = $this->get_client()->get_payment_by_token($token);
        } catch (AfterpayRejectedException $e) {
            if ($e->error_code() !== AfterpayConstant::ERROR_NOT_FOUND) {
                Log::warning(sprintf('Afterpay scheduled check for order %d failed: %s', $order_id, $e->getMessage()));

                return false;
            }

            if (!$this->capture_window_is_open($order)) {
                Log::warning(sprintf('Afterpay has no payment for order %d, and the capture window has ended. No money was taken.', $order_id));

                return false;
            }

            return $this->confirm($order, $token) === AfterpayConstant::OUTCOME_UNKNOWN;
        } catch (AfterpayUnknownResultException $e) {
            Log::warning(sprintf('Afterpay scheduled check for order %d has no result.', $order_id));

            return true;
        }

        return $this->apply_payment($order, $token, $payment) === AfterpayConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Determine whether Afterpay still accepts a capture of the order's checkout.
     *
     * @param Order $order
     * @return bool
     */
    protected function capture_window_is_open(Order $order): bool
    {
        $started = (int) ($this->stored_gateway_data($order)['started'] ?? 0);

        return $started > 0 && $this->now() - $started < AfterpayConstant::CAPTURE_WINDOW_SECONDS;
    }

    /**
     * Check one refund, and complete it when Afterpay lists it on the payment.
     *
     * @param int $order_id
     * @param int $refund_id The ID of the refund row.
     * @return bool True if the refund is not confirmed yet.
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
            $payment = $this->get_client()->get_payment((string) $order->payment_transaction_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Afterpay refund check for refund %d has no result: %s', $refund_id, $e->getMessage()));

            return true;
        }

        foreach ((array) ($payment['refunds'] ?? []) as $afterpay_refund) {
            if (is_array($afterpay_refund) && (string) ($afterpay_refund['refundId'] ?? '') === (string) $refund->refund_id) {
                OrderManager::update_refund(UpdateRefundPayloadDTO::from_array(array_merge($refund->to_array(), [
                    'invoiced_amount' => $refund->invoiced_amount,
                    'status' => RefundStatus::COMPLETED,
                ])));

                return false;
            }
        }

        return true;
    }

    /**
     * Find a refund on the payment by its request ID, after a refund with no clear result.
     *
     * @param string $afterpay_order_id The Afterpay order ID.
     * @param string $request_id        The refund request ID.
     * @return array<string, mixed>|null
     */
    protected function find_refund(string $afterpay_order_id, string $request_id): ?array
    {
        try {
            $payment = $this->get_client()->get_payment($afterpay_order_id);
        } catch (Exception $e) {
            return null;
        }

        foreach ((array) ($payment['refunds'] ?? []) as $afterpay_refund) {
            if (is_array($afterpay_refund) && (string) ($afterpay_refund['requestId'] ?? '') === $request_id) {
                return $afterpay_refund;
            }
        }

        return null;
    }

    /**
     * Get the refund request ID, in UUID format.
     *
     * It is the same when an admin repeats a refund in the same hour after a refund with no clear
     * result, because a thrown exception removes the refund row. Afterpay then returns its first
     * answer and does not refund twice. A refund that Afterpay refused can be tried again in the
     * next hour, or at once with another amount.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string
     */
    protected function refund_request_id(Order $order, Refund $refund): string
    {
        $earlier_refunds = 0;

        foreach ($order->refunds()->get() as $earlier) {
            if ((int) $earlier->id !== (int) $refund->id) {
                $earlier_refunds++;
            }
        }

        $hash = hash('sha256', sprintf('kirki-ecommerce-afterpay|%d|%d|%d|%s', $order->id, $earlier_refunds, (int) $refund->invoiced_amount, $this->refund_key_window()));

        return sprintf('%s-%s-%s-%s-%s', substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 4), substr($hash, 16, 4), substr($hash, 20, 12));
    }

    /**
     * Get the time window of the refund request ID: the current hour in UTC.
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
        return __('Afterpay did not confirm the refund. Try again in the same hour: a repeat does not refund twice. After that, check the Afterpay Business Hub first.', 'kirki-ecommerce-afterpay');
    }

    /**
     * Get the current time as a Unix timestamp.
     *
     * @return int
     */
    protected function now(): int
    {
        return time();
    }

    /**
     * Schedule a payment check. A queue error must not stop the return, so it only writes a log entry.
     *
     * @param int    $order_id
     * @param string $token    The checkout token.
     * @param int    $check    The number of the check, from zero.
     * @return void
     */
    protected function schedule_payment_check(int $order_id, string $token, int $check): void
    {
        try {
            $this->dispatch_payment_check($order_id, $token, $check, AfterpayConstant::PAYMENT_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Afterpay could not schedule a check for order %d: %s', $order_id, $e->getMessage()));
        }
    }

    /**
     * Put a payment check on the queue.
     *
     * @param int    $order_id
     * @param string $token    The checkout token.
     * @param int    $check    The number of the check, from zero.
     * @param int    $delay    Seconds to wait.
     * @return void
     */
    protected function dispatch_payment_check(int $order_id, string $token, int $check, int $delay): void
    {
        AfterpayPaymentCheckJob::dispatch($order_id, $token, $check)->delay($delay);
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
            $this->dispatch_refund_check($order_id, $refund_id, $check, AfterpayConstant::REFUND_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Afterpay could not schedule a check for refund %d: %s', $refund_id, $e->getMessage()));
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
        AfterpayRefundCheckJob::dispatch($order_id, $refund_id, $check)->delay($delay);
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
     * Get the checkout token that the order stores.
     *
     * @param Order $order
     * @return string
     */
    protected function stored_token(Order $order): string
    {
        return (string) ($this->stored_gateway_data($order)['token'] ?? '');
    }
}
