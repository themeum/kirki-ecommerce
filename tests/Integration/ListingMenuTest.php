<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Services\ListingService;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\AddListingMenuBoxes;
use Kirki\Ecommerce\Tests\Support\RestTestCase;
use Kirki\Ecommerce\Tests\Support\VisitsListingPages;

/**
 * Classic menus can link to category, brand and collection pages, and the links follow the item.
 */
class ListingMenuTest extends RestTestCase
{
    use VisitsListingPages;

    /**
     * @var int
     */
    protected $menu_id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepare_storefront();
        $this->menu_id = wp_create_nav_menu('Main ' . uniqid());
    }

    protected function tearDown(): void
    {
        set_current_screen('front');
        parent::tearDown();
    }

    protected function save_link(string $url, int $item_id = 0, string $title = 'Link'): int
    {
        return wp_update_nav_menu_item($this->menu_id, $item_id, [
            'menu-item-type' => 'custom',
            'menu-item-title' => $title,
            'menu-item-url' => $url,
            'menu-item-status' => 'publish',
        ]);
    }

    protected function site_menu(): string
    {
        return (string) wp_nav_menu(['menu' => $this->menu_id, 'echo' => false, 'fallback_cb' => false]);
    }

    protected function boxes(): array
    {
        require_once ABSPATH . 'wp-admin/includes/template.php';
        global $wp_meta_boxes;
        $wp_meta_boxes = [];
        (new AddListingMenuBoxes())->handle();
        $html = [];

        foreach ($wp_meta_boxes['nav-menus']['side']['default'] as $id => $box) {
            ob_start();
            $box['callback']();
            $html[$id] = (string) ob_get_clean();
        }

        return $html;
    }

    public function test_the_boxes_list_the_active_items_by_name(): void
    {
        $this->make_category('jeans');
        $this->make_category('denim', ['name' => 'Denim <b>']);
        $this->make_category('hidden', ['is_active' => 0]);
        $this->make_brand('arden');

        $boxes = $this->boxes();
        $this->assertSame(['kirki-ecommerce-categories', 'kirki-ecommerce-brands', 'kirki-ecommerce-collections'], array_keys($boxes));

        $categories = $boxes['kirki-ecommerce-categories'];
        $this->assertStringContainsString('value="' . home_url('/categories/denim') . '"', $categories);
        $this->assertStringContainsString('value="Denim &lt;b&gt;"', $categories);
        $this->assertLessThan(strpos($categories, 'Jeans'), strpos($categories, 'Denim'));
        $this->assertStringNotContainsString('Hidden', $categories);
        $this->assertStringContainsString('No items.', $boxes['kirki-ecommerce-collections']);

        preg_match_all('/menu-item\[(-\d+)\]\[menu-item-url\]/', implode('', $boxes), $numbers);
        $this->assertSame(['-1', '-2', '-3'], $numbers[1]);
    }

    public function test_an_item_from_a_box_is_saved_as_a_connected_link(): void
    {
        require_once ABSPATH . 'wp-admin/includes/nav-menu.php';
        $denim = $this->make_category('denim');

        // The values that the menu editor script sends for a selected item.
        $ids = wp_save_nav_menu_items($this->menu_id, [-1 => [
            'menu-item-object-id' => '-1',
            'menu-item-db-id' => '0',
            'menu-item-type' => 'custom',
            'menu-item-title' => 'Denim',
            'menu-item-url' => home_url('/categories/denim'),
        ]]);
        wp_publish_post($ids[0]);

        $this->assertSame('categories:' . $denim->id, get_post_meta($ids[0], ListingService::MENU_ITEM_META, true));
        $this->assertStringContainsString('<a href="' . home_url('/categories/denim') . '">Denim</a>', $this->site_menu());
    }

    public function test_a_pasted_address_follows_a_slug_change(): void
    {
        $denim = $this->make_category('denim');
        $arden = $this->make_brand('arden');
        $this->save_link(home_url('/categories/denim/'));
        $this->save_link('/brands/arden');

        $denim->update(['slug' => 'jeans']);
        $arden->update(['slug' => 'arden-home']);
        $menu = $this->site_menu();

        $this->assertStringContainsString('href="' . home_url('/categories/jeans') . '"', $menu);
        $this->assertStringContainsString('href="' . home_url('/brands/arden-home') . '"', $menu);
        $this->assertStringNotContainsString('/categories/denim', $menu);
    }

    public function test_a_deleted_item_is_hidden_and_marked_in_the_editor(): void
    {
        $brand = $this->make_brand('arden');
        $item_id = $this->save_link(home_url('/brands/arden'));
        $brand->delete();

        $this->assertStringNotContainsString('/brands/arden', $this->site_menu());

        set_current_screen('nav-menus');
        $this->assertTrue(wp_get_nav_menu_items($this->menu_id)[0]->_invalid);
        set_current_screen('front');

        // The editor sends the address again when the merchant saves the menu.
        $this->save_link(home_url('/brands/arden'), $item_id);
        $this->assertStringNotContainsString('/brands/arden', $this->site_menu());
    }

    public function test_an_inactive_item_comes_back_when_it_is_active_again(): void
    {
        $collection = $this->make_collection('winter-sale');
        $item_id = $this->save_link(home_url('/collections/winter-sale'));
        $collection->update(['slug' => 'summer-sale', 'is_active' => 0]);
        $this->save_link(home_url('/collections/winter-sale'), $item_id);
        $this->assertStringNotContainsString('/collections/', $this->site_menu());

        $collection->update(['is_active' => 1]);
        $this->assertStringContainsString('/collections/summer-sale', $this->site_menu());
    }

    public function test_a_changed_address_ends_the_connection(): void
    {
        $this->make_brand('arden');
        $item_id = $this->save_link(home_url('/brands/arden'));
        $this->save_link('https://example.com', $item_id);

        $this->assertSame('', get_post_meta($item_id, ListingService::MENU_ITEM_META, true));
        $this->assertStringContainsString('href="https://example.com"', $this->site_menu());
    }

    public function test_other_links_do_not_change(): void
    {
        $this->make_brand('arden');
        $links = ['https://other.test/brands/arden', home_url('/brands/unknown'), home_url('/brands/arden/products/lamp'), home_url('/about/arden'), '#top'];

        foreach ($links as $link) {
            $this->assertSame('', get_post_meta($this->save_link($link), ListingService::MENU_ITEM_META, true), $link);
        }

        $this->assertSame($links, wp_list_pluck(wp_get_nav_menu_items($this->menu_id), 'url'));
    }

    public function test_a_wordpress_page_at_the_address_is_not_connected(): void
    {
        $this->make_brand('arden');
        $parent = static::factory()->post->create(['post_type' => 'page', 'post_name' => 'brands']);
        static::factory()->post->create(['post_type' => 'page', 'post_name' => 'arden', 'post_parent' => $parent]);

        $this->assertSame('', get_post_meta($this->save_link(home_url('/brands/arden')), ListingService::MENU_ITEM_META, true));
    }
}
