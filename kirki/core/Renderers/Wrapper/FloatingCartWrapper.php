<?php

/** Floating cart wrapper renderer. */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class FloatingCartWrapper extends EcomWrapper
{
    protected function asset_id(): string
    {
        return 'floating-cart';
    }
}
