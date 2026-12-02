<?php

namespace Kirki\Ecommerce\App\Http\Requests\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Sanitizer;

use function Kirki\Ecommerce\Framework\user;

/**
 * Validates and sanitizes a new review.
 *
 * A guest must send a name and an email. A logged-in user's name and email come from the account.
 * The `hp_url` field is a honeypot that real visitors never fill.
 *
 * @since 1.0.4
 */
class ReviewCreateRequest extends Request
{
    /**
     * @inheritDoc
     *
     * @since 1.0.4
     */
    public function rules()
    {
        $guest_rule = user()->is_logged_in() ? 'nullable' : 'required';

        return [
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:150',
            'content' => 'nullable|string|min:20|max:1500',
            'author_name' => $guest_rule . '|string|max:255',
            'author_email' => $guest_rule . '|email|max:191',
            // Honeypot: the field only passes validation here, the controller drops a filled one.
            'hp_url' => 'nullable|string|max:255',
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
            'author_name' => Sanitizer::TEXT,
            'author_email' => Sanitizer::EMAIL,
            'hp_url' => Sanitizer::TEXT,
        ];
    }
}
