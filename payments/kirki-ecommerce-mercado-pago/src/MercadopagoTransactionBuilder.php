<?php

namespace Kirki\Ecommerce\Payments;

use Exception;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;

use function Kirki\Ecommerce\Framework\throw_anyway;

defined('ABSPATH') || exit;

/**
 * Builds the Checkout Pro preference for an order.
 *
 * The preference has one item for the order total. The API has no total field, its shipping cost
 * field is not available for Checkout Pro, and the docs do not allow a negative discount line.
 */
class MercadopagoTransactionBuilder
{
    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order The order to build the preference for.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Get an amount at the scale that Mercado Pago accepts for its currency.
     *
     * CLP and COP take whole units only. A COP amount with cents is refused, because a rounded
     * amount would charge the customer another total.
     *
     * @param int    $minor    The amount in minor units.
     * @param string $currency The currency code.
     * @return string The decimal amount, for example "150.00" or "15000".
     * @throws Exception If the currency takes whole units and the amount has a fraction.
     */
    public static function format_amount(int $minor, string $currency): string
    {
        $currency = strtoupper($currency);
        $amount = Money::from_minor($minor, $currency)->getAmount();

        if (!in_array($currency, MercadopagoConstant::ZERO_DECIMAL_CURRENCIES, true)) {
            return (string) $amount;
        }

        if ($amount->hasNonZeroFractionalPart()) {
            /* translators: %s: currency code. */
            throw_anyway(sprintf(__('Mercado Pago accepts whole amounts only for %s. Remove the cents from the order total.', 'kirki-ecommerce-mercado-pago'), $currency));
        }

        return $amount->getIntegralPart();
    }

    /**
     * Get a decimal amount as a JSON number.
     *
     * @param string $amount The decimal amount.
     * @return int|float
     */
    public static function to_number(string $amount)
    {
        return strpos($amount, '.') === false ? (int) $amount : (float) $amount;
    }

    /**
     * Build the preference payload.
     *
     * @param string                $reference The attempt reference.
     * @param array<string, string> $urls      The success, pending, failure and notification URLs.
     * @param int                   $now       The current Unix time.
     * @return array<string, mixed>
     * @throws Exception If the amount cannot be sent (see format_amount()).
     */
    public function build_preference(string $reference, array $urls, int $now): array
    {
        $currency = strtoupper((string) $this->order->currency_code);

        $payload = [
            'items' => [
                [
                    'id' => (string) $this->order->order_number,
                    /* translators: %s: order number. */
                    'title' => $this->cut(sprintf(__('Order #%s', 'kirki-ecommerce-mercado-pago'), (string) $this->order->order_number), MercadopagoConstant::MAX_TEXT_LENGTH),
                    'description' => $this->cut($this->product_names(), MercadopagoConstant::MAX_TEXT_LENGTH),
                    'quantity' => 1,
                    'currency_id' => $currency,
                    'unit_price' => static::to_number(static::format_amount((int) $this->order->invoiced_total, $currency)),
                ],
            ],
            'payer' => $this->payer(),
            'external_reference' => $reference,
            'back_urls' => [
                'success' => $urls['success'],
                'pending' => $urls['pending'],
                'failure' => $urls['failure'],
            ],
            'notification_url' => $urls['notification'],
            'expires' => true,
            'expiration_date_from' => gmdate(MercadopagoConstant::DATE_FORMAT, $now),
            'expiration_date_to' => gmdate(MercadopagoConstant::DATE_FORMAT, $now + MercadopagoConstant::PREFERENCE_LIFETIME_SECONDS),
            'date_of_expiration' => gmdate(MercadopagoConstant::DATE_FORMAT, $now + MercadopagoConstant::OFFLINE_PAYMENT_LIFETIME_SECONDS),
        ];

        // Mercado Pago drops an HTTP back URL, and then refuses auto_return with no success URL.
        if (stripos($urls['success'], 'https://') === 0) {
            $payload['auto_return'] = MercadopagoConstant::AUTO_RETURN_APPROVED;
        }

        return $payload;
    }

    /**
     * Build the payer, from the billing address, then the shipping address, then the customer.
     *
     * @return array<string, mixed>
     */
    protected function payer(): array
    {
        $payer = [
            'name' => $this->cut($this->first_value(['billing_first_name', 'shipping_first_name', 'customer_first_name']), MercadopagoConstant::MAX_NAME_LENGTH),
            'surname' => $this->cut($this->first_value(['billing_last_name', 'shipping_last_name', 'customer_last_name']), MercadopagoConstant::MAX_NAME_LENGTH),
            'email' => $this->cut($this->first_value(['billing_email', 'shipping_email', 'customer_email']), MercadopagoConstant::MAX_EMAIL_LENGTH),
        ];

        $phone = $this->cut((string) preg_replace('/\D+/', '', $this->first_value(['billing_phone', 'shipping_phone', 'customer_phone'])), MercadopagoConstant::MAX_PHONE_LENGTH);

        if ($phone !== '') {
            $payer['phone'] = ['number' => $phone];
        }

        $street = $this->cut($this->first_value(['billing_address_line1', 'shipping_address_line1']), MercadopagoConstant::MAX_TEXT_LENGTH);
        $zip = $this->cut($this->first_value(['billing_postal_code', 'shipping_postal_code']), MercadopagoConstant::MAX_ZIP_LENGTH);

        if ($street !== '' || $zip !== '') {
            $payer['address'] = ['street_name' => $street, 'zip_code' => $zip];
        }

        return array_filter($payer, fn($value) => $value !== '');
    }

    /**
     * Get the comma-separated names of the order items.
     *
     * @return string
     */
    protected function product_names(): string
    {
        $names = [];

        foreach ($this->order->items ?? [] as $item) {
            $names[] = (string) $item->product_name;
        }

        return implode(', ', $names);
    }

    /**
     * Get the first order attribute that has a value.
     *
     * @param string[] $attributes The order attribute names, in order of preference.
     * @return string
     */
    protected function first_value(array $attributes): string
    {
        foreach ($attributes as $attribute) {
            $value = trim((string) $this->order->{$attribute});

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * Cut a value to a length limit.
     *
     * @param string $value The value.
     * @param int    $limit The maximum length.
     * @return string
     */
    protected function cut(string $value, int $limit): string
    {
        return mb_substr($value, 0, $limit);
    }
}
