<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonthlyDashboardTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_dashboard_and_finance_use_the_same_month_boundaries(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        foreach (['2026-10-31' => 50000, '2026-11-01' => 100000, '2026-11-30' => 150000, '2026-12-01' => 200000] as $date => $amount) {
            $order->payments()->create(['request_token' => (string) Str::uuid(), 'amount' => $amount, 'type' => 'Cicilan', 'payment_date' => $date]);
            Expense::create(['category' => 'Operasional', 'description' => 'Test expense', 'amount' => $amount, 'expense_date' => $date]);
        }

        $this->get('/')->assertOk()->assertViewHas('stats', fn (array $stats): bool => (int) $stats['income'] === 250000 && (int) $stats['expenses'] === 250000);
        $this->get('/finance?month=2026-11')->assertOk()->assertViewHas('income', 250000)->assertViewHas('expenseTotal', 250000);
    }
}
