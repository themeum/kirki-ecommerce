<?php

namespace Kirki\Ecommerce\App\Constants\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Concerns\HasConstants;

/**
 * Who may write a product review, as set in the product settings.
 *
 * @since 1.0.4
 */
final class ReviewPermission
{
    use HasConstants;

    const ANYONE = 'anyone';
    const LOGGED_IN = 'logged_in';
    const VERIFIED_BUYERS = 'verified_buyers';
}
