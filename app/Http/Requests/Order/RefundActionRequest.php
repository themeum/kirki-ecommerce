<?php

namespace Kirki\Ecommerce\App\Http\Requests\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\RefundAction;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

/**
 * Validates and sanitizes the payload for running an action on a refund.
 *
 * @since 1.1.1
 */
class RefundActionRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.1.1
     */
    public function rules()
    {
        return [
            'id' => 'required|integer',
            'order_id' => 'required|integer',
            'action' => 'required|in:' . RefundAction::join(','),
        ];
    }

    /**
     * @inheritDoc
     *
     * @since 1.1.1
     */
    public function filters()
    {
        return [
            'id' => Sanitizer::INT,
            'order_id' => Sanitizer::INT,
            'action' => Sanitizer::TEXT,
        ];
    }
}
