<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

class ReviewSchemaTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /**
     * Get the names of the keys of a table from the live schema.
     *
     * @param string $table Table name without the database prefix.
     * @return string[]
     * @since 1.1.0
     */
    protected function key_names(string $table): array
    {
        $prefix = DB::connection()->get_table_prefix();
        $rows = DB::select(
            'select distinct INDEX_NAME as name from information_schema.STATISTICS where TABLE_SCHEMA = database() and TABLE_NAME = %s',
            [$prefix . $table]
        );

        return array_column($rows, 'name');
    }

    /**
     * Get the names of the foreign keys of a table from the live schema.
     *
     * @param string $table Table name without the database prefix.
     * @return string[]
     * @since 1.1.0
     */
    protected function foreign_key_names(string $table): array
    {
        $prefix = DB::connection()->get_table_prefix();
        $rows = DB::select(
            "select CONSTRAINT_NAME as name from information_schema.TABLE_CONSTRAINTS where TABLE_SCHEMA = database() and TABLE_NAME = %s and CONSTRAINT_TYPE = 'FOREIGN KEY'",
            [$prefix . $table]
        );

        return array_column($rows, 'name');
    }

    /**
     * The reviews table has every key, named by the project scheme.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_reviews_table_has_the_named_keys(): void
    {
        $keys = $this->key_names('kirki_ecommerce_reviews');
        foreach ([
            'uq_kecom_reviews_product_id_user_id',
            'uq_kecom_reviews_product_id_author_email',
            'idx_kecom_reviews_product_id_status_rating',
            'idx_kecom_reviews_product_id_status_created_at',
            'idx_kecom_reviews_product_id_status_is_verified',
            'idx_kecom_reviews_status_created_at',
        ] as $name) {
            $this->assertContains($name, $keys);
        }

        $foreign = $this->foreign_key_names('kirki_ecommerce_reviews');
        foreach ([
            'fk_kecom_reviews_product_id',
            'fk_kecom_reviews_user_id',
            'fk_kecom_reviews_order_item_id',
        ] as $name) {
            $this->assertContains($name, $foreign);
        }

        $this->assertContains('fk_kecom_review_replies_review_id', $this->foreign_key_names('kirki_ecommerce_review_replies'));
        $this->assertContains('fk_kecom_review_replies_user_id', $this->foreign_key_names('kirki_ecommerce_review_replies'));
    }

    /**
     * Deleting a product deletes its reviews and their replies.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_deleting_a_product_deletes_reviews_and_replies(): void
    {
        $product_id = $this->create_product()['id'];
        $review = $this->make_review($product_id);
        ReviewReply::create(['review_id' => $review->id, 'content' => 'Thank you']);

        Product::find($product_id)->delete();

        $this->assertSame(0, Review::where('product_id', $product_id)->count());
        $this->assertSame(0, ReviewReply::where('review_id', $review->id)->count());
    }

    /**
     * Deleting a review deletes its replies.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_deleting_a_review_deletes_its_replies(): void
    {
        $review = $this->make_review($this->create_product()['id']);
        ReviewReply::create(['review_id' => $review->id, 'content' => 'First']);
        ReviewReply::create(['review_id' => $review->id, 'content' => 'Second']);

        $review->delete();

        $this->assertSame(0, ReviewReply::where('review_id', $review->id)->count());
    }

    /**
     * Deleting the user empties the review user link and keeps the review.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_deleting_a_user_keeps_the_review_and_empties_the_link(): void
    {
        $user_id = static::factory()->user->create(['role' => 'subscriber']);
        $review = $this->make_review($this->create_product()['id'], ['user_id' => $user_id]);

        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($user_id);

        $fresh = Review::find($review->id);
        $this->assertNotNull($fresh);
        $this->assertEmpty($fresh->user_id);
    }

    /**
     * Deleting the administrator keeps the reply and empties its user link.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_deleting_the_admin_keeps_the_reply(): void
    {
        $admin_id = static::factory()->user->create(['role' => 'administrator']);
        $review = $this->make_review($this->create_product()['id']);
        $reply = ReviewReply::create(['review_id' => $review->id, 'user_id' => $admin_id, 'content' => 'Thanks']);

        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($admin_id);

        $fresh = ReviewReply::find($reply->id);
        $this->assertNotNull($fresh);
        $this->assertEmpty($fresh->user_id);
    }

    /**
     * A reply is a store reply by default, and a customer reply keeps its author type after the user is deleted.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_reply_author_type_defaults_to_store_and_survives_user_deletion(): void
    {
        $user_id = static::factory()->user->create(['role' => 'subscriber']);
        $review = $this->make_review($this->create_product()['id'], ['user_id' => $user_id]);
        $store = ReviewReply::create(['review_id' => $review->id, 'content' => 'Thanks']);
        $customer = ReviewReply::create(['review_id' => $review->id, 'user_id' => $user_id, 'author_type' => ReviewReplyAuthor::CUSTOMER, 'content' => 'Fixed now']);

        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($user_id);

        $this->assertSame(ReviewReplyAuthor::STORE, ReviewReply::find($store->id)->author_type);
        $this->assertSame(ReviewReplyAuthor::CUSTOMER, ReviewReply::find($customer->id)->author_type);
    }

    /**
     * The database refuses a second review for one product and user.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_database_refuses_a_second_review_for_one_product_and_user(): void
    {
        $user_id = static::factory()->user->create(['role' => 'subscriber']);
        $product_id = $this->create_product()['id'];
        $this->make_review($product_id, ['user_id' => $user_id]);

        $this->expectException(\Throwable::class);
        $this->make_review($product_id, ['user_id' => $user_id]);
    }

    /**
     * The database refuses a second review for one product and email.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_database_refuses_a_second_review_for_one_product_and_email(): void
    {
        $product_id = $this->create_product()['id'];
        $this->make_review($product_id, ['author_email' => 'same@example.com']);

        $this->expectException(\Throwable::class);
        $this->make_review($product_id, ['author_email' => 'same@example.com']);
    }

    /**
     * Guests with different emails and many guest rows (NULL user) are allowed.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_many_guest_reviews_are_allowed_for_one_product(): void
    {
        $product_id = $this->create_product()['id'];
        $this->make_review($product_id);
        $this->make_review($product_id);

        $this->assertSame(2, Review::where('product_id', $product_id)->count());
    }

    /**
     * The approved relation counts and averages approved reviews only.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_approved_reviews_relation_ignores_pending_and_spam(): void
    {
        $product_id = $this->create_product()['id'];
        $this->make_review($product_id, ['rating' => 5]);
        $this->make_review($product_id, ['rating' => 4]);
        $this->make_review($product_id, ['rating' => 1, 'status' => ReviewStatus::PENDING]);
        $this->make_review($product_id, ['rating' => 1, 'status' => ReviewStatus::SPAM]);

        $product = Product::query()
            ->where('id', $product_id)
            ->with_count('approved_reviews')
            ->with_avg('approved_reviews', 'rating')
            ->first();

        $this->assertSame(2, (int) $product->approved_reviews_count);
        $this->assertEqualsWithDelta(4.5, (float) $product->approved_reviews_avg_rating, 0.001);
    }

    /**
     * A product with no approved reviews has a zero count and a null average.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_product_without_approved_reviews_has_zero_count_and_null_average(): void
    {
        $product_id = $this->create_product()['id'];
        $this->make_review($product_id, ['status' => ReviewStatus::PENDING]);

        $product = Product::query()
            ->where('id', $product_id)
            ->with_count('approved_reviews')
            ->with_avg('approved_reviews', 'rating')
            ->first();

        $this->assertSame(0, (int) $product->approved_reviews_count);
        $this->assertNull($product->approved_reviews_avg_rating);
    }
}
