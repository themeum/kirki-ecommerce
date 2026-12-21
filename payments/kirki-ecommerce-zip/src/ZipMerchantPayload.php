<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds the Zip Merchant API requests for an order.
 *
 * The checkout has one item for the order total. Zip does not compare the items with the total, and
 * the order total already holds shipping, tax and discount. Every optional Zip field that the order
 * has no value for is left out, because Zip accepts a checkout without them.
 */
class ZipMerchantPayload
{
    /** @var Order */
    protected Order $order;

    /** @var ZipOrderFields */
    protected ZipOrderFields $fields;

    /**
     * @param Order $order The order to build the requests for.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
        $this->fields = new ZipOrderFields($order);
    }

    /**
     * Get an amount as the JSON number that Zip reads. Every supported currency has two decimals.
     *
     * @param int    $minor    The amount in minor units.
     * @param string $currency The currency code.
     * @return float
     */
    public static function to_amount(int $minor, string $currency): float
    {
        return (float) (string) Money::from_minor($minor, strtoupper($currency))->getAmount();
    }

    /**
     * Build the checkout payload.
     *
     * @param string $attempt    The attempt reference.
     * @param string $return_url The URL that Zip sends the customer back to.
     * @return array<string, mixed>
     */
    public function build_checkout(string $attempt, string $return_url): array
    {
        $currency = strtoupper((string) $this->order->currency_code);
        $amount = static::to_amount((int) $this->order->invoiced_total, $currency);
        $billing = $this->address(['billing', 'shipping']);
        $shipping = $this->address(['shipping']);

        $shopper = array_filter([
            'first_name' => ZipOrderFields::cut($this->fields->shopper('first_name'), ZipConstant::MAX_NAME_LENGTH),
            'last_name' => ZipOrderFields::cut($this->fields->shopper('last_name'), ZipConstant::MAX_NAME_LENGTH),
            'email' => $this->fields->shopper('email'),
            'phone' => $this->fields->phone_digits(),
        ], fn($value) => $value !== '');

        if ($billing) {
            $shopper['billing_address'] = $billing;
        }

        return [
            'shopper' => $shopper,
            'order' => [
                'reference' => $attempt,
                'amount' => $amount,
                'currency' => $currency,
                'shipping' => $shipping ? ['pickup' => false, 'address' => $shipping] : ['pickup' => true],
                'items' => [
                    [
                        /* translators: %s: order number. */
                        'name' => ZipOrderFields::cut(sprintf(__('Order #%s', 'kirki-ecommerce-zip'), (string) $this->order->order_number), ZipConstant::MAX_ITEM_NAME_LENGTH),
                        'amount' => $amount,
                        'quantity' => 1,
                        'type' => ZipConstant::ITEM_TYPE,
                        'reference' => (string) $this->order->order_number,
                    ],
                ],
            ],
            'config' => [
                'redirect_uri' => $return_url,
                'expires_in' => ZipConstant::CHECKOUT_LIFETIME_HOURS,
            ],
        ];
    }

    /**
     * Build the charge payload for an approved checkout.
     *
     * @param string $checkout_id The Zip checkout id.
     * @param string $attempt     The attempt reference.
     * @param int    $minor       The approved amount in minor units.
     * @param string $currency    The currency code.
     * @return array<string, mixed>
     */
    public static function build_charge(string $checkout_id, string $attempt, int $minor, string $currency): array
    {
        return [
            'authority' => ['type' => 'checkout_id', 'value' => $checkout_id],
            'reference' => $attempt,
            'amount' => static::to_amount($minor, $currency),
            'currency' => strtoupper($currency),
            'capture' => true,
        ];
    }

    /**
     * Build the refund payload.
     *
     * @param string $charge_id The Zip charge id.
     * @param string $reference The refund reference.
     * @param string $reason    The reason of the refund.
     * @param int    $minor     The refund amount in minor units.
     * @param string $currency  The currency code.
     * @return array<string, mixed>
     */
    public static function build_refund(string $charge_id, string $reference, string $reason, int $minor, string $currency): array
    {
        $reason = trim($reason) === '' ? ZipConstant::DEFAULT_REFUND_REASON : trim($reason);

        return [
            'charge_id' => $charge_id,
            'reference' => $reference,
            'reason' => mb_substr($reason, 0, ZipConstant::MAX_REFUND_REASON_LENGTH),
            'amount' => static::to_amount($minor, $currency),
        ];
    }

    /**
     * Build an address with the Zip Merchant API field names and limits.
     *
     * @param string[] $kinds The address kinds in order of preference: billing or shipping.
     * @return array<string, string>
     */
    protected function address(array $kinds): array
    {
        $address = $this->fields->address($kinds);
        $limits = [
            'line1' => ZipConstant::MAX_ADDRESS_LINE_LENGTH,
            'line2' => ZipConstant::MAX_ADDRESS_LINE_LENGTH,
            'city' => ZipConstant::MAX_CITY_LENGTH,
            'state' => ZipConstant::MAX_STATE_LENGTH,
            'postal_code' => ZipConstant::MAX_POSTAL_CODE_LENGTH,
        ];

        foreach ($limits as $name => $limit) {
            if (isset($address[$name])) {
                $address[$name] = ZipOrderFields::cut($address[$name], $limit);
            }
        }

        return $address;
    }
}
