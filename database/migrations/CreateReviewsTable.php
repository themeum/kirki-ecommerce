<?php

namespace Kirki\Ecommerce\Database\Migrations;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Contracts\Migration;
use Kirki\Ecommerce\Framework\Database\Schema\Structure;
use Kirki\Ecommerce\Framework\Supports\Facades\Schema;

/**
 * Creates the kirki_ecommerce_reviews table, which stores the reviews shoppers write for products.
 *
 * A review belongs to a product and is deleted with it. The user and the order item are optional links: a
 * guest review has no user, and both links become NULL when the user or the order item is deleted. The
 * author email is stored lower-cased and is never returned by a storefront endpoint.
 *
 * @since 1.0.4
 */
class CreateReviewsTable implements Migration
{
    /** @var string */
    protected $table = 'kirki_ecommerce_reviews';

    /**
     * Create the kirki_ecommerce_reviews table.
     *
     * @since 1.0.4
     *
     * @return void
     */
    public function up()
    {
        Schema::create($this->table, function (Structure $table) {
            $table->id();
            $table->unsigned_big_integer('product_id');
            $table->unsigned_big_integer('user_id')->nullable()->comment('WordPress user ID, NULL for guest reviews');
            $table->unsigned_big_integer('order_item_id')->nullable()->comment('The delivered order item the review was verified against');
            $table->string('author_name', 255);
            $table->string('author_email', 191)->comment('Lower-cased; never shown on the storefront');
            $table->unsigned_tiny_integer('rating')->comment('Whole number from 1 to 5');
            $table->string('title', 150)->nullable();
            $table->text('content')->nullable();
            $table->boolean('is_verified')->default(0)->comment('The author had a delivered order for the product when the review was written');
            $table->string('status', 20)->default('pending')->comment('Available: pending, approved, spam, hidden');
            $table->datetimes();

            $table->unique(['product_id', 'user_id'], 'uq_kecom_reviews_product_id_user_id');
            $table->unique(['product_id', 'author_email'], 'uq_kecom_reviews_product_id_author_email');

            $table->index(['product_id', 'status', 'rating'], 'idx_kecom_reviews_product_id_status_rating');
            $table->index(['product_id', 'status', 'created_at'], 'idx_kecom_reviews_product_id_status_created_at');
            $table->index(['product_id', 'status', 'is_verified'], 'idx_kecom_reviews_product_id_status_is_verified');
            $table->index(['status', 'created_at'], 'idx_kecom_reviews_status_created_at');

            $table->foreign('product_id', 'fk_kecom_reviews_product_id')
                ->references('id')
                ->on('kirki_ecommerce_products')
                ->cascade_on_delete();

            $table->foreign('user_id', 'fk_kecom_reviews_user_id')
                ->references('ID')
                ->on('users')
                ->null_on_delete();

            $table->foreign('order_item_id', 'fk_kecom_reviews_order_item_id')
                ->references('id')
                ->on('kirki_ecommerce_order_items')
                ->null_on_delete();
        });
    }

    /**
     * Drop the kirki_ecommerce_reviews table.
     *
     * @since 1.0.4
     *
     * @return void
     */
    public function down()
    {
        Schema::drop_if_exists($this->table);
    }
}
