<?php

/** Trigger for a shop page's filter sidebar. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\App\Supports\Facades\GlobalData;
use Kirki\EcommerceElements\Asset;
use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class FilterButtonAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $tags->set_attribute('type', 'button');
        $properties = $this->element['properties'] ?? [];
        $settings   = $properties['settings'] ?? [];
        $position   = $settings['position'] ?? 'left';
        $position   = is_array($position) ? ($position['x'] ?? 'left') : $position;
        $show_on    = $settings['drawerBreakpoint'] ?? '';
        if ('' === $show_on) {
            $show_on = isset(GlobalData::get_view_port_list()['tablet']) ? 'tablet' : 'md';
        }

        if (Asset::is_library_preview()) {
            return;
        }

        $tags->set_attribute('aria-haspopup', 'dialog');
        $tags->set_attribute('aria-expanded', 'false');
        $tags->set_attribute('data-filter-show-on', sanitize_text_field((string) $show_on));
        if (!empty($settings['drawerPanelId'])) {
            $tags->set_attribute('data-filter-drawer-panel-id', sanitize_text_field((string) $settings['drawerPanelId']));
        }
        $tags->set_attribute('data-ecom-settings', wp_json_encode(
            [
                'position'            => [
                    'x' => 'right' === $position ? 'right' : 'left',
                ],
                'apply'               => 'view-result' === ($settings['apply'] ?? '') ? 'view-result' : 'instant',
                'closeOnClickOutside' => $settings['closeOnClickOutside'] ?? true,
                'closeButton'         => $settings['closeButton'] ?? true,
                'overlayBackground'   => $settings['overlayBackground'] ?? true,
                'title'               => __('Filters', 'kirki-ecommerce'),
                'closeLabel'          => __('Close filters', 'kirki-ecommerce'),
                'applyLabel'          => __('Show results', 'kirki-ecommerce'),
                'applyCountLabel'     => __('Show %s results', 'kirki-ecommerce'),
            ]
        ));
    }
}
