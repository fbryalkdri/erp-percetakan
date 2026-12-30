<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseHostingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_sql_installation_contains_current_schema_history_and_no_business_data(): void
    {
        $sql = file_get_contents(database_path('contoh-erp-mysql.sql'));
        preg_match_all('/^CREATE TABLE `([^`]+)`/m', $sql, $tables);
        preg_match_all('/^INSERT INTO `([^`]+)`/m', $sql, $inserts);
        preg_match_all('/VALUES\s*\(\d+,\s*\'([^\']+)\',\s*\d+\);/', $sql, $migrations);

        $this->assertEqualsCanonicalizing(array_column(Schema::getTables(Schema::getCurrentSchemaListing()), 'name'), $tables[1]);
        $this->assertEqualsCanonicalizing(array_keys(app('migrator')->getMigrationFiles(database_path('migrations'))), $migrations[1]);
        $this->assertSame(['migrations'], array_values(array_unique($inserts[1])));
        $this->assertDoesNotMatchRegularExpression('/^\s*(?:DROP\s|TRUNCATE\s|DELETE\s|CREATE DATABASE\s|LOCK TABLES\s)/im', $sql);
    }

    public function test_operational_filters_and_relationships_have_indexes(): void
    {
        foreach ([
            ['orders', ['type', 'current_stage', 'event_date']],
            ['orders', ['product_id', 'event_date']],
            ['orders', ['created_at']],
            ['product_price_tiers', ['product_id', 'min_quantity']],
            ['payments', ['order_id', 'payment_date', 'id']],
            ['rental_bookings', ['rental_item_id', 'returned_at']],
            ['rental_bookings', ['returned_at', 'event_date']],
        ] as [$table, $columns]) {
            $this->assertTrue(Schema::hasIndex($table, $columns), $table.': '.implode(', ', $columns));
        }
    }

    public function test_unicode_large_rupiah_values_and_calendar_dates_survive_storage(): void
    {
        $this->freezeTime();
        $amount = 1000000000000;
        $order = Order::factory()->create([
            'customer_name' => 'Contoh 🌿 — Élodie & Farhan',
            'quantity' => 1,
            'unit_price' => $amount,
            'base_total' => $amount,
            'normal_total' => $amount,
            'grand_total' => $amount,
            'event_date' => '2027-01-01',
        ]);
        $payment = $order->payments()->create([
            'request_token' => (string) Str::uuid(),
            'amount' => $amount,
            'type' => 'Pelunasan',
            'payment_date' => '2026-12-31',
        ]);

        $stored = $order->fresh();
        $this->assertSame($order->customer_name, $stored->customer_name);
        $this->assertSame($amount, $stored->grand_total);
        $this->assertSame($amount, $payment->fresh()->amount);
        $this->assertSame(0, $stored->balance);
        $this->assertSame('2027-01-01', $stored->event_date->toDateString());
        $this->assertSame('2026-12-31', $payment->fresh()->payment_date->toDateString());
        $this->assertSame(now()->format('Y-m-d H:i:s'), $stored->created_at->format('Y-m-d H:i:s'));
    }

    public function test_order_and_payment_writes_roll_back_together(): void
    {
        $ordersBefore = Order::count();
        $paymentsBefore = DB::table('payments')->count();
        DB::beginTransaction();
        $order = Order::factory()->create();
        $order->payments()->create([
            'request_token' => (string) Str::uuid(),
            'amount' => 500000,
            'type' => 'DP',
            'payment_date' => '2026-11-19',
        ]);
        DB::rollBack();

        $this->assertDatabaseCount('orders', $ordersBefore);
        $this->assertDatabaseCount('payments', $paymentsBefore);
    }
}
