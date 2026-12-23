<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds the Zip US gateway requests for an order.
 *
 * The order object carries the shopper, the addresses, the currency and the total. The docs list a
 * line-item array, but do not say that the items must add up to the total, so none is sent. The docs
 * give no length limits, so no value is cut: Zip's own message reaches the shopper if it refuses one.
 */
class ZipUsPayload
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
     * Build the authorize payload.
     *
     * @param string  $merchant_id The merchant id.
     * @param string  $attempt     The attempt reference.
     * @param ZipUrls $urls        The return, cancel and callback addresses.
     * @return array<string, mixed>
     */
    public function build_authorize(string $merchant_id, string $attempt, ZipUrls $urls): array
    {
        $currency = strtoupper((string) $this->order->currency_code);
        $billing = $this->address(['billing', 'shipping']);
        $shipping = $this->address(['shipping', 'billing']);

        $order = array_filter([
            'firstName' => $this->fields->shopper('first_name'),
            'lastName' => $this->fields->shopper('last_name'),
            'email' => $this->fields->shopper('email'),
            'phone' => $this->fields->phone_digits(),
            'currency' => $currency,
            'amount' => ZipMerchantPayload::to_amount((int) $this->order->invoiced_total, $currency),
            'orderNumber' => (string) $this->order->order_number,
            'billingAddress' => $billing,
            'shippingAddress' => $shipping,
        ], fn($value) => $value !== '' && $value !== []);

        return [
            'merchantId' => $merchant_id,
            'merchantReference' => $attempt,
            'order' => $order,
            'capture' => true,
            'redirectConfirmUrl' => $urls->return,
            'redirectCancelUrl' => $urls->cancel,
            'callbackUrl' => $urls->callback,
        ];
    }

    /**
     * Build the refund payload.
     *
     * @param string $merchant_id The merchant id.
     * @param string $reference   The refund reference. Zip needs a new one for each refund.
     * @param int    $minor       The refund amount in minor units.
     * @param string $currency    The currency code.
     * @param string $callback_url The URL that Zip posts a callback to. The answer comes at once (`sync=true`), so the callback is ignored.
     * @return array<string, mixed>
     */
    public static function build_refund(string $merchant_id, string $reference, int $minor, string $currency, string $callback_url): array
    {
        return [
            'merchantId' => $merchant_id,
            'merchantReference' => $reference,
            'currency' => strtoupper($currency),
            'amount' => ZipMerchantPayload::to_amount($minor, $currency),
            'callbackUrl' => $callback_url,
        ];
    }

    /**
     * Build an address with the Zip US field names.
     *
     * @param string[] $kinds The address kinds in order of preference: billing or shipping.
     * @return array<string, string>
     */
    protected function address(array $kinds): array
    {
        $address = $this->fields->address($kinds);

        if (!$address) {
            return [];
        }

        return array_filter([
            'line1' => $address['line1'],
            'line2' => $address['line2'] ?? '',
            'city' => $address['city'] ?? '',
            'state' => $address['state'] ?? '',
            'postalCode' => $address['postal_code'] ?? '',
            'country' => $address['country'],
        ], fn($value) => $value !== '');
    }
}
