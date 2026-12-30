<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BackdatedOrderTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-14 10:00:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->create());
    }

    public function test_past_order_is_numbered_dated_and_counted_in_its_own_month(): void
    {
        $this->post(route('orders.store'), $this->payload(['order_date' => '2026-11-05', 'unit_cost' => 200000, 'initial_payment' => 'Pelunasan', 'payment_date' => '2026-11-05']))->assertSessionHasNoErrors();
        $order = Order::sole();

        $this->assertSame('2026-11-05', $order->order_date->toDateString());
        $this->assertSame('LNY-2611-001', $order->number);
        $this->assertStringStartsWith('INV_26_11_05_contoh_', $order->invoice_number);
        $this->get(route('finance.index', ['month' => '2026-11']))->assertOk()->assertViewHas('hpp', 200000);
        $this->get(route('finance.index', ['month' => '2026-12']))->assertOk()->assertViewHas('hpp', 0);
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('05 November 2026');
    }

    public function test_order_without_date_defaults_to_today(): void
    {
        $this->post(route('orders.store'), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame('2026-12-14', Order::sole()->order_date->toDateString());
        $this->assertSame('LNY-2612-001', Order::sole()->number);
    }

    public function test_future_order_date_is_rejected(): void
    {
        $this->postJson(route('orders.store'), $this->payload(['order_date' => '2026-12-15']))
            ->assertUnprocessable()->assertJsonValidationErrors(['order_date' => 'Tanggal order tidak boleh melewati hari ini.']);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_backdated_number_skips_numbers_already_used_in_that_month(): void
    {
        Order::factory()->create(['number' => 'LNY-2611-001', 'invoice_number' => 'INV_26_11_05_contoh_0001', 'order_date' => '2026-11-05']);

        $this->post(route('orders.store'), $this->payload(['order_date' => '2026-11-05']))->assertSessionHasNoErrors();

        $order = Order::latest('id')->first();
        $this->assertSame('LNY-2611-002', $order->number);
        $this->assertSame('INV_26_11_05_contoh_0002', $order->invoice_number);
    }

    public function test_editing_order_date_moves_it_without_renumbering(): void
    {
        $this->post(route('orders.store'), $this->payload())->assertSessionHasNoErrors();
        $order = Order::sole();

        $this->put(route('orders.update', $order), $this->payload(['version' => $order->version, 'order_date' => '2026-10-20']))->assertSessionHasNoErrors();

        $this->assertSame('2026-10-20', $order->fresh()->order_date->toDateString());
        $this->assertSame($order->number, $order->fresh()->number);
    }

    public function test_order_list_sorts_by_order_date(): void
    {
        $this->post(route('orders.store'), $this->payload(['customer_name' => 'Pelanggan Desember']))->assertSessionHasNoErrors();
        $this->post(route('orders.store'), $this->payload(['customer_name' => 'Pelanggan September', 'order_date' => '2026-09-01']))->assertSessionHasNoErrors();

        $this->get(route('orders.index'))->assertOk()->assertSeeInOrder(['Pelanggan Desember', 'Pelanggan September']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan lama', 'type' => 'lainnya', 'product_name' => 'Hampers', 'quantity' => 1, 'unit_price' => 500000];
    }
}
