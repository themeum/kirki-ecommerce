<?php

/** Kirki collection field filters as SQL on the product list query. */

namespace Kirki\EcommerceElements\Collections;

use Kirki\Ecommerce\Framework\Database\Query\QueryBuilder;

defined('ABSPATH') || exit;

/**
 * Turns the field filters of a Kirki collection ("Collection options" > Filter) into where
 * clauses on the product list query, so the database filters every product.
 *
 * Only fields whose shown value is the stored value run here. Fields the product card shows
 * computed (formatted prices and dates, SEO fallbacks, description without HTML, availability)
 * stay with Kirki, which checks them in PHP against the shown value.
 *
 * The rules match Kirki's PHP matcher (CollectionSourceBridge::item_matches_editor_filters):
 * inside one filter every AND condition must match and, when there are OR conditions,
 * one of them must match. Different filters must all match.
 */
class ProductFieldFilterQuery
{
    /** Text fields stored as a column of the products table, under the same name. */
    const PRODUCT_TEXT_COLUMNS = ['title', 'slug', 'ribbon', 'ribbon_color', 'status'];

    /** Conditions that can run in SQL for a text column. */
    const TEXT_CONDITIONS = ['is_equal', 'not_equal', 'contains', 'not_contains', 'starts_with', 'ends_with', 'empty', 'not_empty'];

    /** Conditions that can run in SQL for inventory. */
    const INVENTORY_CONDITIONS = [
        'is_equal',
        'not_equal',
        'less_than',
        'greater_than',
        'less_than_or_equal',
        'greater_than_or_equal',
        'empty',
        'not_empty',
    ];

    /**
     * The filters whose every condition can run in SQL.
     *
     * @param array $editor_filters [['id' => 'title', 'type' => 'text', 'items' => [...]]].
     * @return array
     */
    public static function supported_filters(array $editor_filters)
    {
        $supported = [];

        foreach ($editor_filters as $filter) {
            if (self::is_supported_filter($filter)) {
                $supported[] = $filter;
            }
        }

        return $supported;
    }

    /**
     * Adds one where clause per filter to the product query.
     *
     * @param QueryBuilder $query
     * @param array        $editor_filters Filters supported_filters() returned.
     * @return QueryBuilder
     */
    public static function apply(QueryBuilder $query, array $editor_filters)
    {
        foreach ($editor_filters as $filter) {
            $query->where_raw(self::filter_sql($filter));
        }

        return $query;
    }

    /**
     * @param array $filter
     * @return bool
     */
    private static function is_supported_filter(array $filter)
    {
        if ('inventory' === $filter['id']) {
            $supported_conditions = self::INVENTORY_CONDITIONS;
        } elseif (in_array($filter['id'], self::PRODUCT_TEXT_COLUMNS, true)) {
            $supported_conditions = self::TEXT_CONDITIONS;
        } else {
            return false;
        }

        foreach ($filter['items'] as $condition) {
            if (is_array($condition) && !in_array($condition['condition'] ?? '', $supported_conditions, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * One filter as SQL: (and1 AND and2 AND (or1 OR or2)).
     *
     * @param array $filter
     * @return string
     */
    private static function filter_sql(array $filter)
    {
        $and_parts = [];
        $or_parts  = [];

        foreach ($filter['items'] as $condition) {
            if (!is_array($condition)) {
                continue;
            }

            $condition_sql = 'inventory' === $filter['id']
                ? self::inventory_condition_sql($condition)
                : self::text_condition_sql($filter['id'], $condition);

            // Same default as Kirki's PHP matcher: a condition without a relation is OR.
            if ('AND' === strtoupper($condition['relation'] ?? 'OR')) {
                $and_parts[] = $condition_sql;
            } else {
                $or_parts[] = $condition_sql;
            }
        }

        if ($or_parts) {
            $and_parts[] = '(' . implode(' OR ', $or_parts) . ')';
        }

        return $and_parts ? '(' . implode(' AND ', $and_parts) . ')' : '1 = 1';
    }

    /**
     * One condition on a products table text column, as SQL.
     *
     * @param string $column    One of PRODUCT_TEXT_COLUMNS.
     * @param array  $condition ['condition' => 'contains', 'value' => 'mat'].
     * @return string
     */
    private static function text_condition_sql($column, array $condition)
    {
        global $wpdb;

        $operator     = $condition['condition'] ?? '';
        $expected     = (string) ($condition['value'] ?? '');
        $column_sql   = $wpdb->prefix . 'kirki_ecommerce_products.' . $column;

        // A NULL column is shown as an empty value.
        if ('empty' === $operator) {
            return "({$column_sql} IS NULL OR {$column_sql} = '')";
        }
        if ('not_empty' === $operator) {
            return "({$column_sql} IS NOT NULL AND {$column_sql} != '')";
        }
        // An empty search text matches every product, as in Kirki's PHP matcher.
        if ('' === $expected) {
            return '1 = 1';
        }

        // COALESCE: a NULL column does not equal or contain the text.
        if ('is_equal' === $operator) {
            return $wpdb->prepare($column_sql . ' = %s', $expected);
        }
        if ('not_equal' === $operator) {
            return $wpdb->prepare("COALESCE({$column_sql}, '') != %s", $expected);
        }

        $escaped = $wpdb->esc_like($expected);
        if ('not_contains' === $operator) {
            return $wpdb->prepare("COALESCE({$column_sql}, '') NOT LIKE %s", '%' . $escaped . '%');
        }

        $patterns = [
            'contains'    => '%' . $escaped . '%',
            'starts_with' => $escaped . '%',
            'ends_with'   => '%' . $escaped,
        ];

        return $wpdb->prepare($column_sql . ' LIKE %s', $patterns[$operator]);
    }

    /**
     * One condition on the product's inventory, as SQL.
     *
     * @param array $condition ['condition' => 'greater_than', 'value' => '10'].
     * @return string
     */
    private static function inventory_condition_sql(array $condition)
    {
        global $wpdb;

        $operator = $condition['condition'] ?? '';
        $expected = (string) ($condition['value'] ?? '');

        // Inventory is always a number, so it is never empty.
        if ('empty' === $operator) {
            return '0 = 1';
        }
        if ('not_empty' === $operator) {
            return '1 = 1';
        }
        if (!is_numeric($expected)) {
            return '0 = 1';
        }

        $sql_operators = [
            'is_equal'              => '=',
            'not_equal'             => '!=',
            'less_than'             => '<',
            'greater_than'          => '>',
            'less_than_or_equal'    => '<=',
            'greater_than_or_equal' => '>=',
        ];

        return $wpdb->prepare(self::inventory_sql() . ' ' . $sql_operators[$operator] . ' %f', (float) $expected);
    }

    /**
     * The product's inventory: the sum of its tracked variants' available quantity, the same
     * number ProductListWithVariantsResource shows.
     *
     * @return string
     */
    private static function inventory_sql()
    {
        global $wpdb;

        $products = $wpdb->prefix . 'kirki_ecommerce_products';
        $variants = $wpdb->prefix . 'kirki_ecommerce_variants';

        return '(SELECT COALESCE(SUM(CASE WHEN v.track_inventory = 1 THEN v.available_quantity ELSE 0 END), 0)'
            . " FROM {$variants} v WHERE v.product_id = {$products}.id)";
    }
}
