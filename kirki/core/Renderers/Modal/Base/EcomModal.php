<?php

namespace Kirki\EcommerceElements\Renderers\Modal\Base;

use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class EcomModal
{
    protected $element;

    public function __construct(array $element)
    {
        $this->element = $element;
    }

    public function render(array $props): string
    {
        $element = $this->element;
        $element['properties']['tag'] = 'dialog';

        $html = (string) call_user_func($props['generate_element'], $element, $props['options'] ?? []);
        $tags = new WP_HTML_Tag_Processor($html);

        if (!$tags->next_tag()) {
            return $html;
        }

        $tags->set_attribute('kirki-ecom-modal', (string) ($element['properties']['assetId'] ?? ''));

        $settings = $element['properties']['settings'] ?? [];
        if ($settings) {
            $tags->set_attribute('data-ecom-settings', wp_json_encode($settings));
        }

        return $tags->get_updated_html();
    }
}
