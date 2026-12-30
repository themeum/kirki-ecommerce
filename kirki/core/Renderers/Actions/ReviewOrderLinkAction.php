<?php

/** The link to the order that is not delivered yet: kirki-ecom-action type "review-order-link". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\EcommerceElements\Resource\ReviewResource;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Used with tag a. Sets href to the account page of the visitor's order of the page's product that is not
 * delivered yet (ReviewResource::eligibility()['open_order']). Without such an order the element stays as designed.
 */
class ReviewOrderLinkAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $product_id = (int) ($options['kirki_ecommerce_product']['id'] ?? 0);
        $order      = $product_id ? ReviewResource::eligibility($product_id)['open_order'] : null;
        if ($order) {
            $tags->set_attribute('href', esc_url($order['url']));
        }
    }
}
