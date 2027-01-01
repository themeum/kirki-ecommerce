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
 * Mercado Pago payment gateway, using Checkout Pro with the Preferences API.
 *
 * The browser return, a webhook, and a scheduled check are only hints. An order becomes paid only
 * after the Payments API reports an approved payment that matches the order.
 */
class Mercadopago extends PaymentProvider
{
    /** @var MercadopagoClient|null */
    protected ?MercadopagoClient $client = null;

    public function __construct()
    {
        $this->id = 'mercado-pago';
        $this->settings_key = 'mercado-pago';
        $this->title = __('Mercado Pago', 'kirki-ecommerce-mercado-pago');
        $this->description = __('Mercado Pago Payment Gateway', 'kirki-ecommerce-mercado-pago');
        $this->icon = $this->icon_url('mercado-pago');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    /**
     * Get the currency of the account country. Mercado Pago accepts one currency per account.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        $site = $this->site();

        return $site === '' ? [] : [MercadopagoConstant::SITE_CURRENCIES[$site]];
    }

    /**
     * Create a Checkout Pro preference and send the customer to the Mercado Pago page.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Mercado Pago is disabled, a setting is missing, or the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Mercado Pago is not enabled.', 'kirki-ecommerce-mercado-pago'));
            }

            if ($this->site() === '') {
                throw_anyway(__('Select the country of your Mercado Pago account in the settings.', 'kirki-ecommerce-mercado-pago'));
            }

            if (!$this->supports_currency((string) $order->currency_code)) {
                throw_anyway($this->currency_unavailable_message((string) $order->currency_code));
            }

            $client = $this->get_client();
            $reference = $order->id . '-' . bin2hex(random_bytes(MercadopagoConstant::RANDOM_REFERENCE_BYTES));
            $payload = (new MercadopagoTransactionBuilder($order))->build_preference($reference, $this->return_urls(), $this->now());
            $response = $client->create_preference($payload, MercadopagoConstant::IDEMPOTENCY_PREFIX . $reference);
            $page_url = (string) ($response['init_point'] ?? '');

            if (stripos($page_url, 'https://') !== 0) {
                throw_anyway(__('Mercado Pago did not return a checkout page.', 'kirki-ecommerce-mercado-pago'));
            }

            $site = (string) ($response['site_id'] ?? '');

            if ($site !== '' && $site !== $this->site()) {
                /* translators: 1: Mercado Pago site of the account, 2: Mercado Pago site in the settings. */
                throw_anyway(sprintf(__('The Mercado Pago account is for site %1$s, but the settings select site %2$s. Select the country of your account.', 'kirki-ecommerce-mercado-pago'), $site, $this->site()));
            }

            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'reference' => $reference,
                'preference_id' => (string) ($response['id'] ?? ''),
                'amount' => MercadopagoTransactionBuilder::format_amount((int) $order->invoiced_total, (string) $order->currency_code),
                'currency' => strtoupper((string) $order->currency_code),
            ]));
        } catch (Exception $e) {
            Log::error(sprintf('Mercado Pago could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Mercado Pago Payment Error: %s', 'kirki-ecommerce-mercado-pago'), $e->getMessage()), Exception::class, MercadopagoConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        $this->schedule_payment_check($order->id, $reference, 0);

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::REDIRECT,
            'value' => $page_url,
        ]);
    }

    /**
     * Handle a POST to the webhook URL: a webhook, or a return that arrives as a POST.
     *
     * @return bool True if the webhook was handled or ignored on purpose. False gives a client
     *              error, so Mercado Pago sends it again.
     * @throws Exception If the Access Token is missing.
     */
    public function webhook()
    {
        $return_type = (string) Superglobals::query(MercadopagoConstant::RETURN_ARGUMENT, '');

        if (in_array($return_type, MercadopagoConstant::RETURN_TYPES, true)) {
            $this->handle_browser_return($return_type, Superglobals::query())->send();
        }

        return $this->handle_notification(
            Superglobals::query(),
            (string) file_get_contents('php://input'),
            (string) Superglobals::server(MercadopagoConstant::SIGNATURE_HEADER, ''),
            (string) Superglobals::server(MercadopagoConstant::REQUEST_ID_HEADER, '')
        );
    }

    /**
     * Handle a GET to the webhook URL: the customer returning from Mercado Pago.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        $return_type = (string) $request->text(MercadopagoConstant::RETURN_ARGUMENT);

        return in_array($return_type, MercadopagoConstant::RETURN_TYPES, true)
            ? $this->handle_browser_return($return_type, Superglobals::query())
            : null;
    }

    /**
     * Process a browser return, and get the redirect that ends it.
     *
     * @param string               $return_type One of the MercadopagoConstant::RETURN_* values.
     * @param array<string, mixed> $data        The raw query values of the request.
     * @return RedirectResponse
     */
    public function handle_browser_return(string $return_type, array $data): RedirectResponse
    {
        try {
            $order = $this->find_order_for_reference($this->field($data, 'external_reference'));

            if (!$order) {
                Log::warning('Mercado Pago return has no matching order.');

                return redirect(home_url(), 303);
            }

            $payment_id = $this->return_payment_id($data);

            if ($payment_id === '') {
                $outcome = $return_type === MercadopagoConstant::RETURN_FAILURE ? MercadopagoConstant::OUTCOME_NOT_CONFIRMED : MercadopagoConstant::OUTCOME_PENDING;

                return redirect($this->url_for_outcome($order, $this->is_settled($order) ? MercadopagoConstant::OUTCOME_ALREADY_PAID : $outcome), 303);
            }

            $outcome = $this->process_payment($order, $payment_id, $return_type === MercadopagoConstant::RETURN_FAILURE);

            if ($outcome === null) {
                return redirect(home_url(), 303);
            }

            if ($outcome === MercadopagoConstant::OUTCOME_UNKNOWN) {
                Log::critical(sprintf('Mercado Pago payment %s of order %d has no confirmed result. The scheduled checks continue.', $payment_id, $order->id));
            }

            return redirect($this->url_for_outcome($order, $outcome), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Mercado Pago browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Process a webhook. Only a payment notification can change an order, and only through the
     * Payments API answer.
     *
     * @param array<string, mixed> $query      The raw query values.
     * @param string               $raw_body   The raw request body.
     * @param string               $signature  The x-signature header.
     * @param string               $request_id The x-request-id header.
     * @return bool True if the webhook was handled or ignored on purpose. False when the Payments
     *              API gave no clear result, so Mercado Pago sends it again.
     * @throws Exception If the Access Token is missing.
     */
    public function handle_notification(array $query, string $raw_body, string $signature, string $request_id): bool
    {
        if (isset($query[MercadopagoConstant::LEGACY_TOPIC_ARGUMENT]) && !isset($query[MercadopagoConstant::NOTIFICATION_TYPE_ARGUMENT])) {
            return true;
        }

        $body = json_decode($raw_body, true);
        $body = is_array($body) ? $body : [];
        $type = $this->field($query, MercadopagoConstant::NOTIFICATION_TYPE_ARGUMENT);
        $type = $type !== '' ? $type : $this->field($body, 'type');
        $query_id = $this->field($query, MercadopagoConstant::NOTIFICATION_ID_ARGUMENT);
        $data_id = $query_id !== '' ? $query_id : $this->field(is_array($body['data'] ?? null) ? $body['data'] : [], 'id');

        if ($type !== MercadopagoConstant::NOTIFICATION_PAYMENT) {
            if (in_array($type, MercadopagoConstant::NOTIFICATION_WARNING_TYPES, true)) {
                Log::warning(sprintf('Mercado Pago sent a %s notification for %s. Check it in the Mercado Pago dashboard.', $type, $data_id));
            }

            return true;
        }

        if (!preg_match(MercadopagoConstant::PAYMENT_ID_PATTERN, $data_id)) {
            Log::warning('Mercado Pago payment notification has no valid payment ID.');

            return true;
        }

        $this->check_signature($query_id, $request_id, $signature);

        try {
            $payment = $this->get_client()->get_payment($data_id);
        } catch (MercadopagoUnknownResultException $e) {
            Log::warning(sprintf('Mercado Pago payment %s from a notification has no result.', $data_id));

            return false;
        } catch (MercadopagoRejectedException $e) {
            Log::warning(sprintf('Mercado Pago payment %s from a notification cannot be read: %s', $data_id, $e->getMessage()));

            return true;
        }

        $order = $this->find_order_for_reference((string) ($payment['external_reference'] ?? ''));

        if (!$order) {
            Log::info(sprintf('Mercado Pago payment %s belongs to no order of this store.', $data_id));

            return true;
        }

        $has_refund = (float) ($payment['transaction_amount_refunded'] ?? 0) > 0;

        // A refund that failed no longer counts in the refunded amount.
        if (($has_refund || count($order->refunds()->get()) > 0) && $data_id === (string) $order->payment_transaction_id) {
            return $this->record_refunds($order, $data_id);
        }

        return $this->confirm($order, $payment, false) !== MercadopagoConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Record every approved refund of a payment, also the ones made in the Mercado Pago dashboard, and fail the
     * refunds of the store that Mercado Pago did not pay.
     *
     * @param Order  $order
     * @param string $payment_id The Mercado Pago payment ID.
     * @return bool False when the API gave no clear result, so Mercado Pago sends the notification again.
     */
    protected function record_refunds(Order $order, string $payment_id): bool
    {
        try {
            $mercadopago_refunds = $this->get_client()->get_refunds($payment_id);
        } catch (MercadopagoUnknownResultException $e) {
            return false;
        } catch (MercadopagoRejectedException $e) {
            Log::warning(sprintf('Mercado Pago refunds of order %d cannot be read: %s', $order->id, $e->getMessage()));

            return true;
        }

        foreach ($mercadopago_refunds as $mercadopago_refund) {
            $refund_id = (string) ($mercadopago_refund['id'] ?? '');
            $amount = $mercadopago_refund['amount'] ?? null;

            if (in_array($mercadopago_refund['status'] ?? '', MercadopagoConstant::REFUND_FAILED_STATUSES, true)) {
                $this->fail_refund($order, $refund_id);
            } elseif ($refund_id !== '' && is_numeric($amount) && ($mercadopago_refund['status'] ?? '') === MercadopagoConstant::REFUND_APPROVED) {
                OrderManager::record_gateway_refund($order, $refund_id, Money::to_minor((string) $amount, strtoupper((string) $order->currency_code)));
            }
        }

        return true;
    }

    /**
     * Fail the refund with a Mercado Pago refund ID, if the store has it and it did not fail yet.
     *
     * @param Order  $order
     * @param string $refund_id The Mercado Pago refund ID.
     * @return void
     */
    protected function fail_refund(Order $order, string $refund_id): void
    {
        foreach ($order->refunds()->get() as $refund) {
            if ($refund_id !== '' && (string) $refund->refund_id === $refund_id && $refund->status !== RefundStatus::FAILED) {
                $this->update_refund_status($refund, RefundStatus::FAILED);
            }
        }
    }

    /**
     * Run one scheduled payment check, and schedule the next one if the payment is still open.
     *
     * @param int    $order_id
     * @param string $reference The attempt reference.
     * @param int    $check     The number of this check, from zero.
     * @return void
     */
    public function run_payment_check(int $order_id, string $reference, int $check): void
    {
        if (!$this->check_payment($order_id, $reference)) {
            return;
        }

        $next_check = $check + 1;

        if ($next_check >= count(MercadopagoConstant::PAYMENT_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Mercado Pago payment %s of order %d has no approved payment. The scheduled checks have ended.', $reference, $order_id));

            return;
        }

        $this->schedule_payment_check($order_id, $reference, $next_check);
    }

    /**
     * Send a refund to Mercado Pago. An accepted refund stays pending until a check completes it.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when Mercado Pago accepted the refund.
     * @throws Exception If Mercado Pago did not accept the refund. The refund then gets the status failed.
     */
    public function refund(Order $order, Refund $refund)
    {
        $payment_id = (string) $order->payment_transaction_id;

        if ($payment_id === '') {
            throw_anyway(__('This order has no Mercado Pago payment to refund.', 'kirki-ecommerce-mercado-pago'));
        }

        try {
            $response = $this->get_client()->create_refund($payment_id, $this->refund_amount($order, $refund), $this->refund_idempotency_key($order, $refund));
        } catch (MercadopagoUnknownResultException $e) {
            throw_anyway($this->unknown_refund_message(), Exception::class, MercadopagoConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (Exception $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Mercado Pago Refund Error: %s', 'kirki-ecommerce-mercado-pago'), $e->getMessage()), Exception::class, MercadopagoConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        $refund_id = (string) ($response['id'] ?? '');
        $status = (string) ($response['status'] ?? '');

        if (in_array($status, MercadopagoConstant::REFUND_FAILED_STATUSES, true)) {
            /* translators: %s: Mercado Pago refund status. */
            throw_anyway(sprintf(__('Mercado Pago refused the refund: %s', 'kirki-ecommerce-mercado-pago'), $status));
        }

        if ($refund_id === '' || !in_array($status, MercadopagoConstant::REFUND_ACCEPTED_STATUSES, true)) {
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

        if ($next_check >= count(MercadopagoConstant::REFUND_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Mercado Pago refund %d of order %d has no final state. Check it in the Mercado Pago dashboard.', $refund_id, $order_id));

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
                'name' => 'access_token',
                'label' => __('Access Token', 'kirki-ecommerce-mercado-pago'),
                'placeholder' => __('Enter your Mercado Pago Access Token', 'kirki-ecommerce-mercado-pago'),
                'type' => 'password',
                'required' => true,
                'description' => __('Your integrations, then your application, then Credentials. Use the Access Token of your test seller account to test, and the production Access Token to take real payments.', 'kirki-ecommerce-mercado-pago'),
            ],
            [
                'name' => 'country',
                'label' => __('Account Country', 'kirki-ecommerce-mercado-pago'),
                'type' => 'select',
                'required' => true,
                'placeholder' => __('Select the country of your Mercado Pago account', 'kirki-ecommerce-mercado-pago'),
                'options' => [
                    ['label' => __('Argentina (ARS)', 'kirki-ecommerce-mercado-pago'), 'value' => 'MLA'],
                    ['label' => __('Brazil (BRL)', 'kirki-ecommerce-mercado-pago'), 'value' => 'MLB'],
                    ['label' => __('Chile (CLP)', 'kirki-ecommerce-mercado-pago'), 'value' => 'MLC'],
                    ['label' => __('Colombia (COP)', 'kirki-ecommerce-mercado-pago'), 'value' => 'MCO'],
                    ['label' => __('Mexico (MXN)', 'kirki-ecommerce-mercado-pago'), 'value' => 'MLM'],
                    ['label' => __('Peru (PEN)', 'kirki-ecommerce-mercado-pago'), 'value' => 'MPE'],
                    ['label' => __('Uruguay (UYU)', 'kirki-ecommerce-mercado-pago'), 'value' => 'MLU'],
                ],
                'description' => __('Mercado Pago accepts only the currency of your account country.', 'kirki-ecommerce-mercado-pago'),
            ],
            [
                'name' => 'webhook_secret',
                'label' => __('Webhook Secret', 'kirki-ecommerce-mercado-pago'),
                'placeholder' => __('Enter your webhook secret signature', 'kirki-ecommerce-mercado-pago'),
                'type' => 'password',
                'description' => __('Optional. Your integrations, then Webhooks, then Configure notifications. Add the webhook URL below for the Payments event and copy the secret signature.', 'kirki-ecommerce-mercado-pago'),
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
            'access_token' => 'sometimes|string',
            'country' => 'sometimes|string|in:' . implode(',', array_keys(MercadopagoConstant::SITE_CURRENCIES)),
            'webhook_secret' => 'sometimes|string',
        ])->validate();

        return true;
    }

    /**
     * Sanitize settings. The token and the secret keep every character, because a text sanitizer
     * removes sequences such as "<a" and changes them.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, [
            'access_token' => Sanitizer::TRIM,
            'country' => Sanitizer::TEXT,
            'webhook_secret' => Sanitizer::TRIM,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the Mercado Pago API client.
     *
     * @return MercadopagoClient
     * @throws Exception If the Access Token is missing.
     */
    protected function get_client(): MercadopagoClient
    {
        if ($this->client) {
            return $this->client;
        }

        $access_token = $this->settings['access_token'] ?? '';

        if (empty($access_token) || !is_string($access_token)) {
            throw_anyway(__('Mercado Pago credentials are missing.', 'kirki-ecommerce-mercado-pago'));
        }

        return $this->client = new MercadopagoClient($access_token);
    }

    /**
     * Get the Mercado Pago site of the account country, or an empty string when none is saved.
     *
     * @return string
     */
    protected function site(): string
    {
        $site = (string) ($this->settings['country'] ?? '');

        return isset(MercadopagoConstant::SITE_CURRENCIES[$site]) ? $site : '';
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

    /**
     * Get the preference URLs. A return URL has a query argument, so that webhook() can tell it
     * from a webhook.
     *
     * @return array<string, string>
     */
    protected function return_urls(): array
    {
        $url = $this->webhook_url();
        $urls = ['notification' => $url];

        foreach (MercadopagoConstant::RETURN_TYPES as $return_type) {
            $urls[$return_type] = add_query_arg([MercadopagoConstant::RETURN_ARGUMENT => $return_type], $url);
        }

        return $urls;
    }

    /**
     * Read one sanitized text value from raw request values.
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
     * Get the payment ID of a browser return, or an empty string when the return has none.
     *
     * @param array<string, mixed> $data The raw query values.
     * @return string
     */
    protected function return_payment_id(array $data): string
    {
        foreach (['payment_id', 'collection_id'] as $name) {
            $value = $this->field($data, $name);

            if (preg_match(MercadopagoConstant::PAYMENT_ID_PATTERN, $value)) {
                return $value;
            }
        }

        return '';
    }

    /**
     * Find the order of an attempt reference, which must equal the value that the order stores.
     *
     * @param string $reference
     * @return Order|null
     */
    protected function find_order_for_reference(string $reference): ?Order
    {
        if (!preg_match(MercadopagoConstant::REFERENCE_PATTERN, $reference, $matches)) {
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
     * Read a payment of a return, check that it belongs to the order, and confirm it.
     *
     * @param Order  $order
     * @param string $payment_id      The payment ID in the return.
     * @param bool   $resolve_failure Whether a rejected payment can fail the order.
     * @return string|null One of the MercadopagoConstant::OUTCOME_* values, or null when the payment belongs to another order.
     */
    protected function process_payment(Order $order, string $payment_id, bool $resolve_failure): ?string
    {
        try {
            $payment = $this->get_client()->get_payment($payment_id);
        } catch (MercadopagoUnknownResultException $e) {
            return MercadopagoConstant::OUTCOME_UNKNOWN;
        } catch (MercadopagoRejectedException $e) {
            Log::warning(sprintf('Mercado Pago payment %s of order %d cannot be read: %s', $payment_id, $order->id, $e->getMessage()));

            return MercadopagoConstant::OUTCOME_NOT_CONFIRMED;
        }

        if (!$this->payment_belongs_to($order, $payment)) {
            Log::warning(sprintf('Mercado Pago payment %s does not belong to order %d.', $payment_id, $order->id));

            return null;
        }

        return $this->confirm($order, $payment, $resolve_failure);
    }

    /**
     * Confirm a payment that the Payments API returned, and settle or fail the order.
     *
     * The caller has checked that the payment carries the order's attempt reference.
     *
     * @param Order                $order
     * @param array<string, mixed> $payment         The payment from the Payments API.
     * @param bool                 $resolve_failure Whether a rejected payment can fail the order.
     * @return string One of the MercadopagoConstant::OUTCOME_* values.
     */
    protected function confirm(Order $order, array $payment, bool $resolve_failure): string
    {
        $status = (string) ($payment['status'] ?? '');

        if ($status === MercadopagoConstant::STATUS_APPROVED) {
            try {
                return $this->apply_settlement($order->id, $payment);
            } catch (Throwable $e) {
                Log::critical(sprintf('Mercado Pago payment %s is approved, but order %d did not update: %s', (string) ($payment['id'] ?? ''), $order->id, $e->getMessage()));

                return MercadopagoConstant::OUTCOME_UNKNOWN;
            }
        }

        if (in_array($status, MercadopagoConstant::OPEN_STATUSES, true)) {
            return MercadopagoConstant::OUTCOME_PENDING;
        }

        if (in_array($status, MercadopagoConstant::FAILED_STATUSES, true)) {
            return $resolve_failure ? $this->resolve_failure($order) : MercadopagoConstant::OUTCOME_NOT_CONFIRMED;
        }

        Log::warning(sprintf('Mercado Pago payment %s of order %d has the status %s. The order does not change.', (string) ($payment['id'] ?? ''), $order->id, $status));

        return MercadopagoConstant::OUTCOME_NOT_CONFIRMED;
    }

    /**
     * Apply an approved payment to the order under a row lock.
     *
     * The return, a webhook, and a check can run at the same time, so the state is read again
     * after the lock. The caller makes every Mercado Pago call before this method.
     *
     * @param int                  $order_id
     * @param array<string, mixed> $payment  The approved payment.
     * @return string One of the MercadopagoConstant::OUTCOME_* values.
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
     * @param Order                $order
     * @param array<string, mixed> $payment The approved payment.
     * @return string One of the MercadopagoConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, array $payment): string
    {
        $payment_id = (string) ($payment['id'] ?? '');

        if ($this->is_settled($order)) {
            if ((string) ($this->stored_gateway_data($order)['payment_id'] ?? '') !== $payment_id) {
                Log::critical(sprintf('Mercado Pago payment %s is also approved for the settled order %d. Check for a double payment in the Mercado Pago dashboard.', $payment_id, $order->id));
            }

            return MercadopagoConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('Mercado Pago payment %s is approved, but order %d is cancelled. Refund it in the Mercado Pago dashboard.', $payment_id, $order->id));

            return MercadopagoConstant::OUTCOME_ORDER_CANCELLED;
        }

        $this->store_gateway_data($order, array_merge(
            ['payment_id' => $payment_id, 'merchant_order_id' => (string) ($payment['order']['id'] ?? '')],
            array_intersect_key($payment, array_flip(MercadopagoConstant::STORED_PAYMENT_FIELDS))
        ));

        if (!$this->payment_matches_order($order, $payment)) {
            $this->hold_order($order);
            Log::critical(sprintf(
                'Mercado Pago payment %s does not match order %d: expected %s %s, received %s %s. The order is on hold. Check it in the Mercado Pago dashboard; a purchase split over two payments also gives this.',
                $payment_id,
                $order->id,
                (string) Money::from_minor((int) $order->invoiced_total, strtoupper((string) $order->currency_code))->getAmount(),
                strtoupper((string) $order->currency_code),
                is_scalar($payment['transaction_amount'] ?? null) ? (string) $payment['transaction_amount'] : 'no amount',
                is_scalar($payment['currency_id'] ?? null) ? (string) $payment['currency_id'] : 'no currency'
            ));

            return MercadopagoConstant::OUTCOME_HELD_CAPTURED;
        }

        OrderManager::set_transaction_id($order->id, $payment_id);
        OrderManager::mark_payment_as_paid($order->id);

        $fee = $this->payment_fee($payment, strtoupper((string) $order->currency_code));

        if ($fee > 0) {
            OrderManager::set_payment_provider_fee($order->id, $fee);
        }

        return MercadopagoConstant::OUTCOME_PAID;
    }

    /**
     * Get the sum of the fees that the merchant pays, in minor units.
     *
     * @param array<string, mixed> $payment  The approved payment.
     * @param string               $currency The order currency.
     * @return int
     */
    protected function payment_fee(array $payment, string $currency): int
    {
        $fee = 0;

        foreach (is_array($payment['fee_details'] ?? null) ? $payment['fee_details'] : [] as $detail) {
            if (is_array($detail) && ($detail['fee_payer'] ?? '') === MercadopagoConstant::FEE_PAYER_COLLECTOR && is_numeric($detail['amount'] ?? null)) {
                $fee += Money::to_minor((string) $detail['amount'], $currency);
            }
        }

        return $fee;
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
     * Confirm a failure return with a search of the attempt's payments.
     *
     * The customer can try again on the Mercado Pago page, so the order fails only when no
     * payment of the attempt is approved or open.
     *
     * @param Order $order
     * @return string One of the MercadopagoConstant::OUTCOME_* values.
     */
    protected function resolve_failure(Order $order): string
    {
        try {
            $payments = $this->get_client()->search_payments($this->stored_reference($order));
        } catch (Exception $e) {
            Log::warning(sprintf('Mercado Pago payment search for order %d has no result: %s', $order->id, $e->getMessage()));

            return MercadopagoConstant::OUTCOME_UNKNOWN;
        }

        $has_open_payment = false;

        foreach ($payments as $payment) {
            if (!$this->payment_belongs_to($order, $payment)) {
                continue;
            }

            $status = (string) ($payment['status'] ?? '');

            if ($status === MercadopagoConstant::STATUS_APPROVED) {
                return $this->confirm($order, $payment, false);
            }

            $has_open_payment = $has_open_payment || in_array($status, MercadopagoConstant::OPEN_STATUSES, true);
        }

        return $has_open_payment ? MercadopagoConstant::OUTCOME_PENDING : $this->fail_order($order);
    }

    /**
     * Mark the order payment as failed under the lock, unless another request settled it first.
     *
     * @param Order $order
     * @return string One of the MercadopagoConstant::OUTCOME_* values.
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
            Log::critical(sprintf('Mercado Pago could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return MercadopagoConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? MercadopagoConstant::OUTCOME_ALREADY_PAID : MercadopagoConstant::OUTCOME_FAILED;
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
     * Determine whether a payment carries the attempt reference that the order stores.
     *
     * @param Order                $order
     * @param array<string, mixed> $payment
     * @return bool
     */
    protected function payment_belongs_to(Order $order, array $payment): bool
    {
        $stored_reference = $this->stored_reference($order);
        $reference = $payment['external_reference'] ?? '';

        return $stored_reference !== '' && is_string($reference) && hash_equals($stored_reference, $reference);
    }

    /**
     * Determine whether a payment has the order's exact total and currency.
     *
     * transaction_amount is the price. total_paid_amount adds installment interest, which the
     * customer pays to Mercado Pago.
     *
     * @param Order                $order
     * @param array<string, mixed> $payment
     * @return bool
     */
    protected function payment_matches_order(Order $order, array $payment): bool
    {
        $currency = strtoupper((string) $order->currency_code);

        if (!is_string($payment['currency_id'] ?? null) || strtoupper($payment['currency_id']) !== $currency || !is_numeric($payment['transaction_amount'] ?? null)) {
            return false;
        }

        try {
            return Money::to_minor((string) $payment['transaction_amount'], $currency) === (int) $order->invoiced_total;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Get the page to send the customer to for an outcome.
     *
     * @param Order  $order
     * @param string $outcome One of the MercadopagoConstant::OUTCOME_* values.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome): string
    {
        return in_array($outcome, MercadopagoConstant::SUCCESS_PAGE_OUTCOMES, true)
            ? Url::get_checkout_success_url($order->uuid)
            : Url::get_checkout_failed_url($order->uuid);
    }

    /**
     * Log a webhook whose signature does not match. The Payments API answer decides in all cases.
     *
     * @param string $data_id    The data.id query value.
     * @param string $request_id The x-request-id header.
     * @param string $signature  The x-signature header.
     * @return void
     */
    protected function check_signature(string $data_id, string $request_id, string $signature): void
    {
        $secret = $this->settings['webhook_secret'] ?? '';

        if (!is_string($secret) || $secret === '') {
            return;
        }

        if (!MercadopagoSignature::verify($secret, $data_id, $request_id, $signature)) {
            Log::warning(sprintf('Mercado Pago notification for payment %s has no valid signature.', $data_id));
        }
    }

    /**
     * Check one attempt with a payment search, and settle the order if a payment is approved.
     *
     * @param int    $order_id
     * @param string $reference The attempt reference.
     * @return bool True if the payment is still open.
     */
    protected function check_payment(int $order_id, string $reference): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Mercado Pago scheduled check found no order %d.', $order_id));

            return false;
        }

        if ($this->is_settled($order)) {
            return false;
        }

        if (!hash_equals($this->stored_reference($order), $reference)) {
            $this->report_older_attempt($order_id, $reference);

            return false;
        }

        try {
            $payments = $this->get_client()->search_payments($reference);
        } catch (Exception $e) {
            Log::warning(sprintf('Mercado Pago scheduled check for %s has no result: %s', $reference, $e->getMessage()));

            return true;
        }

        foreach ($payments as $payment) {
            if ($this->payment_belongs_to($order, $payment) && ($payment['status'] ?? '') === MercadopagoConstant::STATUS_APPROVED) {
                return $this->confirm($order, $payment, false) === MercadopagoConstant::OUTCOME_UNKNOWN;
            }
        }

        return true;
    }

    /**
     * Log an approved payment of an older attempt, which the order no longer stores.
     *
     * @param int    $order_id
     * @param string $reference The older attempt reference.
     * @return void
     */
    protected function report_older_attempt(int $order_id, string $reference): void
    {
        try {
            $payments = $this->get_client()->search_payments($reference);
        } catch (Exception $e) {
            return;
        }

        foreach ($payments as $payment) {
            if (($payment['external_reference'] ?? '') === $reference && ($payment['status'] ?? '') === MercadopagoConstant::STATUS_APPROVED) {
                Log::critical(sprintf('Mercado Pago payment %s of an older attempt of order %d is approved. Check for a double payment in the Mercado Pago dashboard.', (string) ($payment['id'] ?? ''), $order_id));

                return;
            }
        }
    }

    /**
     * Check one refund, and update it if Mercado Pago reports a final state.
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

        if (!$refund || !in_array($refund->status, [RefundStatus::PENDING, RefundStatus::CANCELLED], true) || empty($refund->refund_id) || empty($order->payment_transaction_id)) {
            return false;
        }

        try {
            $mercadopago_refund = $this->get_client()->get_refund((string) $order->payment_transaction_id, (string) $refund->refund_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Mercado Pago refund check for refund %d has no result: %s', $refund_id, $e->getMessage()));

            return true;
        }

        return !$this->apply_refund_state($order, $refund, $mercadopago_refund);
    }

    /**
     * Complete or fail a refund from the status that Mercado Pago reports.
     *
     * @param Order                $order
     * @param Refund               $refund
     * @param array<string, mixed> $mercadopago_refund The Mercado Pago refund.
     * @return bool True if the refund now has a final state.
     */
    protected function apply_refund_state(Order $order, Refund $refund, array $mercadopago_refund): bool
    {
        $status = (string) ($mercadopago_refund['status'] ?? '');

        if ($status === MercadopagoConstant::REFUND_APPROVED) {
            $this->update_refund_status($refund, RefundStatus::COMPLETED);

            return true;
        }

        if (in_array($status, MercadopagoConstant::REFUND_FAILED_STATUSES, true)) {
            $this->update_refund_status($refund, RefundStatus::FAILED);
            Log::warning(sprintf('Mercado Pago reports refund %d of order %d as %s. Check it in the Mercado Pago dashboard.', (int) $refund->id, $order->id, $status));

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
     * Get the decimal refund amount, or null for a refund of the whole payment.
     *
     * Some payment methods refuse a partial refund, so a refund of the whole order total with no
     * earlier refund goes as a full refund.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string|null
     * @throws Exception If the amount cannot be sent in the order currency.
     */
    protected function refund_amount(Order $order, Refund $refund): ?string
    {
        if ((int) $refund->invoiced_amount === (int) $order->invoiced_total && $this->earlier_refund_count($order, $refund) === 0) {
            return null;
        }

        return MercadopagoTransactionBuilder::format_amount((int) $refund->invoiced_amount, (string) $order->currency_code);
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
            if ((int) $earlier->id !== (int) $refund->id && $earlier->status !== RefundStatus::FAILED) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Get the refund idempotency key.
     *
     * It is the same when an admin repeats a refund in the same hour after a refund with no clear
     * result, because a failed refund is not counted. Mercado Pago then returns its
     * first answer and does not refund twice. A refused refund can be tried again in the next
     * hour, or at once with another amount.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string
     */
    protected function refund_idempotency_key(Order $order, Refund $refund): string
    {
        $seed = sprintf('%d|%d|%d|%s', $order->id, $this->earlier_refund_count($order, $refund), (int) $refund->invoiced_amount, $this->refund_key_window());

        return MercadopagoConstant::IDEMPOTENCY_PREFIX . substr(hash('sha256', $seed), 0, MercadopagoConstant::IDEMPOTENCY_HASH_LENGTH);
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
        return __('Mercado Pago did not confirm the refund. Try again in the same hour: a repeat does not refund twice. After that, check the Mercado Pago dashboard first.', 'kirki-ecommerce-mercado-pago');
    }

    /**
     * Schedule a payment check. A queue error must not stop the payment, so it only writes a log entry.
     *
     * @param int    $order_id
     * @param string $reference The attempt reference.
     * @param int    $check     The number of the check, from zero.
     * @return void
     */
    protected function schedule_payment_check(int $order_id, string $reference, int $check): void
    {
        try {
            $this->dispatch_payment_check($order_id, $reference, $check, MercadopagoConstant::PAYMENT_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Mercado Pago could not schedule a check for payment %s: %s', $reference, $e->getMessage()));
        }
    }

    /**
     * Put a payment check on the queue.
     *
     * @param int    $order_id
     * @param string $reference The attempt reference.
     * @param int    $check     The number of the check, from zero.
     * @param int    $delay     Seconds to wait.
     * @return void
     */
    protected function dispatch_payment_check(int $order_id, string $reference, int $check, int $delay): void
    {
        MercadopagoPaymentCheckJob::dispatch($order_id, $reference, $check)->delay($delay);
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
            $this->dispatch_refund_check($order_id, $refund_id, $check, MercadopagoConstant::REFUND_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Mercado Pago could not schedule a check for refund %d: %s', $refund_id, $e->getMessage()));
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
        MercadopagoRefundCheckJob::dispatch($order_id, $refund_id, $check)->delay($delay);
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
