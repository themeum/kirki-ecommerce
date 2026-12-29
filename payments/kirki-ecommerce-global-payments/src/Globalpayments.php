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
use Kirki\Ecommerce\App\Supports\CountryData;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\Framework\Http\RedirectResponse;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;
use Kirki\Ecommerce\Framework\Supports\Facades\Cache;
use Kirki\Ecommerce\Framework\Supports\Facades\Date;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;
use Kirki\Ecommerce\Framework\Http\Superglobals;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Framework\Validation\Validator;
use Throwable;

use function Kirki\Ecommerce\Framework\redirect;
use function Kirki\Ecommerce\Framework\throw_anyway;

defined('ABSPATH') || exit;

/**
 * Global Payments through the hosted payment page, or through card fields in checkout with
 * 3-D Secure where the hosted page is not available.
 *
 * Every message is a hint. An order becomes paid only after a transaction query.
 */
class Globalpayments extends PaymentProvider
{
    /** @var GlobalpaymentsClient|null */
    protected $client = null;

    public function __construct()
    {
        $this->id = 'global-payments';
        $this->settings_key = 'global-payments';
        $this->title = __('Global Payments', 'kirki-ecommerce-global-payments');
        $this->description = __('Global Payments Payment Gateway', 'kirki-ecommerce-global-payments');
        $this->icon = $this->icon_url('global-payments');
        $this->is_offline = false;
        $this->is_available = true;
        $this->has_fields = true;

        parent::__construct();
    }

