<?php

namespace Kirki\Ecommerce\App\Payment\Providers;

use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Payment\PaymentActionType;
use Kirki\Ecommerce\App\DTO\Payment\PaymentActionDTO;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Facades\Order as OrderManager;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Payment\PaymentProvider;
use Kirki\Ecommerce\Framework\Http\Superglobals;
use Kirki\Ecommerce\Framework\Sanitizer;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\Framework\Validation\Validator;
use Exception;
use Kirki\Ecommerce\App\Supports\Url;
use Throwable;

use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\throw_anyway;
use function Kirki\Ecommerce\Framework\throw_if;

defined('ABSPATH') || exit;

/**
 * Payment provider for PayPal checkout, using the PayPal orders REST API.
 *
 * @since 1.0.0
 */
class PayPal extends PaymentProvider
{
    /**
     * API Base URL for Sandbox.
     */
    const SANDBOX_URL = 'https://api-m.sandbox.paypal.com';

    /**
     * API Base URL for Live.
     */
    const LIVE_URL = 'https://api-m.paypal.com';

    /**
     * Currencies PayPal can accept, as an upper limit. Some merchant accounts accept fewer.
     *
     * @link https://developer.paypal.com/reference/currency-codes/
     */
    const SUPPORTED_CURRENCIES = [
        'USD',
        'AUD',
        'BRL',
        'CAD',
        'CNY',
        'CZK',
        'DKK',
        'EUR',
        'HUF',
        'ILS',
        'JPY',
        'MYR',
        'MXN',
        'TWD',
        'NZD',
        'NOK',
        'PHP',
        'PLN',
        'GBP',
        'SGD',
        'SEK',
        'CHF',
        'THB',
        'HKD',
    ];

    /**
     * @inheritDoc
     *
     * @since 1.0.0
     */
    public function supported_currencies()
    {
        return static::SUPPORTED_CURRENCIES;
    }

    /**
     * Set up PayPal's identity and admin fields.
     *
     * @since 1.0.0
     */
    public function __construct()
    {
        $this->id = 'paypal';
        $this->title = __('PayPal', 'kirki-ecommerce');
        $this->description = __('PayPal payment gateway', 'kirki-ecommerce');
        $this->icon = app()->base_url('/app/Payment/Providers/logo.svg');
        $this->settings_key = 'paypal';
        $this->is_offline = false;
        $this->has_fields = false;

        parent::__construct();

        $this->set_admin_fields([
            [
                'name' => 'client_id',
                'label' => __('Client ID', 'kirki-ecommerce'),
                'type' => 'text',
                'required' => true,
                'default' => '',
                'placeholder' => __('Enter your client ID', 'kirki-ecommerce'),
            ],
            [
                'name' => 'client_secret',
                'label' => __('Client Secret', 'kirki-ecommerce'),
                'type' => 'password',
                'required' => true,
                'default' => '',
                'placeholder' => __('Enter your client secret', 'kirki-ecommerce'),
            ],
            [
                'name' => 'webhook_id',
                'label' => __('Webhook ID', 'kirki-ecommerce'),
                'type' => 'text',
                'description' => __('Create a webhook in PayPal Developer Dashboard for events: CHECKOUT.ORDER.APPROVED, PAYMENT.CAPTURE.COMPLETED, PAYMENT.CAPTURE.REFUNDED, PAYMENT.REFUND.FAILED', 'kirki-ecommerce'),
                'required' => true,
                'default' => '',
                'placeholder' => __('Enter your webhook ID', 'kirki-ecommerce'),
            ],
            [
                'name' => 'sandbox',
                'label' => __('Sandbox Mode', 'kirki-ecommerce'),
                'type' => 'checkbox',
                'default' => true,
                'description' => __('Enable sandbox mode to test the payment gateway.', 'kirki-ecommerce'),
            ],
        ]);
    }

