<?php

/** Filter panel wrapper: groups filters (no library asset, only properties.type). */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

defined('ABSPATH') || exit;

class FilterPanelWrapper extends EcomWrapper
{
    protected function asset_id(): string
    {
        return 'filter-panel';
    }
}
