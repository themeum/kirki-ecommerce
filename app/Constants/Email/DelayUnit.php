<?php

namespace Kirki\Ecommerce\App\Constants\Email;

use Kirki\Ecommerce\Framework\Concerns\HasConstants;

defined('ABSPATH') || exit;

/**
 * Units of the wait before an email is sent.
 *
 * @since 1.1.0
 */
class DelayUnit
{
    use HasConstants;

    const HOURS = 'hours';
    const DAYS = 'days';
}
