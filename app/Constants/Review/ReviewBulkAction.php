<?php

namespace Kirki\Ecommerce\App\Constants\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Concerns\HasConstants;

/**
 * Bulk actions an administrator can run on product reviews.
 *
 * @since 1.0.4
 */
final class ReviewBulkAction
{
    use HasConstants;

    const APPROVE = 'approve';
    const UNAPPROVE = 'unapprove';
    const SPAM = 'spam';
    const HIDE = 'hide';
    const DELETE = 'delete';
}
