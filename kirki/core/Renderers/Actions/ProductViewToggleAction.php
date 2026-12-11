<?php

/** Quick-view action: kirki-ecom-action with type "quick-view". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/** Renders the quick-view button with an accessible name for its icon. */
class ProductViewToggleAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        if (!$tags->get_attribute('aria-label')) {
            $tags->set_attribute('aria-label', __('Product view toggle', 'kirki-ecommerce'));
        }
    }
}
