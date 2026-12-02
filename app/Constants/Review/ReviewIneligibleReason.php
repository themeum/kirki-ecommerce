<?php

namespace Kirki\Ecommerce\App\Constants\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Concerns\HasConstants;
use Kirki\Ecommerce\Framework\Http\Response;

/**
 * Reasons a visitor cannot review a product, each with the HTTP status a refused submit answers.
 *
 * @since 1.0.4
 */
final class ReviewIneligibleReason
{
    use HasConstants;

    const DISABLED = 'disabled';
    const PRODUCT_UNAVAILABLE = 'product_unavailable';
    const LOGIN_REQUIRED = 'login_required';
    const PURCHASE_REQUIRED = 'purchase_required';
    const ALREADY_REVIEWED = 'already_reviewed';

    /**
     * Get the HTTP status a refused submit answers for each reason.
     *
     * @since 1.0.4
     *
     * @return array<string, int>
     */
    public static function get_statuses()
    {
        return [
            static::DISABLED => Response::FORBIDDEN,
            static::PRODUCT_UNAVAILABLE => Response::NOT_FOUND,
            static::LOGIN_REQUIRED => Response::UNAUTHORIZED,
            static::PURCHASE_REQUIRED => Response::FORBIDDEN,
            static::ALREADY_REVIEWED => Response::CONFLICT,
        ];
    }

    /**
     * Get the message shown to the visitor for each reason.
     *
     * @since 1.0.4
     *
     * @return array<string, string>
     */
    public static function get_messages()
    {
        return [
            static::DISABLED => __('Reviews are turned off.', 'kirki-ecommerce'),
            static::PRODUCT_UNAVAILABLE => __('Product not found.', 'kirki-ecommerce'),
            static::LOGIN_REQUIRED => __('Log in to write a review.', 'kirki-ecommerce'),
            static::PURCHASE_REQUIRED => __('Only customers who received this product can review it.', 'kirki-ecommerce'),
            static::ALREADY_REVIEWED => __('You have already reviewed this product.', 'kirki-ecommerce'),
        ];
    }
}
