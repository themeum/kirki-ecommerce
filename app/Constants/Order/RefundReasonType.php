<?php

namespace Kirki\Ecommerce\App\Constants\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Concerns\HasConstants;

/**
 * Preset reasons for a refund. The type "other" needs a written reason.
 *
 * @since 1.1.1
 */
final class RefundReasonType
{
    use HasConstants;

    const DOES_NOT_FIT = 'does_not_fit';
    const DAMAGED_OR_FAULTY = 'damaged_or_faulty';
    const NOT_AS_DESCRIBED = 'not_as_described';
    const WRONG_ITEM_SENT = 'wrong_item_sent';
    const CHANGED_MIND = 'changed_mind';
    const ARRIVED_LATE = 'arrived_late';
    const LOST_IN_TRANSIT = 'lost_in_transit';
    const OTHER = 'other';
}
