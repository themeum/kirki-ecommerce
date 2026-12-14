<?php

/** The review form: kirki-ecom-form type "review". */

namespace Kirki\EcommerceElements\Renderers\Form;

use Kirki\EcommerceElements\Helpers\UrlHelper;
use Kirki\EcommerceElements\Renderers\Form\Base\EcomForm;
use Kirki\EcommerceElements\Resource\ReviewResource;

defined('ABSPATH') || exit;

/**
 * Sends a new review to POST /products/{id}/reviews, or the visitor's own review to
 * PUT /account/reviews/{id} (edit). The product is the page's product (kirki_ecommerce_product).
 * The rules are the ones of the backend requests (ReviewCreateRequest, ReviewUpdateRequest);
 * compare them when those change. Guests send a name and an email.
 */
class ReviewForm extends EcomForm
{
    protected function fields(array $options): array
    {
        $fields = [
            'rating'  => ['required' => true, 'min' => 1, 'max' => 5],
            'title'   => ['maxlength' => 150],
            'content' => ['minlength' => 20, 'maxlength' => 1500],
        ];

        if ($this->is_new($options) && !is_user_logged_in()) {
            $fields['author_name']  = ['required' => true, 'maxlength' => 255];
            $fields['author_email'] = ['required' => true, 'maxlength' => 191];
        }

        return $fields;
    }

    protected function values(array $options): array
    {
        $own = $this->own_review($options);
        if (!$own) {
            return [];
        }

        return [
            'rating'  => (string) $own['rating'],
            'title'   => (string) $own['title'],
            'content' => (string) $own['content'],
        ];
    }

    protected function endpoint(array $options): string
    {
        $own = $this->own_review($options);
        if ($own) {
            return UrlHelper::api('reviews.update', ['id' => (int) $own['id']]);
        }

        $product_id = (int) ($options['kirki_ecommerce_product']['id'] ?? 0);

        return $product_id ? UrlHelper::api('reviews.store', ['id' => $product_id]) : '';
    }

    protected function method(array $options): string
    {
        return UrlHelper::method($this->own_review($options) ? 'reviews.update' : 'reviews.store');
    }

    protected function honeypot(): string
    {
        return 'hp_url';
    }

    protected function is_new(array $options): bool
    {
        return !$this->own_review($options);
    }

    /**
     * @param array $options Render options.
     * @return array|null The logged-in visitor's review of the page's product, see ReviewResource::own_review().
     */
    protected function own_review(array $options)
    {
        $product_id = (int) ($options['kirki_ecommerce_product']['id'] ?? 0);

        return $product_id ? ReviewResource::own_review($product_id) : null;
    }
}
