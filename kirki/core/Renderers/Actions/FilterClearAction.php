<?php

/** Clear all button of the filters: kirki-ecom-action with type "filter-clear". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Asset;
use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Hidden while no filter is picked (the sort does not count). The page loads in the URL's state;
 * summary.js (refreshSummaries) keeps it up to date. The canvas always shows it.
 */
class FilterClearAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        if (!Asset::is_library_preview() && !FilterItems::picked_from_url()) {
            $tags->set_attribute('data-element_hide', 'true');
        }
    }
}
