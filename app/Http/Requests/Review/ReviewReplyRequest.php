<?php

namespace Kirki\Ecommerce\App\Http\Requests\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

/**
 * Validates and sanitizes the text of a store reply to a review.
 *
 * @since 1.0.3
 */
class ReviewReplyRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.0.3
     */
    public function rules()
    {
        return [
            'content' => 'required|string|min:1|max:1500',
        ];
    }

    /**
     * @inheritDoc
     *
     * @since 1.0.3
     */
    public function filters()
    {
        return [
            'content' => Sanitizer::TEXTAREA,
        ];
    }
}
