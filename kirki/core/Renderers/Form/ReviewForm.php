<?php

/** The review form: kirki-ecom-form type "review". */

namespace Kirki\EcommerceElements\Renderers\Form;

use Kirki\EcommerceElements\Helpers\UrlHelper;
use Kirki\EcommerceElements\Renderers\Form\Base\EcomForm;
use Kirki\EcommerceElements\Resource\ReviewResource;

defined('ABSPATH') || exit;

/**
 * Sends a new review to POST /account/reviews, or the visitor's own review to PUT /account/reviews/{id}
 * (edit). Only logged-in visitors review. The product is the page's product (kirki_ecommerce_product).
 * A new review goes as {reviews: [{product_id, rating, title, content}], website}, see body(). The rules
 * are the ones of the backend requests (ReviewsCreateRequest, ReviewUpdateRequest); compare them when
 * those change.
 */
class ReviewForm extends EcomForm
{
    protected function fields(array $options): array
    {
        return [
            'rating'  => ['required' => true, 'min' => 1, 'max' => 5],
            'title'   => ['maxlength' => 150],
            'content' => ['minlength' => 20, 'maxlength' => 1500],
        ];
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

        return $this->product_id($options) ? UrlHelper::api('reviews.store') : '';
    }

    protected function body(array $options): array
    {
        if ($this->own_review($options) || !$this->product_id($options)) {
            return [];
        }

        return ['key' => 'reviews', 'item' => ['product_id' => $this->product_id($options)], 'root' => [$this->honeypot()]];
    }

    protected function method(array $options): string
    {
        return UrlHelper::method($this->own_review($options) ? 'reviews.update' : 'reviews.store');
    }

    protected function labels(array $options): array
    {
        return [
            'submit' => $this->own_review($options)
                ? __('Update review', 'kirki-ecommerce')
                : __('Submit review', 'kirki-ecommerce'),
            'cancel' => __('Cancel', 'kirki-ecommerce'),
        ];
    }

    protected function honeypot(): string
    {
        return 'website';
    }

    protected function product_id(array $options): int
    {
        return (int) ($options['kirki_ecommerce_product']['id'] ?? 0);
    }

    /**
     * @param array $options Render options.
     * @return array|null The logged-in visitor's review of the page's product, see ReviewResource::own_review().
     */
    protected function own_review(array $options)
    {
        $product_id = $this->product_id($options);

        return $product_id ? ReviewResource::own_review($product_id) : null;
    }
}
