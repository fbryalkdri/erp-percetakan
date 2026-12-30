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
        Schema::table('orders', function (Blueprint $table) {
            $table->string('invoice_attachment_path')->nullable();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->string('proof_path')->nullable();
        });
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('proof_path')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('invoice_attachment_path');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('proof_path');
        });
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn('proof_path');
        });
    }
};