    /**
     * Start a payment on the hosted page, or return the card dialog.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            if (!$this->enabled()) {
                throw_anyway(__('Global Payments is not enabled.', 'kirki-ecommerce-global-payments'));
            }

            $client = $this->get_client();
            $attempt = $order->id . '-' . bin2hex(random_bytes(GlobalpaymentsConstant::ATTEMPT_RANDOM_BYTES));

            $action = $this->uses_card_fields()
                ? $this->card_dialog($order, $client, $attempt)
                : $this->hosted_page($order, $client, $attempt);
        } catch (Exception $e) {
            Log::error(sprintf('Global Payments could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            return PaymentActionDTO::from_array(['type' => PaymentActionType::REDIRECT, 'value' => Url::get_checkout_failed_url($order->uuid)]);
        }

        $this->schedule_payment_check($order->id, $attempt, 0);

        return PaymentActionDTO::from_array($action);
    }

    /**
     * Run one scheduled payment check. It can settle an order, but never fails one, because the
     * customer can still pay on the hosted page.
     *
     * @param int    $order_id
     * @param string $attempt
     * @param int    $check    The number of this check, from zero.
     * @return void
     */
    public function run_payment_check(int $order_id, string $attempt, int $check): void
    {
        if (!$this->check_payment($order_id, $attempt)) {
            return;
        }

        $next_check = $check + 1;

        if ($next_check >= count(GlobalpaymentsConstant::PAYMENT_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Global Payments payment of order %d did not complete. The scheduled checks have ended.', $order_id));

            return;
        }

        $this->schedule_payment_check($order_id, $attempt, $next_check);
    }

    /**
     * @inheritDoc
     */
    public function supported_currencies()
    {
        return GlobalpaymentsConstant::SUPPORTED_CURRENCIES;
    }

    /**
     * @inheritDoc
     */
    public function has_webhook()
    {
        return false;
    }

    /**
     * Handle a POST to the webhook URL: a result of the hosted page, a status message, a step of
     * the card dialog, or a 3-D Secure notification from the bank.
     *
     * @return bool False gives a client error, so Global Payments can send the message again.
     * @throws Exception If the credentials are missing.
     */
    public function webhook()
    {
        $action = (string) Superglobals::query(GlobalpaymentsConstant::ACTION_ARGUMENT, '');

        switch ($action) {
            case GlobalpaymentsConstant::ACTION_RETURN:
                $message = $this->read_message();
                $this->send_redirect_page($this->handle_result($message['values'], $message['is_signed']));

                return true;

            case GlobalpaymentsConstant::ACTION_STATUS:
                return $this->handle_status($this->read_message()['values']);

            case GlobalpaymentsConstant::ACTION_METHOD:
                $this->send_frame_page(GlobalpaymentsConstant::ACTION_METHOD);

                return true;

            case GlobalpaymentsConstant::ACTION_CHALLENGE:
                $this->send_frame_page(GlobalpaymentsConstant::ACTION_CHALLENGE);

                return true;

            case GlobalpaymentsConstant::ACTION_ENROLL:
            case GlobalpaymentsConstant::ACTION_AUTHENTICATE:
            case GlobalpaymentsConstant::ACTION_CHARGE:
                $this->send_reply('application/json', (string) wp_json_encode($this->handle_step($action, Superglobals::post())));

                return true;

            default:
                return true;
        }
    }

    /**
     * Handle a GET to the webhook URL: a cancel, or a result that arrives as a redirect.
     *
     * @param Request $request
     * @return RedirectResponse|null
     */
    public function handle_return(Request $request): ?RedirectResponse
    {
        $action = (string) $request->text(GlobalpaymentsConstant::ACTION_ARGUMENT);

        if ($action === GlobalpaymentsConstant::ACTION_CANCEL) {
            $order = $this->find_order_for_attempt((string) $request->text('attempt'));

            return redirect($order ? Url::get_checkout_failed_url($order->uuid) : home_url(), 303);
        }

        if ($action !== GlobalpaymentsConstant::ACTION_RETURN) {
            return null;
        }

        return redirect($this->handle_result(Superglobals::query()), 303);
    }

    /**
     * Process the result of the hosted page, and get the URL to send the customer to.
     *
     * @param array<string, mixed> $message   The result values.
     * @param bool                 $is_signed True when the values carry a valid signature.
     * @return string
     */
    public function handle_result(array $message, bool $is_signed = false): string
    {
        try {
            $order = $this->find_order_for_message($message);

            if (!$order) {
                return home_url();
            }

            $transaction_id = $this->field($message, 'id');
            $outcome = GlobalpaymentsConstant::OUTCOME_NOT_CONFIRMED;

            if ($is_signed && in_array($this->field($message, 'status'), GlobalpaymentsConstant::DECLINED_STATUSES, true)) {
                $outcome = $this->resolve_failure($order, $transaction_id);
            } elseif (preg_match(GlobalpaymentsConstant::TRANSACTION_ID_PATTERN, $transaction_id)) {
                $outcome = $is_signed && $this->is_paid_transaction($message)
                    ? $this->settle_transaction($order, $transaction_id, $message)
                    : $this->confirm($order, $transaction_id);
            }

            if (in_array($outcome, [GlobalpaymentsConstant::OUTCOME_DECLINED, GlobalpaymentsConstant::OUTCOME_NOT_CONFIRMED], true)) {
                $outcome = $this->resolve_failure($order);
            }

            return $this->url_for_outcome($order, $outcome);
        } catch (Throwable $e) {
            Log::critical(sprintf('Global Payments return failed: %s', $e->getMessage()));

            return home_url();
        }
    }

    /**
     * Process a status message. It can settle an order, but never fails one.
     *
     * @param array<string, mixed> $message
     * @return bool False when a retry can help.
     */
    public function handle_status(array $message): bool
    {
        $order = $this->find_order_for_message($message);
        $transaction_id = $this->field($message, 'id');

        if (!$order || !preg_match(GlobalpaymentsConstant::TRANSACTION_ID_PATTERN, $transaction_id)) {
            Log::warning('Global Payments status message has no matching order.');

            return false;
        }

        $outcome = $this->confirm($order, $transaction_id);

        return !in_array($outcome, [GlobalpaymentsConstant::OUTCOME_UNKNOWN, GlobalpaymentsConstant::OUTCOME_NOT_CONFIRMED], true);
    }

    /**
     * Run one step of the card dialog.
     *
     * @param string               $action One of the step actions.
     * @param array<string, mixed> $data   The raw posted values.
     * @return array<string, mixed> The reply: a next step, a redirect, or an error message.
     */
    public function handle_step(string $action, array $data): array
    {
        $order = $this->find_order_for_token($this->field($data, GlobalpaymentsConstant::FIELD_TOKEN));

        if (!$order) {
            Log::warning('Global Payments card request has no valid payment token.');

            return ['step' => 'done', 'redirect' => home_url()];
        }

        try {
            if ($this->is_settled($order)) {
                return $this->done(Url::get_checkout_success_url($order->uuid));
            }

            if ($action === GlobalpaymentsConstant::ACTION_ENROLL) {
                return $this->enroll($order, $data);
            }

            if ($action === GlobalpaymentsConstant::ACTION_AUTHENTICATE) {
                return $this->authenticate($order, $data);
            }

            return $this->charge($order);
        } catch (Throwable $e) {
            Log::error(sprintf('Global Payments card step "%s" of order %d failed: %s', $action, $order->id, $e->getMessage()));

            return [
                'step' => 'error',
                'message' => __('The card could not be processed. Check the details and try again.', 'kirki-ecommerce-global-payments'),
            ];
        }
    }

    /**
     * Send a refund. An accepted refund stays pending until a scheduled check completes it.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return bool
     * @throws Exception If the refund is not accepted. Only an exception stops the local refund.
     */
    public function refund(Order $order, Refund $refund)
    {
        $transaction_id = (string) $order->payment_transaction_id;

        if ($transaction_id === '') {
            throw_anyway(__('This order has no Global Payments payment to refund.', 'kirki-ecommerce-global-payments'));
        }

        $unknown = __('Global Payments did not confirm the refund. Check the Global Payments dashboard before you try again. Global Payments refuses a repeat of the same amount as a duplicate.', 'kirki-ecommerce-global-payments');

        try {
            $response = $this->get_client()->refund(
                $transaction_id,
                ['amount' => (string) (int) $refund->invoiced_amount],
                $this->refund_key($order, $refund)
            );
        } catch (GlobalpaymentsUnknownResultException $e) {
            throw_anyway($unknown, Exception::class, GlobalpaymentsConstant::DEFAULT_EXCEPTION_CODE, $e);
        } catch (Exception $e) {
            /* translators: %s: error message. */
            throw_anyway(sprintf(__('Global Payments Refund Error: %s', 'kirki-ecommerce-global-payments'), $e->getMessage()), Exception::class, GlobalpaymentsConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        $refund_id = (string) ($response['id'] ?? '');

        if ($refund_id === '' || !in_array($response['status'] ?? '', GlobalpaymentsConstant::REFUND_ACCEPTED_STATUSES, true)) {
            throw_anyway($unknown);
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

        if ($next_check >= count(GlobalpaymentsConstant::REFUND_CHECK_DELAYS_SECONDS)) {
            Log::warning(sprintf('Global Payments refund %d of order %d has no final state. Check it in the Global Payments dashboard.', $refund_id, $order_id));

            return;
        }

        $this->schedule_refund_check($order_id, $refund_id, $next_check);
    }

    /**
     * @return void
     */
    protected function init_admin_fields()
    {
        $countries = [];

        foreach (array_intersect_key(CountryData::index(), array_flip(GlobalpaymentsConstant::SUPPORTED_COUNTRIES)) as $code => $country) {
            $countries[] = ['label' => $country['name'], 'value' => $code];
        }

        $this->set_admin_fields([
            [
                'name' => 'app_id',
                'label' => __('App ID', 'kirki-ecommerce-global-payments'),
                'placeholder' => __('Enter your Global Payments App ID', 'kirki-ecommerce-global-payments'),
                'type' => 'text',
                'required' => true,
            ],
            [
                'name' => 'app_key',
                'label' => __('App Key', 'kirki-ecommerce-global-payments'),
                'placeholder' => __('Enter your Global Payments App Key', 'kirki-ecommerce-global-payments'),
                'type' => 'password',
                'required' => true,
                'description' => __('Global Payments developer portal, then your app. Use a sandbox app with Sandbox Mode on, and a production app with it off.', 'kirki-ecommerce-global-payments'),
            ],
            [
                'name' => 'country',
                'label' => __('Account Country', 'kirki-ecommerce-global-payments'),
                'placeholder' => __('Select the country of your merchant account', 'kirki-ecommerce-global-payments'),
                'type' => 'select',
                'options' => $countries,
                'description' => __('Asia Pacific countries use card fields in checkout, because the hosted payment page is not available there. Other countries use the hosted payment page.', 'kirki-ecommerce-global-payments'),
            ],
            [
                'name' => 'sandbox',
                'label' => __('Sandbox Mode', 'kirki-ecommerce-global-payments'),
                'type' => 'checkbox',
            ],
        ]);
    }

    /**
     * @param array $settings
     * @return bool
     */
    protected function validate_settings(array $settings)
    {
        parent::validate_settings($settings);

        Validator::make($settings, [
            'app_id' => 'sometimes|string',
            'app_key' => 'sometimes|string',
            'country' => 'sometimes|nullable|string|in:' . implode(',', GlobalpaymentsConstant::SUPPORTED_COUNTRIES),
            'sandbox' => 'sometimes|boolean',
        ])->validate();

        return true;
    }

    /**
     * The App Key keeps every character, because a text sanitizer changes some credentials.
     *
     * @param array $settings
     * @return array
     */
    protected function sanitize_settings(array $settings)
    {
        $parent_settings = parent::sanitize_settings($settings);

        $data = Sanitizer::make($settings, [
            'app_id' => Sanitizer::TEXT,
            'app_key' => Sanitizer::TRIM,
            'country' => Sanitizer::TEXT,
            'sandbox' => Sanitizer::BOOL,
        ])->get_sanitized_data();

        return array_merge($parent_settings, $data);
    }

    /**
     * @return GlobalpaymentsClient
     * @throws Exception If a credential is missing.
     */
    protected function get_client(): GlobalpaymentsClient
    {
        if ($this->client) {
            return $this->client;
        }

        $app_id = (string) ($this->settings['app_id'] ?? '');
        $app_key = (string) ($this->settings['app_key'] ?? '');

        if ($app_id === '' || $app_key === '') {
            throw_anyway(__('Global Payments credentials are missing.', 'kirki-ecommerce-global-payments'));
        }

        return $this->client = new GlobalpaymentsClient($app_id, $app_key, (bool) ($this->settings['sandbox'] ?? true));
    }

    /**
     * Get the saved account country, or an empty value when it is not supported.
     *
     * @return string
     */
    protected function account_country(): string
    {
        $country = strtoupper((string) ($this->settings['country'] ?? ''));

        return in_array($country, GlobalpaymentsConstant::SUPPORTED_COUNTRIES, true) ? $country : '';
    }

    /**
     * The hosted payment page is not available in Asia Pacific, so an account there uses card fields.
     *
     * @return bool
     */
    protected function uses_card_fields(): bool
    {
        return in_array($this->account_country(), GlobalpaymentsConstant::ASIA_PACIFIC_COUNTRIES, true);
    }

    /**
     * Get a webhook URL that names its action.
     *
     * @param string               $action
     * @param array<string, string> $extra
     * @return string
     */
    protected function action_url(string $action, array $extra = []): string
    {
        return add_query_arg([GlobalpaymentsConstant::ACTION_ARGUMENT => $action] + $extra, $this->webhook_url());
    }

    /**
     * Get an action URL that the customer's browser calls. It stays on the store origin:
     * webhook_url() can name a development tunnel, which the browser blocks.
     *
     * @param string $action
     * @return string
     */
    protected function browser_url(string $action): string
    {
        return add_query_arg([GlobalpaymentsConstant::ACTION_ARGUMENT => $action], Route::url('payment/webhook/' . $this->id()));
    }

    /**
     * Create the hosted page link and store the attempt.
     *
     * @param Order                $order
     * @param GlobalpaymentsClient $client
     * @param string               $attempt
     * @return array<string, string> The redirect action.
     * @throws Exception If Global Payments gives no payment page.
     */
    protected function hosted_page(Order $order, GlobalpaymentsClient $client, string $attempt): array
    {
        $builder = new GlobalpaymentsTransactionBuilder($order);
        $response = $client->create_link($builder->link_payload(
            $attempt,
            $client->payment_account_name(),
            $this->account_country(),
            [
                'return_url' => $this->action_url(GlobalpaymentsConstant::ACTION_RETURN),
                'status_url' => $this->action_url(GlobalpaymentsConstant::ACTION_STATUS),
                'cancel_url' => $this->action_url(GlobalpaymentsConstant::ACTION_CANCEL, ['attempt' => $attempt]),
            ]
        ));
        $page_url = (string) ($response['url'] ?? '');

        if (stripos($page_url, 'https://') !== 0) {
            throw_anyway(__('Global Payments did not return a payment page.', 'kirki-ecommerce-global-payments'));
        }

        OrderManager::set_payment_metadata($order->id, wp_json_encode([
            'attempt' => $attempt,
            'amount' => $builder->amount(),
            'currency' => $builder->currency(),
            'link_id' => (string) ($response['id'] ?? ''),
        ]));

        return ['type' => PaymentActionType::REDIRECT, 'value' => $page_url];
    }

    /**
     * Store the attempt and build the card dialog.
     *
     * @param Order                $order
     * @param GlobalpaymentsClient $client
     * @param string               $attempt
     * @return array<string, string> The HTML action.
     * @throws Exception If Global Payments gives no token.
     */
    protected function card_dialog(Order $order, GlobalpaymentsClient $client, string $attempt): array
    {
        $builder = new GlobalpaymentsTransactionBuilder($order);
        $secret = bin2hex(random_bytes(GlobalpaymentsConstant::TOKEN_RANDOM_BYTES));
        $access_token = $client->browser_token();

        OrderManager::set_payment_metadata($order->id, wp_json_encode([
            'attempt' => $attempt,
            'secret' => $secret,
            'amount' => $builder->amount(),
            'currency' => $builder->currency(),
        ]));

        $dialog = new GlobalpaymentsCheckout($order);
        $config = $dialog->config(
            $access_token,
            $attempt . '.' . $secret,
            (bool) ($this->settings['sandbox'] ?? true),
            [
                'enroll' => $this->browser_url(GlobalpaymentsConstant::ACTION_ENROLL),
                'authenticate' => $this->browser_url(GlobalpaymentsConstant::ACTION_AUTHENTICATE),
                'charge' => $this->browser_url(GlobalpaymentsConstant::ACTION_CHARGE),
            ]
        );

        return ['type' => PaymentActionType::HTML, 'value' => $dialog->markup($config, $this->asset_url('checkout.js'), $this->asset_url('checkout.css'))];
    }

    /**
     * @param string $file
     * @return string
     */
    protected function asset_url(string $file): string
    {
        $path = dirname(__DIR__) . '/assets/' . $file;

        return add_query_arg('ver', (string) filemtime($path), plugins_url('assets/' . $file, __DIR__));
    }

    /**
     * Check 3-D Secure enrollment of a tokenized card.
     *
     * @param Order                $order
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     * @throws Exception If the card cannot be checked. The customer can try again.
     */
    protected function enroll(Order $order, array $data): array
    {
        $payment_id = $this->field($data, GlobalpaymentsConstant::FIELD_PAYMENT_ID);

        if (!preg_match(GlobalpaymentsConstant::PAYMENT_ID_PATTERN, $payment_id) || !empty($this->stored_gateway_data($order)['sale_sent'])) {
            throw_anyway(__('The card token is not valid.', 'kirki-ecommerce-global-payments'));
        }

        $builder = new GlobalpaymentsTransactionBuilder($order);
        $response = $this->get_client()->check_enrollment([
            'account_name' => GlobalpaymentsConstant::DEFAULT_ACCOUNT_NAME,
            'reference' => (string) $this->stored_gateway_data($order)['attempt'],
            'channel' => GlobalpaymentsConstant::CHANNEL,
            'amount' => $builder->amount(),
            'currency' => $builder->currency(),
            'country' => $builder->country($this->account_country()),
            'payment_method' => ['id' => $payment_id],
            'notifications' => [
                'challenge_return_url' => $this->browser_url(GlobalpaymentsConstant::ACTION_CHALLENGE),
                'three_ds_method_return_url' => $this->browser_url(GlobalpaymentsConstant::ACTION_METHOD),
            ],
        ]);

        $enrolled = (string) ($response['three_ds']['enrolled_status'] ?? $response['status'] ?? '');
        $authentication_id = (string) ($response['id'] ?? '');

        if ($enrolled !== GlobalpaymentsConstant::NOT_ENROLLED && ($enrolled !== GlobalpaymentsConstant::ENROLLED || $authentication_id === '')) {
            /* translators: %s: enrollment status */
            throw_anyway(sprintf(__('3-D Secure enrollment is "%s".', 'kirki-ecommerce-global-payments'), $enrolled));
        }

        $this->store_gateway_data($order->id, [
            'payment_id' => $payment_id,
            'authentication_id' => $authentication_id,
            'enrolled' => $enrolled === GlobalpaymentsConstant::ENROLLED,
        ]);

        if ($enrolled === GlobalpaymentsConstant::NOT_ENROLLED) {
            return ['step' => 'charge'];
        }

        return [
            'step' => 'authenticate',
            'methodUrl' => (string) ($response['three_ds']['method_url'] ?? ''),
            'methodData' => (string) ($response['three_ds']['method_data']['encoded_method_data'] ?? ''),
        ];
    }

    /**
     * Start 3-D Secure authentication with the browser data.
     *
     * @param Order                $order
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     * @throws Exception If Global Payments gives no result. The customer can try again.
     */
    protected function authenticate(Order $order, array $data): array
    {
        $stored = $this->stored_gateway_data($order);

        if (empty($stored['enrolled']) || empty($stored['authentication_id'])) {
            throw_anyway(__('There is no enrollment to authenticate.', 'kirki-ecommerce-global-payments'));
        }

        $builder = new GlobalpaymentsTransactionBuilder($order);
        $response = $this->get_client()->initiate_authentication((string) $stored['authentication_id'], [
            'three_ds' => ['source' => 'BROWSER', 'preference' => 'NO_PREFERENCE'],
            'message_category' => 'PAYMENT',
            'account_name' => GlobalpaymentsConstant::DEFAULT_ACCOUNT_NAME,
            'channel' => GlobalpaymentsConstant::CHANNEL,
            'amount' => $builder->amount(),
            'currency' => $builder->currency(),
            'country' => $builder->country($this->account_country()),
            'method_url_completion_status' => in_array($this->field($data, 'method_status'), ['YES', 'NO'], true) ? $this->field($data, 'method_status') : 'UNAVAILABLE',
            'payment_method' => ['id' => (string) $stored['payment_id']],
            'order' => [
                'time_created_reference' => Date::now('UTC')->format('Y-m-d\TH:i:s.000\Z'),
                'amount' => $builder->amount(),
                'currency' => $builder->currency(),
                'reference' => (string) $stored['attempt'],
            ],
            'payer' => [
                'email' => $builder->email(),
                'billing_address' => array_merge($builder->billing_address('line'), ['country' => $builder->numeric_country()]),
            ],
            'browser_data' => $this->browser_data($data),
            'merchant_contact_url' => home_url(),
        ]);

        $status = (string) ($response['status'] ?? '');

        if ($status === GlobalpaymentsConstant::CHALLENGE_REQUIRED) {
            $url = (string) ($response['three_ds']['acs_challenge_request_url'] ?? '');

            if (stripos($url, 'https://') !== 0) {
                throw_anyway(__('There is no challenge page.', 'kirki-ecommerce-global-payments'));
            }

            return [
                'step' => 'challenge',
                'url' => $url,
                'creq' => (string) ($response['three_ds']['challenge_value'] ?? ''),
            ];
        }

        if (in_array($status, GlobalpaymentsConstant::AUTHENTICATED_STATUSES, true)) {
            return ['step' => 'charge'];
        }

        return $this->done($this->url_for_outcome($order, $this->fail_order($order)));
    }

    /**
     * Get the browser data that 3-D Secure requires.
     *
     * @param array<string, mixed> $data The posted values.
     * @return array<string, string>
     */
    protected function browser_data(array $data): array
    {
        $depths = [1 => 'ONE_BIT', 4 => 'FOUR_BITS', 8 => 'EIGHT_BITS', 15 => 'FIFTEEN_BITS', 16 => 'SIXTEEN_BITS', 24 => 'TWENTY_FOUR_BITS', 32 => 'THIRTY_TWO_BITS', 48 => 'FORTY_EIGHT_BITS'];

        return [
            'accept_header' => (string) Superglobals::server('HTTP_ACCEPT', '*/*'),
            'color_depth' => $depths[(int) $this->field($data, 'color_depth')] ?? 'TWENTY_FOUR_BITS',
            'ip' => (string) Superglobals::server('REMOTE_ADDR', ''),
            'java_enabled' => 'false',
            'javascript_enabled' => 'true',
            'language' => $this->field($data, 'language'),
            'screen_height' => (string) (int) $this->field($data, 'screen_height'),
            'screen_width' => (string) (int) $this->field($data, 'screen_width'),
            'challenge_window_size' => 'FULL_SCREEN',
            'timezone' => (string) (int) $this->field($data, 'timezone'),
            'user_agent' => mb_substr((string) Superglobals::server('HTTP_USER_AGENT', ''), 0, GlobalpaymentsConstant::MAX_USER_AGENT_LENGTH),
        ];
    }

    /**
     * Charge the card once, under a lock for the order.
     *
     * @param Order $order
     * @return array<string, mixed>
     */
    protected function charge(Order $order): array
    {
        $reply = Cache::lock('globalpayments_charge_' . $order->id, GlobalpaymentsConstant::CHARGE_LOCK_SECONDS)->get(function () use ($order) {
            return $this->charge_locked($this->order_service->find_order_or_fail($order->id));
        });

        return is_array($reply) ? $reply : [
            'step' => 'error',
            'message' => __('The payment is already in progress. Please wait.', 'kirki-ecommerce-global-payments'),
        ];
    }

    /**
     * @param Order $order
     * @return array<string, mixed>
     * @throws Exception If the authentication cannot be read. No charge happens.
     */
    protected function charge_locked(Order $order): array
    {
        $stored = $this->stored_gateway_data($order);

        if ($this->is_settled($order)) {
            return $this->done(Url::get_checkout_success_url($order->uuid));
        }

        if (!empty($stored['sale_sent'])) {
            return $this->done($this->url_for_outcome($order, $this->find_payment($order)));
        }

        if (empty($stored['payment_id'])) {
            throw_anyway(__('There is no card to charge.', 'kirki-ecommerce-global-payments'));
        }

        $payment_method = [
            'name' => (new GlobalpaymentsTransactionBuilder($order))->full_name(),
            'entry_mode' => GlobalpaymentsConstant::ENTRY_MODE,
            'id' => (string) $stored['payment_id'],
        ];

        if (!empty($stored['enrolled'])) {
            $result = $this->get_client()->authentication_result((string) $stored['authentication_id']);

            if (!in_array($result['status'] ?? '', GlobalpaymentsConstant::AUTHENTICATED_STATUSES, true)) {
                return $this->done($this->url_for_outcome($order, $this->fail_order($order)));
            }

            $payment_method['authentication'] = ['id' => (string) $stored['authentication_id']];
        }

        return $this->done($this->url_for_outcome($order, $this->sale($order, $payment_method)));
    }

    /**
     * Send the sale, and confirm it.
     *
     * @param Order                $order
     * @param array<string, mixed> $payment_method
     * @return string One of the GlobalpaymentsConstant::OUTCOME_* values.
     */
    protected function sale(Order $order, array $payment_method): string
    {
        $builder = new GlobalpaymentsTransactionBuilder($order);
        $attempt = (string) $this->stored_gateway_data($order)['attempt'];

        $this->store_gateway_data($order->id, ['sale_sent' => true]);

        try {
            $response = $this->get_client()->sale([
                'account_name' => GlobalpaymentsConstant::DEFAULT_ACCOUNT_NAME,
                'channel' => GlobalpaymentsConstant::CHANNEL,
                'capture_mode' => GlobalpaymentsConstant::CAPTURE_AUTO,
                'type' => GlobalpaymentsConstant::TRANSACTION_SALE,
                'amount' => $builder->amount(),
                'currency' => $builder->currency(),
                'reference' => $attempt,
                'country' => $builder->country($this->account_country()),
                'payment_method' => $payment_method,
                'notifications' => ['status_url' => $this->action_url(GlobalpaymentsConstant::ACTION_STATUS)],
            ], 'kirki-global-payments-' . $attempt);
        } catch (GlobalpaymentsRejectedException $e) {
            Log::warning(sprintf('Global Payments declined the card of order %d: %s', $order->id, $e->getMessage()));

            return $this->fail_order($order);
        } catch (Exception $e) {
            Log::warning(sprintf('Global Payments sale of order %d has no result: %s', $order->id, $e->getMessage()));

            return $this->find_payment($order);
        }

        $transaction_id = (string) ($response['id'] ?? '');

        return $this->is_complete_transaction($response)
            ? $this->settle_transaction($order, $transaction_id, $response)
            : $this->confirm($order, $transaction_id);
    }

    /**
     * Find the payment of a sale that gave no result.
     *
     * @param Order $order
     * @return string One of the GlobalpaymentsConstant::OUTCOME_* values.
     */
    protected function find_payment(Order $order): string
    {
        try {
            $transactions = $this->get_client()->search_transactions((string) ($this->stored_gateway_data($order)['attempt'] ?? ''));

            foreach ($transactions as $transaction) {
                if (in_array($transaction['status'] ?? '', GlobalpaymentsConstant::PAID_STATUSES, true)) {
                    return $this->confirm($order, (string) ($transaction['id'] ?? ''));
                }
            }
        } catch (Exception $e) {
            Log::warning(sprintf('Global Payments search for order %d has no result: %s', $order->id, $e->getMessage()));
        }

        Log::critical(sprintf('Global Payments payment of order %d has no confirmed result. Check it in the Global Payments dashboard.', $order->id));

        return GlobalpaymentsConstant::OUTCOME_UNKNOWN;
    }

    /**
     * Resolve a failed result of the hosted page. The message can be forged, and the customer can
     * try again on the page, so the order fails only when Global Payments reports a declined
     * transaction and no paid or open one.
     *
     * @param Order  $order
     * @param string $declined_id The transaction that a signed result reports as declined. A query
     *                            can show it as open for some seconds, so it is not counted.
     * @return string One of the GlobalpaymentsConstant::OUTCOME_* values.
     */
    protected function resolve_failure(Order $order, string $declined_id = ''): string
    {
        if ($this->is_settled($order)) {
            return GlobalpaymentsConstant::OUTCOME_ALREADY_PAID;
        }

        try {
            $transactions = $this->get_client()->search_transactions((string) ($this->stored_gateway_data($order)['attempt'] ?? ''));
        } catch (Exception $e) {
            Log::warning(sprintf('Global Payments search for order %d has no result: %s', $order->id, $e->getMessage()));

            return GlobalpaymentsConstant::OUTCOME_UNKNOWN;
        }

        $statuses = [];

        if ($declined_id !== '') {
            $statuses = [GlobalpaymentsConstant::DECLINED_STATUSES[0]];
            $transactions = array_filter($transactions, function ($transaction) use ($declined_id) {
                return ($transaction['id'] ?? '') !== $declined_id;
            });
        }

        $statuses = array_merge($statuses, array_column($transactions, 'status'));

        foreach ($transactions as $transaction) {
            if (in_array($transaction['status'] ?? '', GlobalpaymentsConstant::PAID_STATUSES, true)) {
                return $this->confirm($order, (string) ($transaction['id'] ?? ''));
            }
        }

        if (array_intersect($statuses, GlobalpaymentsConstant::PENDING_STATUSES)) {
            return GlobalpaymentsConstant::OUTCOME_PENDING;
        }

        return array_intersect($statuses, GlobalpaymentsConstant::DECLINED_STATUSES)
            ? $this->fail_order($order)
            : GlobalpaymentsConstant::OUTCOME_NOT_CONFIRMED;
    }

    /**
     * Read one transaction, and settle it when it is paid.
     *
     * @param Order  $order
     * @param string $transaction_id
     * @return string One of the GlobalpaymentsConstant::OUTCOME_* values.
     */
    protected function confirm(Order $order, string $transaction_id): string
    {
        try {
            $transaction = $this->get_client()->get_transaction($transaction_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Global Payments query for order %d has no result: %s', $order->id, $e->getMessage()));

            return GlobalpaymentsConstant::OUTCOME_UNKNOWN;
        }

        return $this->settle_transaction($order, $transaction_id, $transaction);
    }

    /**
     * @param array<string, mixed> $transaction
     * @return bool True when the values are enough to settle without a query.
     */
    protected function is_complete_transaction(array $transaction): bool
    {
        return isset($transaction['status'], $transaction['reference'], $transaction['amount'], $transaction['currency']);
    }

    /**
     * @param array<string, mixed> $transaction
     * @return bool
     */
    protected function is_paid_transaction(array $transaction): bool
    {
        return $this->is_complete_transaction($transaction)
            && in_array($transaction['status'], GlobalpaymentsConstant::PAID_STATUSES, true);
    }

    /**
     * Settle a transaction that Global Payments returned, when it is paid. A new sale is not at
     * once visible to a query, so the answer to the sale is settled directly.
     *
     * @param Order                $order
     * @param string               $transaction_id
     * @param array<string, mixed> $transaction
     * @return string One of the GlobalpaymentsConstant::OUTCOME_* values.
     */
    protected function settle_transaction(Order $order, string $transaction_id, array $transaction): string
    {
        $attempt = (string) ($this->stored_gateway_data($order)['attempt'] ?? '');

        if ($attempt === '' || !hash_equals($attempt, (string) ($transaction['reference'] ?? ''))) {
            Log::warning(sprintf('Global Payments query for order %d reports another payment.', $order->id));

            return GlobalpaymentsConstant::OUTCOME_NOT_CONFIRMED;
        }

        $status = (string) ($transaction['status'] ?? '');

        if (in_array($status, GlobalpaymentsConstant::PENDING_STATUSES, true)) {
            return GlobalpaymentsConstant::OUTCOME_PENDING;
        }

        if (in_array($status, GlobalpaymentsConstant::DECLINED_STATUSES, true)) {
            return GlobalpaymentsConstant::OUTCOME_DECLINED;
        }

        if (!in_array($status, GlobalpaymentsConstant::PAID_STATUSES, true)) {
            Log::warning(sprintf('Global Payments transaction of order %d has status "%s".', $order->id, $status));

            return GlobalpaymentsConstant::OUTCOME_NOT_CONFIRMED;
        }

        try {
            return $this->apply_settlement($order->id, $transaction_id, $transaction);
        } catch (Throwable $e) {
            Log::critical(sprintf('Global Payments payment %s completed, but order %d did not update: %s', $transaction_id, $order->id, $e->getMessage()));

            return GlobalpaymentsConstant::OUTCOME_UNKNOWN;
        }
    }

    /**
     * Apply a paid transaction under a row lock. Every gateway call is made before this method.
     *
     * @param int                  $order_id
     * @param string               $transaction_id
     * @param array<string, mixed> $transaction
     * @return string One of the GlobalpaymentsConstant::OUTCOME_* values.
     * @throws Throwable If the order update fails. The change is rolled back.
     */
    protected function apply_settlement(int $order_id, string $transaction_id, array $transaction): string
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $outcome = $this->apply_settlement_to_locked_order($this->order_service->find_order_or_fail($order_id), $transaction_id, $transaction);

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();

            throw $e;
        }

        return $outcome;
    }

    /**
     * @param Order                $order
     * @param string               $transaction_id
     * @param array<string, mixed> $transaction
     * @return string One of the GlobalpaymentsConstant::OUTCOME_* values.
     */
    protected function apply_settlement_to_locked_order(Order $order, string $transaction_id, array $transaction): string
    {
        if ($this->is_settled($order)) {
            if (($this->stored_gateway_data($order)['transaction_id'] ?? '') !== $transaction_id) {
                Log::critical(sprintf('Global Payments payment %s also completed for the settled order %d. Check for a double payment.', $transaction_id, $order->id));
            }

            return GlobalpaymentsConstant::OUTCOME_ALREADY_PAID;
        }

        if (in_array($order->order_status, [OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED], true)) {
            Log::critical(sprintf('Global Payments payment %s completed, but order %d is cancelled. Refund it in the Global Payments dashboard.', $transaction_id, $order->id));

            return GlobalpaymentsConstant::OUTCOME_CANCELLED;
        }

        $this->store_gateway_data($order->id, ['transaction_id' => $transaction_id, 'transaction_status' => (string) $transaction['status']]);

        $amount = (string) ($transaction['amount'] ?? '');
        $currency = strtoupper((string) ($transaction['currency'] ?? ''));

        if ($amount !== (string) (int) $order->invoiced_total || $currency !== strtoupper((string) $order->currency_code)) {
            if (!in_array($order->order_status, [OrderStatus::ON_HOLD_UNPAID, OrderStatus::FAILED_ON_HOLD], true)) {
                OrderManager::mark_as_on_hold($order->id);
            }

            Log::critical(sprintf(
                'Global Payments payment %s does not match order %d: expected %d %s, received %s %s (minor units).',
                $transaction_id,
                $order->id,
                (int) $order->invoiced_total,
                strtoupper((string) $order->currency_code),
                $amount,
                $currency
            ));

            return GlobalpaymentsConstant::OUTCOME_HELD;
        }

        OrderManager::set_transaction_id($order->id, $transaction_id);
        OrderManager::mark_payment_as_paid($order->id);

        return GlobalpaymentsConstant::OUTCOME_PAID;
    }

    /**
     * Mark the payment as failed under the lock, unless another request settled it first.
     *
     * @param Order $order
     * @return string One of the GlobalpaymentsConstant::OUTCOME_* values.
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
            Log::critical(sprintf('Global Payments could not mark order %d as failed: %s', $order->id, $e->getMessage()));

            return GlobalpaymentsConstant::OUTCOME_UNKNOWN;
        }

        return $is_settled ? GlobalpaymentsConstant::OUTCOME_ALREADY_PAID : GlobalpaymentsConstant::OUTCOME_FAILED;
    }

    /**
     * @param Order  $order
     * @param string $outcome
     * @return string The success page when the money moved or can still move, else the failed page.
     */
    protected function url_for_outcome(Order $order, string $outcome): string
    {
        return in_array($outcome, GlobalpaymentsConstant::SUCCESS_PAGE_OUTCOMES, true)
            ? Url::get_checkout_success_url($order->uuid)
            : Url::get_checkout_failed_url($order->uuid);
    }

    /**
     * @param string $url
     * @return array<string, string>
     */
    protected function done(string $url): array
    {
        return ['step' => 'done', 'redirect' => $url];
    }

    /**
     * Read the JSON result of a hosted page or status message, and check its signature. Only a
     * signed paid hosted result can settle an order without a transaction query.
     *
     * @return array{values: array<string, mixed>, is_signed: bool}
     */
    protected function read_message(): array
    {
        $body = $this->raw_body();
        $signature = (string) Superglobals::server('HTTP_X_GP_SIGNATURE', '');
        $message = json_decode($body, true);

        if (!is_array($message)) {
            $post = Superglobals::post();
            $body = is_string($post['gateway_response'] ?? null) ? $post['gateway_response'] : '';
            $signature = $signature !== '' ? $signature : $this->field($post, 'X-GP-Signature');
            $message = json_decode($body, true);
        }

        $is_signed = GlobalpaymentsSignature::is_valid($body, $signature, (string) ($this->settings['app_key'] ?? ''));

        if (!$is_signed) {
            Log::warning('Global Payments message has no valid signature.');
        }

        return ['values' => is_array($message) ? $message : [], 'is_signed' => $is_signed];
    }

    /**
     * @return string
     */
    protected function raw_body(): string
    {
        return (string) file_get_contents('php://input');
    }

    /**
     * The hosted page shows this reply inside its own page, so it moves the top window to the store.
     *
     * @param string $url
     * @return void
     */
    protected function send_redirect_page(string $url): void
    {
        $this->send_reply('text/html', sprintf(
            '<!DOCTYPE html><meta charset="utf-8"><script>window.top.location.replace(%1$s);</script><p><a href="%2$s" target="_top">%3$s</a></p>',
            wp_json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
            esc_url($url),
            esc_html__('Continue to the store', 'kirki-ecommerce-global-payments')
        ));
    }

    /**
     * Tell the card dialog that the bank has posted to the store inside a frame.
     *
     * @param string $type
     * @return void
     */
    protected function send_frame_page(string $type): void
    {
        $this->send_reply('text/html', sprintf(
            '<!DOCTYPE html><meta charset="utf-8"><script>window.parent.postMessage(%s, window.location.origin);</script>',
            wp_json_encode(['source' => GlobalpaymentsConstant::MESSAGE_SOURCE, 'type' => $type], JSON_HEX_TAG | JSON_HEX_AMP)
        ));
    }

    /**
     * Send a reply that the framework cannot send from webhook(), and end the request.
     *
     * @param string $content_type
     * @param string $body         Escaped by the caller.
     * @return void
     */
    protected function send_reply(string $content_type, string $body): void
    {
        status_header(200);
        nocache_headers();
        header('Content-Type: ' . $content_type . '; charset=utf-8');

        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The callers escape the body.

        exit;
    }

    /**
     * @param array<string, mixed> $data
     * @param string               $name
     * @return string
     */
    protected function field(array $data, string $name): string
    {
        $value = $data[$name] ?? '';

        return is_scalar($value) ? (string) Sanitizer::apply_rule((string) $value, Sanitizer::TEXT) : '';
    }

    /**
     * Find the order of an attempt, which must equal the value that the order stores.
     *
     * @param string $attempt
     * @return Order|null
     */
    protected function find_order_for_attempt(string $attempt): ?Order
    {
        if (!preg_match(GlobalpaymentsConstant::ATTEMPT_PATTERN, $attempt, $matches)) {
            return null;
        }

        try {
            $order = $this->order_service->find_order_or_fail((int) $matches[1]);
        } catch (Exception $e) {
            return null;
        }

        return hash_equals((string) ($this->stored_gateway_data($order)['attempt'] ?? ''), $attempt) ? $order : null;
    }

    /**
     * @param array<string, mixed> $message
     * @return Order|null
     */
    protected function find_order_for_message(array $message): ?Order
    {
        $attempt = $this->field($message, 'reference');

        if ($attempt === '' && is_array($message['link_data'] ?? null)) {
            $attempt = $this->field($message['link_data'], 'reference');
        }

        return $this->find_order_for_attempt($attempt);
    }

    /**
     * Find the order of a card dialog token: the attempt, a dot, and the private secret.
     *
     * @param string $token
     * @return Order|null
     */
    protected function find_order_for_token(string $token): ?Order
    {
        [$attempt, $secret] = array_pad(explode('.', $token, 2), 2, '');
        $order = $this->find_order_for_attempt($attempt);
        $stored = $order ? (string) ($this->stored_gateway_data($order)['secret'] ?? '') : '';

        return $stored !== '' && hash_equals($stored, $secret) ? $order : null;
    }

    /**
     * @param Order $order
     * @return bool True when the order has a confirmed payment, including a refund of it.
     */
    protected function is_settled(Order $order): bool
    {
        return in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::REFUNDING, PaymentStatus::REFUNDED], true);
    }

    /**
     * Merge fields into the stored gateway data, because set_payment_metadata replaces the key.
     *
     * @param int                  $order_id
     * @param array<string, mixed> $fields
     * @return void
     */
    protected function store_gateway_data(int $order_id, array $fields): void
    {
        $order = $this->order_service->find_order_or_fail($order_id);

        OrderManager::set_payment_metadata($order_id, wp_json_encode(array_merge($this->stored_gateway_data($order), $fields)));
    }

    /**
     * @param Order $order
     * @return array<string, mixed>
     */
    protected function stored_gateway_data(Order $order): array
    {
        $metadata = is_array($order->payment_metadata) ? $order->payment_metadata : [];

        return is_array($metadata['gateway'] ?? null) ? $metadata['gateway'] : [];
    }

    /**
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
            $status = (string) ($this->get_client()->get_transaction((string) $refund->refund_id)['status'] ?? '');

            if (in_array($status, GlobalpaymentsConstant::PAID_STATUSES, true)) {
                $this->update_refund_status($refund, RefundStatus::COMPLETED);

                return false;
            }

            if (in_array($status, GlobalpaymentsConstant::DECLINED_STATUSES, true)) {
                $this->update_refund_status($refund, RefundStatus::CANCELLED);
                Log::warning(sprintf('Global Payments did not complete refund %d of order %d. Check it in the Global Payments dashboard.', $refund_id, $order_id));

                return false;
            }
        } catch (Exception $e) {
            Log::warning(sprintf('Global Payments refund check for refund %d has no result: %s', $refund_id, $e->getMessage()));
        }

        return true;
    }

    /**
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
     * Get the idempotency key of a refund. A repeat after an unknown result has the same key, so
     * Global Payments does not refund twice.
     *
     * @param Order  $order
     * @param Refund $refund
     * @return string
     */
    protected function refund_key(Order $order, Refund $refund): string
    {
        $earlier_refunds = 0;

        foreach ($order->refunds()->get() as $earlier) {
            if ((int) $earlier->id !== (int) $refund->id) {
                $earlier_refunds++;
            }
        }

        return sprintf('kirki-gp-refund-%d-%d-%d', $order->id, $earlier_refunds, (int) $refund->invoiced_amount);
    }

    /**
     * @param int    $order_id
     * @param string $attempt
     * @return bool True when a later check can still help.
     */
    protected function check_payment(int $order_id, string $attempt): bool
    {
        try {
            $order = $this->order_service->find_order_or_fail($order_id);
        } catch (Exception $e) {
            Log::warning(sprintf('Global Payments scheduled check found no order %d.', $order_id));

            return false;
        }

        if (($this->stored_gateway_data($order)['attempt'] ?? '') !== $attempt || $this->is_settled($order)) {
            return false;
        }

        try {
            foreach ($this->get_client()->search_transactions($attempt) as $transaction) {
                if (in_array($transaction['status'] ?? '', GlobalpaymentsConstant::PAID_STATUSES, true)) {
                    return $this->confirm($order, (string) ($transaction['id'] ?? '')) === GlobalpaymentsConstant::OUTCOME_UNKNOWN;
                }
            }
        } catch (Exception $e) {
            Log::warning(sprintf('Global Payments scheduled check of order %d has no result: %s', $order_id, $e->getMessage()));
        }

        return true;
    }

    /**
     * @param int    $order_id
     * @param string $attempt
     * @param int    $check
     * @return void
     */
    protected function schedule_payment_check(int $order_id, string $attempt, int $check): void
    {
        try {
            $this->dispatch_payment_check($order_id, $attempt, $check, GlobalpaymentsConstant::PAYMENT_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Global Payments could not schedule a check for order %d: %s', $order_id, $e->getMessage()));
        }
    }

    /**
     * @param int    $order_id
     * @param string $attempt
     * @param int    $check
     * @param int    $delay    Seconds to wait.
     * @return void
     */
    protected function dispatch_payment_check(int $order_id, string $attempt, int $check, int $delay): void
    {
        GlobalpaymentsPaymentCheckJob::dispatch($order_id, $attempt, $check)->delay($delay);
    }

    /**
     * @param int $order_id
     * @param int $refund_id
     * @param int $check
     * @return void
     */
    /**
     * A queue error must not stop the refund, so it only writes a log entry.
     *
     * @param int $order_id
     * @param int $refund_id
     * @param int $check
     * @return void
     */
    protected function schedule_refund_check(int $order_id, int $refund_id, int $check): void
    {
        try {
            $this->dispatch_refund_check($order_id, $refund_id, $check, GlobalpaymentsConstant::REFUND_CHECK_DELAYS_SECONDS[$check]);
        } catch (Throwable $e) {
            Log::error(sprintf('Global Payments could not schedule a check for refund %d: %s', $refund_id, $e->getMessage()));
        }
    }

    /**
     * @param int $order_id
     * @param int $refund_id
     * @param int $check
     * @param int $delay     Seconds to wait.
     * @return void
     */
    protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void
    {
        GlobalpaymentsRefundCheckJob::dispatch($order_id, $refund_id, $check)->delay($delay);
    }
}
