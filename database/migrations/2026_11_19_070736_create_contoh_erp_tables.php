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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('product_price_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('min_quantity');
            $table->unsignedInteger('max_quantity')->nullable();
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('unit_cost')->default(0);
            $table->timestamps();
        });
        Schema::create('addons', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('unit_cost')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->string('scope')->primary();
            $table->unsignedBigInteger('value')->default(0);
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_token')->unique();
            $table->string('number')->unique();
            $table->string('invoice_number')->unique();
            $table->string('customer_name');
            $table->string('phone')->nullable();
            $table->string('type');
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->date('event_date')->index();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('unit_cost')->default(0);
            $table->string('express_name')->nullable();
            $table->decimal('express_percent', 7, 2)->default(0);
            foreach (['base_total', 'addon_total', 'express_total', 'rental_total', 'normal_total', 'grand_total', 'dp_target', 'supplier_express_cost', 'supplier_addon_cost', 'supplier_shipping_cost'] as $column) {
                $table->unsignedBigInteger($column)->default(0);
            }
            $table->unsignedBigInteger('total_override')->nullable();
            $table->string('current_stage')->default('Order Masuk')->index();
            $table->timestamp('stage_updated_at')->nullable();
            $table->date('estimated_arrival_date')->nullable();
            $table->date('mitra_due_date')->nullable();
            $table->string('bank_key')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['customer_name', 'event_date']);
        });
        Schema::create('order_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('addon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('unit_cost')->default(0);
            $table->timestamps();
        });
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->uuid('request_token');
            $table->unsignedBigInteger('amount');
            $table->string('type');
            $table->date('payment_date')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['request_token', 'order_id']);
        });
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category');
            $table->string('description');
            $table->unsignedBigInteger('amount');
            $table->date('expense_date')->index();
            $table->timestamps();
        });
        Schema::create('rental_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category');
            $table->unsignedInteger('total_quantity');
            $table->unsignedBigInteger('unit_price');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('rental_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name');
            $table->date('event_date')->index();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->text('notes')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();
        });
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->date('appointment_date')->index();
            $table->time('appointment_time')->nullable();
            $table->string('customer_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['appointments', 'rental_bookings', 'rental_items', 'expenses', 'payments', 'order_addons', 'orders', 'number_sequences', 'addons', 'product_price_tiers', 'products'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
