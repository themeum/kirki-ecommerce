<?php

namespace Kirki\Ecommerce\App\Constants\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Concerns\HasConstants;

/**
 * How a new product review gets its first status, as set in the product settings.
 *
 * @since 1.0.4
 */
final class ReviewModeration
{
    use HasConstants;

    const AUTO = 'auto';
    const MANUAL = 'manual';
}
