<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\ScheduleService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OptionalOrderDateTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->travelTo(now()->setDate(2026, 11, 21)->setTime(9, 0));
    }

    #[TestWith(['undangan_produksi'])]
    #[TestWith(['undangan_reseller'])]
    #[TestWith(['hantaran'])]
    #[TestWith(['pokok_telur'])]
    #[TestWith(['lainnya'])]
    public function test_orders_can_be_saved_and_viewed_before_the_event_date_is_known(string $type): void
    {
        $product = Product::factory()->create(['type' => $type]);
        $payload = $this->payload() + ['type' => $type, 'product_id' => $product->id, 'design_owner' => 'Dina'];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();

        $order = Order::sole();
        $this->assertNull($order->event_date);
        $this->assertNull($order->deadline);
        foreach ([route('dashboard', ['type' => $type]), route('orders.index'), route('orders.show', $order), route('orders.invoice', $order)] as $url) {
            $this->get($url)->assertOk()->assertSee('Belum ditentukan');
        }
        foreach ([route('orders.edit', $order), route('calendar'), route('appointments.index'), route('rentals.index')] as $url) {
            $this->get($url)->assertOk();
        }
        $this->getJson(route('notifications.index'))->assertOk()->assertJsonPath('unread_count', 0);
        $this->assertCount(0, app(ScheduleService::class)->events(today(), today()->addDays(30)));
    }

    public function test_event_date_can_be_set_changed_and_cleared_with_linked_rentals(): void
    {
        $item = RentalItem::factory()->create(['total_quantity' => 1]);
        $payload = $this->payload() + ['type' => 'lainnya', 'rentals' => [['id' => $item->id, 'quantity' => 1]]];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::sole();
        $booking = $order->rentalBookings()->sole();
        $this->assertNull($booking->event_date);
        $this->assertSame(0, $item->fresh()->available);
        $this->get(route('rentals.index'))->assertOk()->assertSee('Belum ditentukan');

        foreach ([1 => '2026-12-19', 2 => '2026-12-25', 3 => null] as $version => $date) {
            $this->put(route('orders.update', $order), $payload + ['version' => $version, 'event_date' => $date])
                ->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame($date, $order->fresh()->event_date?->toDateString());
            $this->assertSame($date, $booking->fresh()->event_date?->toDateString());
        }
        $this->assertSame(0, $item->fresh()->available);
        $this->get(route('rentals.index'))->assertOk()->assertSee('Belum ditentukan');
    }

    public function test_undated_orders_can_share_an_invoice_but_cannot_mix_with_a_dated_event(): void
    {
        $first = Order::factory()->create(['customer_name' => 'Pelanggan bersama', 'event_date' => null]);
        $second = Order::factory()->create(['customer_name' => $first->customer_name, 'event_date' => null]);
        $dated = Order::factory()->create(['customer_name' => $first->customer_name, 'event_date' => '2026-12-19']);
        $this->get(route('orders.show', $first))->assertOk()->assertViewHas('related', fn ($related): bool => $related->modelKeys() === [$first->id, $second->id]);
        $this->get(route('invoices.combined', ['orders' => [$first->id, $second->id]]))->assertOk()->assertSee('Belum ditentukan');
        $payment = ['request_token' => (string) Str::uuid(), 'orders' => [$first->id, $second->id], 'amount' => 100000, 'type' => 'DP', 'payment_date' => '2026-11-21'];
        $this->post(route('invoices.payments.store'), $payment)->assertSessionHasNoErrors();
        $this->assertSame(100000, $first->fresh()->paid_total + $second->fresh()->paid_total);

        $this->getJson(route('invoices.combined', ['orders' => [$first->id, $dated->id]]))->assertUnprocessable();
        $this->postJson(route('invoices.payments.store'), array_replace($payment, ['request_token' => (string) Str::uuid(), 'orders' => [$first->id, $dated->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors('orders');
    }

    public function test_explicit_supplier_dates_remain_visible_without_an_event_date(): void
    {
        $order = Order::factory()->create(['type' => 'undangan_reseller', 'event_date' => null, 'mitra_due_date' => '2026-11-23', 'estimated_arrival_date' => '2026-11-25']);
        $events = app(ScheduleService::class)->events(today(), today()->addDays(7));
        $this->assertSame(['2026-11-23', '2026-11-25'], $events->pluck('date')->all());
        $this->assertSame('Selesai Mitra', $order->deadline['label']);
        $this->get(route('dashboard'))->assertOk();
        $this->getJson(route('notifications.index'))->assertOk();
    }

    public function test_invalid_dates_do_not_change_an_existing_order(): void
    {
        $order = Order::factory()->create(['event_date' => null]);
        $this->putJson(route('orders.update', $order), $this->payload() + ['type' => 'lainnya', 'version' => 1, 'event_date' => '2026-02-31'])
            ->assertUnprocessable()->assertJsonValidationErrors('event_date');
        $this->assertNull($order->fresh()->event_date);
        $this->assertSame(1, $order->fresh()->version);
    }

    public function test_an_empty_model_date_does_not_silently_become_today(): void
    {
        $order = Order::factory()->make(['event_date' => '']);
        $this->assertNull($order->event_date);
    }

    /** @return array<string, int|string> */
    private function payload(): array
    {
        return ['request_token' => (string) Str::uuid(), 'customer_name' => 'Tanggal belum ditentukan', 'product_name' => 'Hampers', 'quantity' => 1, 'unit_price' => 100000, 'unit_cost' => 50000];
    }

    public function test_rollback_does_not_replace_unknown_dates_with_an_invented_date(): void
    {
        $order = Order::factory()->create(['event_date' => null]);
        $migration = require database_path('migrations/2026_11_21_115734_make_order_event_dates_nullable.php');
        try {
            $migration->down();
            $this->fail('Rollback accepted an order whose date is still unknown.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Tanggal acara', $exception->getMessage());
        }
        $this->assertNull($order->fresh()->event_date);
        $this->assertDatabaseCount('orders', 1);
    }
}
