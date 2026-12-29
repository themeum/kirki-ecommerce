<?php

namespace Kirki\Ecommerce\Database\Migrations;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Contracts\Migration;
use Kirki\Ecommerce\Framework\Database\Schema\Structure;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Supports\Facades\Schema;

/**
 * Adds the refunds.base_amount and refunds.reason_type columns.
 *
 * @since 1.1.1
 */
class AddBaseAmountAndReasonTypeToRefundsTable implements Migration
{
    /**
     * Add the columns, and fill the base amount of the refunds that exist already.
     *
     * @since 1.1.1
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::has_column('kirki_ecommerce_refunds', 'base_amount')) {
            Schema::table('kirki_ecommerce_refunds', function (Structure $table) {
                $table->big_integer('base_amount')->default(0)->comment('Refund amount in the base currency, minor units');
            });
        }

        if (!Schema::has_column('kirki_ecommerce_refunds', 'reason_type')) {
            Schema::table('kirki_ecommerce_refunds', function (Structure $table) {
                $table->string('reason_type', 50)->nullable()->comment('Preset reason, a RefundReasonType value');
            });
        }

        $this->fill_base_amounts();
    }

    /**
     * Drop the columns.
     *
     * @since 1.1.1
     *
     * @return void
     */
    public function down()
    {
        foreach (['base_amount', 'reason_type'] as $column) {
            if (!Schema::has_column('kirki_ecommerce_refunds', $column)) {
                continue;
            }

            Schema::table('kirki_ecommerce_refunds', function (Structure $table) use ($column) {
                $table->drop_column($column);
            });
        }
    }

    /**
     * Fill the base amount of existing refunds with the base-to-invoiced ratio of their order, rounded half up.
     *
     * The ratio is right for an imported order too, whose base amounts were saved without exchange. The
     * update time of the refunds stays, because it is their return date in the analytics.
     *
     * @since 1.1.1
     *
     * @return void
     */
    protected function fill_base_amounts()
    {
        $prefix = DB::connection()->get_table_prefix();

        DB::connection()->update(
            "UPDATE {$prefix}kirki_ecommerce_refunds r
                INNER JOIN {$prefix}kirki_ecommerce_orders o ON o.id = r.order_id
                SET r.base_amount = (2 * r.invoiced_amount * o.base_total + o.invoiced_total) DIV (2 * o.invoiced_total)
                WHERE r.base_amount = 0 AND o.invoiced_total > 0"
        );
    }
}
