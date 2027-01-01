<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds Amazon Pay checkout payloads and amounts.
 */
class AmazonpayTransactionBuilder
{
    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order The order to build the Amazon Pay payload for.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Format a minor amount as a decimal string with the decimals of its currency.
     *
     * @param int    $amount   The amount in minor units.
     * @param string $currency The currency code.
     * @return string
     */
    public static function format_amount(int $amount, string $currency): string
    {
        return (string) Money::from_minor($amount, strtoupper($currency))->getAmount();
    }

    /**
     * Get the order total as an Amazon Pay price.
     *
     * @return array<string, string>
     */
    public function charge_amount(): array
    {
        $currency = strtoupper((string) $this->order->currency_code);

        return [
            'amount' => static::format_amount((int) $this->order->invoiced_total, $currency),
            'currencyCode' => $currency,
        ];
    }

    /**
     * Build the checkout session payload for the Amazon Pay script.
     *
     * @param string $store_id    The Amazon Pay Store ID.
     * @param string $attempt     The private attempt token of this payment.
     * @param string $result_url  The URL that Amazon Pay returns the customer to.
     * @param string $cancel_url  The URL for a customer who cancels.
     * @param string $store_name  The store name shown to the buyer, or empty for the Seller Central value.
     * @return array<string, mixed>
     */
    public function build_payload(string $store_id, string $attempt, string $result_url, string $cancel_url, string $store_name): array
    {
        $charge_amount = $this->charge_amount();
        $metadata = [
            'merchantReferenceId' => (string) $this->order->uuid,
            'customInformation' => $attempt,
        ];

        if ($store_name !== '') {
            $metadata['merchantStoreName'] = $store_name;
        }

        return [
            'webCheckoutDetails' => [
                'checkoutResultReturnUrl' => $result_url,
                'checkoutCancelUrl' => $cancel_url,
                'checkoutMode' => AmazonpayConstant::CHECKOUT_MODE,
            ],
            'storeId' => $store_id,
            'scopes' => AmazonpayConstant::SCOPES,
            'paymentDetails' => [
                'paymentIntent' => AmazonpayConstant::PAYMENT_INTENT,
                'canHandlePendingAuthorization' => false,
                'chargeAmount' => $charge_amount,
                'presentmentCurrency' => $charge_amount['currencyCode'],
            ],
            'merchantMetadata' => $metadata,
        ];
    }

    /**
     * Encode a payload as the exact JSON string that the page passes to the script.
     *
     * Slashes and Unicode stay unescaped, so the string has no backslash and Amazon Pay checks the
     * signature over the same bytes.
     *
     * @param array<string, mixed> $payload The payload.
     * @return string
     */
    public static function to_json(array $payload): string
    {
        return (string) wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Clean a store name for the payload: no quote, backslash, control character or line
     * separator (U+2028, U+2029, which JSON escapes with a backslash), at most 50 characters.
     *
     * @param string $name The store name.
     * @return string
     */
    public static function clean_store_name(string $name): string
    {
        $name = (string) preg_replace('/["\\\\\p{Cc}\x{2028}\x{2029}]/u', '', html_entity_decode($name, ENT_QUOTES, 'UTF-8'));

        return trim(mb_substr(trim($name), 0, AmazonpayConstant::MAX_STORE_NAME_LENGTH));
    }
}
