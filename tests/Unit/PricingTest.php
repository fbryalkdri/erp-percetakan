<?php

namespace Tests\Unit;

use App\Services\PaymentAllocator;
use App\Services\Pricing;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PricingTest extends TestCase
{
    public function test_express_excludes_rental_and_total_matches_prd_example(): void
    {
        $result = (new Pricing)->calculate(100, 10000, [['quantity' => 2, 'unit_price' => 50000, 'unit_cost' => 25000]], 20, 200000);

        $this->assertSame(1000000, $result['base_total']);
        $this->assertSame(100000, $result['addon_total']);
        $this->assertSame(220000, $result['express_total']);
        $this->assertSame(1520000, $result['grand_total']);
    }

    public function test_fractional_express_percentage_rounds_half_rupiah_up_exactly(): void
    {
        $this->assertSame(29, (new Pricing)->calculate(1, 5000, [], 0.57)['express_total']);
    }

    public function test_override_keeps_normal_total_available_for_invoice_adjustment(): void
    {
        $result = (new Pricing)->calculate(1, 1000000, [], 0, 200000, 1100000);

        $this->assertSame(1200000, $result['normal_total']);
        $this->assertSame(1100000, $result['grand_total']);
    }

    public function test_additional_items_enter_the_product_total_and_express_basis_with_their_own_prices(): void
    {
        $result = (new Pricing)->calculate(1, 1000000, [['quantity' => 1, 'unit_price' => 100000]], 20, 50000, 1400000, [['quantity' => 2, 'unit_price' => 100000]]);
        $this->assertSame(1200000, $result['base_total']);
        $this->assertSame(260000, $result['express_total']);
        $this->assertSame(1610000, $result['normal_total']);
        $this->assertSame(1400000, $result['grand_total']);
    }

    public function test_combined_payment_preserves_every_rupiah_and_never_exceeds_balance(): void
    {
        $allocations = (new PaymentAllocator)->allocate(100, [11 => 100, 12 => 100, 13 => 100]);

        $this->assertSame([11 => 34, 12 => 33, 13 => 33], $allocations);
        $this->assertSame(100, array_sum($allocations));
        $this->assertSame([11 => 1, 12 => 2], (new PaymentAllocator)->allocate(3, [11 => 1, 12 => 2]));
    }

    public function test_combined_payment_rejects_overpayment(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PaymentAllocator)->allocate(301, [11 => 100, 12 => 200]);
    }
}
