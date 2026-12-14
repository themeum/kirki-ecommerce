<?php

/** View-cart action: links to the cart page and can open a global asset instead. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Traits\OpensGlobalAssets;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * ViewCartSettings stores settings.show, the global asset to open. The editor
 * shows the mini cart as picked when nothing is saved, so that is the default here too.
 * The button gets data-ecom-show and keeps href to the cart page (LinkAction) for when the
 * asset is not available, e.g. the button sits inside that same asset.
 */
class ViewCartAction extends LinkAction
{
    use OpensGlobalAssets;

    protected const DEFAULT_SHOW = 'mini-cart-overlay';

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        parent::decorate($tags, $options);

        if (!isset($this->element['properties']['settings']['show'])) {
            $this->element['properties']['settings']['show'] = static::DEFAULT_SHOW;
        }

        $this->add_global_assets($tags, ['show']);
    }
}
