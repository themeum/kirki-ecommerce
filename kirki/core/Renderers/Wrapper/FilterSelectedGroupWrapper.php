<?php

/** Passes the selected filter's context to the count group children. */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

defined('ABSPATH') || exit;

class FilterSelectedGroupWrapper extends EcomWrapper
{
    public function render(array $props): string
    {
        if (!isset($props['options']['ecom_filter'])) {
            $filterKey = (string) ($this->element['properties']['filterKey'] ?? '');
            $props['options'] = array_merge(
                $props['options'] ?? [],
                ['ecom_filter' => ['key' => sanitize_key($filterKey)]]
            );
        }

        return parent::render($props);
    }

    protected function asset_id(): string
    {
        return 'filter-selected-group';
    }
}
