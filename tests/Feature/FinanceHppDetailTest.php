<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinanceHppDetailTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_hpp_follows_each_payment_in_proportion_to_the_bill(): void
    {
        $order = Order::factory()->create(['customer_name' => 'Pelanggan DP', 'quantity' => 3, 'unit_cost' => 100000, 'supplier_shipping_cost' => 20000]);
        $this->pay($order, 'DP', 500000, '2026-12-03');
        $this->pay($order, 'Pelunasan', 500000, '2027-01-10');
        Order::factory()->create(['customer_name' => 'Belum Bayar', 'unit_cost' => 900000]);

        $this->get(route('finance.index', ['month' => '2026-12', 'tab' => 'hpp']))->assertOk()
            ->assertViewHas('hpp', 160000)->assertViewHas('gross', 340000)
            ->assertViewHas('hppRows', fn (Collection $rows): bool => $rows->map(fn (array $row): array => [$row['order']->customer_name, $row['hpp']])->all() === [['Pelanggan DP', 160000]])
            ->assertSeeInOrder(['Pelanggan DP', 'DP Rp500.000', '50,0% dari tagihan Rp1.000.000', 'Rp320.000', 'Produk: Rp300.000', 'Biaya pemasok: Rp20.000', 'Rp160.000', 'Total HPP bulan ini', 'Rp160.000']);
        $this->get(route('finance.index', ['month' => '2027-01']))->assertOk()->assertViewHas('hpp', 160000);
    }

    public function test_shares_add_up_exactly_to_order_hpp_and_refund_takes_its_portion_back(): void
    {
        $order = Order::factory()->create(['quantity' => 1, 'unit_cost' => 100000]);
        foreach ([333333, 333333, 333334] as $amount) {
            $this->pay($order, 'Cicilan', $amount, '2026-12-05');
        }
        $this->assertSame(100000, array_sum($order->fresh()->hppShares()));

        $refunded = Order::factory()->create(['quantity' => 1, 'unit_cost' => 400000]);
        $this->pay($refunded, 'Pelunasan', 1000000, '2026-12-01');
        $this->pay($refunded, 'Refund', 250000, '2026-12-20');
        $refunded->update(['grand_total' => 750000]);

        $this->assertSame([400000, -100000], array_values($refunded->fresh()->hppShares()));
        $this->get(route('finance.index', ['month' => '2026-12']))->assertOk()->assertViewHas('hpp', 400000);
    }

    private function pay(Order $order, string $type, int $amount, string $date): void
    {
        $order->payments()->create(['request_token' => (string) Str::uuid(), 'amount' => $amount, 'type' => $type, 'payment_date' => $date]);
    }
}
