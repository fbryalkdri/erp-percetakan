<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['type', 'current_stage', 'event_date']);
            $table->index(['product_id', 'event_date']);
            $table->index('created_at');
        });
        Schema::table('product_price_tiers', function (Blueprint $table): void {
            $table->index(['product_id', 'min_quantity']);
        });
        Schema::table('payments', function (Blueprint $table): void {
            $table->index(['order_id', 'payment_date', 'id']);
        });
        Schema::table('rental_bookings', function (Blueprint $table): void {
            $table->index(['rental_item_id', 'returned_at']);
            $table->index(['returned_at', 'event_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // MySQL can replace implicit foreign key indexes with these composite indexes.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach (['rental_bookings' => 'rental_item_id', 'payments' => 'order_id', 'product_price_tiers' => 'product_id', 'orders' => 'product_id'] as $tableName => $column) {
                if (! Schema::hasIndex($tableName, [$column])) {
                    Schema::table($tableName, function (Blueprint $table) use ($tableName, $column): void {
                        $table->index($column, $tableName.'_'.$column.'_foreign');
                    });
                }
            }
        }

        Schema::table('rental_bookings', function (Blueprint $table): void {
            $table->dropIndex(['returned_at', 'event_date']);
            $table->dropIndex(['rental_item_id', 'returned_at']);
        });
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex(['order_id', 'payment_date', 'id']);
        });
        Schema::table('product_price_tiers', function (Blueprint $table): void {
            $table->dropIndex(['product_id', 'min_quantity']);
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['product_id', 'event_date']);
            $table->dropIndex(['type', 'current_stage', 'event_date']);
        });
    }
};
