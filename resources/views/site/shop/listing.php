<?php

/**
 * Category, Brand and Collection Page Template.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.2.0
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Supports\Template;

use function Kirki\Ecommerce\Framework\include_view;
use function Kirki\Ecommerce\Framework\view_data;

$data = view_data();
$listing = $data['listing'];
$products = $data['products'];
$children = $data['children'];
?>

<?php Template::get_header(); ?>

<div class="kecom-page-wrapper kecom-products-page" x-data="shop('<?php echo esc_js($listing['type']); ?>', '<?php echo esc_js($listing['slug']); ?>')">
    <div class="kecom-container" x-data="pagination(apiUrl, itemsGrid, paginationContainer, headerClass)">
        <?php
        include_view(
            'site.shop.parts.breadcrumb',
            [
                'items' => array_merge(
                    [['label' => __('Home', 'kirki-ecommerce'), 'url' => home_url('/')]],
                    $data['parents']
                ),
                'current' => $listing['name'],
            ]
        );
        ?>

        <div class="kecom-products-page-header">
            <?php if (!empty($listing['image']['url'])) : ?>
                <img class="kecom-listing-image" src="<?php echo esc_url($listing['image']['url']); ?>" alt="">
            <?php endif; ?>

            <h1 class="kecom-products-page-title"><?php echo esc_html($listing['name']); ?></h1>

            <?php if (!empty($children)) : ?>
                <nav aria-label="<?php esc_attr_e('Subcategories', 'kirki-ecommerce'); ?>">
                    <ul class="kecom-listing-children">
                        <?php foreach ($children as $child) : ?>
                            <li><a class="kecom-listing-child" href="<?php echo esc_url($child['url']); ?>"><?php echo esc_html($child['label']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            <?php endif; ?>

            <?php
            include_view(
                'site.shop.parts.meta',
                [
                    'description' => $listing['description'],
                    'current_sort_by' => $data['filters']['sort_by'] ?? '',
                    'search' => $data['filters']['search'] ?? '',
                ]
            );
            ?>
        </div>

        <div class="kecom-products-grid">
            <?php
            include_view(
                'site.shop.parts.list',
                [
                    'products' => $products->items()->all(),
                    'clear_filters_url' => $listing['url'],
                ]
            );
            ?>
        </div>

        <div class="kecom-pagination-container">
            <?php Template::render_pagination($products); ?>
        </div>
    </div>
</div>

<?php Template::get_footer(); ?>
