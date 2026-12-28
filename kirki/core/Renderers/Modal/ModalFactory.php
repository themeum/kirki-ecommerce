<?php

namespace Kirki\EcommerceElements\Renderers\Modal;

use Kirki\EcommerceElements\Renderers\Modal\Base\EcomModal;

defined('ABSPATH') || exit;

class ModalFactory
{
    public const ELEMENT_NAME = 'kirki-ecom-modal';

    public static function make(array $element): EcomModal
    {
        return new EcomModal($element);
    }
}
