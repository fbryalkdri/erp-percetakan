<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class EditOrderPaymentsTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_either_role_can_correct_a_payment_from_edit_order_and_update_financial_views(string $role): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $this->actingAs($actor);
        $order = Order::factory()->create(['unit_price' => 649000, 'base_total' => 649000, 'normal_total' => 649000, 'grand_total' => 649000, 'dp_target' => 324500]);
        $payment = $this->payment($order, 331000);
        $this->get(route('orders.edit', $order))->assertOk()->assertSee('name="payment_updates[0][amount]"', false)->assertSee('data-payment-amount', false);
        $this->put(route('orders.update', $order), $this->payload($order) + ['payment_updates' => [$this->correction($payment, 324500)]])
            ->assertSessionHasNoErrors()->assertRedirect(route('orders.show', $order));

        $this->assertSame(324500, $order->fresh()->paid_total);
        $this->assertSame(324500, $order->fresh()->balance);
        $this->assertSame(324500, $order->fresh()->dp_target);
        $this->assertSame('DP', $payment->fresh()->type);
        $this->assertSame($payment->payment_date->toDateString(), $payment->fresh()->payment_date->toDateString());
        $this->assertSame($payment->request_token, $payment->fresh()->request_token);
        $this->assertSame('Catatan asli', $payment->fresh()->notes);
        $this->assertDatabaseCount('payments', 1);
        $this->get(route('orders.invoice', $order))->assertOk()->assertViewHas('paid', 324500)->assertViewHas('invoiceSummary.dp_paid', 324500);
        $this->get(route('finance.index', ['month' => today()->format('Y-m')]))->assertOk()->assertViewHas('income', 324500);
        $audit = DB::table('audit_logs')->where('action', 'payment.updated')->where('subject_id', $payment->id)->sole();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame(331000, json_decode($audit->changes, true)['before']['amount']);
        $this->assertSame(324500, json_decode($audit->changes, true)['after']['amount']);
    }

    public function test_multiple_payments_keep_their_identity_and_are_summed_after_correction(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $dp = $this->payment($order, 200000);
        $installment = $this->payment($order, 100000, 'Cicilan');
        $this->put(route('orders.update', $order), $this->payload($order) + ['payment_updates' => [$this->correction($dp, 150000), $this->correction($installment, 125000)]])
            ->assertSessionHasNoErrors();

        $this->assertSame(275000, $order->fresh()->paid_total);
        $this->assertSame(725000, $order->fresh()->balance);
        $this->assertDatabaseCount('payments', 2);
        $this->assertSame('Cicilan', $installment->fresh()->type);
        $this->assertSame(150000, $dp->fresh()->amount);
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    #[TestWith(['12.50'])]
    #[TestWith([1000000000001])]
    public function test_invalid_payment_amounts_are_rejected(int|string $amount): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order, 200000);
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['payment_updates' => [array_replace($this->correction($payment, 150000), ['amount' => $amount])]])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_updates.0.amount');
        $this->assertSame(200000, $payment->fresh()->amount);
        $this->assertSame(1, $order->fresh()->version);
    }

    public function test_payments_from_another_order_cannot_be_modified(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $foreign = $this->payment(Order::factory()->create(), 200000);
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['phone' => '081234', 'payment_updates' => [$this->correction($foreign, 150000)]])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_updates.0.amount');
        $this->assertSame(200000, $foreign->fresh()->amount);
        $this->assertNull($order->fresh()->phone);
        $this->assertSame(1, $order->fresh()->version);
    }

    #[TestWith(['id'])]
    #[TestWith(['amount'])]
    #[TestWith(['original_amount'])]
    public function test_malformed_payment_fields_return_to_a_usable_edit_form(string $field): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order, 200000);
        $update = array_replace($this->correction($payment, 150000), [$field => ['invalid']]);
        $this->from(route('orders.edit', $order))->put(route('orders.update', $order), $this->payload($order) + ['payment_updates' => [$update]])
            ->assertSessionHasErrors('payment_updates.0.'.$field);
        $this->get(route('orders.edit', $order))->assertOk();
        $this->assertSame(200000, $payment->fresh()->amount);
    }

    public function test_a_changed_or_deleted_payment_cannot_be_overwritten_by_a_stale_form(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order, 200000);
        $payload = $this->payload($order) + ['payment_updates' => [$this->correction($payment, 150000)]];
        $payment->update(['amount' => 250000]);
        $this->putJson(route('orders.update', $order), $payload)->assertUnprocessable()->assertJsonValidationErrors('payment_updates.0.amount');
        $this->assertSame(250000, $payment->fresh()->amount);
        $payment->delete();
        $this->putJson(route('orders.update', $order), $payload)->assertUnprocessable()->assertJsonValidationErrors('payment_updates.0.amount');
        $this->assertSame(1, $order->fresh()->version);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_overpayment_rolls_back_the_order_payment_and_audit_changes(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order, 200000);
        $auditCount = DB::table('audit_logs')->count();
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['phone' => '081234', 'payment_updates' => [$this->correction($payment, 1000001)]])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_updates');
        $this->assertSame(200000, $payment->fresh()->amount);
        $this->assertNull($order->fresh()->phone);
        $this->assertSame(1, $order->fresh()->version);
        $this->assertDatabaseCount('audit_logs', $auditCount);
    }

    public function test_order_total_and_payment_can_be_reduced_together(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order, 800000);
        $this->put(route('orders.update', $order), array_replace($this->payload($order), ['unit_price' => 500000, 'payment_updates' => [$this->correction($payment, 400000)]]))
            ->assertSessionHasNoErrors();
        $this->assertSame(500000, $order->fresh()->grand_total);
        $this->assertSame(400000, $order->fresh()->paid_total);
        $this->assertSame(100000, $order->fresh()->balance);
    }

    public function test_an_additional_payment_is_included_in_the_final_overpayment_check(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order, 200000);
        $payload = $this->payload($order) + ['payment_updates' => [$this->correction($payment, 900000)]];
        $this->payment($order, 150000, 'Cicilan');
        $this->putJson(route('orders.update', $order), $payload)->assertUnprocessable()->assertJsonValidationErrors('payment_updates');
        $this->assertSame(350000, $order->fresh()->paid_total);
    }

    public function test_old_order_forms_without_payment_updates_preserve_payments(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order, 200000);
        $this->put(route('orders.update', $order), $this->payload($order) + ['phone' => '081234'])->assertSessionHasNoErrors();
        $this->assertSame(200000, $payment->fresh()->amount);
        $this->assertSame('081234', $order->fresh()->phone);
    }

    public function test_payment_corrections_cannot_be_used_to_create_an_order(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order, 200000);
        $this->postJson(route('orders.store'), $this->payload($order) + ['request_token' => (string) Str::uuid(), 'payment_updates' => [$this->correction($payment, 150000)]])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_updates');
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(200000, $payment->fresh()->amount);
    }

    public function test_replaying_a_combined_payment_preserves_the_corrected_amount_and_other_orders(): void
    {
        $this->actingAs(User::factory()->create());
        $orders = Order::factory()->count(2)->create();
        $payload = ['orders' => $orders->modelKeys(), 'request_token' => (string) Str::uuid(), 'amount' => 400000, 'type' => 'DP', 'payment_date' => today()->toDateString()];
        $this->post(route('invoices.payments.store'), $payload)->assertSessionHasNoErrors();
        $payment = $orders[0]->payments()->sole();
        $this->put(route('orders.update', $orders[0]), $this->payload($orders[0]) + ['payment_updates' => [$this->correction($payment, 150000)]])->assertSessionHasNoErrors();
        $this->post(route('invoices.payments.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(150000, $orders[0]->fresh()->paid_total);
        $this->assertSame(200000, $orders[1]->fresh()->paid_total);
        $this->assertDatabaseCount('payments', 2);
    }

    /** @return array<string, int|string> */
    private function payload(Order $order): array
    {
        return ['version' => $order->version ?? 1, 'customer_name' => $order->customer_name, 'type' => $order->type, 'product_source' => 'custom', 'product_name' => $order->product_name, 'quantity' => $order->quantity, 'unit_price' => $order->unit_price, 'unit_cost' => $order->unit_cost, 'dp_target' => $order->dp_target];
    }

    private function payment(Order $order, int $amount, string $type = 'DP'): Payment
    {
        return $order->payments()->create(['request_token' => (string) Str::uuid(), 'amount' => $amount, 'type' => $type, 'payment_date' => today()->toDateString(), 'notes' => 'Catatan asli']);
    }

    /** @return array{id: int, amount: int, original_amount: int} */
    private function correction(Payment $payment, int $amount): array
    {
        return ['id' => $payment->id, 'amount' => $amount, 'original_amount' => $payment->amount];
    }
}
