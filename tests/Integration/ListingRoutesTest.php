<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\ListingTypes;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Models\Category;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Services\ListingService;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\Tests\Support\RestTestCase;
use Kirki\Ecommerce\Tests\Support\VisitsListingPages;

use function Kirki\Ecommerce\Framework\app;

/**
 * Category, brand and collection addresses open for active items and never hide existing WordPress content.
 */
class ListingRoutesTest extends RestTestCase
{
    use VisitsListingPages;

    /** @var array<string, string> */
    protected $extra_rules_top;

    protected function setUp(): void
    {
        parent::setUp();
        // WP_Rewrite adds the generated rules to this list and never removes them.
        $this->extra_rules_top = $GLOBALS['wp_rewrite']->extra_rules_top;
        $this->prepare_storefront();
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rewrite']->extra_rules_top = $this->extra_rules_top;
        update_option('category_base', '');
        parent::tearDown();
    }

    protected function listed_products(string $type, $item): array
    {
        $filter = app(ListingService::class)->get_product_filter($type, $item);
        $products = app(ProductService::class)->shop_page_data($filter)['products']->items()->all();
        $titles = array_map(fn($product) => $product->title, $products);
        sort($titles);

        return $titles;
    }

    public function test_active_items_have_a_page_at_a_fixed_address(): void
    {
        $this->make_category('denim');
        $this->make_brand('arden');
        $this->make_collection('winter-sale');

        $this->assertSame('listing.categories', $this->matched_route('/categories/denim'));
        $this->assertSame('listing.brands', $this->matched_route('/brands/arden/'));
        $this->assertSame('listing.collections', $this->matched_route('/collections/winter-sale?sort_by=low_to_high'));
        $this->assertSame(home_url('/categories/denim'), Url::get_listing_url(ListingTypes::CATEGORIES, 'denim'));
        $this->assertSame(home_url('/brands/arden/products/lamp'), Url::get_listing_product_url(ListingTypes::BRANDS, 'arden', 'lamp'));
    }

    public function test_wordpress_keeps_unknown_inactive_and_prefix_only_addresses(): void
    {
        $this->make_brand('closed', ['is_active' => 0]);

        foreach (['/categories/does-not-exist', '/brands/closed'] as $path) {
            $this->assertNull($this->matched_route($path), $path);
            $this->assertTrue(is_404(), $path);
            $this->assertFalse(has_filter('redirect_canonical', '__return_false'), $path);
            $this->assertSame('theme-template', $this->visit($path));
        }

        $this->assertNull($this->matched_route('/categories'));
    }

    public function test_a_published_page_keeps_its_address_and_a_draft_does_not(): void
    {
        $this->make_brand('arden');
        $parent_id = static::factory()->post->create(['post_type' => 'page', 'post_name' => 'brands', 'post_title' => 'Brands']);
        $page_id = static::factory()->post->create(['post_type' => 'page', 'post_name' => 'arden', 'post_parent' => $parent_id]);

        $this->assertNull($this->matched_route('/brands/arden'));
        $this->assertSame($page_id, get_queried_object_id());

        wp_update_post(['ID' => $page_id, 'post_status' => 'draft']);
        $this->assertSame('listing.brands', $this->matched_route('/brands/arden'));
    }

    public function test_a_blog_category_keeps_its_address_when_it_uses_the_same_base(): void
    {
        update_option('category_base', 'categories');
        create_initial_taxonomies();
        flush_rewrite_rules();
        static::factory()->category->create(['name' => 'News', 'slug' => 'news']);
        $this->make_category('news');
        $this->make_category('denim');

        $this->assertNull($this->matched_route('/categories/news'));
        $this->assertTrue(is_category('news'));
        $this->assertSame('listing.categories', $this->matched_route('/categories/denim'));
    }

    public function test_a_post_of_another_plugin_keeps_its_address(): void
    {
        register_post_type('acme_brand', ['public' => true, 'rewrite' => ['slug' => 'brands']]);
        flush_rewrite_rules();
        $this->make_brand('arden');
        $this->make_brand('nova');
        $post_id = static::factory()->post->create(['post_type' => 'acme_brand', 'post_name' => 'arden']);

        $this->assertNull($this->matched_route('/brands/arden'));
        $this->assertSame($post_id, get_queried_object_id());
        $this->assertSame('listing.brands', $this->matched_route('/brands/nova'));

        unregister_post_type('acme_brand');
    }

    public function test_an_old_rewrite_rule_of_a_removed_plugin_does_not_hide_the_page(): void
    {
        add_rewrite_rule('^brands/([^/]+)/?$', 'index.php?removed_brand=$matches[1]', 'top');
        flush_rewrite_rules();
        $this->make_brand('arden');

        $this->assertSame('listing.brands', $this->matched_route('/brands/arden'));
    }

