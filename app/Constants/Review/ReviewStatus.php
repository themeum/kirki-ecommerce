<?php

namespace Kirki\Ecommerce\App\Constants\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Concerns\HasConstants;

/**
 * Moderation statuses of a product review.
 *
 * @since 1.0.4
 */
final class ReviewStatus
{
    use HasConstants;

    const PENDING = 'pending';
    const APPROVED = 'approved';
    const SPAM = 'spam';
    const HIDDEN = 'hidden';
}
