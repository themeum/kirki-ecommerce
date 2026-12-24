<?php

namespace Kirki\Ecommerce\App\Http\Requests\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;
use Kirki\Ecommerce\Framework\Validation\Rule;

use function Kirki\Ecommerce\Framework\app;

/**
 * Validates and sanitizes the payload for creating a refund.
 *
 * A refund is either a custom amount, or a selection of order items and/or the shipping.
 *
 * @since 1.0.0
 */
class RefundCreateRequest extends Request
{
    /**
     * Convert the submitted invoiced amount to minor units of the order currency.
     *
     * Skipped when the amount is empty or not a number.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepare_for_validation()
    {
        $amount = $this->input('invoiced_amount');

        if (!empty($amount) && is_numeric($amount)) {
            $order = app(OrderService::class)->find_order_or_fail($this->get_int('order_id'));

            $this->merge(['invoiced_amount' => Money::to_minor($amount, $order->currency_code)]);
        }
    }

    /**
     * @inheritDoc
     *
     * @since 1.0.0
     */
    public function rules()
    {
        $has_selection = !empty($this->input('items')) || $this->get_bool('include_shipping');

        return [
            'order_id' => 'required|integer',
            'invoiced_amount' => [
                Rule::required_if(fn() => !$has_selection),
                Rule::prohibited_if(fn() => $has_selection),
                'nullable',
                'number',
                'gt:0',
            ],
            'items' => 'nullable|array',
            'items.*.order_item_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'include_shipping' => 'nullable|boolean',
            'should_restock' => [
                Rule::prohibited_if(fn() => !$has_selection && $this->get_bool('should_restock')),
                'nullable',
                'boolean',
            ],
            'reason' => 'nullable|string',
        ];
    }

    /**
     * @inheritDoc
     *
     * @since 1.0.0
     */
    public function filters()
    {
        return [
            'order_id' => Sanitizer::INT,
            'invoiced_amount' => Sanitizer::INT,
            'items.*.order_item_id' => Sanitizer::INT,
            'items.*.quantity' => Sanitizer::INT,
            'include_shipping' => Sanitizer::BOOL,
            'should_restock' => Sanitizer::BOOL,
            'reason' => Sanitizer::TEXT,
        ];
    }
}
