<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds Braintree amounts and customer data from an order.
 *
 * Each value comes from the billing address, then the shipping address, then the customer, and
 * is cut to the Braintree limit of its field. Empty values are left out.
 */
class BraintreeTransactionBuilder
{
    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Format a minor amount as a decimal string with the decimals of its currency: "10.50" for
     * USD, "1000" for JPY.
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
     * Get the order total as a Braintree amount.
     *
     * @return string
     */
    public function amount(): string
    {
        return static::format_amount((int) $this->order->invoiced_total, $this->currency());
    }

    /**
     * Get the order currency code.
     *
     * @return string
     */
    public function currency(): string
    {
        return strtoupper((string) $this->order->currency_code);
    }

    /**
     * Get the two-letter country code of the customer: the billing country, else the shipping country.
     *
     * @return string
     */
    public function country_code(): string
    {
        $country = strtoupper($this->first_value(['billing_country', 'shipping_country']));

        return preg_match('/^[A-Z]{2}$/', $country) ? $country : '';
    }

    /**
     * Build the customer details of a transaction (TransactionCustomerDetailsInput).
     *
     * @return array<string, string>
     */
    public function customer_details(): array
    {
        return $this->without_empty_values([
            'email' => $this->cut($this->email()),
            'phoneNumber' => $this->cut($this->phone()),
            'firstName' => $this->cut($this->first_name()),
            'lastName' => $this->cut($this->last_name()),
        ]);
    }

    /**
     * Build the billing address of a card transaction (AddressInput).
     *
     * @return array<string, string>
     */
    public function billing_address(): array
    {
        $prefix = $this->address_prefix();
        $postal_code = (string) $this->order->{$prefix . '_postal_code'};

        return $this->without_empty_values([
            'firstName' => $this->cut($this->first_name()),
            'lastName' => $this->cut($this->last_name()),
            'streetAddress' => $this->cut((string) $this->order->{$prefix . '_address_line1'}),
            'extendedAddress' => $this->cut((string) $this->order->{$prefix . '_address_line2'}),
            'locality' => $this->cut((string) $this->order->{$prefix . '_city'}),
            'region' => $this->cut((string) $this->order->{$prefix . '_state'}),
            'postalCode' => mb_strlen($postal_code) <= BraintreeConstant::POSTAL_CODE_MAX_LENGTH ? $postal_code : '',
            'countryCode' => $this->country_code(),
        ]);
    }

    /**
     * Build the customer data for 3D Secure (the verifyCard options). Names must be ASCII and at
     * most 50 characters, and the phone holds digits only.
     *
     * @return array<string, mixed>
     */
    public function three_d_secure_data(): array
    {
        $address = $this->billing_address();
        $phone = $this->phone_digits();

        return $this->without_empty_values([
            'email' => $this->cut($this->email()),
            'mobilePhoneNumber' => $phone,
            'billingAddress' => $this->without_empty_values([
                'givenName' => $this->ascii_name($this->first_name()),
                'surname' => $this->ascii_name($this->last_name()),
                'phoneNumber' => $phone,
                'streetAddress' => $address['streetAddress'] ?? '',
                'extendedAddress' => $address['extendedAddress'] ?? '',
                'locality' => $address['locality'] ?? '',
                'region' => $this->region_code(),
                'postalCode' => $address['postalCode'] ?? '',
                'countryCodeAlpha2' => $address['countryCode'] ?? '',
            ]),
        ]);
    }

    /**
     * Build the PayPal shipping address override, so the buyer sees the address of the order.
     *
     * @return array<string, string>|null Null when the order has no shipping address.
     */
    public function paypal_shipping_address(): ?array
    {
        $country = strtoupper((string) $this->order->shipping_country);

        if ((string) $this->order->shipping_address_line1 === '' || !preg_match('/^[A-Z]{2}$/', $country)) {
            return null;
        }

        return $this->without_empty_values([
            'recipientName' => $this->cut(trim($this->order->shipping_first_name . ' ' . $this->order->shipping_last_name)),
            'line1' => $this->cut((string) $this->order->shipping_address_line1),
            'line2' => $this->cut((string) $this->order->shipping_address_line2),
            'city' => $this->cut((string) $this->order->shipping_city),
            'state' => $this->cut((string) $this->order->shipping_state),
            'postalCode' => $this->cut((string) $this->order->shipping_postal_code),
            'countryCode' => $country,
        ]);
    }

