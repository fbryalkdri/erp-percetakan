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

class EditPaymentDetailsTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_either_role_can_correct_an_existing_payment_date_and_amount_from_order_details(string $role): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $this->actingAs($actor);
        $order = Order::factory()->create();
        $payment = $this->payment($order);
        $otherPayment = $this->payment($order, 100000, 'Cicilan');
        $data = $this->correction($payment, ['amount' => 250000, 'payment_date' => '2026-10-15']);
        $this->patch('/orders/'.$order->id.'/payments/'.$payment->id, $data)
            ->assertSessionHasNoErrors()->assertRedirect(route('orders.show', $order));

        $this->assertSame(350000, $order->fresh()->paid_total);
        $this->assertSame(650000, $order->fresh()->balance);
        $this->assertSame(2, $order->fresh()->version);
        $this->assertSame('Order Masuk', $order->fresh()->current_stage);
        $this->assertSame($payment->request_token, $payment->fresh()->request_token);
        $this->assertSame('DP', $payment->fresh()->type);
        $this->assertSame('Catatan asli', $payment->fresh()->notes);
        $this->assertSame('2026-10-15', $payment->fresh()->payment_date->toDateString());
        $this->assertSame(100000, $otherPayment->fresh()->amount);
        $this->assertDatabaseCount('payments', 2);
        $this->get(route('orders.show', $order))->assertOk()->assertSee('Ubah pembayaran')->assertSee('15 Okt 2026')->assertSee('name="payment_update[amount]"', false);
        $this->get(route('orders.invoice', $order))->assertOk()->assertViewHas('paid', 350000)->assertSee('15 Okt 2026');
        $this->get(route('finance.index', ['month' => '2026-10']))->assertOk()->assertViewHas('income', 250000);
        $this->get(route('finance.index', ['month' => '2026-11']))->assertOk()->assertViewHas('income', 100000);
        $audit = DB::table('audit_logs')->where('action', 'payment.updated')->where('subject_id', $payment->id)->sole();
        $changes = json_decode($audit->changes, true);
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame(200000, $changes['before']['amount']);
        $this->assertSame(250000, $changes['after']['amount']);
        $this->assertSame('2026-10-15', substr($changes['after']['payment_date'], 0, 10));
    }

    public function test_a_fully_paid_order_still_allows_a_date_correction(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['current_stage' => 'Selesai']);
        $payment = $this->payment($order, 1000000, 'Pelunasan');
        $this->get(route('orders.show', $order))->assertOk()->assertSee('Ubah pembayaran');
        $this->patch($this->url($payment), $this->correction($payment, ['payment_date' => '2026-11-10']))->assertSessionHasNoErrors();
        $this->assertSame('2026-11-10', $payment->fresh()->payment_date->toDateString());
        $this->assertSame(1000000, $payment->fresh()->amount);
        $this->assertSame(0, $order->fresh()->balance);
        $this->assertSame('Selesai', $order->fresh()->current_stage);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_overpayment_is_rejected_without_changing_dates_amounts_or_audit_history(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order, 100000);
        $this->payment($order, 900000, 'Cicilan');
        $auditCount = DB::table('audit_logs')->count();
        $this->patchJson($this->url($payment), $this->correction($payment, ['amount' => 150000, 'payment_date' => '2026-10-15']))
            ->assertUnprocessable()->assertJsonValidationErrors('payment_update.amount');
        $this->assertSame(100000, $payment->fresh()->amount);
        $this->assertSame('2026-11-27', $payment->fresh()->payment_date->toDateString());
        $this->assertSame(1, $order->fresh()->version);
        $this->assertDatabaseCount('audit_logs', $auditCount);
    }

    #[TestWith(['amount', 0])]
    #[TestWith(['amount', -1])]
    #[TestWith(['amount', '12.50'])]
    #[TestWith(['amount', 1000000000001])]
    #[TestWith(['payment_date', '2026-02-30'])]
    #[TestWith(['original_payment_date', 'invalid'])]
    public function test_invalid_payment_corrections_are_rejected(string $field, int|string $value): void
    {
        $this->actingAs(User::factory()->create());
        $payment = $this->payment(Order::factory()->create());
        $this->patchJson($this->url($payment), $this->correction($payment, [$field => $value]))
            ->assertUnprocessable()->assertJsonValidationErrors('payment_update.'.$field);
        $this->assertSame(200000, $payment->fresh()->amount);
        $this->assertSame('2026-11-27', $payment->fresh()->payment_date->toDateString());
    }

    #[TestWith(['amount', 225000])]
    #[TestWith(['payment_date', '2026-11-26'])]
    public function test_a_stale_payment_correction_does_not_overwrite_another_edit(string $field, int|string $value): void
    {
        $this->actingAs(User::factory()->create());
        $payment = $this->payment(Order::factory()->create());
        $payload = $this->correction($payment, ['amount' => 150000, 'payment_date' => '2026-10-15']);
        $payment->update([$field => $value]);
        $this->patchJson($this->url($payment), $payload)->assertUnprocessable()->assertJsonValidationErrors('payment_update');
        $this->assertSame($field === 'amount' ? 225000 : 200000, $payment->fresh()->amount);
        $this->assertSame($field === 'payment_date' ? '2026-11-26' : '2026-11-27', $payment->fresh()->payment_date->toDateString());
    }

    public function test_another_orders_payment_cannot_be_changed_through_the_nested_url(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $foreignPayment = $this->payment(Order::factory()->create());
        $this->patchJson('/orders/'.$order->id.'/payments/'.$foreignPayment->id, $this->correction($foreignPayment))->assertNotFound();
        $this->assertSame(200000, $foreignPayment->fresh()->amount);
    }

    public function test_guests_cannot_edit_payments(): void
    {
        $payment = $this->payment(Order::factory()->create());
        $this->patch($this->url($payment), $this->correction($payment))->assertRedirect(route('login'));
        $this->assertSame(200000, $payment->fresh()->amount);
    }

    public function test_validation_errors_only_repopulate_the_matching_payment_editor(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order);
        $this->payment($order, 100000, 'Cicilan');
        $this->from(route('orders.show', $order))->patch($this->url($payment), $this->correction($payment, ['amount' => ['invalid']]))
            ->assertSessionHasErrorsIn('payment_'.$payment->id, 'payment_update.amount');
        $this->get(route('orders.show', $order))->assertOk()->assertSee('name="payment_update[amount]"', false)->assertSee('Ubah pembayaran');
        $this->assertSame(200000, $payment->fresh()->amount);
    }

    public function test_correcting_one_combined_allocation_keeps_the_other_receipt_and_retry_protection(): void
    {
        $this->actingAs(User::factory()->create());
        $orders = Order::factory()->count(2)->create();
        $payload = ['orders' => $orders->modelKeys(), 'request_token' => (string) Str::uuid(), 'amount' => 400000, 'type' => 'DP', 'payment_date' => '2026-11-27'];
        $this->post(route('invoices.payments.store'), $payload)->assertSessionHasNoErrors();
        $payment = $orders[0]->payments()->sole();
        $this->patch($this->url($payment), $this->correction($payment, ['amount' => 150000, 'payment_date' => '2026-10-15']))->assertSessionHasNoErrors();
        $this->post(route('invoices.payments.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(150000, $orders[0]->fresh()->paid_total);
        $this->assertSame(200000, $orders[1]->fresh()->paid_total);
        $this->assertSame('2026-11-27', $orders[1]->payments()->sole()->payment_date->toDateString());
        $this->assertSame($payload['request_token'], $payment->fresh()->request_token);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('payment_requests', 1);
    }

    public function test_correcting_a_payment_invalidates_an_order_form_opened_before_the_change(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $payment = $this->payment($order);
        $this->patch($this->url($payment), $this->correction($payment, ['payment_date' => '2026-11-10']))->assertSessionHasNoErrors();
        $this->putJson(route('orders.update', $order), ['version' => 1, 'customer_name' => $order->customer_name, 'type' => $order->type, 'product_source' => 'custom', 'product_name' => $order->product_name, 'quantity' => 1, 'unit_price' => 1000000])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertSame('2026-11-10', $payment->fresh()->payment_date->toDateString());
    }

    private function payment(Order $order, int $amount = 200000, string $type = 'DP'): Payment
    {
        return $order->payments()->create(['request_token' => (string) Str::uuid(), 'amount' => $amount, 'type' => $type, 'payment_date' => '2026-11-27', 'notes' => 'Catatan asli']);
    }

    /** @param array<string, mixed> $changes
     * @return array{payment_update: array<string, mixed>}
     */
    private function correction(Payment $payment, array $changes = []): array
    {
        return ['payment_update' => array_replace(['amount' => $payment->amount, 'payment_date' => $payment->payment_date->toDateString(), 'original_amount' => $payment->amount, 'original_payment_date' => $payment->payment_date->toDateString()], $changes)];
    }

    private function url(Payment $payment): string
    {
        return '/orders/'.$payment->order_id.'/payments/'.$payment->id;
    }
}
