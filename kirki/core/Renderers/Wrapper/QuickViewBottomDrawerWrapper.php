<?php

/** Quick-view bottom drawer wrapper renderer. */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class QuickViewBottomDrawerWrapper extends EcomWrapper
{
    protected function asset_id(): string
    {
        return 'quick-view-bottom-drawer';
    }
}
