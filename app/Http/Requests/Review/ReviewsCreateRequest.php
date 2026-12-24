<?php

namespace Kirki\Ecommerce\App\Http\Requests\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

/**
 * Validates and sanitizes the reviews a logged-in customer sends, one entry per product.
 *
 * The `website` field is a honeypot that real visitors never fill.
 *
 * @since 1.1.0
 */
class ReviewsCreateRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.1.0
     */
    public function rules()
    {
        return [
            'reviews' => ['required', 'array', 'min:1', function ($reviews) {
                $product_ids = array_column(array_filter((array) $reviews, 'is_array'), 'product_id');

                return count($product_ids) === count(array_unique($product_ids))
                    ? true
                    : __('Send one review for each product.', 'kirki-ecommerce');
            }],
            'reviews.*.product_id' => 'required|integer',
            'reviews.*.rating' => 'required|integer|min:1|max:5',
            'reviews.*.title' => 'nullable|string|max:150',
            'reviews.*.content' => 'nullable|string|min:20|max:1500',
            // Honeypot: the field only passes validation here, the controller drops a filled one.
            'website' => 'nullable|string|max:255',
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
            'reviews.*.product_id' => Sanitizer::INT,
            'reviews.*.rating' => Sanitizer::INT,
            'reviews.*.title' => Sanitizer::TEXT,
            'reviews.*.content' => Sanitizer::TEXTAREA,
            'website' => Sanitizer::TEXT,
        ];
    }
}
