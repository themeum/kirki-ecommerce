<?php

/** Frontend rendering for ecommerce elements. */

namespace Kirki\EcommerceElements;

use Kirki\EcommerceElements\Renderers\Actions\ActionFactory;
use Kirki\EcommerceElements\Renderers\Form\FormFactory;
use Kirki\EcommerceElements\Renderers\Input\InputFactory;
use Kirki\EcommerceElements\Renderers\Instance\InstanceFactory;
use Kirki\EcommerceElements\Renderers\Item\ItemFactory;
use Kirki\EcommerceElements\Renderers\Items\ItemsFactory;
use Kirki\EcommerceElements\Renderers\Meta\MetaFactory;
use Kirki\EcommerceElements\Renderers\Modal\ModalFactory;
use Kirki\EcommerceElements\Renderers\Wrapper\WrapperFactory;

defined('ABSPATH') || exit;

/**
 * Kirki calls this for every element whose source is KirkiEcommerce. Ecommerce library instances
 * render their accepted asset (InstanceFactory, by assetId); the other kinds use a factory
 * selected by properties.type. New kind (kirki-ecom-meta, kirki-ecom-item, ...): add a case
 * calling its factory.
 */
class ElementGenerator
{
    protected $props;

    public function __construct($props)
    {
        $this->props = $props;
    }

    /**
     * @param string|false $html Kirki's HTML so far, kept for elements without a factory.
     */
    public function generate($html)
    {
        $element = $this->props['element'] ?? [];

        // InstanceFactory only registers assets whose template must render more than once. Kirki's
        // `states` element renders just the child matching assetState, so no element inside the
        // template can output its other states. Add to cart (in-stock / out-of-stock) and Quantity
        // stepper (default / information) need every state on the page for the preview scripts to
        // switch between, so their instance renders the template once per state. An asset gets an
        // entry there only when it needs that, e.g. a gallery with loading or zoom states, or when
        // its state comes from the visitor's data: Add to wishlist (already wishlisted) and Cart
        // wrapper (added / empty, with a hidden loading copy).
        if (InstanceFactory::handles($element)) {
            return InstanceFactory::make($element)->render($this->props);
        }

        switch ($element['name'] ?? '') {
            case 'kirki-ecom-action':
                return ActionFactory::make($element)->render($this->props);
            case 'kirki-ecom-item':
                return ItemFactory::make($element)->render($this->props);
            case 'kirki-ecom-items':
                return ItemsFactory::make($element)->render($this->props);
            case 'kirki-ecom-meta':
                return MetaFactory::make($element)->render($this->props);
            case 'kirki-ecom-modal':
                return ModalFactory::make($element)->render($this->props);
            case 'kirki-ecom-wrapper':
                return WrapperFactory::make($element)->render($this->props);
            case 'kirki-ecom-form':
                return FormFactory::make($element)->render($this->props);
            case 'kirki-ecom-input':
                return InputFactory::make($element)->render($this->props);
            default:
                return $html;
        }
    }
}
