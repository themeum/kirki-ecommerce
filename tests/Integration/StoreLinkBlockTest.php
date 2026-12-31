<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\Tests\Support\RestTestCase;
use Kirki\Ecommerce\Tests\Support\VisitsListingPages;
use WP_Block_Editor_Context;
use WP_Block_Type_Registry;

/**
 * The Store Link block prints a link to a category, brand or collection inside the Navigation block.
 */
class StoreLinkBlockTest extends RestTestCase
{
    use VisitsListingPages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepare_storefront();
    }

    protected function render(array $attributes): string
    {
        return do_blocks('<!-- wp:navigation --><!-- wp:kirki-ecommerce/store-link ' . wp_json_encode($attributes) . ' /--><!-- /wp:navigation -->');
    }

    public function test_the_block_is_registered_for_the_navigation(): void
    {
        $block = WP_Block_Type_Registry::get_instance()->get_registered('kirki-ecommerce/store-link');

        $this->assertSame(['core/navigation', 'core/navigation-submenu'], $block->parent);
        $this->assertSame(['categories', 'brands', 'collections'], $block->attributes['listing']['enum']);
        $this->assertSame('content', $block->attributes['label']['role']);
        $this->assertTrue(wp_script_is($block->editor_script_handles[0], 'registered'));
    }

    public function test_the_editor_lists_the_plugin_blocks_under_kirki_ecommerce(): void
    {
        $registry = WP_Block_Type_Registry::get_instance();
        $titles = array_column(get_block_categories(new WP_Block_Editor_Context()), 'title', 'slug');

        $this->assertSame('Kirki eCommerce', $titles[$registry->get_registered('kirki-ecommerce/store-link')->category]);
        $this->assertSame('Kirki eCommerce', $titles[$registry->get_registered('kirki-ecommerce/mini-cart')->category]);
        $this->assertArrayHasKey('design', $titles);
    }

    public function test_it_links_to_each_type_and_follows_changes(): void
    {
        $category = $this->make_category('denim');
        $brand = $this->make_brand('arden');
        $collection = $this->make_collection('winter-sale', ['title' => 'Winter Sale']);

        // Categories are the default type, so the editor does not save it.
        $this->assertStringContainsString('href="' . home_url('/categories/denim') . '"', $this->render(['id' => $category->id]));
        $this->assertStringContainsString('href="' . home_url('/brands/arden') . '"', $this->render(['listing' => 'brands', 'id' => $brand->id]));

        $link = ['listing' => 'collections', 'id' => $collection->id];
        $html = $this->render($link);
        $this->assertMatchesRegularExpression('#<ul[^>]*><li [^>]*wp-block-navigation-item[^>]*><a class="wp-block-navigation-item__content" href="[^"]+/collections/winter-sale"><span class="wp-block-navigation-item__label">Winter Sale</span></a></li></ul>#', $html);

        $collection->update(['slug' => 'summer-sale', 'title' => 'Summer Sale']);
        $this->assertStringContainsString('/collections/summer-sale"><span class="wp-block-navigation-item__label">Summer Sale<', $this->render($link));
    }

    public function test_an_own_label_stays_and_is_escaped(): void
    {
        $brand = $this->make_brand('arden');
        $link = ['listing' => 'brands', 'id' => $brand->id, 'label' => 'Sale <script>alert(1)</script>'];
        $brand->update(['name' => 'New name']);

        $html = $this->render($link);

        $this->assertStringContainsString('Sale &lt;script&gt;alert(1)&lt;/script&gt;</span>', $html);
        $this->assertStringNotContainsString('New name', $html);
    }

    public function test_it_prints_nothing_without_an_available_item(): void
    {
        $inactive = $this->make_brand('closed', ['is_active' => 0]);
        $deleted = $this->make_brand('gone');
        $deleted_id = $deleted->id;
        $deleted->delete();

        foreach ([[], ['listing' => 'brands', 'id' => $inactive->id], ['listing' => 'brands', 'id' => $deleted_id], ['listing' => 'wrong', 'id' => 1], ['id' => 'x', 'label' => ['y']]] as $attributes) {
            $this->assertStringNotContainsString('wp-block-navigation-link', $this->render($attributes), wp_json_encode($attributes));
        }
    }
}
