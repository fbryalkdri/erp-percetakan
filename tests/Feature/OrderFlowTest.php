<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Order;
use App\Models\Product;
use App\Models\RentalItem;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OrderFlowTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    #[TestWith(['undangan_produksi', 'UPR'])]
    #[TestWith(['undangan_reseller', 'URS'])]
    #[TestWith(['hantaran', 'HTR'])]
    #[TestWith(['pokok_telur', 'PKT'])]
    #[TestWith(['lainnya', 'LNY'])]
    public function test_each_product_type_creates_order_with_correct_number_and_initial_stage(string $type, string $prefix): void
    {
        $product = Product::factory()->create(['type' => $type]);
        $payload = array_replace($this->payload($product->id), ['type' => $type, 'product_name' => 'Hampers keluarga']);

        $this->post('/orders', $payload)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertStringStartsWith($prefix.'-', Order::first()->number);
        $this->assertDatabaseHas('orders', ['type' => $type, 'current_stage' => 'Order Masuk']);
    }

    public function test_creating_order_saves_complete_pricing_and_dp_once(): void
    {
        $product = Product::factory()->create(['type' => 'undangan_produksi']);
        $addon = Addon::factory()->create(['unit_price' => 50000, 'unit_cost' => 20000]);
        $rental = RentalItem::factory()->create(['unit_price' => 200000, 'total_quantity' => 5]);
        $payload = $this->payload($product->id) + [
            'addons' => [['id' => $addon->id, 'quantity' => 2]],
            'rentals' => [['id' => $rental->id, 'quantity' => 1]],
            'express_percent' => 20, 'dp_target' => 760000, 'dp_received' => 1,
            'payment_date' => '2026-11-19',
        ];

        $this->post('/orders', $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/orders', $payload)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('orders', ['grand_total' => 1520000, 'dp_target' => 760000, 'current_stage' => 'Order Masuk']);
        $this->assertDatabaseHas('payments', ['amount' => 760000, 'type' => 'DP']);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('rental_bookings', 1);
        $this->get('/orders/'.Order::first()->id.'/invoice')->assertOk()->assertSee('1.520.000')->assertSee('Rental');
    }

    public function test_insufficient_rental_capacity_leaves_no_partial_order_or_dp(): void
    {
        $product = Product::factory()->create();
        $rental = RentalItem::factory()->create(['total_quantity' => 1]);

        $this->post('/orders', $this->payload($product->id) + [
            'rentals' => [['id' => $rental->id, 'quantity' => 2]],
            'dp_received' => 1, 'dp_target' => 500000, 'payment_date' => '2026-11-19',
        ])->assertSessionHasErrors('rentals');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_missing_required_fields_are_rejected_without_writing_order(): void
    {
        $this->post('/orders', [])->assertSessionHasErrors(['customer_name', 'type', 'quantity', 'unit_price'])
            ->assertSessionDoesntHaveErrors('event_date');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_reusing_a_saved_draft_token_for_different_customer_keeps_second_input_safe(): void
    {
        $product = Product::factory()->create();
        $payload = $this->payload($product->id);
        $this->post('/orders', $payload)->assertSessionHasNoErrors()->assertRedirect();

        $this->post('/orders', array_replace($payload, ['customer_name' => 'Alya & Rizky']))->assertSessionHasErrors('request_token');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('orders', ['customer_name' => 'Nadia & Farhan']);
    }

    public function test_boolean_dp_received_requires_a_payment_date_in_json_requests(): void
    {
        $product = Product::factory()->create();

        $this->postJson('/orders', $this->payload($product->id) + ['dp_received' => true, 'dp_target' => 500000])->assertUnprocessable()->assertJsonValidationErrors('payment_date');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_inactive_rental_master_does_not_block_contact_edit_on_existing_booking(): void
    {
        $product = Product::factory()->create();
        $rental = RentalItem::factory()->create();
        $payload = $this->payload($product->id) + ['rentals' => [['id' => $rental->id, 'quantity' => 1]]];
        $this->post('/orders', $payload)->assertSessionHasNoErrors();
        $order = Order::first();
        $rental->update(['active' => false]);

        $this->put('/orders/'.$order->id, array_replace($payload, ['version' => 1, 'phone' => '08112233']))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'phone' => '08112233']);
    }

    public function test_unselected_catalog_rows_do_not_count_toward_selected_addon_limit(): void
    {
        $product = Product::factory()->create();

        $this->post('/orders', $this->payload($product->id) + ['addons' => array_fill(0, 51, ['quantity' => 1])])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_addons', 0);
    }

    public function test_non_reseller_order_does_not_keep_hidden_supplier_costs(): void
    {
        $product = Product::factory()->create();

        $this->post('/orders', $this->payload($product->id) + ['supplier_shipping_cost' => 100000])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('orders', ['supplier_shipping_cost' => 0]);
    }

    public function test_invoice_number_uses_short_date_and_resets_monthly(): void
    {
        $product = Product::factory()->create();

        $this->travelTo(now()->setDateTime(2026, 11, 28, 9, 15, 0));
        $this->post('/orders', $this->payload($product->id))->assertSessionHasNoErrors();
        $this->post('/orders', $this->payload($product->id))->assertSessionHasNoErrors();

        $this->post('/logout')->assertRedirect('/login');
        $this->travelTo(now()->setDateTime(2026, 12, 3, 14, 5, 0));
        $this->post('/login', ['email' => User::firstOrFail()->email, 'password' => 'password'])->assertRedirect('/');
        $this->post('/orders', $this->payload($product->id))->assertSessionHasNoErrors();

        $orders = Order::orderBy('id')->get();
        $this->assertSame('INV_26_11_28_contoh_0001', $orders[0]->invoice_number);
        $this->assertSame('INV_26_11_28_contoh_0002', $orders[1]->invoice_number);
        $this->assertSame('INV_26_12_03_contoh_0001', $orders[2]->invoice_number);

        $this->get(route('orders.invoice', $orders[2]))->assertOk()
            ->assertSee('03 Desember 2026')->assertSee('INV_26_12_03_contoh_0001');
    }

    public function test_invoice_displays_legacy_number_in_the_current_format(): void
    {
        $order = Order::factory()->create(['invoice_number' => 'INV_2026_DESEMBER_04_0915_CONTOH_0001']);

        $this->get(route('orders.invoice', $order))->assertOk()
            ->assertSee('INV_26_12_04_contoh_0001');
    }

    private function payload(int $productId): array
    {
        return [
            'request_token' => (string) Str::uuid(), 'customer_name' => 'Nadia & Farhan',
            'phone' => '081234567890', 'type' => 'undangan_produksi', 'product_id' => $productId, 'design_owner' => 'Nadia',
            'event_date' => '2026-12-19', 'quantity' => 100, 'unit_price' => 10000, 'unit_cost' => 5000,
        ];
    }
}
