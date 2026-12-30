<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\Pricing;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PackagePricingTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith([1, 50000])]
    #[TestWith([9, 450000])]
    #[TestWith([10, 450000])]
    #[TestWith([11, 500000])]
    #[TestWith([19, 900000])]
    #[TestWith([20, 900000])]
    #[TestWith([21, 950000])]
    public function test_whole_packages_repeat_and_remaining_items_use_the_normal_unit_price(int $quantity, int $expected): void
    {
        $this->assertSame($expected, Pricing::productTotal($quantity, 50000, ['quantity' => 10, 'price' => 450000]));
    }

    public function test_catalog_can_save_and_disable_an_optional_package(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = ['name' => 'Paket hantaran', 'type' => 'hantaran', 'unit_price' => 50000, 'unit_cost' => 20000, 'active' => 1, 'package_enabled' => 1, 'package_quantity' => 10, 'package_price' => 450000];
        $this->post(route('products.store'), $payload)->assertSessionHasNoErrors();
        $product = Product::sole();
        $this->assertSame(['quantity' => 10, 'price' => 450000], $product->package_pricing);
        $this->assertSame(50000, $product->tierFor(11)->unit_price);
        $this->put(route('products.update', $product), array_replace($payload, ['package_enabled' => 0]))->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->package_pricing);
    }

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_order_invoice_and_full_payment_use_the_package_subtotal(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $product = $this->product();
        $payload = $this->payload($product) + ['initial_payment' => 'Pelunasan', 'payment_date' => today()->toDateString()];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertSame(500000, $order->grand_total);
        $this->assertSame(500000, $order->paid_total);
        $this->assertSame(0, $order->balance);
        $this->assertSame(220000, $order->hpp);
        $this->assertSame($product->package_pricing, $order->package_pricing);
        $this->assertDatabaseCount('payments', 1);
        $this->get(route('orders.invoice', $order))->assertOk()->assertViewHas('total', 500000)->assertSee('paket')->assertSee('Rp450.000');
    }

    public function test_saved_orders_keep_package_rules_when_the_catalog_price_changes(): void
    {
        $this->actingAs(User::factory()->create());
        $product = $this->product();
        $payload = $this->payload($product);
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::sole();
        $product->update(['package_pricing' => ['quantity' => 10, 'price' => 400000]]);
        $this->put(route('orders.update', $order), array_replace($payload, ['version' => 1, 'quantity' => 21]))->assertSessionHasNoErrors();
        $this->assertSame(950000, $order->fresh()->grand_total);
        $this->assertSame(450000, $order->fresh()->package_pricing['price']);
        $this->put(route('orders.update', $order), array_replace($payload, ['version' => 2, 'quantity' => 21, 'use_package_pricing' => 0]))->assertSessionHasNoErrors();
        $this->assertSame(1050000, $order->fresh()->grand_total);
        $this->assertNull($order->fresh()->package_pricing);
    }

    public function test_additional_items_and_express_use_their_own_package_totals(): void
    {
        $this->actingAs(User::factory()->create());
        $product = $this->product();
        $payload = ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan barang paket', 'type' => 'lainnya', 'product_name' => 'Barang utama', 'quantity' => 1, 'unit_price' => 100000, 'unit_cost' => 0, 'express_percent' => 10, 'additional_items' => [['product_source' => 'catalog', 'product_id' => $product->id, 'quantity' => 11, 'unit_price' => 50000, 'unit_cost' => 20000, 'use_package_pricing' => 1]]];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertSame(600000, $order->base_total);
        $this->assertSame(60000, $order->express_total);
        $this->assertSame(660000, $order->grand_total);
        $this->assertSame(220000, $order->hpp);
        $this->assertSame(450000, $order->additional_items[0]['package_pricing']['price']);
    }

    public function test_old_orders_without_a_package_are_not_automatically_repriced(): void
    {
        $this->actingAs(User::factory()->create());
        $product = $this->product();
        $order = Order::factory()->create(['product_id' => $product->id, 'type' => 'hantaran', 'quantity' => 11, 'unit_price' => 50000, 'grand_total' => 550000]);
        $payload = $this->payload($product);
        unset($payload['use_package_pricing']);
        $this->put(route('orders.update', $order), $payload + ['version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(550000, $order->fresh()->grand_total);
        $this->assertNull($order->fresh()->package_pricing);
    }

    public function test_invalid_package_settings_cannot_be_saved(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = ['name' => 'Paket invalid', 'type' => 'hantaran', 'unit_price' => 50000, 'unit_cost' => 20000, 'package_enabled' => 1, 'package_quantity' => 10, 'package_price' => 450000];
        foreach ([['package_quantity', 1], ['package_price', 0], ['package_price', 500001], ['package_price', '450000.50']] as [$field, $value]) {
            $this->postJson(route('products.store'), array_replace($payload, [$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseCount('products', 0);
    }

    public function test_removing_a_rental_preserves_package_pricing(): void
    {
        $this->actingAs(User::factory()->create());
        $product = $this->product();
        $item = RentalItem::factory()->create(['total_quantity' => 5]);
        $this->post(route('orders.store'), $this->payload($product) + ['event_date' => today()->addDays(30)->toDateString(), 'rentals' => [['id' => $item->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->delete(route('rentals.destroy', $order->rentalBookings->sole()))->assertSessionHasNoErrors();
        $this->assertSame(500000, $order->fresh()->grand_total);
    }

    public function test_additional_package_snapshots_survive_catalog_changes_and_switching_to_custom(): void
    {
        $this->actingAs(User::factory()->create());
        $product = $this->product();
        $payload = ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan paket tambahan', 'type' => 'lainnya', 'product_name' => 'Barang utama', 'quantity' => 1, 'unit_price' => 100000, 'additional_items' => [['product_source' => 'catalog', 'product_id' => $product->id, 'quantity' => 11, 'unit_price' => 50000, 'unit_cost' => 20000, 'use_package_pricing' => 1]]];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::sole();
        $payload['additional_items'][0]['id'] = $order->additional_items[0]['id'];
        $payload['additional_items'][0]['quantity'] = 21;
        $product->update(['package_pricing' => ['quantity' => 10, 'price' => 400000]]);
        $this->put(route('orders.update', $order), $payload + ['version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1050000, $order->fresh()->grand_total);
        $payload['additional_items'][0]['product_source'] = 'custom';
        $payload['additional_items'][0]['product_name'] = 'Barang custom';
        unset($payload['additional_items'][0]['use_package_pricing']);
        $this->put(route('orders.update', $order), $payload + ['version' => 2])->assertSessionHasNoErrors();
        $this->assertSame(1150000, $order->fresh()->grand_total);
        $this->assertNull($order->fresh()->additional_items[0]['package_pricing']);
    }

    public function test_submitted_package_rules_cannot_override_the_catalog_snapshot(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('orders.store'), $this->payload($this->product()) + ['package_pricing' => ['quantity' => 10, 'price' => 1]])->assertSessionHasNoErrors();
        $this->assertSame(500000, Order::sole()->grand_total);
        $this->assertSame(450000, Order::sole()->package_pricing['price']);
    }

    #[TestWith(['package_quantity'])]
    #[TestWith(['package_price'])]
    public function test_malformed_package_fields_return_to_a_usable_catalog_form(string $field): void
    {
        $this->actingAs(User::factory()->create());
        $payload = ['name' => 'Paket invalid', 'type' => 'hantaran', 'unit_price' => 50000, 'unit_cost' => 20000, 'package_enabled' => 1, 'package_quantity' => 10, 'package_price' => 450000];
        $this->from(route('products.index'))->post(route('products.store'), array_replace($payload, [$field => ['invalid']]))->assertSessionHasErrors($field);
        $this->get(route('products.index'))->assertOk();
    }

    public function test_migration_can_be_reapplied_without_losing_package_rules(): void
    {
        $product = $this->product();
        $migration = require database_path('migrations/2026_11_26_145503_add_package_pricing_to_products_and_orders_tables.php');
        $migration->up();
        $this->assertSame(450000, $product->fresh()->package_pricing['price']);
    }

    public function test_catalog_changes_cannot_silently_change_a_displayed_package_quote(): void
    {
        $this->actingAs(User::factory()->create());
        $product = $this->product();
        $product->update(['package_pricing' => ['quantity' => 10, 'price' => 400000]]);
        $this->postJson(route('orders.store'), $this->payload($product) + ['package_quote' => '10:450000'])
            ->assertUnprocessable()->assertJsonValidationErrors('use_package_pricing');
        $this->postJson(route('orders.store'), ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan harga berubah', 'type' => 'lainnya', 'product_name' => 'Utama', 'quantity' => 1, 'unit_price' => 100000, 'additional_items' => [['product_source' => 'catalog', 'product_id' => $product->id, 'quantity' => 11, 'unit_price' => 50000, 'unit_cost' => 0, 'use_package_pricing' => 1, 'package_quote' => '10:450000']]])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_items.0.use_package_pricing');
        $this->assertDatabaseCount('orders', 0);
    }

    private function product(): Product
    {
        $product = Product::factory()->create(['type' => 'hantaran', 'name' => 'Hantaran harga paket', 'package_pricing' => ['quantity' => 10, 'price' => 450000]]);
        $product->tiers()->create(['min_quantity' => 1, 'max_quantity' => null, 'unit_price' => 50000, 'unit_cost' => 20000]);

        return $product;
    }

    /** @return array<string, int|string> */
    private function payload(Product $product): array
    {
        return ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan harga paket', 'type' => 'hantaran', 'product_source' => 'catalog', 'product_id' => $product->id, 'quantity' => 11, 'unit_price' => 50000, 'unit_cost' => 20000, 'use_package_pricing' => 1];
    }
}
