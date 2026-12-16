<?php

namespace Kirki\Ecommerce\App\Http\Requests\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

/**
 * Validates and sanitizes the choice a customer makes on the unsubscribe page.
 *
 * @since 1.1.0
 */
class ReviewEmailPreferenceRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.1.0
     */
    public function rules()
    {
        return [
            'user_id' => 'required|integer|min:1',
            'token' => 'required|string',
            'is_subscribed' => 'required|boolean',
        ];
    }

    /**
     * @inheritDoc
     *
     * @since 1.1.0
     */
    public function filters()
    {
        return [
            'user_id' => Sanitizer::INT,
            'token' => Sanitizer::TEXT,
            'is_subscribed' => Sanitizer::BOOL,
        ];
    }
}
