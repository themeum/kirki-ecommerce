<?php

namespace Kirki\Ecommerce\App\Http\Requests\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

/**
 * Validates and sanitizes an administrator's status change of one review.
 *
 * @since 1.0.3
 */
class ReviewStatusRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.0.3
     */
    public function rules()
    {
        return [
            'status' => 'required|in:' . ReviewStatus::join(),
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
            'status' => Sanitizer::TEXT,
        ];
    }
}