    /**
     * Get the PayPal API base URL for the configured mode.
     *
     * Returns the sandbox URL when sandbox mode is on, the live URL otherwise.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function get_base_url()
    {
        return ($this->settings['sandbox'] ?? false) ? static::SANDBOX_URL : static::LIVE_URL;
    }

    /**
     * Request an OAuth access token from PayPal.
     *
     * @since 1.0.0
     *
     * @return string
     * @throws Exception When PayPal is disabled, the credentials are missing or authentication fails.
     */
    protected function get_access_token()
    {
        throw_if(!$this->enabled(), __('PayPal is not enabled.', 'kirki-ecommerce'));

        $client_id = $this->settings['client_id'] ?? '';
        $client_secret = $this->settings['client_secret'] ?? '';

        throw_if(empty($client_id) || empty($client_secret), __('PayPal Client ID or Secret is missing.', 'kirki-ecommerce'));

        $response = Http::with_headers([
            'Authorization' => 'Basic ' . base64_encode($client_id . ':' . $client_secret),
        ])->as_form()->post(
            $this->get_base_url() . '/v1/oauth2/token',
            [
                'grant_type' => 'client_credentials',
            ]
        );

        /* translators: %s: PayPal API error response */
        throw_if($response->failed(), sprintf(__('Failed to authenticate with PayPal: %s', 'kirki-ecommerce'), $response->body()));

        $data = $response->json();

        return $data['access_token'];
    }

    /**
     * Create a PayPal order and return its approval redirect.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception When the PayPal order cannot be created or has no approve link.
     */
    public function pay(Order $order)
    {
        try {
            $token = $this->get_access_token();
            $currency = strtoupper($order->currency_code);

            $items = [];

            foreach ($order->items as $item) {
                $items[] = [
                    'name' => $item->product_name,
                    'description' => $this->get_item_description($item, $currency),
                    'quantity' => 1,
                    'unit_amount' => [
                        'currency_code' => $currency,
                        'value' => $this->format_amount($item->invoiced_total, $currency),
                    ],
                ];
            }

            $purchase_units = [
                [
                    'amount' => [
                        'currency_code' => $currency,
                        'value' => $this->format_amount($order->invoiced_total, $currency),
                        'breakdown' => [
                            'item_total' => [
                                'currency_code' => $currency,
                                'value' => $this->format_amount($order->invoiced_total - $order->invoiced_shipping_total, $currency),
                            ],
                            'shipping' => [
                                'currency_code' => $currency,
                                'value' => $this->format_amount($order->invoiced_shipping_total, $currency),
                            ],
                        ],
                    ],
                    'custom_id' => (string) $order->id,
                    'invoice_id' => (string) $order->order_number,
                    /* translators: %s: order number */
                    'description' => sprintf(__('Order %s', 'kirki-ecommerce'), $order->order_number),
                    'items' => $items,
                ]
            ];

            $response = Http::with_token($token)
                ->as_json()
                ->with_headers(['PayPal-Request-Id' => 'kirki-paypal-' . $order->uuid])
                ->post($this->get_base_url() . '/v2/checkout/orders', [
                    'intent' => 'CAPTURE',
                    'purchase_units' => $purchase_units,
                    'application_context' => [
                        'return_url' => Url::get_checkout_success_url($order->uuid),
                        'cancel_url' => Url::get_checkout_failed_url($order->uuid),
                        'brand_name' => get_bloginfo('name'),
                        'user_action' => 'PAY_NOW',
                    ],
                ]);

            /* translators: %s: PayPal API error response */
            throw_if($response->failed(), sprintf(__('Failed to create PayPal order: %s', 'kirki-ecommerce'), $response->body()));

            $order_data = $response->json();

            OrderManager::set_transaction_id($order->id, $order_data['id']);

            foreach ($order_data['links'] as $link) {
                if ($link['rel'] === 'approve') {
                    return PaymentActionDTO::from_array([
                        'type' => PaymentActionType::REDIRECT,
                        'value' => $link['href'],
                    ]);
                }
            }

            throw_anyway(__('PayPal approve link not found.', 'kirki-ecommerce'));
        } catch (Exception $e) {
            /* translators: %s: underlying error message */
            throw_anyway(sprintf(__('PayPal Payment Error: %s', 'kirki-ecommerce'), $e->getMessage()));
        }
    }

