<?php

namespace Kirki\Ecommerce\Database\Seeders;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Models\Collection;
use Kirki\Ecommerce\Framework\Database\Seeder;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;

/**
 * Seeds the curated storefront collections.
 *
 * @since 1.0.0
 */
class CollectionSeeder extends Seeder
{
    /**
     * Seed curated collection records.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function run(): void
    {
        $collections = [
            [
                'id' => 1,
                'title' => 'New Arrivals',
                'slug' => 'new-arrivals',
                'description' => 'The latest products in every department.',
                'seo_title' => 'New Arrivals | Kirki eCommerce',
                'seo_description' => 'Shop the newest products in the store.',
                'is_active' => true,
                'ordering' => 1,
            ],
            [
                'id' => 2,
                'title' => 'Best Sellers',
                'slug' => 'best-sellers',
                'description' => 'The products that customers buy the most.',
                'seo_title' => 'Best Sellers | Kirki eCommerce',
                'seo_description' => 'Discover the most popular products in the store.',
                'is_active' => true,
                'ordering' => 2,
            ],
            [
                'id' => 3,
                'title' => 'Sale',
                'slug' => 'sale',
                'description' => 'Products with a reduced price.',
                'seo_title' => 'Sale | Kirki eCommerce',
                'seo_description' => 'Save on selected products while stocks last.',
                'is_active' => true,
                'ordering' => 3,
            ],
        ];

        Collection::query()->insert($collections);

        Log::info('CollectionSeeder run successfully');
    }
}
