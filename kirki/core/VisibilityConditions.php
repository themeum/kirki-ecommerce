<?php

/** Kirki visibility conditions on review data (condition source "kirki-ecommerce"). */

namespace Kirki\EcommerceElements;

use Kirki\EcommerceElements\Resource\ReviewResource;

defined('ABSPATH') || exit;

/**
 * Kirki's visibility editor lists the fields of kirki_visibility_condition_fields and saves the picked
 * field's source with the condition; at render Kirki calls kirki_visibility_condition_check_<source>.
 *
 * - Inside a review item (ReviewCollection): is_verified, has_reply, is_mine, is_pending (the visitor's own review
 *   waits for approval).
 * - On the product page or in a review item: reviews_enabled (the store allows product reviews).
 * - On the product page or in a review item: can_review, has_own_review, login_required, has_open_order (the
 *   visitor's eligibility for the page's product, ReviewResource::eligibility()).
 *
 * All are true / false conditions (operators 'true' and 'false').
 */
class VisibilityConditions
{
    public const SOURCE = 'kirki-ecommerce';

    protected const REVIEW_FIELDS = ['is_verified', 'has_reply', 'is_mine', 'is_pending'];

    protected const ACCESS_FIELDS = ['reviews_enabled', 'can_review', 'has_own_review', 'login_required', 'has_open_order'];

    /**
     * @param array $conditions      Field groups: group => ['title' => string, 'fields' => array[]].
     * @param array $collection_data The collection the element is in, or the template's: type, collectionType.
     * @return array
     */
    public function fields($conditions, $collection_data)
    {
        $type = (string) ($collection_data['collectionType'] ?? '');
        if (!in_array($type, ['kirki_ecommerce_products', 'kirki_ecommerce_reviews'], true)) {
            return $conditions;
        }

        $titles = [
            'is_verified'           => __('Verified buyer', 'kirki-ecommerce'),
            'has_reply'             => __('Has a store reply', 'kirki-ecommerce'),
            'is_mine'               => __('Written by the visitor', 'kirki-ecommerce'),
            'is_pending'            => __('Waiting for approval', 'kirki-ecommerce'),
            'reviews_enabled'       => __('Reviews enabled', 'kirki-ecommerce'),
            'can_review'            => __('Visitor can write a review', 'kirki-ecommerce'),
            'has_own_review'        => __('Visitor has a review', 'kirki-ecommerce'),
            'login_required'        => __('Visitor must log in to review', 'kirki-ecommerce'),
            'has_open_order'        => __('Visitor has an order not delivered yet', 'kirki-ecommerce'),
        ];

        if ('kirki_ecommerce_reviews' === $type) {
            $conditions['kirki_ecommerce_review'] = [
                'title'  => __('Review', 'kirki-ecommerce'),
                'fields' => $this->field_list(static::REVIEW_FIELDS, $titles),
            ];
        }
        $conditions['kirki_ecommerce_review_access'] = [
            'title'  => __('Reviews', 'kirki-ecommerce'),
            'fields' => $this->field_list(static::ACCESS_FIELDS, $titles),
        ];

        return $conditions;
    }

    /**
     * @param bool  $result    Kirki's default (false).
     * @param array $condition {field: {value, group}, operator: {value}, operand}.
     * @param array $options   Render options of the element.
     * @return bool
     */
    public function check($result, $condition, $options)
    {
        $field = (string) ($condition['field']['value'] ?? '');
        $value = $this->value($field, (array) $options);
        if (null === $value) {
            return (bool) $result;
        }

        return 'false' === ($condition['operator']['value'] ?? 'true') ? !$value : $value;
    }

    /**
     * @param string $field
     * @param array  $options Render options.
     * @return bool|null null for an unknown field, or a review field outside a review item.
     */
    protected function value(string $field, array $options)
    {
        if (in_array($field, static::REVIEW_FIELDS, true)) {
            $review = $options['kirki_ecommerce_review'] ?? null;

            return is_array($review) ? !empty($review[$field]) : null;
        }
        if (!in_array($field, static::ACCESS_FIELDS, true)) {
            return null;
        }

        if ('reviews_enabled' === $field) {
            return ReviewResource::is_available();
        }

        $eligibility = ReviewResource::eligibility((int) ($options['kirki_ecommerce_product']['id'] ?? 0));
        if ('login_required' === $field) {
            return 'login_required' === $eligibility['reason'];
        }

        if ('has_open_order' === $field) {
            return !empty($eligibility['open_order']);
        }

        return $eligibility[$field];
    }

    /**
     * @param string[]              $ids
     * @param array<string, string> $titles
     * @return array[] Kirki's condition fields, with this source.
     */
    protected function field_list(array $ids, array $titles): array
    {
        $fields = [];
        foreach ($ids as $id) {
            $fields[] = [
                'value'         => $id,
                'title'         => $titles[$id],
                'operator_type' => 'boolean_operators',
                'source'        => static::SOURCE,
            ];
        }

        return $fields;
    }
}