    /**
     * Refund a captured PayPal payment for an order.
     *
     * @since 1.0.0
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when PayPal accepted the refund.
     * @throws Exception When the order has no transaction ID or the refund request fails.
     */
    public function refund(Order $order, Refund $refund)
    {
        try {
            $token = $this->get_access_token();
            $transaction_id = $order->payment_transaction_id;

            throw_if(empty($transaction_id), __('No payment transaction ID found for this order.', 'kirki-ecommerce'));

            $currency = strtoupper($order->currency_code);

            $response = Http::with_token($token)
                ->with_headers(['PayPal-Request-Id' => $this->refund_request_id($order, $refund)])
                ->as_json()
                ->post($this->get_base_url() . "/v2/payments/captures/{$transaction_id}/refund", [
                    'amount' => [
                        'value' => $this->format_amount($refund->invoiced_amount, $currency),
                        'currency_code' => $currency,
                    ],
                    'note_to_payer' => $refund->reason,
                ]);

            /* translators: %s: PayPal API error response */
            throw_if($response->failed(), sprintf(__('PayPal Refund Error: %s', 'kirki-ecommerce'), $response->body()));

            $paypal_refund = (array) $response->json();

            throw_if(empty($paypal_refund['id']) || in_array($paypal_refund['status'] ?? '', ['FAILED', 'CANCELLED'], true), __('PayPal did not accept the refund.', 'kirki-ecommerce'));

            $refund->update(['refund_id' => (string) $paypal_refund['id']]);

            return true;
        } catch (Exception $e) {
            /* translators: %s: underlying error message */
            throw_anyway(sprintf(__('PayPal Refund Error: %s', 'kirki-ecommerce'), $e->getMessage()));
        }
    }

    /**
     * Get the idempotency key of a refund.
     *
     * A failed refund is not counted, so a second try in the same hour gets the same key and PayPal
     * does not refund twice.
     *
     * @since 1.1.1
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string
     */
    protected function refund_request_id(Order $order, Refund $refund)
    {
        $earlier_refunds = $order->refunds()->where('id', '!=', $refund->id)->where('status', '!=', RefundStatus::FAILED)->count();

        return hash('sha256', sprintf('kirki-ecommerce-paypal|%s|%d|%d|%d|%s', $order->uuid, $order->id, $earlier_refunds, (int) $refund->invoiced_amount, gmdate('YmdH')));
    }

    /**
     * Capture an approved PayPal order.
     *
     * An order PayPal reports as already captured counts as captured, so a repeated
     * approval event does not fail.
     *
     * @since 1.0.0
     *
     * @param string $order_id PayPal order ID.
     * @return array<string, mixed> Decoded PayPal capture response.
     * @throws Exception When authentication or the capture request fails.
     */
    protected function capture_order($order_id)
    {
        $token = $this->get_access_token();

        $response = Http::with_token($token)
            ->as_json()
            ->post($this->get_base_url() . "/v2/checkout/orders/{$order_id}/capture");

        if ($response->failed() && $this->is_already_captured($response)) {
            return (array) $response->json();
        }

        /* translators: %s: PayPal API error response */
        throw_if($response->failed(), sprintf(__('Failed to capture PayPal order: %s', 'kirki-ecommerce'), $response->body()));

        return $response->json();
    }

