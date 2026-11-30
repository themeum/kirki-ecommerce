<?php

namespace Kirki\Ecommerce\App\Http\Requests\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

/**
 * Validates and sanitizes the filters, search, sort and page of the admin review list.
 *
 * @since 1.0.3
 */
class AdminReviewListRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.0.3
     */
    public function rules()
    {
        return [
            'status' => 'nullable|in:' . ReviewStatus::join(),
            'rating' => 'nullable|integer|min:1|max:5',
            'product_id' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:191',
            'sort_by' => 'nullable|string',
            'sort_order' => 'nullable|string',
            'page' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:100',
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
            'rating' => Sanitizer::INT,
            'product_id' => Sanitizer::INT,
            'search' => Sanitizer::TEXT,
            'sort_by' => Sanitizer::TEXT,
            'sort_order' => Sanitizer::TEXT,
            'page' => Sanitizer::INT,
            'limit' => Sanitizer::INT,
        ];
    }
}
