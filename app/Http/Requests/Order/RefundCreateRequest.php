<?php

namespace Kirki\Ecommerce\App\Http\Requests\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\RefundReasonType;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;
use Kirki\Ecommerce\Framework\Validation\Rule;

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
     * @inheritDoc
     *
     * @since 1.0.0
     */
    public function rules()
    {
        $has_selection = !empty($this->input('items')) || $this->get_bool('include_shipping');

        return [
            'order_id' => 'required|integer',
            'base_amount' => [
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
            'reason_type' => 'nullable|in:' . RefundReasonType::join(','),
            'reason' => [
                Rule::required_if(fn() => $this->input('reason_type') === RefundReasonType::OTHER),
                'nullable',
                'string',
            ],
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
            'base_amount' => Sanitizer::FLOAT,
            'items.*.order_item_id' => Sanitizer::INT,
            'items.*.quantity' => Sanitizer::INT,
            'include_shipping' => Sanitizer::BOOL,
            'should_restock' => Sanitizer::BOOL,
            'reason_type' => Sanitizer::TEXT,
            'reason' => Sanitizer::TEXT,
        ];
    }
}
