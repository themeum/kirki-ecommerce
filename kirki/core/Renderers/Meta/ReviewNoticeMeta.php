<?php

/** Why the visitor cannot review the page's product: kirki-ecom-meta type "review-notice". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use Kirki\EcommerceElements\Resource\ReviewResource;

defined('ABSPATH') || exit;

/**
 * The plugin's translated text of the eligibility reason, e.g. "Only customers who received this
 * product can review it." Put it in the blocked state of the submit-review action. The designed
 * text without a product (canvas).
 */
class ReviewNoticeMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $product_id = (int) ($this->product($options)['id'] ?? 0);

        return $product_id ? ReviewResource::eligibility($product_id)['message'] : null;
    }
}
