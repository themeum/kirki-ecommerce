<?php

/** One state of a filter Apply button's content: kirki-ecom-item type "filter-apply-state". */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Asset;
use Kirki\EcommerceElements\Renderers\Actions\FilterApplyAction;
use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * properties.state: "default" or "disabled". Every state renders, as data-filter-apply-state; the one not
 * in use is hidden with data-element_hide (as a collection's loading state), for summary.js to switch.
 */
class FilterApplyStateItem extends EcomItem
{
    protected $shown_state = 'default';

    public function render(array $props): string
    {
        $parent = $props['elements'][$this->element['parentId'] ?? ''] ?? [];
        // The canvas (a library asset preview) shows the state picked in the Apply button's settings.
        $this->shown_state = Asset::is_library_preview()
            ? (string) ($parent['properties']['settings']['state'] ?? 'default')
            : FilterApplyAction::page_state();

        return parent::render($props);
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $state = (string) ($this->element['properties']['state'] ?? 'default');
        $tags->set_attribute('data-filter-apply-state', $state);
        if ($state !== $this->shown_state) {
            $tags->set_attribute('data-element_hide', 'true');
        }
    }
}
