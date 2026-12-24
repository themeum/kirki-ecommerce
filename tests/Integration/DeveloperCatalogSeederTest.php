<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Exception;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Models\Attribute;
use Kirki\Ecommerce\App\Models\AttributeValue;
use Kirki\Ecommerce\App\Models\Brand;
use Kirki\Ecommerce\App\Models\Category;
use Kirki\Ecommerce\App\Models\Collection;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Models\Tag;
use Kirki\Ecommerce\App\Models\Variant;
use Kirki\Ecommerce\App\Setup\MediaImporter;
use Kirki\Ecommerce\App\Setup\Presets\PresetRepository;
use Kirki\Ecommerce\Database\Seeders\AttributeSeeder;
use Kirki\Ecommerce\Database\Seeders\BrandSeeder;
use Kirki\Ecommerce\Database\Seeders\CollectionSeeder;
use Kirki\Ecommerce\Database\Seeders\ProductSeeder;
use Kirki\Ecommerce\Tests\Support\RefreshesAppSingletons;
use Kirki\Ecommerce\Tests\Support\ServesPresetData;
use WP_UnitTestCase;

/**
 * Covers the developer seeders that read the catalog from the preset location.
 */
class DeveloperCatalogSeederTest extends WP_UnitTestCase
{
    use RefreshesAppSingletons;
    use ServesPresetData;

    const SETS = ['fashion-and-apparel', 'toys-games-and-hobbies'];

    /**
     * Start from an empty catalog, as an administrator.
     *
     * The seeding command turns foreign key checks off and a test does not, so the products need a real author.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->clear_catalog();
        static::forget_singleton(PresetRepository::class);
        wp_set_current_user(static::factory()->user->create(['role' => 'administrator']));
    }

    /**
     * Delete the seeded rows and commit the deletion.
     *
     * Creating a product opens a transaction of its own, which commits the
     * test's transaction, so the rows survive the rollback.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        global $wpdb;

        parent::tearDown();

        $this->clear_catalog();
        $wpdb->query('COMMIT');
        static::forget_singleton(PresetRepository::class);
    }

    /**
     * Delete every catalog row and every imported image.
     *
     * @return void
     */
    protected function clear_catalog(): void
    {
        foreach ([Variant::class, Product::class, Category::class, Tag::class, AttributeValue::class, Attribute::class, Brand::class, Collection::class] as $model) {
            $model::query()->delete();
        }

        foreach (get_posts(['post_type' => 'attachment', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => MediaImporter::SOURCE_META_KEY]) as $attachment_id) {
            wp_delete_attachment($attachment_id, true);
        }
    }

    /**
     * Serve the real preset data, cut down to two industries.
     *
     * @param array<string, mixed> $overrides Replies by path.
     * @return array<string, mixed> The presets that are served.
     */
    protected function serve_two_sets(array $overrides = []): array
    {
        $file = dirname(__DIR__, 2) . '/resources/data/preconfigured-data/presets.json';
        $presets = json_decode(file_get_contents($file), true);
        $presets['industries'] = array_intersect_key($presets['industries'], array_flip(static::SETS));

        $this->serve_preset_data(array_merge(['presets.json' => $presets], $overrides));

        return $presets;
    }

    /**
     * Get the products of the two served sets.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function source_products(): array
    {
        $repository = new PresetRepository();

        return array_merge(...array_map(fn($set) => $repository->get_products($set)['products'], static::SETS));
    }

    public function test_attributes_hold_the_values_of_every_definition_once(): void
    {
        $presets = $this->serve_two_sets();
        $expected = [];

        foreach (array_merge([$presets['common']], array_values($presets['industries'])) as $group) {
            foreach ($group['attributes'] as $attribute) {
                foreach ($attribute['values'] as $value) {
                    $expected[$attribute['slug']][$value['value']] = $value['color'] ?? null;
                }
            }
        }

        (new AttributeSeeder())->run();

        $this->assertSame(count($expected), Attribute::query()->count());

        foreach ($expected as $slug => $values) {
            $attribute = Attribute::query()->where('slug', $slug)->first();
            $this->assertEqualsCanonicalizing($values, $attribute->values()->pluck('color', 'value')->all(), $slug);
        }
    }

    public function test_products_of_every_set_get_brand_collections_and_drafts(): void
    {
        $this->serve_two_sets();
        $products = $this->source_products();

        (new CollectionSeeder())->run();
        (new AttributeSeeder())->run();
        $values = AttributeValue::query()->count();
        (new BrandSeeder())->run();
        (new ProductSeeder())->run();

        $this->assertSame(count($products), Product::query()->count());
        $this->assertSame($values, AttributeValue::query()->count());

        $toy = Product::query()->where('slug', 'wooden-chess-set')->first();
        $this->assertSame('Pinewood Play', Brand::find($toy->brand_id)->name);
        $this->assertGreaterThan(0, $toy->media()->count());

        $on_sale = array_filter($products, fn($product) => array_filter(array_column($product['variants'], 'sale_price')));
        $this->assertEqualsCanonicalizing(
            array_column($on_sale, 'slug'),
            Collection::query()->where('slug', 'sale')->first()->products()->pluck('slug')->all()
        );

        $drafts = Product::query()->where('status', ProductStatus::DRAFT)->pluck('slug')->all();
        $this->assertSame(['playing-cards'], $drafts);
    }

    public function test_a_missing_products_file_stops_before_any_product(): void
    {
        $this->serve_two_sets(['toys-games-and-hobbies/products.json' => 404]);

        try {
            (new ProductSeeder())->run();
            $this->fail('ProductSeeder must stop when a products file is missing.');
        } catch (Exception $exception) {
            $this->assertStringContainsString('toys-games-and-hobbies', $exception->getMessage());
        }

        $this->assertSame(0, Product::query()->count());
    }

    public function test_unreadable_presets_stop_the_attributes(): void
    {
        $this->serve_preset_data(['presets.json' => 500]);

        $this->expectExceptionMessage('presets.json');

        (new AttributeSeeder())->run();
    }
}
