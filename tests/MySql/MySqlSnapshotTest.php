<?php

namespace Tests\MySql;

use App\Models\Order;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class MySqlSnapshotTest extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as private migrateTestDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
            throw new RuntimeException('Run MySQL tests only against a dedicated database ending in _test.');
        }
        $this->migrateTestDatabase();
        config(['database.connections.competing' => config('database.connections.mysql')]);
    }

    public function test_payment_uses_current_balance_even_after_a_snapshot_was_established(): void
    {
        $order = Order::factory()->create();
        $service = app(OrderService::class);
        $payload = ['amount' => 1000000, 'type' => 'Pelunasan', 'payment_date' => '2026-11-20'];

        try {
            DB::transaction(function () use ($order, $service, $payload): void {
                $this->assertSame(0, DB::table('payments')->where('order_id', $order->id)->count());
                DB::usingConnection('competing', fn () => $service->pay([$order->id], $payload + ['request_token' => (string) Str::uuid()]));
                $service->pay([$order->id], $payload + ['request_token' => (string) Str::uuid()]);
                $this->fail('A stale balance allowed a second full payment.');
            });
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertSame(1000000, $order->fresh()->paid_total);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_booking_uses_current_capacity_even_after_a_snapshot_was_established(): void
    {
        $item = RentalItem::factory()->create(['total_quantity' => 1]);
        $service = app(OrderService::class);
        $payload = ['type' => 'lainnya', 'customer_name' => 'Test customer', 'product_name' => 'Test item', 'event_date' => '2026-12-20', 'quantity' => 1, 'unit_price' => 10000, 'unit_cost' => 0, 'dp_target' => 0, 'rentals' => [['id' => $item->id, 'quantity' => 1]]];

        try {
            DB::transaction(function () use ($service, $payload): void {
                $this->assertSame(0, DB::table('rental_bookings')->count());
                DB::usingConnection('competing', fn () => $service->save($payload + ['request_token' => (string) Str::uuid()]));
                $service->save($payload + ['request_token' => (string) Str::uuid()]);
                $this->fail('A stale snapshot allowed overbooking.');
            });
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rentals', $exception->errors());
        }

        $this->assertDatabaseCount('rental_bookings', 1);
        $this->assertSame(0, $item->fresh()->available);
    }

    public function test_deleting_an_order_checks_new_payments_even_after_a_snapshot_was_established(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $service = app(OrderService::class);

        DB::transaction(function () use ($order, $service): void {
            $this->assertSame(0, DB::table('payments')->where('order_id', $order->id)->count());
            DB::usingConnection('competing', fn () => $service->pay([$order->id], ['request_token' => (string) Str::uuid(), 'amount' => 500000, 'type' => 'DP', 'payment_date' => '2026-11-28']));

            $this->deleteJson(route('orders.destroy', $order))->assertUnprocessable()->assertJsonValidationErrors('order');
        });

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(500000, $order->fresh()->paid_total);
    }
}
