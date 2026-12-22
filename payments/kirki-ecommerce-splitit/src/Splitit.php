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
 * Splitit payment gateway, using the Splitit v4 payment-link API and the Splitit hosted page.
 *
 * The browser return and a webhook are only hints. An order becomes paid only after the Splitit API
 * reports the attempt's plan as authorized, for the order's amount and currency.
 */
class Splitit extends PaymentProvider
{
    /** @var SplititClient|null */
    protected ?SplititClient $client = null;

    public function __construct()
    {
        $this->id = 'splitit';
        $this->settings_key = 'splitit';
        $this->title = __('Splitit', 'kirki-ecommerce-splitit');
        $this->description = __('Splitit Payment Gateway', 'kirki-ecommerce-splitit');
        $this->icon = $this->icon_url('splitit');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    // -------------------------------------------------------------------------
    // Settings
    // -------------------------------------------------------------------------

    /**
     * Define the admin settings fields.
     *
     * @return void
     */
    protected function init_admin_fields()
    {
        $this->set_admin_fields([
            [
                'name' => 'client_id',
                'label' => __('API Client ID', 'kirki-ecommerce-splitit'),
                'placeholder' => __('Enter your Splitit API client ID', 'kirki-ecommerce-splitit'),
                'type' => 'text',
                'required' => true,
                'description' => __('The API username of your Splitit Merchant Hub account. The sandbox and the live account have different values.', 'kirki-ecommerce-splitit'),
            ],
            [
                'name' => 'client_secret',
                'label' => __('API Client Secret', 'kirki-ecommerce-splitit'),
                'placeholder' => __('Enter your Splitit API client secret', 'kirki-ecommerce-splitit'),
                'type' => 'password',
                'required' => true,
                'description' => __('The API password of your Splitit Merchant Hub account.', 'kirki-ecommerce-splitit'),
            ],
            [
                'name' => 'api_key',
                'label' => __('Terminal API Key', 'kirki-ecommerce-splitit'),
                'placeholder' => __('Enter your Splitit terminal API key', 'kirki-ecommerce-splitit'),
                'type' => 'password',
                'required' => true,
                'description' => __('The API key of your Splitit terminal. In the Splitit Merchant Hub, set the webhook URL below for the Plan Created Succeeded and the Refund Completed events, or ask Splitit support to set it. Do not ask for the terminal API key to be added to the webhook URL.', 'kirki-ecommerce-splitit'),
            ],
            [
                'name' => 'sandbox',
                'label' => __('Sandbox Mode', 'kirki-ecommerce-splitit'),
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
            'client_id' => 'sometimes|string',
            'client_secret' => 'sometimes|string',
            'api_key' => 'sometimes|string',
            'sandbox' => 'sometimes|boolean',
        ])->validate();

        return true;
    }

    /**
     * Sanitize settings. The secret and the key keep every character, because a text sanitizer
     * removes sequences such as "<a" and changes them.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, [
            'client_id' => Sanitizer::TRIM,
            'client_secret' => Sanitizer::TRIM,
            'api_key' => Sanitizer::TRIM,
            'sandbox' => Sanitizer::BOOL,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * Get the Splitit API client of the saved settings.
     *
     * @return SplititClient
     * @throws Exception If a credential is missing.
     */
    protected function get_client(): SplititClient
    {
        if ($this->client) {
            return $this->client;
        }

        $client_id = $this->settings['client_id'] ?? '';
        $client_secret = $this->settings['client_secret'] ?? '';
        $api_key = $this->settings['api_key'] ?? '';

        foreach ([$client_id, $client_secret, $api_key] as $credential) {
            if (empty($credential) || !is_string($credential)) {
                throw_anyway(__('The Splitit API client ID, the client secret and the terminal API key are all needed.', 'kirki-ecommerce-splitit'));
            }
        }

        // A missing Sandbox Mode value means the sandbox, so no live call happens before the merchant turns it off.
        return $this->client = $this->make_client($client_id, $client_secret, $api_key, (bool) ($this->settings['sandbox'] ?? true));
    }

    /**
     * Create a Splitit API client.
     *
     * @param string $client_id     The API client ID.
     * @param string $client_secret The API client secret.
     * @param string $api_key       The terminal API key.
     * @param bool   $sandbox       Whether to use the sandbox hosts.
     * @return SplititClient
     */
    protected function make_client(string $client_id, string $client_secret, string $api_key, bool $sandbox): SplititClient
    {
        return new SplititClient($client_id, $client_secret, $api_key, $sandbox);
    }

    // -------------------------------------------------------------------------
    // Starting a payment
    // -------------------------------------------------------------------------

    /**
     * Create a Splitit plan and send the customer to the Splitit payment page.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If Splitit is disabled, a setting is missing, or the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Splitit is not enabled.', 'kirki-ecommerce-splitit'));
            }

            if (!$this->supports_currency((string) $order->currency_code)) {
                throw_anyway($this->currency_unavailable_message((string) $order->currency_code));
            }

            // Splitit's firewall answers a request with a localhost return URL with an HTML 403 page (checked in the sandbox).
            if (wp_parse_url($this->webhook_url(), PHP_URL_HOST) === 'localhost') {
                throw_anyway(__('Splitit does not accept a localhost address for the return links. Set KECOM_WEBHOOK_BASE_URL to a public tunnel URL.', 'kirki-ecommerce-splitit'));
            }

            $client = $this->get_client();
            $reference = $order->id . '-' . bin2hex(random_bytes(SplititConstant::RANDOM_REFERENCE_BYTES));
            $payload = (new SplititTransactionBuilder($order))->build_payment_link($reference, $this->return_urls($reference));
            $plan = $client->create_payment_link($payload, SplititConstant::IDEMPOTENCY_PREFIX . $reference);
            $plan_number = $this->field($plan, 'InstallmentPlanNumber');
            $checkout = is_array($plan['CheckoutUrl'] ?? null) ? $plan['CheckoutUrl'] : [];
            $page_url = is_string($checkout['Url'] ?? null) ? $checkout['Url'] : '';

            if (!preg_match(SplititConstant::PLAN_NUMBER_PATTERN, $plan_number) || stripos($page_url, 'https://') !== 0) {
                throw_anyway(__('Splitit did not return a payment page.', 'kirki-ecommerce-splitit'));
            }

            OrderManager::set_payment_metadata($order->id, wp_json_encode([
                'reference' => $reference,
                'plan_number' => $plan_number,
                'amount' => (int) $order->invoiced_total,
                'currency' => strtoupper((string) $order->currency_code),
            ]));

            // A webhook names only the plan, so the order carries the plan number until it is settled.
            OrderManager::set_transaction_id($order->id, SplititConstant::PLAN_TRANSACTION_PREFIX . $plan_number);
        } catch (Exception $e) {
            Log::error(sprintf('Splitit could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Splitit Payment Error: %s', 'kirki-ecommerce-splitit'), $e->getMessage()), Exception::class, SplititConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::REDIRECT,
            'value' => $page_url,
        ]);
    }

    /**
     * Get the URLs that Splitit opens after the payment page ends. Splitit adds no argument to them,
     * so each carries the attempt reference.
     *
     * @param string $reference The attempt reference.
     * @return array<string, string>
     */
    protected function return_urls(string $reference): array
    {
        $url = fn(string $kind) => add_query_arg([
            SplititConstant::RETURN_ARGUMENT => $kind,
            SplititConstant::REFERENCE_ARGUMENT => $reference,
        ], $this->webhook_url());

        return [
            'success' => $url(SplititConstant::RETURN_SUCCESS),
            'failure' => $url(SplititConstant::RETURN_FAILURE),
            'cancel' => $url(SplititConstant::RETURN_CANCEL),
        ];
    }

    // -------------------------------------------------------------------------
    // Customer return and webhook
    // -------------------------------------------------------------------------

    /**
     * Handle a GET to the webhook URL: the customer returning from Splitit.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        $kind = (string) $request->text(SplititConstant::RETURN_ARGUMENT);

        if (!in_array($kind, SplititConstant::RETURN_KINDS, true)) {
            return null;
        }

        return $this->handle_browser_return($this->field(Superglobals::query(), SplititConstant::REFERENCE_ARGUMENT), $kind);
    }

    /**
     * Confirm the payment of a browser return, and get the redirect that ends it.
     *
     * @param string $reference The attempt reference from the return URL.
     * @param string $kind      SplititConstant::RETURN_SUCCESS, RETURN_FAILURE or RETURN_CANCEL.
     * @return RedirectResponse
     */
    public function handle_browser_return(string $reference, string $kind = SplititConstant::RETURN_SUCCESS): RedirectResponse
    {
        try {
            $order = $this->find_order_for_reference($reference);

            if (!$order) {
                Log::warning('Splitit return has no matching order.');

                return redirect(home_url(), 303);
            }

            $outcome = $this->confirm_attempt($order);

            if ($outcome === SplititConstant::OUTCOME_UNKNOWN) {
                Log::critical(sprintf('Splitit payment of order %d has no confirmed result. Money may have moved. The webhook will settle it.', $order->id));
            }

            return redirect($this->url_for_outcome($order, $outcome, $kind), 303);
        } catch (Throwable $e) {
            Log::critical(sprintf('Splitit browser return failed: %s', $e->getMessage()));

            return redirect(home_url(), 303);
        }
    }

    /**
     * Handle a POST to the webhook URL: a Splitit webhook.
     *
     * @return bool True if the webhook was handled or ignored on purpose. False gives a client
     *              error, so Splitit sends it again.
     */
    public function webhook()
    {
        return $this->handle_notification((string) file_get_contents('php://input'));
    }

    /**
     * Process a webhook. An event can change an order only through the Splitit API answer, so the
     * signature that Splitit sends is not needed: a forged event can only cause one read.
     *
     * @param string $raw_body The raw request body.
     * @return bool True if the webhook was handled or ignored on purpose. False when the Splitit
     *              API gave no clear result, so Splitit sends it again.
     */
    public function handle_notification(string $raw_body): bool
    {
        $decoded = json_decode($raw_body, true);
        $event = is_array($decoded) ? $decoded : [];
        $name = $this->field($event, 'InstallmentPlanEventType');
        $plan_number = $this->event_plan_number($event);

        // A dispute webhook has a different body: no event type, and a DisputeStatus field.
        if ($name === '' && isset($event['DisputeStatus'])) {
            return $this->handle_dispute($event);
        }

        if ($name === SplititConstant::EVENT_PLAN_CREATED) {
            $order = $this->find_order_for_plan($plan_number);

            // Other integrations on the same terminal and older attempts match no order.
            return $order ? $this->confirm_attempt($order) !== SplititConstant::OUTCOME_UNKNOWN : true;
        }

        if ($name === SplititConstant::EVENT_REFUND_COMPLETED) {
            return $this->confirm_refund($event);
        }

        // These refund events carry the plan only, so the pending refunds of the order are checked.
        if (in_array($name, [SplititConstant::EVENT_REFUND_SUCCEEDED, SplititConstant::EVENT_REFUND_FAILED], true)) {
            return $this->reconcile_refunds($plan_number);
        }

        if (in_array($name, [SplititConstant::EVENT_PLAN_CANCELLED, SplititConstant::EVENT_PLAN_DELETED], true)) {
            return $this->handle_plan_ended($plan_number);
        }

        return true;
    }

    /**
     * Get the plan number of a webhook body. Most events nest the plan, and a dispute has it at the top.
     *
     * @param array<string, mixed> $event The webhook body.
     * @return string
     */
    protected function event_plan_number(array $event): string
    {
        $plan = is_array($event['InstallmentPlan'] ?? null) ? $event['InstallmentPlan'] : $event;

        return $this->field($plan, 'InstallmentPlanNumber');
    }

    /**
     * Read a plan from the API. A refusal is logged and gives null.
     *
     * @param string $plan_number
     * @return array<string, mixed>|null
     * @throws SplititUnknownResultException If the API gives no clear result.
     */
    protected function fetch_plan(string $plan_number): ?array
    {
        try {
            return $this->get_client()->get_plan($plan_number);
        } catch (SplititUnknownResultException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::warning(sprintf('Splitit plan %s cannot be read: %s', $plan_number, $e->getMessage()));

            return null;
        }
    }

    /**
     * Handle a plan that was canceled or deleted in Splitit. The plan status from the API decides.
     * An unpaid order fails. A paid order goes on hold, because the merchant must check the plan.
     *
     * @param string $plan_number
     * @return bool False when a retry can help.
     */
    protected function handle_plan_ended(string $plan_number): bool
    {
        $order = $this->find_order_for_plan($plan_number);

        if (!$order) {
            return true;
        }

        if (!$this->is_settled($order)) {
            return $this->confirm_attempt($order) !== SplititConstant::OUTCOME_UNKNOWN;
        }

        if ($order->payment_status !== PaymentStatus::PAID) {
            return true;
        }

        try {
            $plan = $this->fetch_plan($plan_number);
        } catch (SplititUnknownResultException $e) {
            return false;
        }

        if (!$plan || !$this->is_attempt_plan($order, $plan) || !in_array($this->field($plan, 'Status'), SplititConstant::FINAL_FAILED_PLAN_STATUSES, true)) {
            return true;
        }

        try {
            $this->hold_order($order);
        } catch (Throwable $e) {
            Log::critical(sprintf('Splitit plan %s of order %d was canceled, but the order did not go on hold: %s', $plan_number, $order->id, $e->getMessage()));

            return false;
        }

        Log::critical(sprintf('Splitit plan %s of the paid order %d was canceled or deleted in Splitit. The order is on hold. Check the plan in the Splitit Merchant Hub.', $plan_number, $order->id));

        return true;
    }

    /**
     * Handle a dispute webhook. A dispute that is open, pending, under review or lost puts a paid
     * order on hold. The order is never refunded or canceled here. The API read proves that the plan
     * belongs to this account.
     *
     * @param array<string, mixed> $event The dispute body.
     * @return bool False when a retry can help.
     */
    protected function handle_dispute(array $event): bool
    {
        $status = strtolower($this->field($event, 'DisputeStatus'));
        $plan_number = $this->event_plan_number($event);
        $order = $this->find_order_for_plan($plan_number);

        if (!$order || $order->payment_status !== PaymentStatus::PAID) {
            return true;
        }

        $dispute_id = $this->field($event, 'DisputeId');
        $dispute_id = preg_match(SplititConstant::DISPUTE_ID_PATTERN, $dispute_id) ? $dispute_id : '';

        if ($status === SplititConstant::DISPUTE_STATUS_WON) {
            Log::info(sprintf('Splitit dispute %s of order %d was won.', $dispute_id, $order->id));

            return true;
        }

        if (!in_array($status, SplititConstant::DISPUTE_HOLD_STATUSES, true)) {
            return true;
        }

        try {
            $plan = $this->fetch_plan($plan_number);
        } catch (SplititUnknownResultException $e) {
            return false;
        }

        if (!$plan || !$this->is_attempt_plan($order, $plan)) {
            return true;
        }

        try {
            $this->hold_order($order);
        } catch (Throwable $e) {
            Log::critical(sprintf('Splitit dispute %s of order %d: the order did not go on hold: %s', $dispute_id, $order->id, $e->getMessage()));

            return false;
        }

        Log::critical(sprintf('Splitit dispute %s of order %d has the status "%s". The order is on hold. Handle the dispute in the Splitit Merchant Hub.', $dispute_id, $order->id, $status));

        return true;
    }

    /**
     * Check the pending refunds of an order against the plan. The refund-succeeded and refund-failed
     * events carry no refund ID, so each pending row is matched by its refund ID or its reference.
     *
     * @param string $plan_number
     * @return bool False when a pending refund is not final yet or the API gave no clear result, so Splitit sends the webhook again.
     */
    protected function reconcile_refunds(string $plan_number): bool
    {
        $order = $this->find_order_for_plan($plan_number);

        if (!$order) {
            return true;
        }

        $pending = [];

        foreach ($order->refunds()->get() as $refund) {
            if ($refund->status === RefundStatus::PENDING) {
                $pending[] = $refund;
            }
        }

        if (!$pending) {
            return true;
        }

        try {
            $plan = $this->fetch_plan($plan_number);
        } catch (SplititUnknownResultException $e) {
            return false;
        }

        if (!$plan) {
            return true;
        }

        $is_open = false;

        foreach ($pending as $refund) {
            $item = $this->find_plan_refund($order, $refund, is_array($plan['Refunds'] ?? null) ? $plan['Refunds'] : []);
            $refund_id = $item ? $this->field($item, 'RefundId') : '';

            if (!$item || !preg_match(SplititConstant::REFUND_ID_PATTERN, $refund_id) || !$this->apply_refund_status($order, $refund, $refund_id, $item)) {
                $is_open = true;
            }
        }

        return !$is_open;
    }

    /**
     * Find the plan's refund item of a refund row, by the stored refund ID or else by the reference.
     *
     * @param Order             $order
     * @param Refund            $refund
     * @param array<int, mixed> $items  The refunds of the plan.
     * @return array<string, mixed>|null
     */
    protected function find_plan_refund(Order $order, Refund $refund, array $items): ?array
    {
        $stored_id = (string) $refund->refund_id;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            if ($stored_id !== '' ? hash_equals($stored_id, $this->field($item, 'RefundId')) : hash_equals($this->refund_reference($order, $refund), $this->field($item, 'ReferenceId'))) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Find the order of an attempt reference, which must equal the value that the order stores.
     *
     * @param string $reference
     * @return Order|null
     */
    protected function find_order_for_reference(string $reference): ?Order
    {
        if (!preg_match(SplititConstant::REFERENCE_PATTERN, $reference, $matches)) {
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
     * Find the order of a plan number. Before settlement the order's transaction ID holds the plan
     * number with a prefix, and after settlement the plain plan number. The order must also store
     * the plan number as its latest attempt.
     *
     * @param string $plan_number
     * @return Order|null
     */
    protected function find_order_for_plan(string $plan_number): ?Order
    {
        if (!preg_match(SplititConstant::PLAN_NUMBER_PATTERN, $plan_number)) {
            return null;
        }

        $order = OrderManager::find_by_transaction_id(SplititConstant::PLAN_TRANSACTION_PREFIX . $plan_number)
            ?: OrderManager::find_by_transaction_id($plan_number);

        if (!$order || $order->payment_provider !== $this->id()) {
            return null;
        }

        $stored_plan_number = $this->stored_plan_number($order);

        return $stored_plan_number !== '' && hash_equals($stored_plan_number, $plan_number) ? $order : null;
    }

    /**
     * Get the page to send the customer to for an outcome. A plan that is still open goes to the
     * success page after a success return, and to the failed page after a failure or cancel return.
     *
     * @param Order  $order
     * @param string $outcome One of the SplititConstant::OUTCOME_* values.
     * @param string $kind    One of the SplititConstant::RETURN_* values.
     * @return string
     */
    protected function url_for_outcome(Order $order, string $outcome, string $kind): string
    {
        $is_success = in_array($outcome, SplititConstant::SUCCESS_PAGE_OUTCOMES, true)
            || ($outcome === SplititConstant::OUTCOME_PENDING && $kind === SplititConstant::RETURN_SUCCESS);

        return $is_success ? Url::get_checkout_success_url($order->uuid) : Url::get_checkout_failed_url($order->uuid);
    }

    // -------------------------------------------------------------------------
    // Confirmation and settlement
    // -------------------------------------------------------------------------

    /**
     * Read the latest attempt's plan from the API, and confirm it.
     *
     * @param Order $order
     * @return string One of the SplititConstant::OUTCOME_* values.
     */
    protected function confirm_attempt(Order $order): string
    {
        $plan_number = $this->stored_plan_number($order);

        if ($plan_number === '') {
            return SplititConstant::OUTCOME_NOT_CONFIRMED;
        }

        try {
            $plan = $this->get_client()->get_plan($plan_number);
        } catch (SplititUnknownResultException $e) {
            return SplititConstant::OUTCOME_UNKNOWN;
        } catch (Exception $e) {
            Log::warning(sprintf('Splitit plan %s of order %d cannot be read: %s', $plan_number, $order->id, $e->getMessage()));

            return SplititConstant::OUTCOME_NOT_CONFIRMED;
        }

        return $this->confirm($order, $plan);
    }

    /**
     * Confirm a plan that the API returned, and settle or fail the store order.
     *
     * @param Order                $order
     * @param array<string, mixed> $plan The Splitit plan from the API.
     * @return string One of the SplititConstant::OUTCOME_* values.
     */
    protected function confirm(Order $order, array $plan): string
    {
        if (!$this->is_attempt_plan($order, $plan)) {
            Log::warning(sprintf('Splitit plan %s is not the plan of the latest attempt of order %d.', $this->field($plan, 'InstallmentPlanNumber'), $order->id));

            return SplititConstant::OUTCOME_NOT_CONFIRMED;
        }

        $status = $this->field($plan, 'Status');
        $authorization = is_array($plan['Authorization'] ?? null) ? $plan['Authorization'] : [];

        if ($this->field($authorization, 'Status') === SplititConstant::AUTHORIZATION_SUCCEEDED && in_array($status, SplititConstant::PAID_PLAN_STATUSES, true)) {
            try {
                return $this->apply_settlement($order->id, $plan);
            } catch (Throwable $e) {
                Log::critical(sprintf('Splitit plan %s is authorized, but order %d did not update: %s', $this->field($plan, 'InstallmentPlanNumber'), $order->id, $e->getMessage()));

                return SplititConstant::OUTCOME_UNKNOWN;
            }
        }

        // A canceled plan is final: the payment page takes no more payments for it.
        if (in_array($status, SplititConstant::FINAL_FAILED_PLAN_STATUSES, true)) {
            return $this->fail_order($order);
        }

        // Every other state can still change. A good plan reads as failed for a few seconds while Splitit finishes it.
        return SplititConstant::OUTCOME_PENDING;
    }

    /**
     * Determine whether a plan is the one that the latest attempt created.
     *
     * @param Order                $order
     * @param array<string, mixed> $plan
     * @return bool
     */
    protected function is_attempt_plan(Order $order, array $plan): bool
    {
        $stored_plan_number = $this->stored_plan_number($order);

        if ($stored_plan_number === '' || !hash_equals($stored_plan_number, $this->field($plan, 'InstallmentPlanNumber'))) {
            return false;
        }

        $reference = $this->field($plan, 'MerchantOrderReference');

        return $reference === '' || hash_equals($this->stored_reference($order), $reference);
    }

    /**
     * Apply an authorized plan to the store order under a row lock.
     *
     * The return and the webhook can run at the same time, so the state is read again after the
     * lock. The caller makes every Splitit call before this method.
     *
     * @param int                  $order_id
     * @param array<string, mixed> $plan The authorized plan.
     * @return string One of the SplititConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, array $plan): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $outcome = $this->apply_settlement_to_locked_order($order, $plan);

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
     * @param array<string, mixed> $plan The authorized plan.
     * @return string One of the SplititConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, array $plan): string
    {
        $plan_number = $this->field($plan, 'InstallmentPlanNumber');

        if ($this->is_settled($order)) {
            if ((string) $order->payment_transaction_id !== $plan_number) {
                Log::critical(sprintf('Splitit plan %s is also authorized for the settled order %d. Check for a double payment in the Splitit Merchant Hub.', $plan_number, $order->id));
            }

            return SplititConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('Splitit plan %s is authorized, but order %d is cancelled. Refund it in the Splitit Merchant Hub.', $plan_number, $order->id));

            return SplititConstant::OUTCOME_ORDER_CANCELLED;
        }

        $this->store_gateway_data($order, $this->settlement_metadata($plan));

        if (!$this->amount_matches_order($order, $plan)) {
            $this->hold_order($order);
            Log::critical(sprintf(
                'Splitit plan %s does not match order %d: expected %s %s, received %s %s. The order is on hold. Check it in the Splitit Merchant Hub.',
                $plan_number,
                $order->id,
                SplititTransactionBuilder::decimal_amount((int) $order->invoiced_total, (string) $order->currency_code),
                strtoupper((string) $order->currency_code),
                $this->field($plan, 'PurchaseAmount'),
                $this->field($plan, 'Currency')
            ));

            return SplititConstant::OUTCOME_HELD;
        }

        // The refund API needs the plan number. It replaces the prefixed value that the order carried until now.
        OrderManager::set_transaction_id($order->id, $plan_number);
        OrderManager::mark_payment_as_paid($order->id);

        return SplititConstant::OUTCOME_PAID;
    }

    /**
     * Get the safe plan details to store on the order. No payer data.
     *
     * @param array<string, mixed> $plan The authorized plan.
     * @return array<string, string>
     */
    protected function settlement_metadata(array $plan): array
    {
        $authorization = is_array($plan['Authorization'] ?? null) ? $plan['Authorization'] : [];

        $fields = [
            'plan_status' => $this->field($plan, 'Status'),
            'authorization_status' => $this->field($authorization, 'Status'),
            'paid_amount' => $this->field($plan, 'PurchaseAmount'),
            'paid_currency' => $this->field($plan, 'Currency'),
        ];

        return array_intersect_key($fields, array_flip(SplititConstant::STORED_PAYMENT_FIELDS));
    }

    /**
     * Determine whether a plan has the store order's total and currency. A plan that reports no
     * amount or no currency is compared with the values that the attempt stored, which are the
     * values that the plan was created with.
     *
     * @param Order                $order
     * @param array<string, mixed> $plan
     * @return bool
     */
    protected function amount_matches_order(Order $order, array $plan): bool
    {
        $stored = $this->stored_gateway_data($order);
        $amount = $plan['PurchaseAmount'] ?? null;
        $currency = $plan['Currency'] ?? null;
        $order_currency = strtoupper((string) $order->currency_code);

        if (!is_numeric($amount) || !is_string($currency)) {
            return is_int($stored['amount'] ?? null)
                && $stored['amount'] === (int) $order->invoiced_total
                && strtoupper((string) ($stored['currency'] ?? '')) === $order_currency;
        }

        $expected = (float) SplititTransactionBuilder::decimal_amount((int) $order->invoiced_total, $order_currency);

        return (float) $amount === $expected && strtoupper($currency) === $order_currency;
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
     * @return string One of the SplititConstant::OUTCOME_* values.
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
            Log::critical(sprintf('Splitit could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return SplititConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? SplititConstant::OUTCOME_ALREADY_PAID : SplititConstant::OUTCOME_FAILED;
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
     * Send a refund to Splitit. An accepted refund stays pending until the refund webhook completes
     * it, because Splitit finishes a refund later.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool True when Splitit accepted the refund.
     * @throws Exception If Splitit did not accept the refund. CreateRefundAction ignores the return value, so only an exception stops the local refund.
     */
    public function refund(Order $order, Refund $refund)
    {
        $plan_number = (string) $order->payment_transaction_id;

        // The prefixed value of an unsettled order has a colon, so it never passes.
        if (!preg_match(SplititConstant::PLAN_NUMBER_PATTERN, $plan_number)) {
            throw_anyway(__('This order has no Splitit plan to refund.', 'kirki-ecommerce-splitit'));
        }

        $reference = $this->refund_reference($order, $refund);
        $payload = [
            'Amount' => SplititTransactionBuilder::decimal_amount((int) $refund->invoiced_amount, (string) $order->currency_code),
            'ReferenceId' => $reference,
        ];

        try {
            $answer = $this->get_client()->create_refund($plan_number, $payload, SplititConstant::IDEMPOTENCY_PREFIX . 'refund-' . $reference);
            $refund_id = $this->field($answer, 'RefundId');
        } catch (SplititUnknownResultException $e) {
            // The refund may exist already. The plan lists its refunds with our reference.
            $refund_id = $this->find_refund_id($plan_number, $reference);

            if ($refund_id === '') {
                throw_anyway($this->unknown_refund_message(), Exception::class, SplititConstant::DEFAULT_EXCEPTION_CODE, $e);
            }
        } catch (Exception $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Splitit Refund Error: %s', 'kirki-ecommerce-splitit'), $e->getMessage()), Exception::class, SplititConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        if (!preg_match(SplititConstant::REFUND_ID_PATTERN, $refund_id)) {
            throw_anyway($this->unknown_refund_message());
        }

        $refund->update(['refund_id' => $refund_id]);

        return true;
    }

    /**
     * Get the refund reference: the order, the number of earlier refunds, and the amount. The same
     * refund gives the same reference, so Splitit does not make a repeat twice.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string
     */
    protected function refund_reference(Order $order, Refund $refund): string
    {
        return sprintf('%d-%d-%d', $order->id, $this->earlier_refund_count($order, $refund), (int) $refund->invoiced_amount);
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
            if ((int) $earlier->id !== (int) $refund->id) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Read the plan and get the ID of the refund that has a reference, or an empty string.
     *
     * @param string $plan_number
     * @param string $reference   The refund reference.
     * @return string
     */
    protected function find_refund_id(string $plan_number, string $reference): string
    {
        try {
            $plan = $this->get_client()->get_plan($plan_number);
        } catch (Exception $e) {
            return '';
        }

        foreach (is_array($plan['Refunds'] ?? null) ? $plan['Refunds'] : [] as $item) {
            if (is_array($item) && $this->field($item, 'ReferenceId') === $reference) {
                return $this->field($item, 'RefundId');
            }
        }

        return '';
    }

    /**
     * Complete or cancel a pending refund from a refund webhook. The webhook only names the
     * refund. The status comes from the Splitit API.
     *
     * @param array<string, mixed> $event The webhook body.
     * @return bool False when a retry can help, so Splitit sends the webhook again.
     */
    protected function confirm_refund(array $event): bool
    {
        $refund_id = $this->field($event, 'RefundId');
        $reference = $this->field($event, 'ReferenceId');
        $plan_number = $this->field($event, 'InstallmentPlanNumber');
        $order = $this->find_order_for_plan($plan_number);

        if (!$order || !preg_match(SplititConstant::REFUND_ID_PATTERN, $refund_id)) {
            return true;
        }

        $refund = $this->find_pending_refund($order, $refund_id, $reference);

        if (!$refund) {
            // A refund that is already done needs no retry.
            if ($this->has_refund_row($order, $refund_id)) {
                return true;
            }

            // A refund that this store made has a reference with this order's ID. Its row can be
            // missing for a moment, because core commits it after the Splitit call returns.
            return !$this->is_store_refund_reference($order, $reference);
        }

        try {
            $plan = $this->get_client()->get_plan($plan_number);
        } catch (SplititUnknownResultException $e) {
            return false;
        } catch (Exception $e) {
            Log::warning(sprintf('Splitit refund %d of order %d cannot be read: %s', (int) $refund->id, $order->id, $e->getMessage()));

            return true;
        }

        foreach (is_array($plan['Refunds'] ?? null) ? $plan['Refunds'] : [] as $item) {
            if (is_array($item) && hash_equals($refund_id, $this->field($item, 'RefundId'))) {
                return $this->apply_refund_status($order, $refund, $refund_id, $item);
            }
        }

        // The plan does not list the refund yet.
        return false;
    }

    /**
     * Find the pending refund row of a refund ID. A row that has no refund ID yet matches by its reference.
     *
     * @param Order  $order
     * @param string $refund_id The Splitit refund ID.
     * @param string $reference The refund reference that the webhook echoes.
     * @return Refund|null
     */
    protected function find_pending_refund(Order $order, string $refund_id, string $reference): ?Refund
    {
        foreach ($order->refunds()->get() as $refund) {
            if ($refund->status !== RefundStatus::PENDING) {
                continue;
            }

            $stored_id = (string) $refund->refund_id;

            if (($stored_id !== '' && hash_equals($stored_id, $refund_id))
                || ($stored_id === '' && $reference !== '' && hash_equals($this->refund_reference($order, $refund), $reference))) {
                return $refund;
            }
        }

        return null;
    }

    /**
     * Determine whether the order has a refund row, with any status, for a Splitit refund ID.
     *
     * @param Order  $order
     * @param string $refund_id The Splitit refund ID.
     * @return bool
     */
    protected function has_refund_row(Order $order, string $refund_id): bool
    {
        foreach ($order->refunds()->get() as $refund) {
            if ((string) $refund->refund_id !== '' && hash_equals((string) $refund->refund_id, $refund_id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether a refund reference has the shape that this store makes for an order.
     *
     * @param Order  $order
     * @param string $reference
     * @return bool
     */
    protected function is_store_refund_reference(Order $order, string $reference): bool
    {
        return preg_match('/^(\d+)-\d+-\d+$/', $reference, $matches) === 1 && (int) $matches[1] === (int) $order->id;
    }

    /**
     * Complete or cancel a pending refund from the status that Splitit lists for it.
     *
     * @param Order                $order
     * @param Refund               $refund
     * @param string               $refund_id The Splitit refund ID.
     * @param array<string, mixed> $item      The refund item of the plan.
     * @return bool True if the refund now has a final status. False if a later check can help.
     */
    protected function apply_refund_status(Order $order, Refund $refund, string $refund_id, array $item): bool
    {
        $status = strtolower($this->field($item, 'Status'));

        if ((string) $refund->refund_id === '') {
            $refund->update(['refund_id' => $refund_id]);
        }

        if (in_array($status, SplititConstant::REFUND_STATUSES_DONE, true)) {
            $this->update_refund_status($refund, RefundStatus::COMPLETED);

            return true;
        }

        if (in_array($status, SplititConstant::REFUND_STATUSES_FAILED, true)) {
            $this->update_refund_status($refund, RefundStatus::CANCELLED);
            Log::warning(sprintf('Splitit failed refund %d of order %d. Check it in the Splitit Merchant Hub.', (int) $refund->id, $order->id));

            return true;
        }

        // A refund that Splitit still processes is normal. A later webhook or a retry settles it.
        if ($status === SplititConstant::REFUND_STATUS_PENDING) {
            return false;
        }

        Log::warning(sprintf('Splitit refund %d of order %d has the status "%s", which the add-on does not know as done or failed.', (int) $refund->id, $order->id, $status));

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
     * Get the message for a refund with no clear result.
     *
     * @return string
     */
    protected function unknown_refund_message(): string
    {
        return __('Splitit did not confirm the refund. Check the Splitit Merchant Hub before you try again.', 'kirki-ecommerce-splitit');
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

    /**
     * Get the plan number of the latest attempt that the order stores.
     *
     * @param Order $order
     * @return string
     */
    protected function stored_plan_number(Order $order): string
    {
        return (string) ($this->stored_gateway_data($order)['plan_number'] ?? '');
    }
}
