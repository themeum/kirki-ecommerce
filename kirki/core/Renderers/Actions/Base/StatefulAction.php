<?php

/** Base renderer of an action whose content is designed per state. */

namespace Kirki\EcommerceElements\Renderers\Actions\Base;

use Kirki\EcommerceElements\Asset;

defined('ABSPATH') || exit;

/**
 * Its children are one kirki-ecom-item type "action-state" per state (ActionStateItem), like a
 * collection's Items / Empty / Loading. The action picks the state and passes it down as the
 * `ecom_action` render option; the canvas (a library asset preview) shows the state picked in its
 * settings (settings.state). An empty state renders nothing.
 */
class StatefulAction extends EcomAction
{
    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $state   = Asset::is_library_preview()
            ? (string) ($this->element['properties']['settings']['state'] ?? $this->default_state())
            : $this->state($options);
        if ('' === $state) {
            return '';
        }

        $options['ecom_action'] = ['state' => $state];

        return parent::render(array_merge($props, ['options' => $options]));
    }

    /** The state the canvas shows when its settings pick none. */
    protected function default_state(): string
    {
        return 'default';
    }

    /**
     * @param array $options Render options.
     * @return string The state the page loads in, '' to render nothing.
     */
    protected function state(array $options): string
    {
        return $this->default_state();
    }
}
