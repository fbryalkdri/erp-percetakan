<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_combined_payment_is_allocated_once_and_overpayment_is_rejected(): void
    {
        $orders = Order::factory()->count(2)->create();
        $payload = ['request_token' => '22222222-2222-4222-8222-222222222222', 'orders' => $orders->modelKeys(), 'amount' => 1000001, 'type' => 'DP', 'payment_date' => '2026-11-19'];

        $this->post('/invoices/combined/payments', $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/invoices/combined/payments', $payload)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseCount('payments', 2);
        $this->assertSame(1000001, (int) Payment::sum('amount'));
        $this->assertDatabaseHas('payments', ['order_id' => $orders[0]->id, 'amount' => 500001]);
        $this->post('/orders/'.$orders[0]->id.'/payments', ['request_token' => '33333333-3333-4333-8333-333333333333', 'amount' => 500000, 'type' => 'Pelunasan', 'payment_date' => '2026-11-19'])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('payments', 2);
    }

    public function test_changing_contact_does_not_reprice_historical_addon(): void
    {
        $product = Product::factory()->create();
        $addon = Addon::factory()->create(['unit_price' => 10000]);
        $order = Order::factory()->create(['product_id' => $product->id, 'type' => $product->type, 'grand_total' => 1010000, 'normal_total' => 1010000, 'addon_total' => 10000]);
        $order->addons()->create(['addon_id' => $addon->id, 'name' => $addon->name, 'unit_price' => 10000, 'unit_cost' => 500, 'quantity' => 1]);
        $addon->update(['unit_price' => 20000]);

        $this->put('/orders/'.$order->id, ['version' => 1, 'type' => $order->type, 'product_id' => $product->id, 'customer_name' => 'Nadia & Farhan', 'phone' => '081111111', 'event_date' => '2026-12-19', 'quantity' => 1, 'unit_price' => 1000000, 'unit_cost' => 500000, 'dp_target' => 500000, 'addons' => [['id' => $addon->id, 'quantity' => 1]]])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'grand_total' => 1010000, 'phone' => '081111111', 'version' => 2]);
        $this->assertDatabaseHas('order_addons', ['order_id' => $order->id, 'unit_price' => 10000]);
    }

    public function test_stage_requires_valid_stage_and_current_version(): void
    {
        $order = Order::factory()->create();

        $this->patch('/orders/'.$order->id.'/stage', ['stage' => 'Tidak dikenal', 'version' => 1])->assertSessionHasErrors('stage');
        $this->patch('/orders/'.$order->id.'/stage', ['stage' => 'Pengerjaan', 'version' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->patch('/orders/'.$order->id.'/stage', ['stage' => 'Selesai', 'version' => 1])->assertSessionHasErrors('version');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'current_stage' => 'Pengerjaan', 'version' => 2]);
    }

    public function test_combined_invoice_can_show_each_orders_exact_dp_target(): void
    {
        $first = Order::factory()->create(['dp_target' => 333333]);
        $second = Order::factory()->create(['dp_target' => 222222]);

        $this->get('/invoices/combined?'.http_build_query(['orders' => [$first->id, $second->id], 'dp_mode' => 'per_order']))->assertOk()->assertSee('Rp333.333')->assertSee('Rp222.222');
    }

    public function test_order_detail_escapes_customer_text(): void
    {
        $order = Order::factory()->create(['customer_name' => '<script>alert(1)</script>']);

        $this->get('/orders/'.$order->id)->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    }
}
