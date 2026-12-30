<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\RentalItem;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OrderAdditionalItemsTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_editing_adds_catalog_and_custom_items_to_the_same_order_and_invoice(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $order = Order::factory()->create();
        $payment = $order->payments()->create(['request_token' => (string) Str::uuid(), 'type' => 'DP', 'amount' => 300000, 'payment_date' => today()->toDateString()]);
        $product = Product::factory()->create(['type' => 'undangan_digital', 'name' => 'Paket digital tambahan']);
        $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [
            $this->line() + ['product_source' => 'catalog', 'product_id' => $product->id],
            $this->line() + ['product_source' => 'custom', 'product_name' => 'Barang custom tambahan'],
        ]])->assertSessionHasNoErrors();

        $saved = $order->fresh();
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame($order->number, $saved->number);
        $this->assertSame($order->invoice_number, $saved->invoice_number);
        $this->assertSame(1400000, $saved->grand_total);
        $this->assertSame(1100000, $saved->balance);
        $this->assertSame(660000, $saved->hpp);
        $this->assertSame(300000, $payment->fresh()->amount);
        $this->assertCount(2, $saved->additional_items);
        $this->assertTrue(Str::isUuid($saved->additional_items[0]['id']));
        $this->assertSame($product->id, $saved->additional_items[0]['product_id']);
        $this->assertSame('Barang custom tambahan', $saved->additional_items[1]['product_name']);
        $this->get(route('orders.invoice', $order))->assertOk()->assertViewHas('total', 1400000)->assertSee($product->name)->assertSee('Barang custom tambahan');
        $this->get(route('orders.show', $order))->assertOk()->assertSee($product->name)->assertSee('Barang custom tambahan');
        $this->get(route('finance.index', ['month' => today()->format('Y-m')]))->assertOk()->assertViewHas('hpp', 141429);
    }

    public function test_additional_items_can_be_changed_removed_or_preserved_by_legacy_forms(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $line = $this->line() + ['product_source' => 'custom', 'product_name' => 'Barang awal'];
        $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$line]])->assertSessionHasNoErrors();
        $savedLine = $order->fresh()->additional_items[0];
        $this->put(route('orders.update', $order), $this->payload($order->fresh()) + ['phone' => '081234'])
            ->assertSessionHasNoErrors();
        $this->assertSame([$savedLine], $order->fresh()->additional_items);
        $this->put(route('orders.update', $order), $this->payload($order->fresh()) + ['additional_items' => [array_replace($line, ['id' => $savedLine['id'], 'quantity' => 3, 'product_name' => 'Barang diubah'])]])->assertSessionHasNoErrors();
        $this->assertSame(1300000, $order->fresh()->grand_total);
        $this->assertSame($savedLine['id'], $order->fresh()->additional_items[0]['id']);
        $this->put(route('orders.update', $order), $this->payload($order->fresh()) + ['additional_items' => null])->assertSessionHasNoErrors();
        $this->assertSame([], $order->fresh()->additional_items);
        $this->assertSame(1000000, $order->fresh()->grand_total);
    }

    public function test_create_and_retry_with_additional_items_does_not_duplicate_the_order_or_payments(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan beberapa barang', 'type' => 'lainnya', 'product_name' => 'Barang utama', 'quantity' => 1, 'unit_price' => 500000, 'dp_received' => 1, 'payment_date' => today()->toDateString(), 'additional_items' => [$this->line() + ['product_source' => 'custom', 'product_name' => 'Barang kedua']]];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertSame(700000, $order->grand_total);
        $this->assertSame(350000, $order->paid_total);
        $this->assertDatabaseCount('payments', 1);
        $this->assertCount(1, $order->additional_items);
    }

    public function test_removing_a_rental_keeps_the_additional_items_in_the_order_total(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $rental = RentalItem::factory()->create();
        $booking = $rental->bookings()->create(['order_id' => $order->id, 'customer_name' => $order->customer_name, 'event_date' => $order->event_date, 'quantity' => 1, 'unit_price' => 50000]);
        $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$this->line() + ['product_source' => 'custom', 'product_name' => 'Barang tambahan']]])->assertSessionHasNoErrors();
        $this->assertSame(1250000, $order->fresh()->grand_total);
        $this->delete(route('rentals.destroy', $booking))->assertSessionHasNoErrors();
        $this->assertSame(1200000, $order->fresh()->grand_total);
        $this->assertCount(1, $order->fresh()->additional_items);
    }

    public function test_catalog_snapshots_survive_renaming_deactivation_and_deletion(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $product = Product::factory()->create(['name' => 'Nama katalog saat dipesan']);
        $line = $this->line() + ['product_source' => 'catalog', 'product_id' => $product->id];
        $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$line]])->assertSessionHasNoErrors();
        $line['id'] = $order->fresh()->additional_items[0]['id'];
        $product->update(['name' => 'Nama katalog baru', 'active' => false]);
        $this->put(route('orders.update', $order), $this->payload($order->fresh()) + ['additional_items' => [$line]])->assertSessionHasNoErrors();
        $this->assertSame('Nama katalog saat dipesan', $order->fresh()->additional_items[0]['product_name']);
        $product->delete();
        $this->get(route('orders.edit', $order))->assertOk()->assertSee('katalog tidak tersedia');
        $this->put(route('orders.update', $order), $this->payload($order->fresh()) + ['additional_items' => [$line]])->assertSessionHasNoErrors();
        $this->assertSame('Nama katalog saat dipesan', $order->fresh()->additional_items[0]['product_name']);
    }

    public function test_new_lines_cannot_use_unavailable_catalog_products_or_foreign_line_ids(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $product = Product::factory()->create(['active' => false]);
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$this->line() + ['product_source' => 'catalog', 'product_id' => $product->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_items.0.product_id');
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$this->line() + ['product_source' => 'custom', 'product_name' => 'Barang asing', 'id' => (string) Str::uuid()]]])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_items.0.id');
        $this->assertNull($order->fresh()->additional_items);
        $this->assertSame(1, $order->fresh()->version);
    }

    public function test_catalog_zero_cannot_be_treated_as_a_custom_additional_item(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$this->line() + ['product_source' => 'catalog', 'product_id' => 0, 'product_name' => 'Barang tanpa katalog']]])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_items.0.product_id');
        $this->assertNull($order->fresh()->additional_items);
    }

    public function test_removing_items_cannot_reduce_the_total_below_existing_payments(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$this->line() + ['product_source' => 'custom', 'product_name' => 'Barang lunas']]])->assertSessionHasNoErrors();
        $order->payments()->create(['request_token' => (string) Str::uuid(), 'type' => 'Pelunasan', 'amount' => 1200000, 'payment_date' => today()->toDateString()]);
        $this->putJson(route('orders.update', $order), $this->payload($order->fresh()) + ['additional_items' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('total_override');
        $this->assertCount(1, $order->fresh()->additional_items);
        $this->assertSame(0, $order->fresh()->balance);
    }

    #[TestWith(['quantity', 0])]
    #[TestWith(['unit_price', -1])]
    #[TestWith(['unit_cost', -1])]
    #[TestWith(['product_name', ''])]
    public function test_invalid_additional_item_fields_are_rejected(string $field, int|string $value): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $line = array_replace($this->line() + ['product_source' => 'custom', 'product_name' => 'Barang tambahan'], [$field => $value]);
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$line]])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_items.0.'.$field);
        $this->assertSame(1000000, $order->fresh()->grand_total);
    }

    public function test_limits_prevent_excessive_rows_and_totals(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $line = $this->line() + ['product_source' => 'custom', 'product_name' => 'Barang tambahan'];
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['additional_items' => array_fill(0, 51, $line)])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_items');
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['additional_items' => [array_replace($line, ['quantity' => 1000000, 'unit_price' => 1000000000])]])
            ->assertUnprocessable()->assertJsonValidationErrors('total_override');
        $this->assertNull($order->fresh()->additional_items);
    }

    #[TestWith(['id'])]
    #[TestWith(['product_name'])]
    #[TestWith(['quantity'])]
    public function test_malformed_additional_fields_leave_the_edit_form_usable(string $field): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $line = array_replace($this->line() + ['product_source' => 'custom', 'product_name' => 'Barang tambahan'], [$field => ['invalid']]);
        $this->from(route('orders.edit', $order))->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$line]])
            ->assertSessionHasErrors('additional_items.0.'.$field);
        $this->get(route('orders.edit', $order))->assertOk();
        $this->assertNull($order->fresh()->additional_items);
    }

    public function test_combined_invoice_includes_each_additional_item_without_double_counting(): void
    {
        $this->actingAs(User::factory()->create());
        $orders = Order::factory()->count(2)->create();
        foreach ($orders as $index => $order) {
            $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$this->line() + ['product_source' => 'custom', 'product_name' => 'Barang gabungan '.$index]]])->assertSessionHasNoErrors();
        }
        $this->get(route('invoices.combined', ['orders' => $orders->modelKeys()]))->assertOk()->assertViewHas('total', 2400000)
            ->assertSee('Barang gabungan 0')->assertSee('Barang gabungan 1')->assertSee('Rp1.000.000');
    }

    public function test_empty_additional_rows_preserve_legacy_create_request_replays(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan lama', 'type' => 'lainnya', 'product_name' => 'Barang utama', 'quantity' => 1, 'unit_price' => 500000];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('orders.store'), $payload + ['additional_items' => null])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_the_upgrade_can_be_applied_again_without_changing_existing_orders(): void
    {
        $order = Order::factory()->create();
        $migration = require database_path('migrations/2026_11_26_105316_add_additional_items_to_orders_table.php');
        $migration->up();
        $this->assertSame($order->invoice_number, $order->fresh()->invoice_number);
        $this->assertNull($order->fresh()->additional_items);
    }

    /** @return array<string, int|string> */
    private function payload(Order $order): array
    {
        return ['version' => $order->version ?? 1, 'customer_name' => $order->customer_name, 'type' => $order->type, 'product_source' => 'custom', 'product_name' => $order->product_name, 'quantity' => $order->quantity, 'unit_price' => $order->unit_price, 'unit_cost' => $order->unit_cost, 'event_date' => $order->event_date?->toDateString(), 'dp_target' => $order->dp_target];
    }

    /** @return array{quantity: int, unit_price: int, unit_cost: int} */
    private function line(): array
    {
        return ['quantity' => 2, 'unit_price' => 100000, 'unit_cost' => 40000];
    }
}
