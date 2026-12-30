<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the date the customer actually ordered, so back-dated orders land in their own month.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->date('order_date')->nullable()->after('invoice_number');
        });

        DB::table('orders')->whereNull('order_date')->update(['order_date' => DB::raw('DATE(created_at)')]);

        Schema::table('orders', function (Blueprint $table) {
            $table->index('order_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['order_date']);
            $table->dropColumn('order_date');
        });
    }
};