    public function test_a_blog_post_keeps_its_address_below_its_category(): void
    {
        $this->set_permalink_structure('/%category%/%postname%/');
        create_initial_taxonomies();
        flush_rewrite_rules();
        $category_id = static::factory()->category->create(['slug' => 'brands']);
        $this->make_brand('arden');
        $this->make_brand('nova');
        static::factory()->post->create(['post_name' => 'arden', 'post_category' => [$category_id]]);

        $this->assertNull($this->matched_route('/brands/arden'));
        $this->assertTrue(is_single('arden'));
        $this->assertSame('listing.brands', $this->matched_route('/brands/nova'));
    }

    public function test_pages_work_without_pretty_permalinks(): void
    {
        $this->set_permalink_structure('');
        $this->make_brand('arden');

        $this->assertSame('listing.brands', $this->matched_route('/brands/arden'));
    }

    public function test_product_addresses_need_a_published_product(): void
    {
        $this->create_product(['title' => 'Jeans', 'slug' => 'jeans']);
        $this->create_product(['title' => 'Hidden', 'slug' => 'hidden', 'status' => ProductStatus::DRAFT]);

        $this->assertSame('listing.categories.product', $this->matched_route('/categories/unknown/products/jeans'));
        $this->assertNull($this->matched_route('/categories/unknown/products/hidden'));
        $this->assertNull($this->matched_route('/categories/unknown/products/does-not-exist'));
        $this->assertSame('shop.single', $this->matched_route('/shop/jeans'));
    }

    public function test_a_category_lists_the_products_of_all_active_categories_below_it(): void
    {
        $clothing = $this->make_category('clothing');
        $denim = $this->make_category('denim', ['parent' => $clothing]);
        $raw = $this->make_category('raw', ['parent' => $denim]);
        $hidden = $this->make_category('hidden', ['parent' => $clothing, 'is_active' => 0]);
        $below_hidden = $this->make_category('below-hidden', ['parent' => $hidden]);
        $other = $this->make_category('other');

        $this->create_product(['title' => 'Both', 'categories' => [$clothing->id, $denim->id]]);
        $this->create_product(['title' => 'Raw', 'categories' => [$raw->id]]);
        $this->create_product(['title' => 'Hidden', 'categories' => [$hidden->id]]);
        $this->create_product(['title' => 'Below', 'categories' => [$below_hidden->id]]);
        $this->create_product(['title' => 'Other', 'categories' => [$other->id]]);
        $this->create_product(['title' => 'Draft', 'categories' => [$denim->id], 'status' => ProductStatus::DRAFT]);

        $this->assertSame(['Both', 'Raw'], $this->listed_products(ListingTypes::CATEGORIES, $clothing));
        $this->assertSame(['Raw'], $this->listed_products(ListingTypes::CATEGORIES, $raw));
        $this->assertSame(['Denim'], array_column(app(ListingService::class)->get_child_links($clothing), 'label'));
        $this->assertSame(['Clothing', 'Denim'], array_column(app(ListingService::class)->get_parent_links($raw), 'label'));
        $this->assertSame(['Clothing'], array_column(app(ListingService::class)->get_parent_links($below_hidden), 'label'));
    }

    public function test_a_parent_loop_in_the_data_does_not_hang(): void
    {
        $first = $this->make_category('first');
        $second = $this->make_category('second', ['parent' => $first]);
        Category::query()->where('id', $first->id)->update(['parent_id' => $second->id]);
        $this->create_product(['title' => 'Looped', 'categories' => [$second->id]]);
        $first = Category::find($first->id);

        $this->assertSame(['Looped'], $this->listed_products(ListingTypes::CATEGORIES, $first));
        $this->assertSame(['Second'], array_column(app(ListingService::class)->get_parent_links($first), 'label'));
    }

    public function test_brands_and_collections_list_only_their_own_products(): void
    {
        $brand = $this->make_brand('arden');
        $collection = $this->make_collection('winter-sale');
        $branded = $this->create_product(['title' => 'Branded', 'brand_id' => $brand->id]);
        $collected = $this->create_product(['title' => 'Collected', 'collections' => [$collection->id]]);

        $this->assertSame(['Branded'], $this->listed_products(ListingTypes::BRANDS, $brand));
        $this->assertSame(['Collected'], $this->listed_products(ListingTypes::COLLECTIONS, $collection));

        $service = app(ListingService::class);
        $branded = Product::find($branded['id']);
        $collected = Product::find($collected['id']);
        $this->assertTrue($service->has_product(ListingTypes::BRANDS, $brand, $branded));
        $this->assertFalse($service->has_product(ListingTypes::BRANDS, $brand, $collected));
        $this->assertTrue($service->has_product(ListingTypes::COLLECTIONS, $collection, $collected));
        $this->assertFalse($service->has_product(ListingTypes::COLLECTIONS, $collection, $branded));
    }
}
