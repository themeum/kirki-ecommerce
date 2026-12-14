<?php

/** Trigger for a shop page's filter sidebar. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\App\Supports\Facades\GlobalData;
use Kirki\EcommerceElements\Asset;
use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\HelperFunctions;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class FilterButtonAction extends EcomAction
{
    protected array $elements = [];
    protected array $targets = [];

    public function render(array $props): string
    {
        $this->elements = $props['elements'] ?? [];
        $properties     = $this->element['properties'] ?? [];
        $this->targets  = $this->get_drawer_targets();
        $html           = parent::render($props);
        if (Asset::is_library_preview()) {
            return $html;
        }

        $options = $props['options'] ?? [];
        $templates = '';
        foreach ($this->targets as $id) {
            $panel = $this->elements[$id] ?? [];
            if (
                ($panel['hide'] ?? false) === true
                || empty($panel['children'])
                || !in_array($panel['parentId'] ?? '', $this->targets, true)
            ) {
                continue;
            }

            // Render the authored panel separately so the drawer can reuse its design.
            $render_args = [
                'blocks'                 => $this->elements,
                'style_blocks'           => $props['style_blocks'] ?? [],
                'root'                   => $id,
                'options'                => $options,
                'get_initial_script'     => false,
                'should_take_app_script' => false,
            ];
            $templates .= '<template data-filter-drawer-design>'
                . HelperFunctions::get_html_using_preview_script($render_args)
                . '</template>';

            $frame = $this->elements[$panel['parentId']] ?? [];
            foreach ($frame['children'] ?? [] as $child_id) {
                $child = $this->elements[$child_id] ?? [];
                if ('kirki-ecom-meta' !== ($child['name'] ?? '') || 'overlay' !== ($child['properties']['type'] ?? '')) {
                    continue;
                }
                $render_args['root'] = $child_id;
                $templates .= '<template data-filter-drawer-overlay-design>'
                    . HelperFunctions::get_html_using_preview_script($render_args)
                    . '</template>';
                break;
            }
            break;
        }

        if ('view-result' === ($properties['settings']['apply'] ?? '')) {
            $preset_path = KIRKI_ECOM_ELEMENTS_PATH . 'assets/prebuilts/filters/panel/elements/apply-button.json';
            $preset = json_decode(file_get_contents($preset_path), true);
            if (!empty($preset['root'])) {
                $templates .= '<template data-filter-drawer-results>' . HelperFunctions::rec_update_data_id_then_return_new_html(
                    $preset['blocks'],
                    $preset['styles'],
                    $preset['root'],
                    $options
                ) . '</template>';
            }
        }

        return '' === $templates ? $html : $html . '<template data-filter-drawer-assets>' . $templates . '</template>';
    }

    protected function get_drawer_targets(): array
    {
        $targets = array_keys($this->element['properties']['interactions']['elementAsTrigger']['click']['custom'][0]['data'] ?? []);
        if ($targets) {
            return $targets;
        }

        // The insertable button can use the Shop drawer's authored close interaction.
        $scopes = [];
        $parent_id = $this->element['parentId'] ?? '';
        while (isset($this->elements[$parent_id]) && !isset($scopes[$parent_id])) {
            $scopes[$parent_id] = [];
            $parent_id = $this->elements[$parent_id]['parentId'] ?? '';
        }

        foreach ($this->elements as $element) {
            if ('Close Button' !== ($element['customTitle'] ?? '')) {
                continue;
            }
            $close_targets = array_keys($element['properties']['interactions']['elementAsTrigger']['click']['custom'][0]['data'] ?? []);
            $visited = [];
            $parent_id = $element['parentId'] ?? '';
            $inside_drawer = false;
            while ($close_targets && isset($this->elements[$parent_id]) && !isset($visited[$parent_id])) {
                $inside_drawer = $inside_drawer || in_array($parent_id, $close_targets, true);
                if ($inside_drawer && isset($scopes[$parent_id])) {
                    $scopes[$parent_id][] = $close_targets;
                    break;
                }
                $visited[$parent_id] = true;
                $parent_id = $this->elements[$parent_id]['parentId'] ?? '';
            }
        }
        foreach ($scopes as $drawers) {
            if ($drawers) {
                return 1 === count($drawers) ? $drawers[0] : [];
            }
        }
        return [];
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $tags->set_attribute('type', 'button');
        $properties = $this->element['properties'] ?? [];
        $settings   = $properties['settings'] ?? [];
        $targets    = $this->targets;
        $position   = $settings['position'] ?? 'left';
        $position   = is_array($position) ? ($position['x'] ?? 'left') : $position;
        $show_on    = $settings['drawerBreakpoint'] ?? '';
        if ('' === $show_on) {
            $show_on = isset(GlobalData::get_view_port_list()['tablet']) ? 'tablet' : 'md';
        }

        if (false === ($settings['enabled'] ?? true)) {
            $tags->set_attribute('disabled', true);
        }
        if (Asset::is_library_preview()) {
            return;
        }

        // The existing storefront preset uses a designed close control with Kirki interactions.
        foreach ($this->elements as $id => $element) {
            if ('Close Button' !== ($element['customTitle'] ?? '')) {
                continue;
            }
            $close_targets = array_keys($element['properties']['interactions']['elementAsTrigger']['click']['custom'][0]['data'] ?? []);
            if ($targets && !array_diff($targets, $close_targets)) {
                $tags->set_attribute('data-filter-drawer-close-id', $id);
                break;
            }
        }

        $tags->set_attribute('aria-haspopup', 'dialog');
        $tags->set_attribute('aria-expanded', 'false');
        $tags->set_attribute('data-filter-show-on', sanitize_text_field((string) $show_on));
        $tags->set_attribute('data-filter-drawer-targets', wp_json_encode($targets));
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
            ]
        ));
    }
}
