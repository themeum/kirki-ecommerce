<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\BulkActions;
use Kirki\Ecommerce\App\Models\Category;
use Kirki\Ecommerce\Tests\Support\ListsHaveRecords;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

class CategoryApiTest extends RestTestCase
{
    use ListsHaveRecords;

    /**
     * Category id for the current test.
     *
     * @var mixed
     * @since 1.0.0
     */
    protected $category_id;

    /**
     * Create category returns 201 and persists.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_create_category_returns_201_and_persists(): void
    {
        $response = $this->request('POST', 'categories', [
            'name' => 'Electronics',
            'slug' => 'electronics',
            'description' => 'Electronic products',
            'is_active' => true,
        ]);

        $payload = $this->assert_api_success($response, 201);
        $this->assertArrayHasKey('id', $payload['data']);
        $this->assertEquals('Electronics', $payload['data']['name']);
        $this->assertEquals('electronics', $payload['data']['slug']);
        $this->assertTrue($payload['data']['is_active']);

        $this->category_id = $payload['data']['id'];
    }

    /**
     * Show category returns resource.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_show_category_returns_resource(): void
    {
        $this->category_id = $this->create_category()['id'];

        $response = $this->request('GET', 'categories/' . $this->category_id);
        $payload = $this->assert_api_success($response);

        $this->assertEquals($this->category_id, $payload['data']['id']);
        $this->assertEquals('Test Category', $payload['data']['name']);
    }

    /**
     * Update category changes fields.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_update_category_changes_fields(): void
    {
        $this->category_id = $this->create_category()['id'];

        $response = $this->request('PUT', 'categories/' . $this->category_id, [
            'id' => $this->category_id,
            'name' => 'Updated Category',
            'slug' => 'updated-category',
            'description' => 'Updated description',
            'is_active' => false,
        ]);

        $payload = $this->assert_api_success($response);
        $this->assertEquals('Updated Category', $payload['data']['name']);
        $this->assertEquals('updated-category', $payload['data']['slug']);
        $this->assertFalse($payload['data']['is_active']);
    }

    /**
     * Delete category removes record.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_delete_category_removes_record(): void
    {
        $this->category_id = $this->create_category()['id'];

        $response = $this->request('DELETE', 'categories/' . $this->category_id);
        $payload = $this->assert_api_success($response);

        $this->assertTrue($payload['data']);
    }

    /**
     * Show deleted category returns 404.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_show_deleted_category_returns_404(): void
    {
        $this->category_id = $this->create_category()['id'];
        $this->request('DELETE', 'categories/' . $this->category_id);

        $response = $this->request('GET', 'categories/' . $this->category_id);
        $this->assert_api_error($response, 404);
    }

    /**
     * Create category validation fails without name.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_create_category_validation_fails_without_name(): void
    {
        $response = $this->request('POST', 'categories', [
            'slug' => 'no-name-category',
        ]);

        $this->assert_validation_error($response);
    }

    /**
     * Unauthenticated request returns 401.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_unauthenticated_request_returns_401(): void
    {
        $this->logout();

        $response = $this->request('GET', 'categories');
        $this->assert_api_error($response, 401);
    }

    /**
     * List categories returns paginated results.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_list_categories_returns_paginated_results(): void
    {
        $this->create_category(['name' => 'Category Alpha', 'slug' => 'category-alpha']);
        $this->create_category(['name' => 'Category Beta', 'slug' => 'category-beta']);

        $response = $this->request('GET', 'categories', [
            'page' => 1,
            'limit' => 10,
        ]);

        $payload = $this->assert_api_success($response);
        $this->assertArrayHasKey('results', $payload['data']);
        $this->assertArrayHasKey('total', $payload['data']);
        $this->assertGreaterThanOrEqual(2, $payload['data']['total']);
        $this->assertNotEmpty($payload['data']['results']);
    }

    /**
     * Bulk action on categories.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_bulk_action_on_categories(): void
    {
        $first = $this->create_category(['name' => 'Bulk One', 'slug' => 'bulk-one']);
        $second = $this->create_category(['name' => 'Bulk Two', 'slug' => 'bulk-two']);

        $response = $this->request('POST', 'categories/bulk', [
            'action' => BulkActions::DELETE,
            'ids' => [$first['id'], $second['id']],
        ]);

        $payload = $this->assert_api_success($response);
        $this->assertTrue($payload['data']);

        $check = $this->request('GET', 'categories/' . $first['id']);
        $this->assert_api_error($check, 404);
    }

    /**
     * Create category.
     * @param array $overrides Overrides.
     *
     * @return array
     * @since 1.0.0
     */
    protected function create_category(array $overrides = []): array
    {
        $response = $this->request('POST', 'categories', array_merge([
            'name' => 'Test Category',
            'slug' => 'test-category-' . wp_generate_password(6, false),
            'description' => 'Test description',
        ], $overrides));

        $payload = $this->assert_api_success($response, 201);

        return $payload['data'];
    }

    /**
     * List categories reports whether the table holds any record.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_list_categories_reports_has_records(): void
    {
        Category::query()->delete();

        $this->assertFalse($this->list_has_records('categories'));

        $this->create_category(['name' => 'Has Records Category', 'slug' => 'has-records-category-' . wp_generate_password(6, false)]);

        $this->assertTrue($this->list_has_records('categories'));
    }

    /**
     * List categories keeps has_records true when a search matches nothing.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_list_categories_has_records_ignores_search(): void
    {
        $this->create_category(['name' => 'Has Records Category', 'slug' => 'has-records-category-' . wp_generate_password(6, false)]);

        $response = $this->request('GET', 'categories', ['search' => 'no-such-record-zzz']);
        $payload = $this->assert_api_success($response);

        $this->assertSame(0, $payload['data']['total']);
        $this->assertTrue($payload['data']['has_records']);
    }

    /**
     * An active category has its page address; an inactive one has none.
     *
     * @return void
     * @since 1.2.0
     */
    public function test_category_has_its_page_address_only_when_active(): void
    {
        $this->set_permalink_structure('/%postname%/');
        $active = $this->create_category(['name' => 'Open Page', 'slug' => 'open-page', 'is_active' => true]);
        $inactive = $this->create_category(['name' => 'Closed Page', 'slug' => 'closed-page', 'is_active' => false]);

        $this->assertSame(home_url('/categories/open-page'), $this->assert_api_success($this->request('GET', 'categories/' . $active['id']))['data']['url']);
        $this->assertNull($this->assert_api_success($this->request('GET', 'categories/' . $inactive['id']))['data']['url']);

        $rows = array_column($this->assert_api_success($this->request('GET', 'categories', ['search' => 'Page']))['data']['results'], 'url', 'slug');
        $this->assertSame(home_url('/categories/open-page'), $rows['open-page']);
        $this->assertNull($rows['closed-page']);
    }
}
