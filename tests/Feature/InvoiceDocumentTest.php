<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class InvoiceDocumentTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_reference_invoice_structure_uses_live_order_values_and_selected_bank(): void
    {
        $this->actingAs(User::factory()->create());
        config(['contoh.banks' => ['utama' => ['name' => 'Bank pilihan ERP', 'account' => '000123456789', 'holder' => 'Pemilik rekening ERP']]]);
        $first = Order::factory()->create(['customer_name' => 'Grafika Printing Ketapang', 'product_name' => 'Cetakan Majalah', 'quantity' => 500, 'unit_price' => 37500, 'base_total' => 18750000, 'normal_total' => 18750000, 'grand_total' => 18750000, 'dp_target' => 9375000, 'bank_key' => 'utama']);
        $second = Order::factory()->create(['customer_name' => $first->customer_name, 'product_name' => 'Brosur 150 gram + lipat', 'quantity' => 1, 'unit_price' => 2000000, 'base_total' => 2000000, 'normal_total' => 2000000, 'grand_total' => 2000000, 'dp_target' => 1000000]);

        $this->get(route('invoices.combined', ['orders' => [$first->id, $second->id]]))->assertOk()
            ->assertSeeInOrder(['Tagihan kepada', 'Deskripsi', 'Qty', 'Harga satuan', 'Total', 'Catatan / Instruksi pembayaran', 'Subtotal', 'Diskon', 'DP diterima', 'Sisa tagihan'])
            ->assertSee('Pelunasan maksimal sebelum pesanan diambil.')->assertSee('Bank pilihan ERP')->assertSee('000123456789')
            ->assertSee('Rp20.750.000')->assertSee('Rp10.375.000')
            ->assertViewHas('invoiceSummary', ['subtotal' => 20750000, 'discount' => 0, 'surcharge' => 0, 'dp_paid' => 0, 'other_paid' => 0, 'refunded' => 0]);
    }

    public function test_invoice_separates_discount_target_dp_and_actual_payments(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['normal_total' => 2000000, 'base_total' => 2000000, 'grand_total' => 1800000, 'total_override' => 1800000, 'dp_target' => 900000]);
        foreach ([['DP', 500000], ['Cicilan', 200000]] as [$type, $amount]) {
            $order->payments()->create(['request_token' => (string) Str::uuid(), 'type' => $type, 'amount' => $amount, 'payment_date' => '2026-11-20']);
        }

        $this->get(route('orders.invoice', $order))->assertOk()
            ->assertViewHas('invoiceSummary', ['subtotal' => 2000000, 'discount' => 200000, 'surcharge' => 0, 'dp_paid' => 500000, 'other_paid' => 200000, 'refunded' => 0])
            ->assertViewHas('paid', 700000)->assertSee('Rp1.100.000')->assertSee('Target DP')->assertSee('Rp900.000')->assertSee('Cicilan / pelunasan');
    }

    public function test_combined_invoice_keeps_discounts_and_additional_adjustments_separate(): void
    {
        $this->actingAs(User::factory()->create());
        $first = Order::factory()->create(['normal_total' => 1000000, 'grand_total' => 900000]);
        $second = Order::factory()->create(['normal_total' => 1000000, 'grand_total' => 1200000]);

        $this->get(route('invoices.combined', ['orders' => [$first->id, $second->id]]))->assertOk()
            ->assertViewHas('invoiceSummary', ['subtotal' => 2000000, 'discount' => 100000, 'surcharge' => 200000, 'dp_paid' => 0, 'other_paid' => 0, 'refunded' => 0])
            ->assertViewHas('total', 2100000)->assertSee('Penyesuaian tambahan')->assertSee('Rp2.100.000');
    }

    public function test_fully_paid_invoice_has_zero_balance_and_a_paid_status(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $order->payments()->create(['request_token' => (string) Str::uuid(), 'type' => 'Pelunasan', 'amount' => 1000000, 'payment_date' => '2026-11-20']);

        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('LUNAS')->assertSee('Rp0')->assertViewHas('paid', 1000000);
    }

    public function test_invoice_escapes_customer_content_and_keeps_internal_costs_and_notes_private(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['customer_name' => '<script>alert("customer")</script>', 'product_name' => '<img src=x onerror=alert(1)>', 'notes' => 'Catatan internal rahasia', 'supplier_shipping_cost' => 123456]);

        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('&lt;script&gt;', false)->assertSee('&lt;img', false)
            ->assertDontSee('<script>alert("customer")</script>', false)->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertDontSee('Catatan internal rahasia')->assertDontSee('Rp123.456');
    }

    public function test_invoice_handles_an_unscheduled_order_and_an_empty_bank_selection(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['event_date' => null, 'bank_key' => null]);

        $this->get(route('orders.invoice', $order, ['bank' => '']))->assertOk()->assertSee('Belum ditentukan')
            ->assertSee('Catatan / Instruksi pembayaran')->assertDontSee('a.n.')->assertViewHas('bank', null);
    }

    public function test_unpaid_invoice_with_no_target_dp_has_no_paid_badge_or_uncompiled_directives(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['dp_target' => 0]);

        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('Sisa tagihan')->assertSee('Rp1.000.000')
            ->assertDontSee('LUNAS')->assertDontSee('@if', false)->assertDontSee('@endif', false);
    }

    public function test_invoices_remain_accessible_when_the_internal_invoice_stylesheet_is_missing(): void
    {
        $this->withoutExceptionHandling();
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $assets = Storage::fake('invoice-assets');
        foreach (['contoh.css', 'contoh.js', 'notifications.css', 'notifications.js'] as $asset) {
            $assets->put($asset, '');
        }
        $originalPublicPath = $this->app->publicPath();
        $this->app->usePublicPath($assets->path(''));
        try {
            foreach ([route('orders.invoice', $order), route('invoices.combined', ['orders' => [$order->id]])] as $url) {
                $this->get($url)->assertOk()->assertSee('invoice.css')->assertSee('Dokumen invoice');
            }
        } finally {
            $this->app->usePublicPath($originalPublicPath);
        }
    }

    public function test_minimum_dp_terms_are_printed_without_changing_saved_payment_targets(): void
    {
        $this->actingAs(User::factory()->create());
        $first = Order::factory()->create(['dp_target' => 0]);
        $second = Order::factory()->create(['dp_target' => 100000]);
        foreach ([route('orders.invoice', $first), route('invoices.combined', ['orders' => [$first->id, $second->id]])] as $url) {
            $this->get($url)->assertOk()->assertSee('Minimal DP 50% dari total tagihan.');
        }
        $this->assertSame(0, $first->fresh()->dp_target);
        $this->assertSame(100000, $second->fresh()->dp_target);
        $this->assertDatabaseCount('payments', 0);
    }
}
