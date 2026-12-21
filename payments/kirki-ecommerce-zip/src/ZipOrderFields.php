<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Reads the shopper and address values of an order, for every Zip API.
 *
 * Each value comes from the billing data, then the shipping data, then the customer data. Every
 * Zip API has its own field names and its own limits, so this class returns plain values and the
 * payload class of each API maps and cuts them.
 */
class ZipOrderFields
{
    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order The order to read.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Get the first order attribute that has a value.
     *
     * @param string[] $attributes The order attribute names, in order of preference.
     * @return string
     */
    public function first(array $attributes): string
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
     * Get one shopper value: first name, last name, email or phone.
     *
     * @param string $name One of first_name, last_name, email or phone.
     * @return string
     */
    public function shopper(string $name): string
    {
        return $this->first(['billing_' . $name, 'shipping_' . $name, 'customer_' . $name]);
    }

    /**
     * Get the phone as digits only.
     *
     * @return string
     */
    public function phone_digits(): string
    {
        return (string) preg_replace('/\D+/', '', $this->shopper('phone'));
    }

    /**
     * Get an address from the first kind that has a street and a two-letter country.
     *
     * Zip refuses a country that is not a two-letter code, and every address is optional, so an
     * address without one is left out.
     *
     * @param string[] $kinds The address kinds in order of preference: billing or shipping.
     * @return array<string, string> The keys line1, line2, city, state, postal_code, country. Empty values are left out.
     */
    public function address(array $kinds): array
    {
        foreach ($kinds as $kind) {
            $country = strtoupper($this->first([$kind . '_country']));
            $line1 = $this->first([$kind . '_address_line1']);

            if ($line1 === '' || !preg_match('/^[A-Z]{2}$/', $country)) {
                continue;
            }

            return array_filter([
                'line1' => $line1,
                'line2' => $this->first([$kind . '_address_line2']),
                'city' => $this->first([$kind . '_city']),
                'state' => $this->first([$kind . '_state']),
                'postal_code' => $this->first([$kind . '_postal_code']),
                'country' => $country,
            ], fn($value) => $value !== '');
        }

        return [];
    }

    /**
     * Cut a value to a length limit.
     *
     * @param string $value The value.
     * @param int    $limit The maximum length.
     * @return string
     */
    public static function cut(string $value, int $limit): string
    {
        return mb_substr($value, 0, $limit);
    }
}
