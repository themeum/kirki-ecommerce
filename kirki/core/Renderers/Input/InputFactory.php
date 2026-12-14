<?php

/** Picks the renderer of a kirki-ecom-input element by its type. */

namespace Kirki\EcommerceElements\Renderers\Input;

use Kirki\EcommerceElements\Renderers\Input\Base\EcomInput;

defined('ABSPATH') || exit;

class InputFactory
{
    public const ELEMENT_NAME = 'kirki-ecom-input';

    /**
     * properties.type => renderer. text, email, textarea and hidden render with EcomInput; a type
     * that is not listed renders as a text input.
     */
    protected const INPUTS = [
        'rating' => RatingInput::class,
    ];

    public static function make(array $element): EcomInput
    {
        $type  = (string) ($element['properties']['type'] ?? '');
        $class = static::INPUTS[$type] ?? EcomInput::class;

        return new $class($element);
    }
}
