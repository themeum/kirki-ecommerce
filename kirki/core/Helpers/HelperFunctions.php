<?php

/** Helpers of the ecommerce module. */

namespace Kirki\EcommerceElements\Helpers;

use function Kirki\Framework\user;

defined('ABSPATH') || exit;

class HelperFunctions
{
    /** True when the current user can edit posts in Kirki (full, editor or content access). */
    public static function user_has_post_edit_access()
    {
        return user()->has_access(
            [
                KIRKI_ACCESS_LEVELS['FULL_ACCESS'],
                KIRKI_ACCESS_LEVELS['EDITOR_ACCESS'],
                KIRKI_ACCESS_LEVELS['CONTENT_ACCESS'],
            ]
        );
    }
}