    /**
     * Check whether a failed PayPal response says the order was already captured.
     *
     * @since 1.0.0
     *
     * @param mixed $response PayPal HTTP response.
     * @return bool
     */
    protected function is_already_captured($response)
    {
        foreach ((array) $response->json('details') as $detail) {
            if (($detail['issue'] ?? '') === 'ORDER_ALREADY_CAPTURED') {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the raw body of the current request.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function get_request_body()
    {
        return (string) @file_get_contents('php://input');
    }

    /**
     * Verify a webhook with PayPal before it is acted on.
     *
     * Sends the request's PayPal signature headers, the configured Webhook ID
     * and the unmodified event body to PayPal's verify-webhook-signature
     * endpoint. Anything short of an explicit SUCCESS, including missing
     * headers, an empty Webhook ID or a failed call, counts as not verified.
     *
     * @since 1.0.0
     *
     * @param string $payload Raw webhook request body, already confirmed to be valid JSON.
     * @return bool True only when PayPal reports the signature as valid.
     */
    protected function verify_webhook($payload)
    {
        $webhook_id = trim((string) ($this->settings['webhook_id'] ?? ''));

        if ($webhook_id === '') {
            return false;
        }

        $header_map = [
            'auth_algo' => 'HTTP_PAYPAL_AUTH_ALGO',
            'cert_url' => 'HTTP_PAYPAL_CERT_URL',
            'transmission_id' => 'HTTP_PAYPAL_TRANSMISSION_ID',
            'transmission_sig' => 'HTTP_PAYPAL_TRANSMISSION_SIG',
            'transmission_time' => 'HTTP_PAYPAL_TRANSMISSION_TIME',
        ];

        $verification = ['webhook_id' => $webhook_id];

        foreach ($header_map as $field => $server_key) {
            $value = Superglobals::server($server_key, '');

            if ($value === '') {
                return false;
            }

            $verification[$field] = $value;
        }

        try {
            $token = $this->get_access_token();

            $body = substr(wp_json_encode($verification), 0, -1) . ',"webhook_event":' . $payload . '}';

            $response = Http::with_token($token)
                ->with_body($body)
                ->post($this->get_base_url() . '/v1/notifications/verify-webhook-signature');
        } catch (Exception $e) {
            return false;
        }

        return $response->successful() && $response->json('verification_status') === 'SUCCESS';
    }

    /**
     * Handle a PayPal webhook event.
     *
     * The event is verified with PayPal first and rejected, without touching any
     * order, when it cannot be verified. A verified CHECKOUT.ORDER.APPROVED,
     * PAYMENT.CAPTURE.COMPLETED, PAYMENT.CAPTURE.REFUNDED or PAYMENT.REFUND.FAILED
     * event is then dispatched; other event types are ignored.
     *
     * @since 1.0.0
     *
     * @return bool False when the payload is empty or invalid, PayPal does not verify it, or handling threw.
     */
    public function webhook()
    {
        $payload = $this->get_request_body();
        $event = json_decode($payload, true);

        if (!$event) {
            return false;
        }

        if (!$this->verify_webhook($payload)) {
            return false;
        }

        $event_type = $event['event_type'] ?? '';

        try {
            switch ($event_type) {
                case 'CHECKOUT.ORDER.APPROVED':
                    $this->handle_checkout_order_approved($event);
                    break;
                case 'PAYMENT.CAPTURE.COMPLETED':
                    $this->in_transaction(fn() => $this->handle_payment_capture_completed($event));
                    break;
                case 'PAYMENT.CAPTURE.REFUNDED':
                    // UpdateRefundAction runs its own transaction, and the database layer does not nest them.
                    $this->handle_payment_capture_refunded($event);
                    break;
                case 'PAYMENT.REFUND.FAILED':
                    $this->handle_payment_refund_failed($event);
                    break;
            }
        } catch (Exception $e) {
            $this->log_error(sprintf('webhook %s (event %s) failed: %s', $event_type, $event['id'] ?? 'unknown', $e->getMessage()));

            return false;
        }

        return true;
    }

    /**
     * Run a callback in a database transaction, rolling back when it throws.
     *
     * @since 1.0.0
     *
     * @param callable $callback
     * @return void
     * @throws Throwable Whatever the callback threw, after the rollback.
     */
    protected function in_transaction(callable $callback)
    {
        DB::begin_transaction();

        try {
            $callback();
            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();

            throw $e;
        }
    }

    /**
     * Write a PayPal problem to the server's PHP error log.
     *
     * Pass only identifiers and error messages, never settings or the webhook payload.
     *
     * @since 1.0.0
     *
     * @param string $message
     * @return void
     */
    protected function log_error($message)
    {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Genuine payment error, not debug output; writes to the server's PHP error log rather than this plugin's own framework.log, which is not protected from direct web access.
        error_log('[kirki-ecommerce] PayPal ' . $message);
    }

    /**
     * Capture the PayPal order once the buyer has approved it.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $event Decoded webhook payload.
     * @return void
     */
    protected function handle_checkout_order_approved($event)
    {
        $resource = $event['resource'];
        $order_id = $resource['id'] ?? null;

        if (!$order_id) {
            return;
        }

        $order = OrderManager::find_by_transaction_id($order_id);

        if ($order && in_array($order->payment_status, PaymentStatus::get_paid_statuses(), true)) {
            return;
        }

        $this->capture_order($order_id);
    }

    /**
     * Mark the matching order as paid after PayPal reports a completed capture.
     *
     * Finds the order by PayPal order ID, falling back to the custom ID, then
     * stores the capture ID, payment metadata and PayPal fee.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $event Decoded webhook payload.
     * @return void
     */
    protected function handle_payment_capture_completed($event)
    {
        $resource = $event['resource'];
        $paypal_order_id = $resource['supplementary_data']['related_ids']['order_id'] ?? null;

        if (!$paypal_order_id) {
            return;
        }

        $order = OrderManager::find_by_transaction_id($paypal_order_id);

        if (!$order && !empty($resource['custom_id'])) {
            $order = OrderManager::find($resource['custom_id']);
        }

        if (!$order) {
            return;
        }

        OrderManager::set_transaction_id($order->id, $resource['id']);

        if (!in_array($order->payment_status, PaymentStatus::get_paid_statuses(), true)) {
            if (!$this->capture_matches_order($order, $resource)) {
                $this->hold_order_for_unmatched_capture($order, $resource);

                return;
            }

            OrderManager::mark_payment_as_paid($order->id);
            OrderManager::set_payment_metadata($order->id, wp_json_encode($resource));
        }

        $this->capture_payment_provider_fee($order, $resource);
    }

    /**
     * Check a captured amount and currency against the order's total and currency.
     *
     * A capture without a readable amount cannot be verified, so it does not match.
     *
     * @since 1.0.0
     *
     * @param Order                $order
     * @param array<string, mixed> $resource Capture resource from the webhook payload.
     * @return bool
     */
    protected function capture_matches_order(Order $order, array $resource)
    {
        $amount = $resource['amount'] ?? null;

        if (!is_array($amount) || !isset($amount['value'], $amount['currency_code'])) {
            return false;
        }

        if (strtoupper($amount['currency_code']) !== strtoupper($order->currency_code)) {
            return false;
        }

        try {
            return Money::to_minor($amount['value'], $order->currency_code) === (int) $order->invoiced_total;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Leave an order unpaid after a capture that does not match it, and flag it for review.
     *
     * Saves the PayPal capture on the order, puts the order on hold where its status allows it, and logs the mismatch.
     *
     * @since 1.0.0
     *
     * @param Order                $order
     * @param array<string, mixed> $resource Capture resource from the webhook payload.
     * @return void
     */
    protected function hold_order_for_unmatched_capture(Order $order, array $resource)
    {
        OrderManager::set_payment_metadata($order->id, wp_json_encode($resource));
        OrderManager::mark_as_on_hold($order->id);

        $this->log_error(sprintf(
            'capture %s does not match order %d: expected %d %s (minor units), received %s %s.',
            $resource['id'] ?? 'unknown',
            $order->id,
            (int) $order->invoiced_total,
            strtoupper($order->currency_code),
            $resource['amount']['value'] ?? 'no amount',
            $resource['amount']['currency_code'] ?? ''
        ));
    }

    /**
     * Store PayPal's fee on the order when it is in the order's currency.
     *
     * @since 1.0.0
     *
     * @param Order                $order
     * @param array<string, mixed> $resource Capture resource from the webhook payload.
     * @return void
     */
    protected function capture_payment_provider_fee(Order $order, array $resource)
    {
        $fee = $resource['seller_receivable_breakdown']['paypal_fee'] ?? null;

        if (!$fee || !isset($fee['value'], $fee['currency_code'])) {
            return;
        }

        if (strtoupper($fee['currency_code']) !== strtoupper($order->currency_code)) {
            return;
        }

        OrderManager::set_payment_provider_fee($order->id, Money::to_minor($fee['value'], $order->currency_code));
    }

    /**
     * Complete the matching refund after PayPal reports a refunded capture.
     *
     * A refund that was made in the PayPal dashboard is recorded as a new completed refund.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $event Decoded webhook payload.
     * @return void
     */
    protected function handle_payment_capture_refunded($event)
    {
        $resource = $event['resource'];
        $order = $this->find_order_of_refund($resource);
        $amount = $resource['amount']['value'] ?? null;
        $currency = strtoupper($resource['amount']['currency_code'] ?? '');

        if (!$order || empty($resource['id']) || ($resource['status'] ?? '') !== 'COMPLETED') {
            return;
        }

        if (!is_numeric($amount) || $currency !== strtoupper($order->currency_code)) {
            $this->log_error(sprintf('refund %s of order %d has no amount in the order currency.', $resource['id'], $order->id));

            return;
        }

        OrderManager::record_gateway_refund($order, (string) $resource['id'], Money::to_minor($amount, $currency));
    }

    /**
     * Mark the matching refund as failed after PayPal reports that it did not go through.
     *
     * @since 1.1.1
     *
     * @param array<string, mixed> $event Decoded webhook payload.
     * @return void
     */
    protected function handle_payment_refund_failed($event)
    {
        $resource = $event['resource'];
        $order = $this->find_order_of_refund($resource);
        $refund = null;

        if (!$order || empty($resource['id'])) {
            return;
        }

        // The refund job locks the order until it saved the PayPal refund ID.
        $this->in_transaction(function () use ($order, $resource, &$refund) {
            $this->order_service->lock_order($order->id);
            $refund = $order->refunds()->where('refund_id', (string) $resource['id'])->first();
        });

        if (!$refund) {
            return;
        }

        OrderManager::update_refund(UpdateRefundPayloadDTO::from_array([
            'id' => $refund->id,
            'order_id' => $order->id,
            'status' => RefundStatus::FAILED,
            'message' => (string) ($resource['status_details']['reason'] ?? ''),
        ]));
    }

    /**
     * Find the order of a PayPal refund, through the capture that the refund links to.
     *
     * @since 1.1.1
     *
     * @param array<string, mixed> $resource PayPal refund of a webhook event.
     * @return Order|null
     */
    protected function find_order_of_refund(array $resource)
    {
        foreach (($resource['links'] ?? []) as $link) {
            if ($link['rel'] === 'up') {
                $parts = explode('/', rtrim($link['href'], '/'));

                return OrderManager::find_by_transaction_id((string) end($parts));
            }
        }

        return null;
    }

    /**
     * Validate the PayPal settings.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $settings
     * @return bool
     * @throws \Kirki\Ecommerce\Framework\Exceptions\ValidationException When a setting has the wrong type.
     */
    protected function validate_settings(array $settings)
    {
        parent::validate_settings($settings);

        Validator::make($settings, [
            'client_id' => 'sometimes|string',
            'client_secret' => 'sometimes|string',
            'webhook_id' => 'sometimes|string',
            'sandbox' => 'sometimes|boolean',
        ])->validate();

        return true;
    }

    /**
     * Sanitize the PayPal settings on top of the parent's.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, [
            'client_id' => Sanitizer::TEXT,
            'client_secret' => Sanitizer::TEXT,
            'webhook_id' => Sanitizer::TEXT,
            'sandbox' => Sanitizer::BOOL,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }
}
