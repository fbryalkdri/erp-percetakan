<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\RentalItem;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class HostingMigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_index_migration_can_roll_back_and_reapply_without_losing_relations_or_data(): void
    {
        $product = Product::factory()->create();
        $product->tiers()->create(['min_quantity' => 1, 'unit_price' => 1000000, 'unit_cost' => 500000]);
        $order = Order::factory()->create(['product_id' => $product->id]);
        $order->payments()->create(['request_token' => (string) Str::uuid(), 'amount' => 500000, 'type' => 'DP', 'payment_date' => '2026-11-19']);
        $item = RentalItem::factory()->create();
        $item->bookings()->create(['order_id' => $order->id, 'customer_name' => $order->customer_name, 'event_date' => '2026-12-19', 'quantity' => 1, 'unit_price' => 50000]);

        $migration = require database_path('migrations/2026_11_19_163218_add_hosting_indexes_to_contoh_tables.php');
        $migration->down();

        $this->assertFalse(Schema::hasIndex('orders', ['type', 'current_stage', 'event_date']));
        foreach (['orders', 'payments', 'product_price_tiers', 'rental_bookings'] as $table) {
            $this->assertDatabaseCount($table, 1);
            $this->assertNotEmpty(Schema::getForeignKeys($table));
        }
        $this->assertSame($product->id, $order->fresh()->product_id);

        $migration->up();

        $this->assertTrue(Schema::hasIndex('orders', ['type', 'current_stage', 'event_date']));
        $this->assertSame(500000, $order->fresh()->paid_total);
    }
}
