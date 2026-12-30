<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\RentalItem;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AuditInputAndOrderSafetyTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_irrelevant_non_text_search_input_does_not_break_pages(bool $ajax): void
    {
        $this->actingAs(User::factory()->create());
        if ($ajax) {
            $this->withHeaders(['Accept' => 'text/html', 'X-Requested-With' => 'XMLHttpRequest']);
        }

        foreach (['/', '/finance', '/appointments', '/bank-accounts', '/rentals', '/calendar', '/orders/create'] as $path) {
            $this->get($path.'?'.http_build_query(['q' => ['contoh']]))->assertOk()->assertSee('name="q"', false);
        }
    }

    public function test_global_search_preserves_and_escapes_text_but_limits_its_display_length(): void
    {
        $this->actingAs(User::factory()->create());
        $query = "<b>Contoh & Caf\u{00E9}</b>";
        $this->get('/?'.http_build_query(['q' => $query]))->assertOk()
            ->assertSee('value="'.e($query).'"', false)->assertDontSee($query, false);

        $this->get('/?'.http_build_query(['q' => str_repeat("\u{00E9}", 151)]))->assertOk()
            ->assertSee('value="'.str_repeat("\u{00E9}", 150).'"', false)
            ->assertDontSee(str_repeat("\u{00E9}", 151), false);
    }

    #[TestWith(['master_admin', false])]
    #[TestWith(['admin', false])]
    #[TestWith(['master_admin', true])]
    #[TestWith(['admin', true])]
    public function test_an_order_with_receipts_or_a_full_refund_cannot_be_deleted(string $role, bool $refunded): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $order = Order::factory()->create(['grand_total' => $refunded ? 500000 : 1000000]);
        $receipt = $order->payments()->create(['request_token' => (string) Str::uuid(), 'amount' => 500000, 'type' => 'DP', 'payment_date' => '2026-11-28']);
        if ($refunded) {
            $order->payments()->create(['request_token' => (string) Str::uuid(), 'amount' => 500000, 'type' => 'Refund', 'payment_date' => '2026-11-28']);
        }
        $income = $refunded ? 0 : 500000;
        $this->get('/finance?month=2026-11')->assertOk()->assertViewHas('income', $income);

        $this->from(route('orders.show', $order))->delete(route('orders.destroy', $order))
            ->assertRedirect(route('orders.show', $order))->assertSessionHasErrors('order');

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
        $this->assertDatabaseHas('payments', ['id' => $receipt->id, 'amount' => 500000]);
        $this->assertDatabaseCount('payments', $refunded ? 2 : 1);
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'order.deleted')->count());
        $this->get('/finance?month=2026-11')->assertOk()->assertViewHas('income', $income);
        $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('Riwayat pembayaran dipertahankan')
            ->assertDontSee('action="'.route('orders.destroy', $order).'"', false);
    }

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_unpaid_orders_can_still_be_deleted_without_losing_rental_bookings(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $order = Order::factory()->create();
        $item = RentalItem::factory()->create();
        $booking = $item->bookings()->create(['order_id' => $order->id, 'customer_name' => $order->customer_name, 'event_date' => '2026-12-19', 'quantity' => 1, 'unit_price' => 10000]);

        $this->delete(route('orders.destroy', $order))->assertSessionHasNoErrors()->assertRedirect(route('orders.index'));

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseHas('rental_bookings', ['id' => $booking->id, 'order_id' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.deleted', 'subject_id' => $order->id]);
    }
}
