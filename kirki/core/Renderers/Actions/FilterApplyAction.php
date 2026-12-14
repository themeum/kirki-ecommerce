<?php

/** Apply button of a filter panel: kirki-ecom-action with type "filter-apply". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Asset;
use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * properties.settings.applyOn (right panel "Show on"): from which viewport the button shows and its filter
 * panels wait for it, as data-apply-on for Ecommerce/src/preview/scripts/filter/panel.js. A viewport id,
 * 'md' for every device, '' never.
 *
 * Its content is designed per state, like a collection's Items / Empty / Loading: one child
 * kirki-ecom-item type "filter-apply-state" per state, "default" and "disabled" (FilterApplyStateItem).
 * properties.settings.state (right panel "State") only picks the one the canvas shows.
 */
class FilterApplyAction extends EcomAction
{
    /**
     * The state the button loads in: disabled when the URL picks no filter (the sort does not count).
     * summary.js (refreshApplyButtons) keeps it up to date.
     */
    public static function page_state(): string
    {
        $picked = FilterItems::picked_from_url();
        unset($picked['sort']);

        return $picked ? 'default' : 'disabled';
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $apply_on = sanitize_key((string) ($this->element['properties']['settings']['applyOn'] ?? ''));
        $tags->set_attribute('data-apply-on', $apply_on);
        if (Asset::is_library_preview()) {
            return;
        }

        // Hidden until panel.js shows it on its devices, so a button for another device never flashes.
        if ('md' !== $apply_on) {
            $style = rtrim((string) $tags->get_attribute('style'), '; ');
            $tags->set_attribute('style', ltrim($style . ';display:none', ';'));
        }
        if ('disabled' === static::page_state()) {
            $tags->set_attribute('disabled', true);
        }
    }
}
