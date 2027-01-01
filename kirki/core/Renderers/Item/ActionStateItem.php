<?php

/** One state of a stateful action's content: kirki-ecom-item type "action-state". */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * properties.state names the state. Every state renders, as data-action-state; the ones not in use are
 * hidden with data-element_hide, for the preview script to switch. The shown state comes from the
 * action around it (ecom_action render option, StatefulAction).
 */
class ActionStateItem extends EcomItem
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $state = (string) ($this->element['properties']['state'] ?? '');
        $tags->set_attribute('data-action-state', $state);
        if ($state !== ($options['ecom_action']['state'] ?? '')) {
            $tags->set_attribute('data-element_hide', 'true');
        }
    }
}
