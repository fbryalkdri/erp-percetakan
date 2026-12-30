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
        foreach (['orders', 'rental_bookings'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->date('event_date')->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['orders', 'rental_bookings'] as $name) {
            if (DB::table($name)->whereNull('event_date')->exists()) {
                throw new RuntimeException('Tanggal acara yang belum ditentukan harus diisi sebelum migrasi ini dibatalkan.');
            }
        }
        foreach (['orders', 'rental_bookings'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->date('event_date')->nullable(false)->change();
            });
        }
    }
};
