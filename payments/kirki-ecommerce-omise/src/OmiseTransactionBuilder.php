<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds Omise charge fields from an order.
 */
class OmiseTransactionBuilder
{
    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order The order to build the charge for.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Get the order total in the smallest unit of its currency, which is what Omise expects.
     *
     * @return int
     */
    public function charge_amount(): int
    {
        return (int) $this->order->invoiced_total;
    }

    /**
     * Get the order currency in upper case.
     *
     * @return string
     */
    public function charge_currency(): string
    {
        return strtoupper((string) $this->order->currency_code);
    }

    /**
     * Build the fields of the charge request.
     *
     * @param string|array<string, mixed> $payment     The card token or the source ID from Omise.js, or a new source.
     * @param string                      $attempt     The private attempt token of this payment.
     * @param string                      $return_uri  The URL that Omise returns the customer to after 3-D Secure.
     * @param string|null                 $webhook_url The HTTPS webhook URL for this charge, or null for none.
     * @return array<string, mixed>
     */
    public function build_charge($payment, string $attempt, string $return_uri, ?string $webhook_url): array
    {
        $payment_field = is_array($payment) || strpos($payment, OmiseConstant::SOURCE_PREFIX) === 0 ? 'source' : 'card';

        $fields = [
            'amount' => $this->charge_amount(),
            'currency' => strtolower($this->charge_currency()),
            $payment_field => $payment,
            'capture' => 'true',
            'return_uri' => $return_uri,
            'ref_id' => static::ref_id($this->order, $attempt),
            'description' => substr(sprintf('Order #%s', (string) $this->order->order_number), 0, OmiseConstant::DESCRIPTION_LIMIT),
            'metadata' => [
                'order_id' => (string) $this->order->id,
                'attempt' => $attempt,
            ],
        ];

        if ($webhook_url !== null) {
            $fields['webhook_endpoints'] = [$webhook_url];
        }

        return $fields;
    }

    /**
     * Get the unique reference of one payment attempt. Omise accepts a ref_id once per account.
     *
     * @param Order  $order
     * @param string $attempt The private attempt token of this payment.
     * @return string
     */
    public static function ref_id(Order $order, string $attempt): string
    {
        return 'kirki-omise-' . $order->uuid . '-' . substr($attempt, 0, OmiseConstant::REF_ID_ATTEMPT_LENGTH);
    }
}
