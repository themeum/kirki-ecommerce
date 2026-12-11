<?php

/** Quick-view action: kirki-ecom-action with type "quick-view". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\EcommerceElements\Renderers\Traits\OpensGlobalAssets;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The button's settings (QuickViewSettings) name the global asset to open: settings.overlay
 * (quick-view-side-panel, -popup, -bottom-drawer or -card-overlay), printed as data-ecom-overlay
 * with data-product-id (OpensGlobalAssets). The overlay's own settings (QuickViewOverlaySettings:
 * overlayAnimation, overlayBackground, overlayCloseBtn, closeOnOutsideClick) live on this button,
 * so they are printed here as data-ecom-settings.
 */
class QuickViewAction extends EcomAction
{
    use OpensGlobalAssets;

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        if (!$tags->get_attribute('aria-label')) {
            $tags->set_attribute('aria-label', __('Quick view', 'kirki-ecommerce'));
        }

        $this->add_global_assets($tags, ['overlay']);
        $this->add_product_attributes($tags, $options);

        $settings = $this->element['properties']['settings'] ?? [];
        if ($settings) {
            $tags->set_attribute('data-ecom-settings', wp_json_encode($settings));
        }
    }
}
