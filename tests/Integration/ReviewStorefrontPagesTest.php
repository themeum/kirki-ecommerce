<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Http\Controllers\Site\AccountController;
use Kirki\Ecommerce\App\Http\Controllers\Site\SiteController;
use Kirki\Ecommerce\App\Http\Middlewares\SiteAuthMiddleware;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\App\Services\OrderActivityService;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\App\Supports\ProductJsonLd;
use Kirki\Ecommerce\App\Resources\Product\ProductResource;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Routing\CurrentRoute;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\include_view;

/**
 * The shop, the product page and the account pages show ratings, reviews and the right review action.
 */
class ReviewStorefrontPagesTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /** @var int */
    protected $product_id;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $this->product_id = (int) $this->create_product(['title' => 'Wooden Lamp', 'status' => ProductStatus::PUBLISHED])['id'];
        $this->logout();
    }

    protected function render(string $view, array $data): string
    {
        ob_start();
        include_view($view, $data);

        return (string) ob_get_clean();
    }

    protected function section(): string
    {
        $data = app(ReviewService::class)->storefront_section(Product::find($this->product_id), get_current_user_id());

        return $data === null ? '' : $this->render('site.reviews.section', $data);
    }

    protected function login_as_shopper(): int
    {
        $user_id = $this->create_shopper();
        wp_set_current_user($user_id);

        return $user_id;
    }

    protected function shop_html(): string
    {
        return $this->assert_api_success($this->request('GET', 'shop/products', ['format' => 'html']))['data']['items'];
    }

    public function test_shop_card_shows_stars_and_count_only_with_published_reviews(): void
    {
        $this->make_review($this->product_id, ['status' => ReviewStatus::PENDING]);
        $this->assertStringNotContainsString('kecom-stars', $this->shop_html());

        $this->make_review($this->product_id, ['rating' => 5]);
        $this->make_review($this->product_id, ['rating' => 4]);
        $html = $this->shop_html();
        $this->assertStringContainsString('Rated 4.5 out of 5 from 2 reviews', $html);
        $this->assertStringContainsString('(2)', $html);
        $this->assertStringContainsString('width: 90%', $html);

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->assertStringNotContainsString('kecom-stars', $this->shop_html());
    }

    public function test_structured_data_rating_follows_the_published_reviews(): void
    {
        $json_ld = fn() => ProductJsonLd::build([], ProductResource::make(
            Product::with(['brand', 'currency', 'categories', 'tags', 'collections', 'attributes', 'attribute_values', 'variants.attribute_values', 'media'])
                ->where('id', $this->product_id)
                ->first()
        ));

        $this->make_review($this->product_id, ['rating' => 1, 'status' => ReviewStatus::PENDING]);
        $this->assertArrayNotHasKey('aggregateRating', $json_ld());

        $this->make_review($this->product_id, ['rating' => 5]);
        $this->make_review($this->product_id, ['rating' => 4]);
        $this->assertSame(
            ['@type' => 'AggregateRating', 'ratingValue' => 4.5, 'reviewCount' => 2, 'bestRating' => 5, 'worstRating' => 1],
            $json_ld()['aggregateRating']
        );
        $this->assertArrayNotHasKey('review', $json_ld());

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->assertArrayNotHasKey('aggregateRating', $json_ld());
    }

    public function test_section_shows_five_published_reviews_with_store_replies(): void
    {
        Settings::update('general.store_name', 'Corner Shop');

        foreach (range(1, 6) as $number) {
            $review = $this->make_review($this->product_id, ['title' => 'Published ' . $number, 'is_verified' => true]);
        }

        $this->make_review($this->product_id, ['title' => 'Secret pending', 'status' => ReviewStatus::PENDING]);
        $admin_id = $this->create_shopper(['role' => 'administrator', 'display_name' => 'Hidden Admin']);
        ReviewReply::create(['review_id' => $review->id, 'user_id' => $admin_id, 'content' => 'Thank you for the feedback.']);

        $html = $this->section();

        $this->assertSame(5, substr_count($html, '<article'));
        $this->assertStringContainsString('Published 6', $html);
        $this->assertStringNotContainsString('Published 1<', $html);
        $this->assertStringNotContainsString('Secret pending', $html);
        $this->assertStringContainsString('Verified purchase', $html);
        $this->assertStringContainsString('Reply from Corner Shop', $html);
        $this->assertStringNotContainsString('Hidden Admin', $html);
        $this->assertStringNotContainsString('Critical', $html);
        $this->assertStringNotContainsString('kecom-reviews-sort', $html);
        $this->assertStringNotContainsString('setFilter', $html);
        $this->assertStringContainsString('kecom-reviews-bar-fill', $html);
    }

    public function test_section_prints_review_text_as_plain_text(): void
    {
        $this->make_review($this->product_id, ['title' => '<b>Bold</b>', 'content' => '<script>alert(1)</script>']);

        $html = $this->section();

        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt;', $html);
        $this->assertStringContainsString('Read more', $html);
        $this->assertStringContainsString("'Read less'", $html);
    }

    public function test_section_without_reviews_and_with_reviews_off(): void
    {
        $html = $this->section();
        $this->assertStringContainsString('No reviews yet', $html);
        $this->assertStringContainsString('Be the first to review this product.', $html);
        $this->assertStringNotContainsString('kecom-stars', $html);
        $this->assertStringNotContainsString('kecom-reviews-bars', $html);

        $this->make_review($this->product_id);
        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->assertSame('', $this->section());
    }

    public function test_section_action_fits_the_visitor(): void
    {
        $html = $this->section();
        $this->assertStringContainsString('Write a review', $html);
        $this->assertStringContainsString('wp-login.php?redirect_to=', $html);
        $this->assertStringContainsString('write_review%3D1', $html);
        $this->assertStringNotContainsString('data-write-review', $html);

        $user_id = $this->login_as_shopper();
        $html = $this->section();
        $this->assertStringNotContainsString('Write a review', $html);
        $this->assertStringNotContainsString('kecom-reviews-note', $html);

        $order = $this->create_order_for_user($user_id, [$this->product_id], ['fulfillment_status' => FulfillmentStatus::SHIPPED]);
        $html = $this->section();
        $this->assertStringContainsString('once your order is delivered', $html);
        $this->assertStringContainsString($order->order_number, $html);

        $order->update(['fulfillment_status' => FulfillmentStatus::DELIVERED]);
        $this->assertStringContainsString('data-write-review', $this->section());

        $this->login_as_shopper();
        $this->configure_reviews(['review_permission' => 'logged_in']);
        $this->assertStringContainsString('data-write-review', $this->section());
    }

    public function test_own_review_shows_its_store_reply(): void
    {
        $user_id = $this->login_as_shopper();
        $own = $this->make_review($this->product_id, ['title' => 'My review', 'user_id' => $user_id]);
        ReviewReply::create(['review_id' => $own->id, 'content' => 'Thanks for the review']);

        ReviewReply::create(['review_id' => $own->id, 'author_type' => 'customer', 'content' => 'My follow-up']);
        Settings::update('general.store_name', '');

        $html = $this->section();
        $this->assertStringContainsString('Thanks for the review', $html);
        $this->assertStringContainsString('Reply from the store', $html);
        $this->assertStringContainsString('Your reply', $html);
        $this->assertStringContainsString('Reply to the store', $html);
        $this->assertSame(1, substr_count($html, 'Reply options'));
        $this->assertLessThan(strpos($html, 'My follow-up'), strpos($html, 'Thanks for the review'));

        $this->login_as_shopper();
        $html = $this->section();
        $this->assertStringContainsString('Reply from Reviewer', $html);
        $this->assertStringNotContainsString('Your reply', $html);
        $this->assertStringNotContainsString('editReply(', $html);
    }

    public function test_own_review_shows_once_and_apart_from_the_list(): void
    {
        $user_id = $this->login_as_shopper();
        $this->make_review($this->product_id, ['title' => 'Other review']);
        $own = $this->make_review($this->product_id, ['title' => 'My review', 'user_id' => $user_id]);

        $html = $this->section();
        $this->assertSame(1, substr_count($html, '>My review<'));
        $this->assertStringContainsString('Your review<', $html);
        $this->assertStringContainsString('ownReview(', $html);
        $this->assertStringNotContainsString('data-write-review', $html);
        $this->assertStringNotContainsString('Write a review', $html);
        $this->assertStringNotContainsString('<dialog class="kecom-modal-content kecom-modal-content-sm', $html);
        $this->assertStringContainsString("x-on:click=\"openForm('reply')\"", $html);
        $this->assertStringContainsString('Based on 2 reviews', $html);

        $set = fn($values) => Review::where('id', $own->id)->update($values);
        $set(['status' => ReviewStatus::PENDING]);
        $html = $this->section();
        $this->assertStringContainsString('Waiting for approval', $html);
        $this->assertStringContainsString('Based on 1 review', $html);
        $this->assertStringNotContainsString("x-on:click=\"openForm('reply')\"", $html);

        $this->assertStringContainsString("x-on:click=\"openForm('delete')\"", $html);
        $this->assertStringNotContainsString('Edited on', $html);

        $set(['status' => ReviewStatus::SPAM, 'updated_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS)]);
        $html = $this->section();
        $this->assertStringContainsString('Not published', $html);
        $this->assertStringNotContainsString('Edited on', $html);
        $this->assertStringNotContainsString("x-on:click=\"openForm('delete')\"", $html);
        $this->assertStringContainsString("x-on:click=\"openForm('edit')\"", $html);

        $this->login_as_shopper();
        $this->assertStringNotContainsString('My review', $this->section());
    }

    public function test_rating_only_reviews_come_last_in_most_recent(): void
    {
        $this->make_review($this->product_id, ['title' => 'Written review', 'content' => null, 'rating' => 4]);
        $this->make_review($this->product_id, ['title' => null, 'content' => null, 'rating' => 2]);

        $html = $this->section();
        $this->assertStringNotContainsString('Rating only, no written review', $html);
        $this->assertStringContainsString('Based on 2 reviews', $html);

        $ratings = fn($params) => array_column(
            $this->assert_api_success($this->request('GET', "products/{$this->product_id}/reviews", $params))['data']['reviews']['results'],
            'rating'
        );
        $this->assertSame([4, 2], $ratings([]));
        $this->assertSame([2, 4], $ratings(['sort_by' => 'rating', 'sort_order' => 'asc']));
    }

    public function test_list_answers_the_next_page_as_html(): void
    {
        $user_id = $this->login_as_shopper();

        foreach (range(1, 7) as $number) {
            $this->make_review($this->product_id, ['title' => 'Title ' . $number]);
        }

        $this->make_review($this->product_id, ['title' => 'My review', 'user_id' => $user_id]);
        $read = fn($params) => $this->assert_api_success($this->request('GET', "products/{$this->product_id}/reviews", $params))['data']['reviews'];

        $page = $read(['format' => 'html', 'limit' => 5, 'page' => 2]);
        $this->assertSame(2, substr_count($page['results'], '<article'));
        $this->assertStringContainsString('Title 1', $page['results']);
        $this->assertSame(7, $page['total']);
        $this->assertFalse($page['has_more_pages']);

        $first = $read(['format' => 'html', 'limit' => 5]);
        $this->assertTrue($first['has_more_pages']);
        $this->assertStringNotContainsString('My review', $first['results']);

        $this->assertSame(8, $read([])['total']);
    }

    public function test_order_rows_show_the_review_action(): void
    {
        $user_id = $this->login_as_shopper();
        $order = $this->create_order_for_user($user_id, [$this->product_id], ['fulfillment_status' => FulfillmentStatus::SHIPPED]);
        $rows = fn() => $this->assert_api_success($this->request('GET', 'account/orders', ['format' => 'html']))['data']['results'];

        $this->assertStringNotContainsString('Review', $rows());

        $order->update(['fulfillment_status' => FulfillmentStatus::DELIVERED, 'delivered_at' => gmdate('Y-m-d H:i:s')]);
        $this->assertStringContainsString('Write a Review', $rows());

        $this->make_review($this->product_id, ['user_id' => $user_id, 'rating' => 4]);
        $html = $rows();
        $this->assertStringContainsString('Reviewed', $html);
        $this->assertStringContainsString('Rated 4 out of 5', $html);
        $this->assertStringNotContainsString('data-write-review', $html);

        Review::where('user_id', $user_id)->update(['created_at' => gmdate('Y-m-d H:i:s', time() - WEEK_IN_SECONDS), 'updated_at' => gmdate('Y-m-d H:i:s', time() - WEEK_IN_SECONDS)]);
        $this->assertStringContainsString('Update Your Review', $rows());

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->assertStringNotContainsString('Reviewed', $rows());
    }

    public function test_partly_reviewed_order_shows_write_a_review(): void
    {
        $this->login_as_admin();
        $second_id = (int) $this->create_product(['status' => ProductStatus::PUBLISHED])['id'];
        $user_id = $this->login_as_shopper();
        $order = $this->create_order_for_user($user_id, [$this->product_id, $second_id]);
        $this->make_review($this->product_id, ['user_id' => $user_id]);

        $state = app(ReviewEligibilityService::class)->order_review_states([$order], $user_id)[$order->id];
        $html = $this->render('site.reviews.order-action', ['review' => $state, 'order_number' => $order->order_number]);

        $this->assertStringContainsString('Write a Review', $html);
        $this->assertStringNotContainsString('Reviewed', $html);
        $this->assertStringContainsString('data-write-review', $html);
        $this->assertSame('', trim($this->render('site.reviews.order-action', ['review' => null])));
    }

    public function test_review_window_is_only_for_logged_in_visitors_while_reviews_are_on(): void
    {
        $this->assertSame('', trim($this->render('site.reviews.modal', [])));

        $this->login_as_shopper();
        $this->assertStringContainsString('reviewModal()', $this->render('site.reviews.modal', []));

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->assertSame('', trim($this->render('site.reviews.modal', [])));
    }

    public function test_product_page_prints_the_rating_row_and_the_section(): void
    {
        $this->make_review($this->product_id, ['rating' => 4]);
        $request = (new Request())->merge(['slug' => Product::find($this->product_id)->slug]);

        $html = (string) app(SiteController::class)->shop_single_page($request)->render();

        $this->assertStringContainsString('href="#kecom-reviews"', $html);
        $this->assertStringContainsString('id="kecom-reviews"', $html);
    }

    public function test_login_keeps_the_review_link_of_an_order_only(): void
    {
        $locations = [];
        $listener = function ($location) use (&$locations) {
            $locations[] = $location;
            throw new \RuntimeException('redirect');
        };
        // Url::redirect() exits, so the test stops at the login URL.
        add_filter('login_url', $listener);

        foreach ([['uuid' => 'abc-123', 'write_review' => '1'], ['uuid' => 'abc-123']] as $input) {
            CurrentRoute::set('account.orders.details', ['uuid' => 'abc-123']);

            try {
                (new SiteAuthMiddleware())->handle((new Request())->merge($input), fn() => null);
            } catch (\RuntimeException $exception) {
                $this->assertSame('redirect', $exception->getMessage());
            }
        }

        remove_filter('login_url', $listener);
        CurrentRoute::reset();

        $this->assertStringContainsString('redirect_to=', $locations[0]);
        $this->assertStringContainsString('abc-123', $locations[0]);
        $this->assertStringNotContainsString('redirect_to=', $locations[1]);
    }

    public function test_order_details_shows_the_action_and_the_tracking_page_does_not(): void
    {
        $user_id = $this->login_as_shopper();
        $order = $this->create_order_for_user($user_id, [$this->product_id], [
            'uuid' => wp_generate_uuid4(),
            'shipping_country' => 'US',
            'billing_country' => 'US',
        ]);
        $request = (new Request())->merge(['uuid' => $order->uuid]);
        $arguments = [$request, app(OrderService::class), app(OrderActivityService::class)];

        $this->assertStringContainsString('data-write-review', (string) app(AccountController::class)->order_details(...$arguments)->render());
        $this->assertStringNotContainsString('data-write-review', (string) app(SiteController::class)->order_tracking_page(...$arguments)->render());
    }
}
