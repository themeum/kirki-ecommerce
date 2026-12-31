<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\Tests\Support\RestTestCase;
use Kirki\Ecommerce\Tests\Support\VisitsListingPages;
use WP_Block_Editor_Context;
use WP_Block_Type_Registry;

/**
 * The Product Category, Brand and Collection Link blocks print a link inside the Navigation block.
 */
class ListingLinkBlocksTest extends RestTestCase
{
    use VisitsListingPages;

    protected const TITLES = [
        'product-category-link' => 'Product Category Link',
        'product-brand-link' => 'Product Brand Link',
        'product-collection-link' => 'Product Collection Link',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepare_storefront();
    }

    protected function render(string $block, array $attributes): string
    {
        return do_blocks("<!-- wp:navigation --><!-- wp:kirki-ecommerce/{$block} " . wp_json_encode((object) $attributes) . ' /--><!-- /wp:navigation -->');
    }

    public function test_the_blocks_are_registered_for_the_navigation(): void
    {
        $registry = WP_Block_Type_Registry::get_instance();

        foreach (static::TITLES as $name => $title) {
            $block = $registry->get_registered("kirki-ecommerce/{$name}");

            $this->assertSame($title, $block->title);
            $this->assertSame(['core/navigation', 'core/navigation-submenu'], $block->parent);
            $this->assertArrayNotHasKey('listing', $block->attributes);
            $this->assertSame('content', $block->attributes['label']['role']);
            $this->assertTrue(wp_script_is($block->editor_script_handles[0], 'registered'));
        }

        $this->assertFalse($registry->is_registered('kirki-ecommerce/store-link'));
    }

    public function test_the_editor_lists_the_plugin_blocks_under_kirki_ecommerce(): void
    {
        $registry = WP_Block_Type_Registry::get_instance();
        $titles = array_column(get_block_categories(new WP_Block_Editor_Context()), 'title', 'slug');

        foreach (array_merge(array_keys(static::TITLES), ['mini-cart']) as $name) {
            $this->assertSame('Kirki eCommerce', $titles[$registry->get_registered("kirki-ecommerce/{$name}")->category], $name);
        }

        $this->assertArrayHasKey('design', $titles);
    }

    public function test_each_block_links_to_its_type_and_follows_changes(): void
    {
        $category = $this->make_category('denim');
        $brand = $this->make_brand('arden');
        $collection = $this->make_collection('winter-sale', ['title' => 'Winter Sale']);

        $this->assertStringContainsString('href="' . home_url('/categories/denim') . '"', $this->render('product-category-link', ['id' => $category->id]));
        $this->assertStringContainsString('href="' . home_url('/brands/arden') . '"', $this->render('product-brand-link', ['id' => $brand->id]));

        $html = $this->render('product-collection-link', ['id' => $collection->id]);
        $this->assertMatchesRegularExpression('#<ul[^>]*><li [^>]*wp-block-navigation-item[^>]*><a class="wp-block-navigation-item__content" href="[^"]+/collections/winter-sale"><span class="wp-block-navigation-item__label">Winter Sale</span></a></li></ul>#', $html);

        $collection->update(['slug' => 'summer-sale', 'title' => 'Summer Sale']);
        $this->assertStringContainsString('/collections/summer-sale"><span class="wp-block-navigation-item__label">Summer Sale<', $this->render('product-collection-link', ['id' => $collection->id]));
    }

    public function test_an_own_label_stays_and_is_escaped(): void
    {
        $brand = $this->make_brand('arden');
        $brand->update(['name' => 'New name']);

        $html = $this->render('product-brand-link', ['id' => $brand->id, 'label' => 'Sale <script>alert(1)</script>']);

        $this->assertStringContainsString('Sale &lt;script&gt;alert(1)&lt;/script&gt;</span>', $html);
        $this->assertStringNotContainsString('New name', $html);
    }

    public function test_the_blocks_print_nothing_without_an_available_item(): void
    {
        $inactive = $this->make_brand('closed', ['is_active' => 0]);
        $deleted = $this->make_brand('gone');
        $deleted_id = $deleted->id;
        $deleted->delete();

        foreach (array_keys(static::TITLES) as $block) {
            $this->assertStringNotContainsString('wp-block-navigation-link', $this->render($block, []), $block);
        }

        foreach ([['id' => $inactive->id], ['id' => $deleted_id], ['id' => 'x', 'label' => ['y']]] as $attributes) {
            $this->assertStringNotContainsString('wp-block-navigation-link', $this->render('product-brand-link', $attributes), wp_json_encode($attributes));
        }
    }
}
