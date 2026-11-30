<?php

namespace Kirki\Ecommerce\App\Http\Requests\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewBulkAction;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

/**
 * Validates and sanitizes an administrator's bulk action on reviews.
 *
 * @since 1.0.3
 */
class ReviewBulkRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.0.3
     */
    public function rules()
    {
        return [
            'action' => 'required|in:' . ReviewBulkAction::join(),
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|min:1',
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
            'action' => Sanitizer::TEXT,
            'ids' => Sanitizer::ARRAY,
            'ids.*' => Sanitizer::INT,
        ];
    }
}
