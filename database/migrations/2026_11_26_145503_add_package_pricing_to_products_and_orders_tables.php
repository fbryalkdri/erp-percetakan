<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['products', 'orders'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'package_pricing')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->json('package_pricing')->nullable();
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['products', 'orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('package_pricing');
            });
        }
    }
};
