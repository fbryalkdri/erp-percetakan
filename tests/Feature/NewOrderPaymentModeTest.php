<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class NewOrderPaymentModeTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_full_payment_uses_the_final_total_and_records_pelunasan_for_both_roles(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $payload = $this->payload() + ['initial_payment' => 'Pelunasan', 'dp_target' => 0, 'payment_date' => today()->toDateString(), 'payment_notes' => 'Pembayaran penuh saat order', 'express_percent' => 10, 'additional_items' => [['product_source' => 'custom', 'product_name' => 'Barang tambahan', 'quantity' => 2, 'unit_price' => 50000, 'unit_cost' => 10000]]];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::sole();

        $this->assertSame(660000, $order->grand_total);
        $this->assertSame(660000, $order->paid_total);
        $this->assertSame(0, $order->balance);
        $this->assertSame('Lunas', $order->payment_status);
        $this->assertSame('Order Masuk', $order->current_stage);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'type' => 'Pelunasan', 'amount' => 660000, 'payment_date' => today()->toDateString(), 'notes' => 'Pembayaran penuh saat order']);
        $this->get(route('orders.invoice', $order))->assertOk()->assertViewHas('invoiceSummary.dp_paid', 0)->assertViewHas('invoiceSummary.other_paid', 660000)->assertSee('LUNAS');
        $this->get(route('finance.index', ['month' => today()->format('Y-m')]))->assertOk()->assertViewHas('income', 660000);
    }

    public function test_explicit_dp_mode_still_records_the_target_dp_only(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('orders.store'), $this->payload() + ['initial_payment' => 'DP', 'dp_target' => 200000, 'payment_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(200000, Order::sole()->paid_total);
        $this->assertSame(300000, Order::sole()->balance);
        $this->assertDatabaseHas('payments', ['type' => 'DP', 'amount' => 200000]);
    }

    public function test_none_mode_creates_no_payment_even_if_a_legacy_dp_checkbox_is_present(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('orders.store'), $this->payload() + ['initial_payment' => 'none', 'dp_received' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(500000, Order::sole()->balance);
    }

    #[TestWith(['DP'])]
    #[TestWith(['Pelunasan'])]
    public function test_both_received_payment_modes_require_a_date(string $mode): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson(route('orders.store'), $this->payload() + ['initial_payment' => $mode])->assertUnprocessable()->assertJsonValidationErrors('payment_date');
        $this->assertDatabaseCount('orders', 0);
    }

    #[TestWith(['unknown'])]
    #[TestWith([null])]
    #[TestWith([['Pelunasan']])]
    public function test_invalid_payment_modes_are_rejected(mixed $mode): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson(route('orders.store'), $this->payload() + ['initial_payment' => $mode])->assertUnprocessable()->assertJsonValidationErrors('initial_payment');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_full_payment_does_not_trust_a_submitted_amount_and_uses_manual_order_total(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('orders.store'), $this->payload() + ['initial_payment' => 'Pelunasan', 'total_override' => 450000, 'payment_amount' => 1, 'payment_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(450000, Order::sole()->paid_total);
        $this->assertSame(0, Order::sole()->balance);
    }

    public function test_free_orders_cannot_record_zero_rupiah_as_a_received_payment(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson(route('orders.store'), $this->payload() + ['initial_payment' => 'Pelunasan', 'total_override' => 0, 'dp_target' => 0, 'payment_date' => today()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('initial_payment');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_a_saved_full_payment_token_cannot_be_reused_as_a_dp_payment(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = $this->payload() + ['initial_payment' => 'Pelunasan', 'payment_date' => today()->toDateString()];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $this->postJson(route('orders.store'), array_replace($payload, ['initial_payment' => 'DP']))->assertUnprocessable()->assertJsonValidationErrors('request_token');
        $this->assertSame(500000, Order::sole()->paid_total);
        $this->assertDatabaseCount('payments', 1);
    }

    /** @return array<string, int|string> */
    private function payload(): array
    {
        return ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan pilihan pembayaran', 'type' => 'lainnya', 'product_name' => 'Paket pernikahan', 'quantity' => 2, 'unit_price' => 250000, 'unit_cost' => 100000];
    }
}
