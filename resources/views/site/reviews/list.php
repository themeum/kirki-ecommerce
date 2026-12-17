<?php

/**
 * Customer Reviews Rows Template Part.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.1.0
 *
 * @var array $data `reviews` is a list of ReviewResource arrays.
 */

defined('ABSPATH') || exit;

use function Kirki\Ecommerce\Framework\include_view;

foreach ($data['reviews'] as $review) {
    include_view('site.reviews.item', ['review' => $review]);
}
