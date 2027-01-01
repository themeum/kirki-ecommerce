<?php

/** Base renderer of kirki-ecom-form elements. */

namespace Kirki\EcommerceElements\Renderers\Form\Base;

use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * A <form> that the shared form script (kirki/src/preview/scripts/form/) sends as JSON to a REST
 * endpoint of this plugin. The form only knows its fields, their rules and its endpoint; inputs,
 * error and counter metas, buttons and states are separate kirki-ecom-* elements inside it:
 *
 *   kirki-ecom-form    type: review                 <form kirki-ecom-form="review" novalidate
 *   │                                                     data-endpoint=".../account/reviews" data-method="POST">
 *   ├─ div (Kirki)                                  one field group
 *   │  ├─ label (Kirki)
 *   │  ├─ kirki-ecom-input  type: textarea          properties.field = 'content' (EcomInput)
 *   │  ├─ kirki-ecom-meta   type: field-error       properties.field = 'content'
 *   │  └─ kirki-ecom-meta   type: field-count       properties.field = 'content'
 *   └─ instance             assetId: form    states: default | submitting | success | fail (FormInstance)
 *                           the default state holds the form-cancel and form-submit buttons
 *
 * The children get the form context as the `ecom_form` render option, see context(). A subclass
 * lists its fields (fields()) and its endpoint (endpoint(), method()), and may fill values (values())
 * and the words of its buttons (labels(), shown by the form-button-label meta).
 */
class EcomForm
{
    /** @var array The element being rendered. */
    protected $element;

    /** @var string Its properties.type, e.g. 'review'. */
    protected $type;

    public function __construct(array $element)
    {
        $this->element = $element;
        $this->type    = (string) ($element['properties']['type'] ?? '');
    }

    /**
     * @param array $props Kirki's element generator props: options, elements, generate_element, ...
     */
    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $context = $this->context($options);
        $options = array_merge($options, ['ecom_form' => $context]);
        $html    = (string) call_user_func($props['generate_element'], $this->element, $options);
        $tags    = new WP_HTML_Tag_Processor($html);

        if (!$tags->next_tag()) {
            return $html;
        }

        $tags->set_attribute('kirki-ecom-form', $this->type);
        $tags->set_attribute('novalidate', true);
        $tags->set_attribute('method', 'post');
        $tags->set_attribute('data-endpoint', $context['endpoint']);
        $tags->set_attribute('data-method', $context['method']);
        if ($context['body']) {
            $tags->set_attribute('data-body', (string) wp_json_encode($context['body']));
        }
        $html = $tags->get_updated_html();

        return $this->add_honeypot($html);
    }

    /**
     * The form context its children read (EcomInput, the field metas).
     *
     * @param array $options Render options.
     * @return array {
     *     @type string $type     Form type, e.g. 'review'.
     *     @type array  $fields   field => rules, see fields().
     *     @type array  $values   field => value to show, see values().
     *     @type string $endpoint Full REST URL (Helpers\UrlHelper::api()), e.g. '.../kirki/ecommerce/v1/account/reviews'.
     *     @type string $method   'POST', 'PUT', ...
     *     @type array  $body     How the script wraps the fields, see body(); [] sends them flat.
     *     @type array  $labels   Button words, see labels().
     * }
     */
    public function context(array $options): array
    {
        return [
            'type'     => $this->type,
            'fields'   => $this->fields($options),
            'values'   => $this->values($options),
            'endpoint' => $this->endpoint($options),
            'method'   => $this->method($options),
            'body'     => $this->body($options),
            'labels'   => $this->labels($options),
        ];
    }

    /**
     * The fields the server accepts, with the rules of its request class. The server stays the
     * authority; the browser check (same rules) only saves a round trip.
     *
     * @param array $options Render options.
     * @return array<string, array> e.g. ['content' => ['minlength' => 20, 'maxlength' => 1500]].
     *                              Rule keys: required (bool), minlength, maxlength, min, max (int).
     */
    protected function fields(array $options): array
    {
        return [];
    }

    /**
     * @param array $options Render options.
     * @return array<string, string> field => value the input shows, e.g. an edited review's text.
     */
    protected function values(array $options): array
    {
        return [];
    }

    /**
     * @param array $options Render options.
     * @return string Full REST URL, from Helpers\UrlHelper::api().
     */
    protected function endpoint(array $options): string
    {
        return '';
    }

    /**
     * @param array $options Render options.
     * @return string HTTP method of the endpoint.
     */
    protected function method(array $options): string
    {
        return 'POST';
    }

    /**
     * Shape of the JSON body when the endpoint wants the fields inside a list.
     *
     * @param array $options Render options.
     * @return array {key: string, item: array, root: string[]} The script sends {key: [{...fields, ...item}],
     *               ...the root fields}; the root fields (e.g. the honeypot) stay outside the list. [] sends
     *               every field flat.
     */
    protected function body(array $options): array
    {
        return [];
    }

    /**
     * The words of the form's buttons, shown by the form-button-label metas (FormButtonLabelMeta).
     *
     * @param array $options Render options.
     * @return array<string, string> label key => translated text, e.g. ['submit' => 'Submit review']. A key
     *                               that is not listed keeps the meta's designed text.
     */
    protected function labels(array $options): array
    {
        return [];
    }

    /**
     * Name of a hidden field that people leave empty and bots fill, '' for none. The server drops a
     * request that fills it.
     */
    protected function honeypot(): string
    {
        return '';
    }

    protected function add_honeypot(string $html): string
    {
        $name = $this->honeypot();
        $end  = strrpos($html, '</form>');
        if ('' === $name || false === $end) {
            return $html;
        }

        $field = sprintf(
            '<input type="text" name="%s" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">',
            esc_attr($name)
        );

        return substr_replace($html, $field, $end, 0);
    }
}
