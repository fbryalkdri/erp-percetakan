<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdditionalFeesTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_internal_fee_reduces_profit_without_changing_the_invoice_for_both_roles(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $payload = ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan fee', 'type' => 'lainnya', 'product_source' => 'custom', 'product_name' => 'Barang utama', 'quantity' => 1, 'unit_price' => 1000000, 'unit_cost' => 500000, 'express_percent' => 10, 'initial_payment' => 'Pelunasan', 'payment_date' => today()->toDateString(), 'additional_items' => [$this->fee(), ['product_source' => 'custom', 'product_name' => 'Barang kedua', 'quantity' => 2, 'unit_price' => 50000, 'unit_cost' => 20000]]];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertSame(1100000, $order->base_total);
        $this->assertSame(110000, $order->express_total);
        $this->assertSame(100000, $order->fee_total);
        $this->assertSame(1210000, $order->grand_total);
        $this->assertSame(1210000, $order->paid_total);
        $this->assertSame(640000, $order->hpp);
        $this->assertSame(100000, $order->internal_fee_total);
        $this->assertSame('fee', $order->additional_items[0]['product_source']);
        $this->assertSame('internal', $order->additional_items[0]['fee_scope']);
        $this->get(route('orders.invoice', $order))->assertOk()->assertDontSee('Biaya desain')->assertDontSee('Fee / tambahan biaya')->assertViewHas('total', 1210000);
        $this->get(route('finance.index', ['month' => today()->format('Y-m')]))->assertOk()->assertViewHas('hpp', 640000)->assertViewHas('gross', 570000);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    #[TestWith(['product_name', ''])]
    #[TestWith(['unit_price', 0])]
    #[TestWith(['unit_price', -1000])]
    public function test_fee_requires_a_name_and_positive_amount(string $field, int|string $value): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['additional_items' => [array_replace($this->fee(), [$field => $value])]])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_items.0.'.$field);
        $this->assertNull($order->fresh()->additional_items);
        $this->assertSame(1000000, $order->fresh()->grand_total);
    }

    public function test_fee_quantity_cost_and_package_cannot_be_forged(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $product = Product::factory()->create(['package_pricing' => ['quantity' => 10, 'price' => 450000]]);
        $line = array_replace($this->fee(), ['product_id' => $product->id, 'quantity' => 25, 'unit_cost' => 50000, 'use_package_pricing' => 1, 'package_quote' => '10:450000']);
        $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$line]])->assertSessionHasNoErrors();
        $saved = $order->fresh()->additional_items[0];
        $this->assertSame(1, $saved['quantity']);
        $this->assertSame(0, $saved['unit_cost']);
        $this->assertNull($saved['product_id']);
        $this->assertNull($saved['package_pricing']);
        $this->assertSame(1000000, $order->fresh()->grand_total);
        $this->assertSame(600000, $order->fresh()->hpp);
    }

    public function test_fee_can_be_edited_and_survives_legacy_form_submissions(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$this->fee()]])->assertSessionHasNoErrors();
        $saved = $order->fresh()->additional_items[0];
        $this->get(route('orders.edit', $order))->assertOk()->assertSee('Fee / biaya internal')->assertSee('Biaya desain');
        $this->put(route('orders.update', $order), $this->payload($order->fresh()) + ['additional_items' => [array_replace($this->fee(), ['id' => $saved['id'], 'product_name' => 'Biaya desain revisi', 'unit_price' => 150000])]])->assertSessionHasNoErrors();
        $this->put(route('orders.update', $order), $this->payload($order->fresh()))->assertSessionHasNoErrors();
        $this->assertSame($saved['id'], $order->fresh()->additional_items[0]['id']);
        $this->assertSame('fee', $order->fresh()->additional_items[0]['product_source']);
        $this->assertSame(1000000, $order->fresh()->grand_total);
        $this->assertSame(650000, $order->fresh()->hpp);
        $this->get(route('orders.invoice', $order))->assertOk()->assertDontSee('Biaya desain revisi');
        $this->get(route('orders.show', $order))->assertOk()->assertSee('Biaya desain revisi')->assertSee('Fee internal');
    }

    public function test_fee_remains_correct_after_refund_and_order_editing(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$this->fee()]])->assertSessionHasNoErrors();
        $order->payments()->create(['request_token' => (string) Str::uuid(), 'type' => 'DP', 'amount' => 1000000, 'payment_date' => today()->toDateString()]);
        $this->post(route('orders.payments.store', $order), ['request_token' => (string) Str::uuid(), 'type' => 'Refund', 'amount' => 25000, 'payment_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->put(route('orders.update', $order), $this->payload($order->fresh()))->assertSessionHasNoErrors();
        $this->assertSame(975000, $order->fresh()->grand_total);
        $this->assertSame(975000, $order->fresh()->paid_total);
        $this->assertSame(100000, $order->fresh()->fee_total);
        $this->assertSame(600000, $order->fresh()->hpp);
        $this->assertSame(0, $order->fresh()->balance);
    }

    public function test_a_paid_order_can_add_an_internal_fee_without_changing_its_receipt(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $order->payments()->create(['request_token' => (string) Str::uuid(), 'type' => 'Pelunasan', 'amount' => 1000000, 'payment_date' => today()->toDateString()]);

        $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [$this->fee()]])->assertSessionHasNoErrors();

        $this->assertSame(1000000, $order->fresh()->grand_total);
        $this->assertSame(1000000, $order->fresh()->paid_total);
        $this->assertSame(0, $order->fresh()->balance);
        $this->assertSame(600000, $order->fresh()->hpp);
    }

    public function test_legacy_customer_fees_keep_historical_invoice_and_payment_totals_until_converted(): void
    {
        $this->actingAs(User::factory()->create());
        $line = $this->legacyFee();
        $order = Order::factory()->create(['additional_items' => [$line], 'normal_total' => 1100000, 'grand_total' => 1100000]);
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('Biaya desain')->assertViewHas('total', 1100000);

        $this->put(route('orders.update', $order), $this->payload($order) + ['additional_items' => [Arr::except($line, ['type', 'package_pricing'])]])->assertSessionHasNoErrors();

        $this->assertSame(1100000, $order->fresh()->grand_total);
        $this->assertSame('customer', $order->fresh()->additional_items[0]['fee_scope']);
        $this->assertSame(0, $order->fresh()->internal_fee_total);
        $this->assertSame(500000, $order->fresh()->hpp);
    }

    #[TestWith([900000, true])]
    #[TestWith([1050000, false])]
    public function test_legacy_fees_can_be_converted_only_when_the_new_total_covers_existing_payments(int $paid, bool $accepted): void
    {
        $this->actingAs(User::factory()->create());
        $line = $this->legacyFee();
        $order = Order::factory()->create(['additional_items' => [$line], 'normal_total' => 1100000, 'grand_total' => 1100000]);
        $order->payments()->create(['request_token' => (string) Str::uuid(), 'type' => 'DP', 'amount' => $paid, 'payment_date' => today()->toDateString()]);

        $response = $this->putJson(route('orders.update', $order), $this->payload($order) + ['additional_items' => [array_replace(Arr::except($line, ['type', 'package_pricing']), ['fee_scope' => 'internal'])]]);

        if ($accepted) {
            $response->assertRedirect();
            $this->assertSame(1000000, $order->fresh()->grand_total);
            $this->assertSame(600000, $order->fresh()->hpp);
            $this->get(route('orders.invoice', $order))->assertOk()->assertDontSee('Biaya desain');
        } else {
            $response->assertUnprocessable()->assertJsonValidationErrors('total_override');
            $this->assertSame(1100000, $order->fresh()->grand_total);
            $this->assertSame(500000, $order->fresh()->hpp);
        }
        $this->assertSame($paid, $order->fresh()->paid_total);
    }

    public function test_new_fees_cannot_be_forged_into_customer_charges(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->putJson(route('orders.update', $order), $this->payload($order) + ['additional_items' => [array_replace($this->fee(), ['fee_scope' => 'customer'])]])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_items.0.fee_scope');
        $this->assertNull($order->fresh()->additional_items);
    }

    public function test_internal_fees_do_not_change_a_manual_invoice_total_or_its_discount(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $this->put(route('orders.update', $order), $this->payload($order) + ['total_override' => 950000, 'additional_items' => [$this->fee()]])->assertSessionHasNoErrors();

        $this->assertSame(1000000, $order->fresh()->normal_total);
        $this->assertSame(950000, $order->fresh()->grand_total);
        $this->assertSame(600000, $order->fresh()->hpp);
        $this->get(route('orders.invoice', $order))->assertOk()->assertViewHas('invoiceSummary', fn (array $summary): bool => $summary['discount'] === 50000)->assertDontSee('Biaya desain');
    }

    public function test_combined_invoice_hides_internal_commissions_and_preserves_legacy_customer_charges(): void
    {
        $this->actingAs(User::factory()->create());
        $old = Order::factory()->create(['additional_items' => [$this->legacyFee()], 'normal_total' => 1100000, 'grand_total' => 1100000]);
        $new = Order::factory()->create(['customer_name' => $old->customer_name, 'event_date' => $old->event_date]);
        $this->put(route('orders.update', $new), $this->payload($new) + ['additional_items' => [array_replace($this->fee(), ['product_name' => 'Komisi internal rahasia'])]])->assertSessionHasNoErrors();

        $this->get(route('invoices.combined', ['orders' => [$old->id, $new->id]]))->assertOk()->assertViewHas('total', 2100000)->assertSee('Biaya desain')->assertDontSee('Komisi internal rahasia');
    }

    /** @return array<string, mixed> */
    private function legacyFee(): array
    {
        return $this->fee() + ['id' => (string) Str::uuid(), 'product_id' => null, 'type' => 'lainnya', 'unit_cost' => 0, 'package_pricing' => null];
    }

    /** @return array<string, int|string|null> */
    private function payload(Order $order): array
    {
        return ['version' => $order->version ?? 1, 'customer_name' => $order->customer_name, 'event_date' => $order->event_date?->toDateString(), 'type' => $order->type, 'product_source' => 'custom', 'product_name' => $order->product_name, 'quantity' => $order->quantity, 'unit_price' => $order->unit_price, 'unit_cost' => $order->unit_cost, 'dp_target' => $order->dp_target];
    }

    /** @return array{product_source: string, product_name: string, quantity: int, unit_price: int} */
    private function fee(): array
    {
        return ['product_source' => 'fee', 'product_name' => 'Biaya desain', 'quantity' => 1, 'unit_price' => 100000];
    }
}
