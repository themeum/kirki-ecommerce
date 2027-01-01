<?php

/**
 * Product List Template
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

defined('ABSPATH') || exit;

use function Kirki\Ecommerce\Framework\include_view;

$products = $data['products'] ?? [];

if (!empty($products)) {
    foreach ($products as $product) {
        include_view('site.shop.parts.product-card', ['product' => $product]);
    }
} else {
    include_view('site.shop.parts.empty', ['clear_filters_url' => $data['clear_filters_url'] ?? null]);
}
