<?php

namespace Kirki\Ecommerce\Database\Migrations;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Contracts\Migration;
use Kirki\Ecommerce\Framework\Database\Schema\Structure;
use Kirki\Ecommerce\Framework\Supports\Facades\Schema;

/**
 * Creates the kirki_ecommerce_refund_items table, which stores what a refund pays back.
 *
 * A row is an order item with a quantity, the shipping of the order, or a custom amount. A refund without
 * rows, for example one imported from WooCommerce, is a custom amount refund.
 *
 * @since 1.1.1
 */
class CreateRefundItemsTable implements Migration
{
    /**
     * Create the kirki_ecommerce_refund_items table.
     *
     * @since 1.1.1
     *
     * @return void
     */
    public function up()
    {
        Schema::create('kirki_ecommerce_refund_items', function (Structure $table) {
            $table->id();
            $table->unsigned_big_integer('refund_id');
            $table->string('type', 50)->comment('Supported values: order_item, shipping, custom');
            $table->unsigned_big_integer('order_item_id')->nullable()->comment('Set for the order_item type only');

            $table->integer('quantity')->default(0)->comment('Refunded units; 0 for shipping and custom');
            $table->big_integer('invoiced_amount')->comment('Refunded amount with tax, in the invoiced currency, minor units');
            $table->big_integer('base_amount')->comment('Refunded amount with tax, in the base currency, minor units');

            $table->boolean('should_restock')->default(0)->comment('Whether the merchant chose to restock the units');
            $table->integer('restocked_quantity')->default(0)->comment('Units of this refund that went back to stock; written when the refund is completed');

            $table->datetimes();

            $table->foreign('refund_id', 'fk_kecom_refund_items_refund_id')
                ->references('id')
                ->on('kirki_ecommerce_refunds')
                ->cascade_on_delete();
            $table->foreign('order_item_id', 'fk_kecom_refund_items_order_item_id')
                ->references('id')
                ->on('kirki_ecommerce_order_items')
                ->null_on_delete();
        });
    }

    /**
     * Drop the kirki_ecommerce_refund_items table.
     *
     * @since 1.1.1
     *
     * @return void
     */
    public function down()
    {
        Schema::drop_if_exists('kirki_ecommerce_refund_items');
    }
}
