<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentIdempotencyTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_token_cannot_be_reused_for_another_order_or_changed_payment(): void
    {
        $first = Order::factory()->create();
        $second = Order::factory()->create();
        $payload = ['request_token' => (string) Str::uuid(), 'amount' => 100000, 'type' => 'DP', 'payment_date' => '2026-11-20'];
        $this->post('/orders/'.$first->id.'/payments', $payload)->assertSessionHasNoErrors();

        $this->post('/orders/'.$second->id.'/payments', $payload)->assertSessionHasErrors('request_token');
        foreach (['amount' => 200000, 'type' => 'Cicilan', 'payment_date' => '2026-11-21', 'notes' => 'Changed payment'] as $field => $value) {
            $this->post('/orders/'.$first->id.'/payments', array_replace($payload, [$field => $value]))->assertSessionHasErrors('request_token');
        }

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(0, $second->fresh()->paid_total);
    }

    public function test_replaying_a_deleted_payment_does_not_recreate_it(): void
    {
        $order = Order::factory()->create();
        $payload = ['request_token' => (string) Str::uuid(), 'amount' => 100000, 'type' => 'DP', 'payment_date' => '2026-11-20'];
        $this->post('/orders/'.$order->id.'/payments', $payload)->assertSessionHasNoErrors();
        $this->delete('/payments/'.$order->payments()->firstOrFail()->id)->assertSessionHasNoErrors();
        $this->post('/orders/'.$order->id.'/payments', $payload)->assertSessionHasNoErrors();

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_legacy_payments_are_matched_before_a_request_is_claimed(): void
    {
        $order = Order::factory()->create();
        $payload = ['request_token' => (string) Str::uuid(), 'amount' => 100000, 'type' => 'DP', 'payment_date' => '2026-11-20'];
        $order->payments()->create($payload);

        $this->post('/orders/'.$order->id.'/payments', $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payment_requests', ['request_token' => $payload['request_token']]);
    }

    public function test_failed_payment_does_not_consume_its_request_token(): void
    {
        $order = Order::factory()->create();
        $payload = ['request_token' => (string) Str::uuid(), 'amount' => 2000000, 'type' => 'DP', 'payment_date' => '2026-11-20'];
        $this->post('/orders/'.$order->id.'/payments', $payload)->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('payment_requests', 0);

        $this->post('/orders/'.$order->id.'/payments', array_replace($payload, ['amount' => 500000]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payment_requests', 1);
    }

    public function test_upgrade_remembers_legacy_tokens_before_a_payment_is_deleted(): void
    {
        $order = Order::factory()->create();
        $payload = ['request_token' => (string) Str::uuid(), 'amount' => 100000, 'type' => 'DP', 'payment_date' => '2026-11-20'];
        $payment = $order->payments()->create($payload);
        $migration = require database_path('migrations/2026_11_20_091908_backfill_existing_payment_requests.php');
        $migration->up();
        $this->assertDatabaseHas('payment_requests', ['request_token' => $payload['request_token']]);

        $this->delete('/payments/'.$payment->id)->assertSessionHasNoErrors();
        $this->post('/orders/'.$order->id.'/payments', $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_combined_request_is_independent_of_order_id_order(): void
    {
        $orders = Order::factory()->count(2)->create();
        $payload = ['orders' => $orders->modelKeys(), 'request_token' => (string) Str::uuid(), 'amount' => 500001, 'type' => 'DP', 'payment_date' => '2026-11-20'];
        $this->post('/invoices/combined/payments', $payload)->assertSessionHasNoErrors();
        $this->post('/invoices/combined/payments', array_replace($payload, ['orders' => array_reverse($payload['orders'])]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('payment_requests', 1);
    }
}
