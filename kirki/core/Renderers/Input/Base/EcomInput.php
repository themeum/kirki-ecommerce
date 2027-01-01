<?php

/** Base renderer of kirki-ecom-input elements: text, email, textarea and hidden fields. */

namespace Kirki\EcommerceElements\Renderers\Input\Base;

use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * properties.field names the server field (e.g. 'title'). The name, the value and the rules of that
 * field come from the form around it (the `ecom_form` render option, EcomForm::context()), so the
 * input and the server never disagree. The element's tag is 'input' (noEndTag) or 'textarea'.
 */
class EcomInput
{
    /** Input types rendered as <input type="...">. Others render as text. */
    protected const INPUT_TYPES = ['text', 'email', 'hidden'];

    /** @var array The element being rendered. */
    protected $element;

    /** @var string Its properties.type, e.g. 'textarea'. */
    protected $type;

    /** @var string Its properties.field, e.g. 'content'. */
    protected $field;

    public function __construct(array $element)
    {
        $this->element = $element;
        $this->type    = (string) ($element['properties']['type'] ?? '');
        $this->field   = sanitize_key((string) ($element['properties']['field'] ?? ''));
    }

    /**
     * @param array $props Kirki's element generator props: options, elements, generate_element, ...
     */
    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $form    = (array) ($options['ecom_form'] ?? []);
        $rules   = (array) ($form['fields'][$this->field] ?? []);
        $value   = (string) ($form['values'][$this->field] ?? '');
        $html    = (string) call_user_func($props['generate_element'], $this->element, $options);
        $tags    = new WP_HTML_Tag_Processor($html);

        if (!$tags->next_tag()) {
            return $html;
        }

        $tags->set_attribute('kirki-ecom-input', $this->type);
        $tags->set_attribute('data-field', $this->field);
        $this->decorate($tags, $rules, $value);
        $html = $tags->get_updated_html();

        if ('TEXTAREA' === strtoupper((string) $this->tag_name($html)) && '' !== $value) {
            $end  = strrpos($html, '</textarea>');
            $html = false === $end ? $html : substr_replace($html, esc_textarea($value), $end, 0);
        }

        return $html;
    }

    /**
     * Sets name, type, value and the rules. The processor stands on the element's own tag.
     *
     * @param WP_HTML_Tag_Processor $tags
     * @param array                 $rules See EcomForm::fields().
     * @param string                $value
     */
    protected function decorate(WP_HTML_Tag_Processor $tags, array $rules, string $value)
    {
        $tags->set_attribute('name', $this->field);
        $tags->set_attribute('id', 'kecom-' . ($this->element['id'] ?? $this->field));

        if ('TEXTAREA' !== $tags->get_tag()) {
            $tags->set_attribute('type', in_array($this->type, static::INPUT_TYPES, true) ? $this->type : 'text');
            $tags->set_attribute('value', $value);
        }

        if (!empty($rules['required'])) {
            $tags->set_attribute('required', true);
            $tags->set_attribute('aria-required', 'true');
        }
        foreach (['minlength', 'maxlength', 'min', 'max'] as $rule) {
            if (isset($rules[$rule])) {
                $tags->set_attribute($rule, (string) (int) $rules[$rule]);
            }
        }
    }

    /**
     * @param string $html
     * @return string|null The first tag's name, e.g. 'TEXTAREA'.
     */
    protected function tag_name(string $html)
    {
        $tags = new WP_HTML_Tag_Processor($html);

        return $tags->next_tag() ? $tags->get_tag() : null;
    }
}
