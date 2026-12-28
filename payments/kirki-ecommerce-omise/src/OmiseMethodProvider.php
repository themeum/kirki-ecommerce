<?php

namespace Kirki\Ecommerce\Payments;

use Exception;
use Kirki\Ecommerce\App\Constants\Payment\PaymentActionType;
use Kirki\Ecommerce\App\DTO\Payment\PaymentActionDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\Framework\Http\Superglobals;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;
use Kirki\Ecommerce\Framework\Supports\Facades\Option;

use function Kirki\Ecommerce\Framework\throw_anyway;
use function Kirki\Ecommerce\Framework\throw_if;

defined('ABSPATH') || exit;

/**
 * One payment method that the Omise form cannot show, offered as its own option at checkout.
 *
 * It uses the keys and Sandbox Mode of the Omise settings, and the server creates the charge.
 * Confirmation, webhooks, and refunds come from the Omise provider.
 */
class OmiseMethodProvider extends Omise
{
    /** @var string The value in the Omise payment options that turns this method on. */
    protected string $switch = '';

    /** @var string The Omise source type. */
    protected string $source_type = '';

    /** @var string[] */
    protected array $currencies = [];

    /**
     * @param string $switch A key of OmiseConstant::OPTION_METHODS.
     */
    public function __construct(string $switch)
    {
        parent::__construct();

        $this->configure($switch);
    }

    /**
     * Get the providers to register.
     *
     * @param array<string, mixed> $settings The Omise settings.
     * @return array<string, OmiseMethodProvider> Keyed by provider ID.
     */
    public static function registrable(array $settings): array
    {
        $providers = [];

        foreach (static::registrable_switches($settings) as $switch) {
            $providers[OmiseConstant::OPTION_METHODS[$switch]['id']] = new static($switch);
        }

        return $providers;
    }

    /**
     * Get the switches of the methods that need a provider: each method that is turned on, and each
     * method that has taken a payment before. Without its provider, the refund of an old order would
     * not reach Omise.
     *
     * @param array<string, mixed> $settings The Omise settings.
     * @return string[]
     */
    public static function registrable_switches(array $settings): array
    {
        $added = static::added_methods($settings);

        return array_values(array_filter(array_keys(OmiseConstant::OPTION_METHODS), function ($switch) use ($added) {
            return in_array($switch, $added, true) || !empty(Option::get(OmiseConstant::OPTION_METHODS[$switch]['id'], []));
        }));
    }

    /**
     * Determine whether the method is offered. Omise must be enabled, and the method must be on.
     *
     * @return bool
     */
    public function enabled()
    {
        return !empty($this->settings['is_enabled']) && in_array($this->switch, static::added_methods($this->settings), true);
    }

    /**
     * Keep the method out of the payment settings. Its switch in the Omise settings controls it.
     *
     * @return bool
     */
    public function is_listed()
    {
        return false;
    }

    /**
     * Get the currencies of the method.
     *
     * @return string[]
     */
    public function supported_currencies()
    {
        return $this->currencies;
    }

    /**
     * Get the settings that the admin screen edits. This provider has none.
     *
     * @return array<string, mixed>
     */
    public function settings()
    {
        return [];
    }

    /**
     * Mark that the method has taken a payment, which keeps it registered for refunds. All of its
     * settings belong to the Omise settings.
     *
     * @param array<string, mixed> $settings Not used.
     * @return bool
     */
    public function save_settings(array $settings)
    {
        return Option::set($this->id(), ['used' => true]);
    }

