<?php

/** Review form popup wrapper renderer. */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

defined('ABSPATH') || exit;

/**
 * The review-form-popup global asset (assets/presets/templates/review-form-popup/). The write and edit
 * buttons open it (SubmitReviewAction, EditReviewAction); the live render gets the product, so the review
 * form inside sets its endpoint and the visitor's saved review itself.
 */
class ReviewFormPopupWrapper extends EcomWrapper
{
    protected function asset_id(): string
    {
        return 'review-form-popup';
    }
}
