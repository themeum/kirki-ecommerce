<?php

/** Cart success button response wrapper renderer. */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

defined('ABSPATH') || exit;

class CartSuccessResponseWrapper extends EcomWrapper
{
    protected function asset_id(): string
    {
        return 'cart-success-response';
    }
}
