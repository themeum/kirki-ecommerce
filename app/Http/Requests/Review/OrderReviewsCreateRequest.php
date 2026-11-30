<?php

namespace Kirki\Ecommerce\App\Http\Requests\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

/**
 * Validates and sanitizes the reviews a customer sends for several items of one order.
 *
 * @since 1.0.3
 */
class OrderReviewsCreateRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.0.3
     */
    public function rules()
    {
        return [
            'reviews' => 'required|array|min:1',
            'reviews.*.product_id' => 'required|integer',
            'reviews.*.rating' => 'required|integer|min:1|max:5',
            'reviews.*.title' => 'nullable|string|max:150',
            'reviews.*.content' => 'nullable|string|min:20|max:1500',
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
            'reviews.*.product_id' => Sanitizer::INT,
            'reviews.*.rating' => Sanitizer::INT,
            'reviews.*.title' => Sanitizer::TEXT,
            'reviews.*.content' => Sanitizer::TEXTAREA,
        ];
    }
}
