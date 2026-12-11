<?php

namespace Kirki\Ecommerce\App\Http\Requests\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

/**
 * Validates and sanitizes an author's change to their own review.
 *
 * @since 1.0.4
 */
class ReviewUpdateRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.0.4
     */
    public function rules()
    {
        return [
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:150',
            'content' => 'nullable|string|min:20|max:1500',
        ];
    }

    /**
     * @inheritDoc
     *
     * @since 1.0.4
     */
    public function filters()
    {
        return [
            'rating' => Sanitizer::INT,
            'title' => Sanitizer::TEXT,
            'content' => Sanitizer::TEXTAREA,
        ];
    }
}
