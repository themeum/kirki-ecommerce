<?php

namespace Kirki\Ecommerce\App\Http\Requests\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

/**
 * Validates and sanitizes the filters, sort and page of the public review list.
 *
 * @since 1.1.0
 */
class ReviewListRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.1.0
     */
    public function rules()
    {
        return [
            'rating' => 'nullable|integer|min:1|max:5',
            'max_rating' => 'nullable|integer|min:1|max:5',
            'verified' => 'nullable|boolean',
            'sort_by' => 'nullable|string',
            'sort_order' => 'nullable|string',
            'page' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1',
            'format' => 'nullable|string',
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
            'rating' => Sanitizer::INT,
            'max_rating' => Sanitizer::INT,
            'verified' => Sanitizer::BOOL,
            'sort_by' => Sanitizer::TEXT,
            'sort_order' => Sanitizer::TEXT,
            'page' => Sanitizer::INT,
            'limit' => Sanitizer::INT,
            'format' => Sanitizer::TEXT,
        ];
    }
}
