<?php

namespace Kirki\Ecommerce\App\Constants\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Concerns\HasConstants;

/**
 * Who wrote a review reply: the store or the customer who wrote the review.
 *
 * @since 1.1.0
 */
final class ReviewReplyAuthor
{
    use HasConstants;

    const STORE = 'store';
    const CUSTOMER = 'customer';
}
