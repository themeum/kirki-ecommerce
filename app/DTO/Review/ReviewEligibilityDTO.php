<?php

namespace Kirki\Ecommerce\App\DTO\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\Framework\DTO;

/**
 * Answer to "can this visitor review this product?".
 *
 * @since 1.0.3
 */
class ReviewEligibilityDTO extends DTO
{
    /** @var int */
    public $product_id = 0;

    /** @var bool */
    public $can_review = false;

    /** @var string|null One of ReviewIneligibleReason; null when the visitor can review. */
    public $reason;

    /** @var bool Whether a review written now would be marked verified. */
    public $would_be_verified = false;

    /** @var bool Whether the visitor must send a name and an email. */
    public $requires_guest_fields = false;

    /** @var Review|null The visitor's own review of the product, when it exists. */
    public $own_review;

    /** @var int|null The delivered order item a new review would be verified against. */
    public $order_item_id;
}
