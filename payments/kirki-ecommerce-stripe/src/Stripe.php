<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Sanitizer;
use Kirki\Ecommerce\App\Payment\PaymentProvider;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;
use Kirki\Ecommerce\Framework\Validation\Validator;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Exception;
use Kirki\Ecommerce\App\Constants\Payment\PaymentActionType;
use Kirki\Ecommerce\App\DTO\Payment\PaymentActionDTO;
use Stripe\Webhook;
use UnexpectedValueException;
use Kirki\Ecommerce\App\Facades\Order as OrderManager;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\Framework\Http\Superglobals;

use function Kirki\Ecommerce\Framework\throw_if;

defined('ABSPATH') || exit;

class Stripe extends PaymentProvider
{
    /**
     * @var StripeClient
     */
    protected $stripe;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->id = 'stripe';
        $this->title = __('Stripe', 'kirki-ecommerce-stripe');
        $this->description = __('Stripe payment gateway', 'kirki-ecommerce-stripe');
        $this->icon = $this->icon_url('stripe');
        $this->settings_key = 'stripe';
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = false;

        parent::__construct();

        $this->set_admin_fields([
            [
                'name' => 'secret_key',
                'label' => __('Secret Key', 'kirki-ecommerce-stripe'),
                'type' => 'password',
                'required' => true,
            ],
            [
                'name' => 'webhook_secret',
                'label' => __('Webhook Secret', 'kirki-ecommerce-stripe'),
                'type' => 'password',
                'required' => true,
            ],
        ]);
    }

    /**
     * Pay for an order.
     *
     * @param Order $order
     * @return string
     * @throws Exception
     */
    public function pay(Order $order)
    {
        if (!$this->enabled()) {
            throw new Exception(__('Stripe is not enabled.', 'kirki-ecommerce-stripe'));
        }

        try {
            $stripe = $this->get_client();

            $line_items = [];
            $shipping_charge = [];
            $currency = strtoupper($order->currency_code);

            foreach ($order->items as $item) {
                $line_items[] = [
                    'price_data' => [
                        'currency' => $currency,
                        'product_data' => [
                            'name' => $item->product_name,
                            'description' => $this->get_item_description($item, $currency),
                        ],
                        'unit_amount' => (int) $item->invoiced_total,
                    ],
                    'quantity' => 1,
                ];
            }

            if (empty($line_items)) {
                $line_items[] = [
                    'price_data' => [
                        'currency' => $currency,
                        'product_data' => [
                            'name' => __('Order ' . $order->order_number, 'kirki-ecommerce-stripe'),
                        ],
                        'unit_amount' => (int) $order->invoiced_total,
                    ],
                    'quantity' => 1,
                ];
            }

            if (!empty($order->invoiced_shipping_total)) {
                $shipping_charge[] = [
                    'shipping_rate_data' => [
                        'display_name' => __('Shipping Charge', 'kirki-ecommerce-stripe'),
                        'type'         => 'fixed_amount',
                        'fixed_amount' => [
                            'amount'   => $order->invoiced_shipping_total,
                            'currency' => $currency,
                        ],
                    ],
                ];
            }

            $metadata = [
                'order_id' => $order->id,
                'order_number' => $order->order_number
            ];

            $data = [
                'currency' => $currency,
                'line_items' => $line_items,
                'mode' => 'payment',
                'success_url' => Url::get_checkout_success_url($order->uuid),
                'cancel_url' => Url::get_checkout_failed_url($order->uuid),
                'client_reference_id' => (string) $order->id,
                'metadata' => $metadata,
                'payment_intent_data' => [
                    'metadata' => $metadata,
                ],
                'shipping_options' => $shipping_charge
            ];

            if ($order->billing_email) {
                $data['customer_email'] = $order->billing_email;
            }

            $session = $stripe->checkout->sessions->create($data, ['idempotency_key' => 'kirki-stripe-' . $order->uuid]);

            return PaymentActionDTO::from_array([
                'type' => PaymentActionType::REDIRECT,
                'value' => $session->url,
            ]);
        } catch (Exception $e) {
            throw new Exception(__('Stripe Payment Error: ' . $e->getMessage(), 'kirki-ecommerce-stripe'));
        }
    }

    /**
     * Refund an order.
     *
     * @param Order $order
     * @param float|null $amount
     * @param string $reason
     * @return bool
     * @throws Exception
     */
    public function refund(Order $order, Refund $refund)
    {
        try {
            $stripe = $this->get_client();
            $transaction_id = $order->payment_transaction_id;

            if (empty($transaction_id)) {
                throw new Exception(__('No payment transaction ID found for this order.', 'kirki-ecommerce-stripe'));
            }

            $refund_payload = [
                'payment_intent' => $transaction_id,
                'amount' => (int) $refund->invoiced_amount,
                'metadata' => ['refund_request_id' => $refund->id],
            ];

            $stripe_refund = $stripe->refunds->create($refund_payload);

            // "requires_action": Stripe waits for the bank details of the customer. Only this status can be cancelled.
            if (in_array($stripe_refund->status, ['succeeded', 'pending', 'requires_action'], true)) {
                $refund->update(['refund_id' => $stripe_refund->id]);

                return true;
            }

            throw new Exception(__('Refund failed.', 'kirki-ecommerce-stripe'));
        } catch (Exception $e) {
            throw new Exception(sprintf(__('Stripe Refund Error: %s', 'kirki-ecommerce-stripe'), $e->getMessage()));
        }
    }

    /**
     * Cancel a pending refund at Stripe. Stripe refuses when it already sent the money.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return void
     * @throws ValidationException When Stripe did not cancel the refund.
     */
    public function cancel_refund(Order $order, Refund $refund)
    {
        $reason = '';

        try {
            $is_cancelled = $this->get_client()->refunds->cancel($refund->refund_id)->status === 'canceled';
        } catch (Exception $e) {
            $is_cancelled = false;
            $reason = $e->getMessage();
        }

        /* translators: %s: reason from Stripe */
        throw_if(!$is_cancelled, trim(sprintf(__('Stripe did not cancel the refund. %s', 'kirki-ecommerce-stripe'), $reason)), ValidationException::class, Response::UNPROCESSABLE_ENTITY);
    }

    /**
     * Handle webhook event.
     *
     * @return bool
     */
    public function webhook()
    {
        $payload = @file_get_contents('php://input');
        $sig_header = Superglobals::server('HTTP_STRIPE_SIGNATURE');
        $endpoint_secret = $this->settings['webhook_secret'] ?? '';

        if (empty($endpoint_secret)) {
            throw new Exception(__('Webhook secret is not configured.', 'kirki-ecommerce-stripe'));
        }

        $event = null;

        DB::begin_transaction();

        try {
            $event = Webhook::constructEvent(
                $payload,
                $sig_header,
                $endpoint_secret
            );

            $this->handle_event($event);

            DB::commit();
        } catch (UnexpectedValueException $e) {
            DB::rollback();
            throw new Exception(__('Invalid payload', 'kirki-ecommerce-stripe'));
        } catch (SignatureVerificationException $e) {
            DB::rollback();
            throw new Exception(__('Invalid signature', 'kirki-ecommerce-stripe'));
        } catch (Exception $e) {
            DB::rollback();
            throw new Exception(__('Webhook error: ' . $e->getMessage(), 'kirki-ecommerce-stripe'));
        }

        return true;
    }

    /**
     * Get webhook events.
     *
     * @return array
     */
    public function webhook_events()
    {
        return WebhookEventType::get_constant_values();
    }

    /**
     * Save settings.
     *
     * @param array $settings
     * @return bool
     */
    public function save_settings(array $settings)
    {
        $webhook_secret = $settings['webhook_secret'] ?? null;

        if (empty($webhook_secret) && !empty($settings['secret_key'])) {
            $this->settings['secret_key'] = $settings['secret_key'];
            $webhook_secret = $this->setup_webhook_endpoint();
            $settings['webhook_secret'] = $webhook_secret;
        }

        return parent::save_settings($settings);
    }

    /**
     * Validate settings.
     *
     * @param array $settings
     * @return bool
     */
    protected function validate_settings(array $settings)
    {
        Validator::make($settings, [
            'secret_key' => 'sometimes|string',
            'webhook_secret' => 'sometimes|string',
            'sandbox' => 'sometimes|boolean',
        ])->validate();

        return true;
    }

    /**
     * Sanitize settings.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $data = Sanitizer::make($settings, [
            'secret_key' => Sanitizer::TEXT,
            'webhook_secret' => Sanitizer::TEXT,
            'sandbox' => Sanitizer::BOOL,
        ])->get_sanitized_data();

        return $data;
    }

    /**
     * Handle webhook event.
     *
     * @param Event $event
     * @return void
     */
    protected function handle_event(Event $event)
    {
        switch ($event->type) {
            case WebhookEventType::CHECKOUT_SESSION_COMPLETED:
                $session = $event->data->object;
                $this->handle_checkout_session_completed($session);
                break;
            case WebhookEventType::CHECKOUT_SESSION_ASYNC_PAYMENT_SUCCEEDED:
                $session = $event->data->object;
                $this->handle_async_payment_succeeded($session);
                break;
            case WebhookEventType::CHECKOUT_SESSION_ASYNC_PAYMENT_FAILED:
                $session = $event->data->object;
                $this->handle_async_payment_failed($session);
                break;
            case WebhookEventType::CHARGE_REFUNDED:
                $charge = $event->data->object;
                $this->handle_refunded($charge);
                break;
            case WebhookEventType::REFUND_UPDATED:
            case WebhookEventType::REFUND_FAILED:
                $refund = $event->data->object;
                $this->handle_refund_updated($refund);
                break;
            case WebhookEventType::CHARGE_DISPUTE_CREATED:
                $dispute = $event->data->object;
                $this->handle_dispute_created($dispute);
                break;
            case WebhookEventType::CHARGE_DISPUTE_CLOSED:
                $dispute = $event->data->object;
                $this->handle_dispute_closed($dispute);
                break;

            case WebhookEventType::CHARGE_UPDATED:
                $charge = $event->data->object;
                $this->handle_charge_updated($charge);
                break;
            default:
                break;
        }
    }

    /**
     * Initialize Stripe Client.
     *
     * @return StripeClient
     * @throws Exception
     */
    protected function get_client()
    {
        if ($this->stripe) {
            return $this->stripe;
        }

        $secret_key = $this->settings['secret_key'] ?? null;

        if (empty($secret_key)) {
            throw new Exception(__('Stripe Secret Key is missing.', 'kirki-ecommerce-stripe'));
        }

        $this->stripe = new StripeClient($secret_key);

        return $this->stripe;
    }

    /**
     * Ensures a webhook exists for the given URL.
     * @return string
     */
    public function setup_webhook_endpoint()
    {
        $stripe = $this->get_client();

        $endpoints = $stripe->webhookEndpoints->all(['limit' => 16]);

        foreach ($endpoints->data as $endpoint) {
            if ($endpoint->url === $this->webhook_url() && $endpoint->status === 'enabled') {
                $stripe->webhookEndpoints->delete($endpoint->id, []);
            }
        }

        $new_endpoint = $stripe->webhookEndpoints->create([
            'url' => $this->webhook_url(),
            'enabled_events' => $this->webhook_events(),
            'description' => __('Kirki Ecommerce Webhook', 'kirki-ecommerce-stripe'),
        ]);

        return $new_endpoint->secret;
    }

    /**
     * Handle checkout.session.completed event.
     *
     * @param object $session
     */
    protected function handle_checkout_session_completed($session)
    {
        $order_id = $session->client_reference_id ?? ($session->metadata->order_id ?? null);

        if (!$order_id) {
            return;
        }

        $order = OrderManager::find($order_id);

        if (!$order) {
            return;
        }

        if (in_array($order->payment_status, PaymentStatus::get_paid_statuses(), true)) {
            return;
        }

        if ($session->payment_status === 'paid') {
            OrderManager::mark_payment_as_paid($order_id);
            OrderManager::set_payment_metadata($order_id, $session->toJson());
        } elseif ($session->payment_status === 'unpaid') {
            OrderManager::mark_payment_as_unpaid($order_id);
        }

        $payment_intent = $session->payment_intent;

        if ($payment_intent && empty($order->payment_transaction_id)) {
            OrderManager::set_transaction_id($order_id, $payment_intent);
        }
    }

    /**
     * Handle checkout.session.async_payment_succeeded event.
     *
     * This is triggered when an async payment method (SEPA, ACH, etc.) succeeds.
     *
     * @param object $session
     */
    protected function handle_async_payment_succeeded($session)
    {
        $order_id = $session->client_reference_id ?? ($session->metadata->order_id ?? null);

        if (!$order_id) {
            return;
        }

        $order = OrderManager::find($order_id);

        if (!$order) {
            return;
        }

        if (in_array($order->payment_status, PaymentStatus::get_paid_statuses(), true)) {
            return;
        }

        OrderManager::mark_payment_as_paid($order_id);
        OrderManager::set_payment_metadata($order_id, $session->toJson());
    }

    /**
     * Handle checkout.session.async_payment_failed event.
     *
     * This is triggered when an async payment method (SEPA, ACH, etc.) fails.
     *
     * @param object $session
     */
    protected function handle_async_payment_failed($session)
    {
        $order_id = $session->client_reference_id ?? ($session->metadata->order_id ?? null);

        if (!$order_id) {
            return;
        }

        $order = OrderManager::find($order_id);

        if (!$order) {
            return;
        }

        OrderManager::mark_payment_as_failed($order_id);
        OrderManager::set_payment_metadata($order_id, $session->toJson());
    }

    /**
     * Handle charge.dispute.created event.
     *
     * This is triggered when a customer disputes a charge (chargeback).
     *
     * @param object $dispute
     */
    protected function handle_dispute_created($dispute)
    {
        $payment_intent = $dispute->payment_intent;

        if (!$payment_intent) {
            return;
        }

        $order = OrderManager::find_by_transaction_id($payment_intent);

        if (!$order) {
            return;
        }

        // @todo: need to check it later
        OrderManager::mark_as_on_hold($order->id);
    }

    /**
     * Handle charge.dispute.closed event.
     *
     * This is triggered when a dispute is resolved (won or lost).
     *
     * @param object $dispute
     */
    protected function handle_dispute_closed($dispute)
    {
        $payment_intent = $dispute->payment_intent;

        if (!$payment_intent) {
            return;
        }

        $order = OrderManager::find_by_transaction_id($payment_intent);

        if (!$order) {
            return;
        }

        if ($dispute->status === 'won' && in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIALLY_REFUNDED], true)) {
            // @todo: need to check it later
            OrderManager::mark_as_processing($order->id);
        }

        if ($dispute->status === 'lost') {
            // @todo: need to handle for delivered orders
            OrderManager::mark_payment_as_unpaid($order->id);
        }
    }

    /**
     * Handle charge.refunded event.
     *
     * @param object $charge
     */
    protected function handle_refunded($charge)
    {
        $payment_intent = $charge->payment_intent;

        if (!$payment_intent) {
            return;
        }

        $order = OrderManager::find_by_transaction_id($payment_intent);

        if (!$order) {
            return;
        }

        $stripe_refunds = $this->get_client()->refunds->all(['charge' => $charge->id, 'limit' => 100]);

        foreach ($stripe_refunds->data as $stripe_refund) {
            $this->settle_refund($order, $stripe_refund);
        }
    }

    /**
     * Handle refund.updated and refund.failed events.
     *
     * @param object $stripe_refund
     */
    protected function handle_refund_updated($stripe_refund)
    {
        if (empty($stripe_refund->payment_intent)) {
            return;
        }

        $order = OrderManager::find_by_transaction_id($stripe_refund->payment_intent);

        if (!$order) {
            return;
        }

        // Events can arrive in the wrong order, so use the current status.
        $this->settle_refund($order, $this->get_client()->refunds->retrieve($stripe_refund->id));
    }

    /**
     * Complete, fail or cancel the refund of an order that matches a Stripe refund, or record a refund from the Stripe dashboard.
     *
     * @param Order  $order
     * @param object $stripe_refund
     * @return void
     */
    protected function settle_refund(Order $order, $stripe_refund)
    {
        $statuses = [
            'succeeded' => RefundStatus::COMPLETED,
            'failed' => RefundStatus::FAILED,
            'canceled' => RefundStatus::CANCELLED,
        ];
        $status = $statuses[$stripe_refund->status] ?? null;
        $refund_request_id = $stripe_refund->metadata->refund_request_id ?? null;

        if (!$status) {
            return;
        }

        // A refund from the Stripe dashboard has no request ID.
        if (!$refund_request_id && $status === RefundStatus::COMPLETED) {
            OrderManager::record_gateway_refund($order, $stripe_refund->id, (int) $stripe_refund->amount);

            return;
        }

        $refund = $refund_request_id
            ? $this->find_refund($order, 'id', (int) $refund_request_id)
            : $this->find_refund($order, 'refund_id', (string) $stripe_refund->id);

        if (!$refund || $refund->status === $status) {
            return;
        }

        OrderManager::update_refund(UpdateRefundPayloadDTO::from_array(array_merge($refund->to_array(), [
            'invoiced_amount' => $refund->invoiced_amount,
            'refund_id' => $stripe_refund->id,
            'status' => $status,
        ])));

        if ($status !== RefundStatus::COMPLETED) {
            Log::warning(sprintf('Stripe refund %s of order %d did not succeed (%s). Check it in the Stripe dashboard.', $stripe_refund->id, $order->id, $stripe_refund->status));
        }
    }

    /**
     * Find a refund of an order, after the request that creates it is done.
     *
     * The new transaction ends the one of webhook(), so that the refund is read as it is after the wait for the lock.
     *
     * @param Order      $order
     * @param string     $column Column to search, 'id' or 'refund_id'.
     * @param int|string $value
     * @return Refund|null
     */
    protected function find_refund(Order $order, string $column, $value)
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order->id);
            $refund = $order->refunds()->where($column, $value)->first();
            DB::commit();
        } catch (Exception $e) {
            DB::rollback();
            throw $e;
        }

        return $refund;
    }

    /**
     * Handle charge.succeeded event.
     *
     * @param object $charge
     */
    protected function handle_charge_updated($charge)
    {
        $charge = $this->get_client()->charges->retrieve($charge->id, [
            'expand' => ['balance_transaction']
        ]);

        $balance_transaction = $charge->balance_transaction;

        if (empty($balance_transaction)) {
            return;
        }

        $order = OrderManager::find_by_transaction_id($charge->payment_intent);

        if (!$order) {
            return;
        }

        OrderManager::set_payment_provider_fee($order->id, $balance_transaction->fee);
    }
}
