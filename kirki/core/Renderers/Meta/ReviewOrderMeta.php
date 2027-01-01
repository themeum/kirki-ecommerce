<?php

/** The "Track order #000003" text of the review notice: kirki-ecom-meta type "review-order". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use Kirki\EcommerceElements\Resource\ReviewResource;

defined('ABSPATH') || exit;

/**
 * The text of the link to the visitor's order of the page's product that is not delivered yet. Put it in a
 * review-order-link action (tag a). The designed text without such an order (canvas).
 */
class ReviewOrderMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $product_id = (int) ($this->product($options)['id'] ?? 0);
        $order      = $product_id ? ReviewResource::eligibility($product_id)['open_order'] : null;

        /* translators: %s: order number */
        return $order ? sprintf(__('Track order %s', 'kirki-ecommerce'), $order['order_number']) : null;
    }
}
