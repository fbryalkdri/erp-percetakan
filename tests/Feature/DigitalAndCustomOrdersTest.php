<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\ScheduleService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DigitalAndCustomOrdersTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_digital_catalog_orders_work_for_both_operational_roles(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $this->post(route('products.store'), ['name' => 'Undangan Digital Premium', 'type' => 'undangan_digital', 'active' => 1, 'tiers' => [
            ['min_quantity' => 1, 'max_quantity' => null, 'unit_price' => 500000, 'unit_cost' => 100000],
        ]])->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::sole();
        $this->post(route('orders.store'), $this->payload('undangan_digital') + ['product_source' => 'catalog', 'product_id' => $product->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $order = Order::sole();

        $this->assertStringStartsWith('UDG-', $order->number);
        $this->assertSame('undangan_digital', $order->type);
        $this->assertSame($product->id, $order->product_id);
        $this->get(route('dashboard', ['type' => $order->type]))->assertOk()->assertSee($product->name)
            ->assertSee(route('orders.create', ['type' => 'undangan_digital']), false);
        $this->get(route('orders.create', ['type' => $order->type]))->assertOk()->assertViewHas('prefill.type', 'undangan_digital');
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee($product->name)->assertSee('Minimal DP 50%');
        $this->patch(route('orders.stage', $order), ['version' => 1, 'stage' => 'Publikasi'])->assertSessionHasNoErrors();
        $this->assertSame('Publikasi', $order->fresh()->current_stage);
    }

    #[TestWith(['undangan_produksi'])]
    #[TestWith(['undangan_reseller'])]
    #[TestWith(['undangan_digital'])]
    #[TestWith(['hantaran'])]
    #[TestWith(['pokok_telur'])]
    #[TestWith(['lainnya'])]
    public function test_every_order_type_can_save_and_edit_a_custom_item(string $type): void
    {
        $this->actingAs(User::factory()->create());
        $staleProduct = Product::factory()->create(['type' => 'undangan_reseller']);
        $payload = $this->payload($type) + ['design_owner' => 'Dina', 'product_source' => 'custom', 'product_name' => 'Barang custom '.$type, 'product_id' => $staleProduct->id];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $order = Order::sole();
        $this->assertNull($order->product_id);
        $this->assertSame($payload['product_name'], $order->product_name);
        $this->assertSame(500000, $order->grand_total);
        $this->get(route('orders.edit', $order))->assertOk()->assertSee('name="product_source"', false)->assertSee('value="custom" selected', false);
        $this->put(route('orders.update', $order), array_replace($payload, ['version' => 1, 'product_name' => 'Custom diperbarui', 'quantity' => 2, 'unit_price' => 600000]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertNull($order->fresh()->product_id);
        $this->assertSame(1200000, $order->fresh()->grand_total);
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('Custom diperbarui');
    }

    public function test_product_source_and_required_fields_are_validated(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create();
        $this->postJson(route('orders.store'), $this->payload('undangan_produksi') + ['product_source' => 'unknown', 'product_id' => $product->id])
            ->assertUnprocessable()->assertJsonValidationErrors('product_source');
        $this->postJson(route('orders.store'), $this->payload('undangan_produksi') + ['product_source' => 'custom'])
            ->assertUnprocessable()->assertJsonValidationErrors('product_name');
        $this->postJson(route('orders.store'), $this->payload('undangan_produksi') + ['product_source' => 'catalog'])
            ->assertUnprocessable()->assertJsonValidationErrors('product_id');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_an_order_can_switch_between_catalog_and_custom_without_changing_its_type(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'master_admin']));
        $product = Product::factory()->create(['type' => 'undangan_digital', 'name' => 'Paket katalog digital']);
        $payload = $this->payload('undangan_digital') + ['product_source' => 'catalog', 'product_id' => $product->id];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::sole();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->put(route('orders.update', $order), array_replace($payload, ['version' => 1, 'product_source' => 'custom', 'product_name' => 'Desain khusus pelanggan', 'unit_price' => 750000]))
            ->assertSessionHasNoErrors();
        $this->assertNull($order->fresh()->product_id);
        $this->assertSame('Desain khusus pelanggan', $order->fresh()->product_name);
        $this->assertSame(750000, $order->fresh()->grand_total);
        $this->put(route('orders.update', $order), array_replace($payload, ['version' => 2, 'product_name' => 'Nama custom lama']))
            ->assertSessionHasNoErrors();
        $this->assertSame($product->id, $order->fresh()->product_id);
        $this->assertSame($product->name, $order->fresh()->product_name);
        $this->assertSame('undangan_digital', $order->fresh()->type);
    }

    public function test_existing_catalog_requests_can_be_replayed_with_the_new_source_field(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create();
        $payload = $this->payload($product->type) + ['product_id' => $product->id, 'design_owner' => 'Dina'];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('orders.store'), $payload + ['product_source' => 'catalog'])->assertSessionHasNoErrors();
        $this->post(route('orders.store'), $payload + ['product_source' => 'custom', 'product_name' => $product->name])->assertSessionHasErrors('request_token');

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame($product->id, Order::sole()->product_id);
    }

    public function test_legacy_manual_lainnya_requests_still_save_and_replay(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = $this->payload('lainnya') + ['product_name' => 'Pesanan manual lama'];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('orders.store'), $payload + ['product_source' => 'custom'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('orders', 1);
        $this->assertNull(Order::sole()->product_id);
    }

    public function test_catalog_mode_still_rejects_inactive_or_wrong_type_products(): void
    {
        $this->actingAs(User::factory()->create());
        $wrongType = Product::factory()->create(['type' => 'undangan_reseller']);
        $inactive = Product::factory()->create(['type' => 'undangan_digital', 'active' => false]);
        foreach ([$wrongType, $inactive] as $product) {
            $this->postJson(route('orders.store'), $this->payload('undangan_digital') + ['product_source' => 'catalog', 'product_id' => $product->id])
                ->assertUnprocessable()->assertJsonValidationErrors('product_id');
        }
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_digital_orders_appear_in_reports_and_calendar_without_reseller_milestones(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('orders.store'), $this->payload('undangan_digital') + ['product_source' => 'custom', 'product_name' => 'Digital khusus', 'event_date' => today()->addDays(20)->toDateString()])
            ->assertSessionHasNoErrors();
        $order = Order::sole();
        $schedule = app(ScheduleService::class);

        $this->assertStringContainsString($order->number, $schedule->dailyReport());
        $events = $schedule->events(today(), today()->addDays(30));
        $this->assertCount(1, $events);
        $this->assertSame('event', $events->sole()['kind']);
        $this->assertSame($order->event_date->toDateString(), $events->sole()['date']);
    }

    /** @return array<string, int|string> */
    private function payload(string $type): array
    {
        return ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan sumber barang', 'type' => $type, 'quantity' => 1, 'unit_price' => 500000, 'unit_cost' => 100000];
    }
}
