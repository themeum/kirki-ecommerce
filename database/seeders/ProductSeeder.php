<?php

namespace Kirki\Ecommerce\Database\Seeders;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Models\Collection;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Setup\Presets\PresetRepository;
use Kirki\Ecommerce\App\Setup\ProductSeeder as SampleProductSeeder;
use Kirki\Ecommerce\Framework\Database\Seeder;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;

use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Seeds the sample products of every industry from the preset location, with their categories, tags and images.
 *
 * @since 1.0.0
 */
class ProductSeeder extends Seeder
{
    /**
     * Slugs of the products that stay drafts.
     */
    const DRAFTS = ['bath-salts', 'playing-cards'];

    /**
     * Create the products of every set, then give them brands, collections and drafts.
     *
     * @since 1.0.0
     *
     * @return void
     * @throws \Exception When a products file cannot be read.
     */
    public function run(): void
    {
        $catalogs = $this->read_catalogs();
        $importer = app()->make(SampleProductSeeder::class);
        $brand_ids = array_column(SeedCatalog::get_brands(), 'id', 'set');

        foreach ($catalogs as $set => $catalog) {
            // AttributeSeeder already created every value, so the importer needs no definitions.
            $importer->run($catalog, []);

            Product::query()
                ->where_in('slug', array_column($catalog['products'], 'slug'))
                ->update(['brand_id' => $brand_ids[$set] ?? null]);
        }

        $this->fill_collections(array_merge(...array_column($catalogs, 'products')));

        Product::query()->where_in('slug', static::DRAFTS)->update(['status' => ProductStatus::DRAFT, 'published_at' => null]);

        Log::info('ProductSeeder run successfully');
    }

    /**
     * Read the products file of every industry before any product is created.
     *
     * The repository gives the "other" set for an industry with no file. A
     * merchant needs that, but here it would hide a missing file.
     *
     * @since 1.1.0
     *
     * @return array<string, array<string, mixed>> Products files keyed by set.
     * @throws \Exception When a products file cannot be read.
     */
    protected function read_catalogs()
    {
        $presets = app()->make(PresetRepository::class);
        $sets = array_keys($presets->get_industries());
        $catalogs = [];

        throw_if(empty($sets), sprintf('ProductSeeder could not read %s/presets.json', $presets->get_base_url()));

        foreach ($sets as $set) {
            $catalog = $presets->get_products($set);

            throw_if(
                $catalog === null || $catalog['set'] !== $set,
                sprintf('ProductSeeder could not read %s/%s/products.json', $presets->get_base_url(), $set)
            );

            $catalogs[$set] = $catalog;
        }

        return $catalogs;
    }

    /**
     * Put the products into the collections, chosen by ribbon and sale price.
     *
     * @since 1.1.0
     *
     * @param array<int, array<string, mixed>> $products Products of every set.
     * @return void
     */
    protected function fill_collections(array $products)
    {
        $ids = Product::query()->where_in('slug', array_column($products, 'slug'))->pluck('id', 'slug')->all();
        $members = [];

        foreach ($products as $product) {
            if (!isset($ids[$product['slug']])) {
                continue;
            }

            $ribbon = $product['ribbon']['text'] ?? null;

            if ($ribbon === 'New Arrival') {
                $members['new-arrivals'][] = $ids[$product['slug']];
            } elseif ($ribbon === 'Hot') {
                $members['best-sellers'][] = $ids[$product['slug']];
            }

            if (!empty(array_filter(array_column($product['variants'], 'sale_price')))) {
                $members['sale'][] = $ids[$product['slug']];
            }
        }

        foreach ($members as $slug => $product_ids) {
            Collection::query()->where('slug', $slug)->first()->products()->sync($product_ids);
        }
    }
}