    /**
     * Build the customer data of a local payment (the startPayment options).
     *
     * @return array<string, mixed>
     */
    public function local_payment_data(): array
    {
        $address = $this->billing_address();

        return $this->without_empty_values([
            'givenName' => $this->cut($this->first_name()),
            'surname' => $this->cut($this->last_name()),
            'email' => $this->cut($this->email()),
            'phone' => $this->phone_digits(),
            'address' => $this->without_empty_values([
                'streetAddress' => $address['streetAddress'] ?? '',
                'extendedAddress' => $address['extendedAddress'] ?? '',
                'locality' => $address['locality'] ?? '',
                'region' => $address['region'] ?? '',
                'postalCode' => $address['postalCode'] ?? '',
                'countryCode' => $address['countryCode'] ?? '',
            ]),
        ]);
    }

    /**
     * Build the prefilled account holder and billing address of an ACH bank account.
     *
     * @return array<string, mixed>
     */
    public function bank_account_data(): array
    {
        $address = $this->billing_address();

        return $this->without_empty_values([
            'firstName' => $this->cut($this->first_name()),
            'lastName' => $this->cut($this->last_name()),
            'billingAddress' => $this->without_empty_values([
                'streetAddress' => $address['streetAddress'] ?? '',
                'extendedAddress' => $address['extendedAddress'] ?? '',
                'locality' => $address['locality'] ?? '',
                'region' => $address['region'] ?? '',
                'postalCode' => $address['postalCode'] ?? '',
            ]),
        ]);
    }

    /**
     * Build the risk data of a transaction (RiskDataInput).
     *
     * @param string $device_data The device data from the data collector.
     * @param string $customer_ip The IP address of the customer.
     * @param string $browser     The user agent of the customer.
     * @return array<string, string>
     */
    public static function risk_data(string $device_data, string $customer_ip, string $browser): array
    {
        $risk_data = [
            'deviceData' => $device_data,
            'customerIp' => filter_var($customer_ip, FILTER_VALIDATE_IP) ? $customer_ip : '',
            'customerBrowser' => mb_substr($browser, 0, BraintreeConstant::FIELD_MAX_LENGTH),
        ];

        return array_filter($risk_data, fn($value) => $value !== '');
    }

    /**
     * Get the email of the customer.
     *
     * @return string
     */
    protected function email(): string
    {
        return $this->first_value(['billing_email', 'shipping_email', 'customer_email']);
    }

    /**
     * Get the phone of the customer.
     *
     * @return string
     */
    protected function phone(): string
    {
        return $this->first_value(['billing_phone', 'shipping_phone', 'customer_phone']);
    }

    /**
     * Get the phone of the customer as digits only, at most 25.
     *
     * @return string
     */
    protected function phone_digits(): string
    {
        return substr((string) preg_replace('/\D/', '', $this->phone()), 0, BraintreeConstant::PHONE_MAX_DIGITS);
    }

    /**
     * Get the first name of the customer.
     *
     * @return string
     */
    protected function first_name(): string
    {
        return $this->first_value([$this->address_prefix() . '_first_name', 'customer_first_name', 'billing_first_name', 'shipping_first_name']);
    }

    /**
     * Get the last name of the customer.
     *
     * @return string
     */
    protected function last_name(): string
    {
        return $this->first_value([$this->address_prefix() . '_last_name', 'customer_last_name', 'billing_last_name', 'shipping_last_name']);
    }

    /**
     * Get the address that the payment uses: the billing address when the order has one, else the
     * shipping address. One whole address is used, so its parts always belong together.
     *
     * @return string "billing" or "shipping".
     */
    protected function address_prefix(): string
    {
        return (string) $this->order->billing_address_line1 !== '' || (string) $this->order->billing_country !== '' ? 'billing' : 'shipping';
    }

    /**
     * Get the region for 3D Secure, which takes only a subdivision code such as "CA".
     *
     * @return string
     */
    protected function region_code(): string
    {
        $region = strtoupper((string) $this->order->{$this->address_prefix() . '_state'});

        return preg_match('/^[A-Z0-9]{1,3}$/', $region) ? $region : '';
    }

    /**
     * Make a name ASCII and at most 50 characters, for 3D Secure.
     *
     * @param string $name
     * @return string
     */
    protected function ascii_name(string $name): string
    {
        $ascii = (string) preg_replace('/[^\x20-\x7E]/', '', remove_accents($name));

        return trim(substr($ascii, 0, BraintreeConstant::THREE_D_SECURE_NAME_MAX_LENGTH));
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
     * Cut a value to the Braintree field limit.
     *
     * @param string $value
     * @return string
     */
    protected function cut(string $value): string
    {
        return mb_substr(trim($value), 0, BraintreeConstant::FIELD_MAX_LENGTH);
    }

    /**
     * Remove empty strings and empty arrays, so Braintree gets only the values that the order has.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    protected function without_empty_values(array $values): array
    {
        return array_filter($values, fn($value) => $value !== '' && $value !== []);
    }
}
