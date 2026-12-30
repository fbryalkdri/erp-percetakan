<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\RentalItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RefundPaymentTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-27 10:00:00', 'Asia/Jakarta'));
    }

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_refund_reduces_the_invoice_and_net_payment_once_for_either_role(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $order = Order::factory()->create();
        $receipt = $this->receipt($order);
        $payload = $this->refund();
        $this->post(route('orders.payments.store', $order), $payload)->assertSessionHasNoErrors();
        $this->post(route('orders.payments.store', $order), $payload)->assertSessionHasNoErrors();
        $this->assertSame(900000, $order->fresh()->grand_total);
        $this->assertSame(900000, $order->fresh()->paid_total);
        $this->assertSame(900000, $order->fresh()->load('payments')->paid_total);
        $this->assertSame(100000, $order->fresh()->refunded_total);
        $this->assertSame(0, $order->fresh()->balance);
        $this->assertSame(1000000, $order->fresh()->normal_total);
        $this->assertNull($order->fresh()->total_override);
        $this->assertSame(1000000, $receipt->fresh()->amount);
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'type' => 'Refund', 'amount' => 100000]);
        $this->assertDatabaseCount('payments', 2);
        $this->assertSame(2, $order->fresh()->version);
        $this->get(route('orders.invoice', $order))->assertOk()->assertViewHas('total', 900000)->assertViewHas('paid', 900000)
            ->assertViewHas('invoiceSummary.refunded', 100000)->assertViewHas('invoiceSummary.discount', 0);
        $this->get(route('finance.index', ['month' => '2026-11']))->assertOk()->assertViewHas('income', 900000)->assertViewHas('refundTotal', 100000);
        $this->get(route('dashboard'))->assertOk()->assertViewHas('stats.income', 900000);
    }

    public function test_full_refund_keeps_receipt_history_and_never_creates_a_negative_invoice(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->receipt($order);
        $this->get(route('orders.show', $order))->assertOk()->assertSee('Refund');
        $this->post(route('orders.payments.store', $order), $this->refund(1000000))->assertSessionHasNoErrors();
        $this->assertSame(0, $order->fresh()->grand_total);
        $this->assertSame(0, $order->fresh()->paid_total);
        $this->assertSame(0, $order->fresh()->balance);
        $this->assertSame(0, $order->fresh()->dp_target);
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('Refund')->assertSee('Rp1.000.000')->assertSee('Rp-1.000.000');
        $this->assertDatabaseCount('payments', 2);
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    #[TestWith(['1.50'])]
    #[TestWith([500001])]
    public function test_invalid_or_excessive_refunds_are_rejected_atomically(int|string $amount): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->receipt($order, 500000);
        $audits = DB::table('audit_logs')->count();
        $this->postJson(route('orders.payments.store', $order), array_replace($this->refund(), ['amount' => $amount]))->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertSame(1000000, $order->fresh()->grand_total);
        $this->assertSame(500000, $order->fresh()->paid_total);
        $this->assertSame(1, $order->fresh()->version);
        $this->assertDatabaseCount('payment_requests', 0);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('audit_logs', $audits);
    }

    public function test_an_unpaid_order_cannot_be_refunded(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->postJson(route('orders.payments.store', $order), $this->refund(1))->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(1000000, $order->fresh()->grand_total);
    }

    public function test_combined_refunds_are_allocated_from_net_receipts_and_reduce_each_order(): void
    {
        $this->actingAs(User::factory()->create());
        $orders = Order::factory()->count(2)->create();
        $this->receipt($orders[0], 200000);
        $this->receipt($orders[1], 400000);
        $payload = $this->refund(300000) + ['orders' => $orders->modelKeys()];
        $this->post(route('invoices.payments.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('invoices.payments.store'), array_replace($payload, ['orders' => array_reverse($payload['orders'])]))->assertSessionHasNoErrors();
        $this->assertSame(900000, $orders[0]->fresh()->grand_total);
        $this->assertSame(800000, $orders[1]->fresh()->grand_total);
        $this->assertSame(100000, $orders[0]->fresh()->paid_total);
        $this->assertSame(200000, $orders[1]->fresh()->paid_total);
        $this->assertSame(800000, $orders[0]->fresh()->balance);
        $this->assertSame(600000, $orders[1]->fresh()->balance);
        $this->assertDatabaseCount('payments', 4);
    }

    public function test_existing_discount_and_refund_are_reported_separately_and_survive_editing_the_order(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['total_override' => 800000, 'grand_total' => 800000]);
        $this->receipt($order, 800000);
        $this->post(route('orders.payments.store', $order), $this->refund())->assertSessionHasNoErrors();
        $this->put(route('orders.update', $order), $this->orderPayload($order->fresh()))->assertSessionHasNoErrors();
        $this->assertSame(700000, $order->fresh()->grand_total);
        $this->assertSame(800000, $order->fresh()->total_override);
        $this->get(route('orders.invoice', $order))->assertOk()->assertViewHas('invoiceSummary.discount', 200000)->assertViewHas('invoiceSummary.refunded', 100000)->assertViewHas('total', 700000);
    }

    public function test_editing_and_deleting_a_refund_update_both_the_bill_and_payment(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->receipt($order);
        $payload = $this->refund();
        $this->post(route('orders.payments.store', $order), $payload)->assertSessionHasNoErrors();
        $refund = $order->payments()->where('type', 'Refund')->sole();
        $this->patch(route('orders.payments.update', [$order, $refund]), ['payment_update' => ['amount' => 150000, 'payment_date' => '2026-11-26', 'original_amount' => 100000, 'original_payment_date' => '2026-11-27']])->assertSessionHasNoErrors();
        $this->assertSame(850000, $order->fresh()->grand_total);
        $this->assertSame(850000, $order->fresh()->paid_total);
        $this->assertSame('2026-11-26', $refund->fresh()->payment_date->toDateString());
        $this->delete(route('payments.destroy', $refund))->assertSessionHasNoErrors();
        $this->assertSame(1000000, $order->fresh()->grand_total);
        $this->assertSame(1000000, $order->fresh()->paid_total);
        $this->post(route('orders.payments.store', $order), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(1000000, $order->fresh()->grand_total);
    }

    public function test_the_source_receipt_cannot_be_deleted_or_reduced_below_existing_refunds(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $receipt = $this->receipt($order);
        $this->post(route('orders.payments.store', $order), $this->refund())->assertSessionHasNoErrors();
        $this->deleteJson(route('payments.destroy', $receipt))->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->patchJson(route('orders.payments.update', [$order, $receipt]), ['payment_update' => ['amount' => 50000, 'payment_date' => '2026-11-27', 'original_amount' => 1000000, 'original_payment_date' => '2026-11-27']])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_update.amount');
        $this->assertSame(1000000, $receipt->fresh()->amount);
        $this->assertSame(900000, $order->fresh()->grand_total);
    }

    public function test_order_editor_recalculates_refund_amounts_without_double_counting(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->receipt($order);
        $this->post(route('orders.payments.store', $order), $this->refund())->assertSessionHasNoErrors();
        $refund = $order->payments()->where('type', 'Refund')->sole();
        $this->put(route('orders.update', $order), $this->orderPayload($order->fresh()) + ['payment_updates' => [['id' => $refund->id, 'amount' => 150000, 'original_amount' => 100000]]])->assertSessionHasNoErrors();
        $this->assertSame(850000, $order->fresh()->grand_total);
        $this->assertSame(850000, $order->fresh()->paid_total);
    }

    public function test_refund_cash_flow_uses_its_own_date_and_can_make_a_month_negative(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->receipt($order)->update(['payment_date' => '2026-10-31']);
        $this->post(route('orders.payments.store', $order), $this->refund())->assertSessionHasNoErrors();
        $this->get(route('finance.index', ['month' => '2026-10']))->assertOk()->assertViewHas('income', 1000000);
        $this->get(route('finance.index', ['month' => '2026-11']))->assertOk()->assertViewHas('income', -100000)->assertViewHas('refundTotal', 100000);
        $this->get(route('dashboard'))->assertOk()->assertViewHas('stats.income', -100000);
    }

    public function test_refund_preserves_the_credit_when_a_rental_is_removed(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['normal_total' => 1100000, 'grand_total' => 1100000, 'rental_total' => 100000]);
        $item = RentalItem::factory()->create();
        $booking = $order->rentalBookings()->create(['rental_item_id' => $item->id, 'customer_name' => $order->customer_name, 'event_date' => $order->event_date->toDateString(), 'quantity' => 1, 'unit_price' => 100000]);
        $this->receipt($order, 400000);
        $this->post(route('orders.payments.store', $order), $this->refund())->assertSessionHasNoErrors();
        $this->delete(route('rentals.destroy', $booking))->assertSessionHasNoErrors();
        $this->assertSame(900000, $order->fresh()->grand_total);
        $this->assertSame(300000, $order->fresh()->paid_total);
        $this->assertSame(100000, $order->fresh()->refunded_total);
        $this->assertSame(0, $order->fresh()->rental_total);
    }

    public function test_an_order_editor_opened_before_a_refund_cannot_overwrite_the_adjusted_bill(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->receipt($order);
        $oldPayload = $this->orderPayload($order->fresh());
        $this->post(route('orders.payments.store', $order), $this->refund())->assertSessionHasNoErrors();
        $this->putJson(route('orders.update', $order), $oldPayload)->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertSame(900000, $order->fresh()->grand_total);
    }

    public function test_price_edits_cannot_make_the_invoice_negative_after_refund(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->receipt($order, 200000);
        $this->post(route('orders.payments.store', $order), $this->refund(150000))->assertSessionHasNoErrors();
        $this->putJson(route('orders.update', $order), array_replace($this->orderPayload($order->fresh()), ['unit_price' => 100000]))->assertUnprocessable()->assertJsonValidationErrors('total_override');
        $this->assertSame(850000, $order->fresh()->grand_total);
        $this->assertSame(1000000, $order->fresh()->unit_price);
    }

    public function test_guests_cannot_record_refunds(): void
    {
        $order = Order::factory()->create();
        $this->post(route('orders.payments.store', $order), $this->refund())->assertRedirect(route('login'));
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_malformed_refund_inputs_return_to_a_usable_form_without_creating_a_refund(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->receipt($order);
        $this->from(route('orders.invoice', $order))->post(route('orders.payments.store', $order), array_replace($this->refund(), ['amount' => ['invalid'], 'payment_date' => ['invalid'], 'notes' => ['invalid'], 'request_token' => ['invalid']]))
            ->assertSessionHasErrors(['amount', 'payment_date', 'notes', 'request_token']);
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('data-payment-entry', false);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_requests', 0);
        $this->assertSame(1000000, $order->fresh()->grand_total);
    }

    private function receipt(Order $order, int $amount = 1000000): Payment
    {
        return $order->payments()->create(['request_token' => (string) Str::uuid(), 'amount' => $amount, 'type' => 'DP', 'payment_date' => '2026-11-27']);
    }

    /** @return array{request_token: string, amount: int, type: string, payment_date: string, notes: string} */
    private function refund(int $amount = 100000): array
    {
        return ['request_token' => (string) Str::uuid(), 'amount' => $amount, 'type' => 'Refund', 'payment_date' => '2026-11-27', 'notes' => 'Pengembalian sebagian pesanan'];
    }

    /** @return array<string, int|string|null> */
    private function orderPayload(Order $order): array
    {
        return ['version' => $order->version, 'customer_name' => $order->customer_name, 'type' => $order->type, 'product_source' => 'custom', 'product_name' => $order->product_name, 'quantity' => $order->quantity, 'unit_price' => $order->unit_price, 'unit_cost' => $order->unit_cost, 'total_override' => $order->total_override, 'dp_target' => $order->dp_target];
    }
}
