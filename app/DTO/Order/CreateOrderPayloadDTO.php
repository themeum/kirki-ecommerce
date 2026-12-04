<?php

namespace Kirki\Ecommerce\App\DTO\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\DTO\Calculation\OrderCalculationInputDTO;
use Kirki\Ecommerce\Framework\DTO;

/**
 * Input payload for placing an order: items, coupons, addresses and payment details.
 *
 * @since 1.0.0
 */
class CreateOrderPayloadDTO extends DTO
{
    /** @var int|null */
    public $customer_id;

    /** @var array<array{variant_id: int, quantity: int}> */
    public $items = [];

    /** @var string */
    public $currency_code;

    /** @var string */
    public $payment_provider;

    /**
     * Coupon codes to apply.
     *
     * Populated either from the checkout cart's applied coupons (resolve_checkout_cart()) or,
     * for a manual/direct order, directly from the request's `coupon_codes` field.
     *
     * @var string[]
     */
    public $coupon_codes = [];

    /**
     * Codes of automatic coupons that the admin removed from a manual order.
     *
     * @var string[]
     */
    public $excluded_coupon_codes = [];

    /** @var string|null */
    public $shipping_method;

    /** @var int|null */
    public $shipping_id;

    /** @var string|null */
    public $shipping_first_name;

    /** @var string|null */
    public $shipping_last_name;

    /** @var string|null */
    public $shipping_address_line1;

    /** @var string|null */
    public $shipping_address_line2;

    /** @var string|null */
    public $shipping_city;

    /** @var string|null */
    public $shipping_state;

    /** @var string|null */
    public $shipping_postal_code;

    /** @var string|null */
    public $shipping_country;

    /** @var string|null */
    public $shipping_phone;

    /** @var string|null */
    public $shipping_email;

    /** @var string|null */
    public $shipping_company;

    /** @var bool */
    public $is_billing_same_as_shipping = true;

    /** @var int|null */
    public $billing_id;

    /** @var string|null */
    public $billing_first_name;

    /** @var string|null */
    public $billing_last_name;

    /** @var string|null */
    public $billing_address_line1;

    /** @var string|null */
    public $billing_address_line2;

    /** @var string|null */
    public $billing_city;

    /** @var string|null */
    public $billing_state;

    /** @var string|null */
    public $billing_postal_code;

    /** @var string|null */
    public $billing_country;

    /** @var string|null */
    public $billing_phone;

    /** @var string|null */
    public $billing_email;

    /** @var string|null */
    public $billing_company;

    /** @var string|null */
    public $customer_first_name;

    /** @var string|null */
    public $customer_last_name;

    /** @var string|null */
    public $customer_email;

    /** @var string|null */
    public $customer_phone;

    /** @var string|null */
    public $order_notes;

    /** @var string|null */
    public $ip_address;

    /** @var string|null */
    public $user_agent;

    /** @var int|null */
    public $created_by;

    /** @var int|null */
    public $is_manual;

    /** @var string|null */
    public $cart_token;

    /** @var int|null */
    public $user_id;

    /**
     * Get the part of this payload that the calculation context builder reads.
     *
     * @since 1.0.0
     *
     * @return OrderCalculationInputDTO
     */
    public function to_calculation_input()
    {
        return OrderCalculationInputDTO::from_payload($this->to_array());
    }
}