    /**
     * Create the charge, then send the shopper to the Omise page or show the QR code.
     *
     * @param Order $order
     * @return PaymentActionDTO
     * @throws Exception If the payment cannot start.
     */
    public function pay(Order $order)
    {
        try {
            $this->assert_can_pay($order);

            $source = $this->source_fields($order);
            $attempt = $this->start_attempt($order, new OmiseTransactionBuilder($order));
            $this->save_settings([]);

            $order = $this->order_service->find_order_or_fail($order->id);
            $response = $this->create_charge_for_order($order, $source);
        } catch (Exception $e) {
            Log::error(sprintf('Omise could not start the payment of order %d: %s', $order->id, $e->getMessage()));

            /* translators: 1: payment method name, 2: error message. */
            throw_anyway(sprintf(__('%1$s Payment Error: %2$s', 'kirki-ecommerce-omise'), $this->title(), $e->getMessage()), Exception::class, OmiseConstant::DEFAULT_EXCEPTION_CODE, $e);
        }

        if ($this->qr_payment === null) {
            return PaymentActionDTO::from_array([
                'type' => PaymentActionType::REDIRECT,
                'value' => $response->get_url(),
            ]);
        }

        return PaymentActionDTO::from_array([
            'type' => PaymentActionType::HTML,
            'value' => sprintf(
                '<script>%s kirkiEcommerceOmiseQr(%s, %s);</script>',
                OmiseQrPopup::script(),
                OmiseQrPopup::encode(OmiseQrPopup::settings($order, $attempt)),
                OmiseQrPopup::encode($this->qr_payment)
            ),
        ]);
    }

    /**
     * Set the identity of the method.
     *
     * @param string $switch A key of OmiseConstant::OPTION_METHODS.
     * @return void
     */
    protected function configure(string $switch): void
    {
        $method = OmiseConstant::OPTION_METHODS[$switch];

        $this->switch = $switch;
        $this->source_type = $method['source'];
        $this->currencies = $method['currencies'];
        $this->id = $method['id'];
        $this->title = $method['title'];
        /* translators: %s: payment method name. */
        $this->description = sprintf(__('%s through Omise.', 'kirki-ecommerce-omise'), $method['title']);
        $this->has_fields = false;
    }

    /**
     * This provider has no admin fields.
     *
     * @return void
     */
    protected function init_admin_fields()
    {
        $this->set_admin_fields([]);
    }

    /**
     * Build the source that is sent with the charge.
     *
     * @param Order $order
     * @return array<string, mixed>
     * @throws Exception If the order lacks something that the method needs.
     */
    protected function source_fields(Order $order): array
    {
        $source = ['type' => $this->source_type];

        if ($this->source_type === OmiseConstant::SOURCE_ATOME) {
            return array_merge($source, $this->atome_fields($order));
        }

        if ($this->source_type === OmiseConstant::SOURCE_WECHAT_PAY) {
            $source['ip'] = (string) ($order->ip_address ?: Superglobals::server('REMOTE_ADDR', ''));
        }

        if (in_array($this->source_type, OmiseConstant::PLATFORM_SOURCES, true)) {
            $platform = $this->platform_type((string) ($order->user_agent ?: Superglobals::server('HTTP_USER_AGENT', '')));

            if ($platform !== '') {
                $source['platform_type'] = $platform;
            }
        }

        return $source;
    }

    /**
     * Get the phone number, items, and address that Atome requires.
     *
     * @param Order $order
     * @return array<string, mixed>
     * @throws Exception If the order has no phone number.
     */
    protected function atome_fields(Order $order): array
    {
        $phone = trim((string) ($order->billing_phone ?: $order->shipping_phone ?: $order->customer_phone));

        throw_if($phone === '', __('Atome needs a phone number. Add one to your address and try again.', 'kirki-ecommerce-omise'));

        $items = [];

        foreach ($order->items as $item) {
            $items[] = [
                'sku' => (string) ($item->sku ?: $item->product_id),
                'name' => (string) $item->product_name,
                'amount' => (int) $item->invoiced_price,
                'quantity' => (int) $item->quantity,
            ];
        }

        return [
            'phone_number' => $phone,
            'items' => $items,
            'shipping' => [
                'street1' => (string) ($order->shipping_address_line1 ?: $order->billing_address_line1),
                'city' => (string) ($order->shipping_city ?: $order->billing_city),
                'state' => (string) ($order->shipping_state ?: $order->billing_state),
                'country' => (string) ($order->shipping_country ?: $order->billing_country),
                'postal_code' => (string) ($order->shipping_postal_code ?: $order->billing_postal_code),
            ],
        ];
    }

    /**
     * Get the platform of the shopper's phone, which an app redirect uses.
     *
     * @param string $user_agent
     * @return string IOS, ANDROID, or an empty string for a computer.
     */
    protected function platform_type(string $user_agent): string
    {
        if (preg_match('/iPhone|iPad|iPod/i', $user_agent)) {
            return 'IOS';
        }

        return stripos($user_agent, 'Android') === false ? '' : 'ANDROID';
    }
}
