<?php

/** Full page backdrop behind a panel wrapper (floating cart, quick view). */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/**
 * Added and removed by the wrapper's overlayBackground setting (toggleOverlay in
 * src/Elements/EcomWrapper/CustomSettings/utils.js). It has no text; its look is its own style.
 */
class OverlayMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        return '';
    }
}
