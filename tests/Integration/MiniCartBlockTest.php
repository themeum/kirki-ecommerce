<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\Tests\Support\RestTestCase;
use WP_Block_Type_Registry;
use WP_REST_Request;

/**
 * Merchants can add the Mini Cart block to a page and to the site header.
 */
class MiniCartBlockTest extends RestTestCase
{
    public function test_the_editor_can_add_it_to_a_header(): void
    {
        $block = WP_Block_Type_Registry::get_instance()->get_registered('kirki-ecommerce/mini-cart');

        $this->assertTrue($block->supports['contentRole']);
        $this->assertTrue(wp_script_is($block->editor_script_handles[0], 'registered'));
        // WordPress would register the block a second time and report an error.
        $this->assertArrayNotHasKey('autoRegister', $block->supports);
    }

    public function test_a_menu_prints_it_as_a_list_item(): void
    {
        $html = do_blocks('<!-- wp:navigation --><!-- wp:kirki-ecommerce/mini-cart /--><!-- /wp:navigation -->');

        $this->assertMatchesRegularExpression('#<ul[^>]*><li class="wp-block-navigation-item">\s*<a [^>]*class="kecom-mini-cart #', preg_replace('#\s+#', ' ', $html));
    }

    public function test_the_editor_preview_and_saved_blocks_show_the_cart_link(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $request = new WP_REST_Request('GET', '/wp/v2/block-renderer/kirki-ecommerce/mini-cart');
        $request->set_param('context', 'edit');
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());
        $this->assertStringContainsString('class="kecom-mini-cart ', $response->get_data()['rendered']);
        $this->assertStringContainsString('class="kecom-mini-cart ', do_blocks('<!-- wp:kirki-ecommerce/mini-cart {"className":"x"} /-->'));
    }
}
