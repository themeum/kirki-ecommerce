<?php

/** Picks the renderer of a kirki-ecom-form element by its type. */

namespace Kirki\EcommerceElements\Renderers\Form;

use Kirki\EcommerceElements\Renderers\Form\Base\EcomForm;

defined('ABSPATH') || exit;

class FormFactory
{
    public const ELEMENT_NAME = 'kirki-ecom-form';

    /**
     * properties.type => renderer. New form: add a class extending EcomForm (its fields, rules and
     * endpoint) and list it here. Types not listed render with EcomForm: a plain form with no fields.
     */
    protected const FORMS = [
        'review' => ReviewForm::class,
    ];

    public static function make(array $element): EcomForm
    {
        if (($element['name'] ?? '') !== static::ELEMENT_NAME) {
            return new EcomForm($element);
        }

        $type  = (string) ($element['properties']['type'] ?? '');
        $class = static::FORMS[$type] ?? EcomForm::class;

        return new $class($element);
    }
}
