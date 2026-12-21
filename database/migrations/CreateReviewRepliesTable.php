<?php

namespace Kirki\Ecommerce\Database\Migrations;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Contracts\Migration;
use Kirki\Ecommerce\Framework\Database\Schema\Structure;
use Kirki\Ecommerce\Framework\Supports\Facades\Schema;

/**
 * Creates the kirki_ecommerce_review_replies table, which stores the replies to reviews.
 *
 * A reply is from the store or from the customer who wrote the review, as `author_type` tells. A reply is
 * deleted with its review. It keeps living when the user who wrote it is deleted, and its user link becomes
 * NULL. A review can have more than one reply.
 *
 * @since 1.0.4
 */
class CreateReviewRepliesTable implements Migration
{
    /** @var string */
    protected $table = 'kirki_ecommerce_review_replies';

    /**
     * Create the kirki_ecommerce_review_replies table.
     *
     * @since 1.0.4
     *
     * @return void
     */
    public function up()
    {
        Schema::create($this->table, function (Structure $table) {
            $table->id();
            $table->unsigned_big_integer('review_id');
            $table->unsigned_big_integer('user_id')->nullable()->comment('The user who wrote the reply');
            $table->string('author_type', 20)->default('store')->comment('store or customer');
            $table->text('content');
            $table->datetimes();

            $table->foreign('review_id', 'fk_kecom_review_replies_review_id')
                ->references('id')
                ->on('kirki_ecommerce_reviews')
                ->cascade_on_delete();

            $table->foreign('user_id', 'fk_kecom_review_replies_user_id')
                ->references('ID')
                ->on('users')
                ->null_on_delete();
        });
    }

    /**
     * Drop the kirki_ecommerce_review_replies table.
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
