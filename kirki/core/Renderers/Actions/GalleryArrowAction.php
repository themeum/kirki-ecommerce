<?php

/** Gallery arrows: kirki-ecom-action with type "previous-image" or "next-image". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;

defined('ABSPATH') || exit;

class GalleryArrowAction extends EcomAction
{
    protected const NONE = 'none';

    public function render(array $props): string
    {
        $settings = $props['options']['kirki_ecommerce_gallery'] ?? [];

        if (static::NONE === ($settings['arrowIconName'] ?? '')) {
            return '';
        }

        return parent::render($props);
    }
}
