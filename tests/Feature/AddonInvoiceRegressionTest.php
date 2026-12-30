<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AddonInvoiceRegressionTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['master_admin', 'admin'])]
    #[TestWith(['admin', 'master_admin'])]
    public function test_addons_can_be_managed_and_added_to_an_existing_package_invoice_by_either_role(string $creatorRole, string $editorRole): void
    {
        $creator = User::factory()->create(['role' => $creatorRole]);
        $editor = User::factory()->create(['role' => $editorRole]);
        $addonData = ['name' => 'Wax seal untuk invoice', 'unit_price' => 7500, 'unit_cost' => 2500, 'active' => 1];
        $this->actingAs($creator)->post(route('addons.store'), $addonData)->assertSessionHasNoErrors()->assertRedirect(route('addons.index'));
        $addon = Addon::sole();
        $this->get(route('addons.index'))->assertOk()->assertViewIs('catalog.addons')->assertViewHas('addons')->assertSee('Kelola Add-on')->assertSee($addon->name)->assertDontSee('Daftar rekening');
        $this->get(route('addons.index', ['edit' => $addon->id]))->assertOk()->assertSee('Edit add-on');
        $product = Product::factory()->create(['type' => 'hantaran', 'package_pricing' => ['quantity' => 10, 'price' => 450000]]);
        $product->tiers()->create(['min_quantity' => 1, 'max_quantity' => null, 'unit_price' => 50000, 'unit_cost' => 20000]);
        $payload = ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan add-on invoice', 'type' => 'hantaran', 'product_source' => 'catalog', 'product_id' => $product->id, 'quantity' => 11, 'unit_price' => 50000, 'unit_cost' => 20000, 'use_package_pricing' => 1, 'initial_payment' => 'DP', 'dp_target' => 200000, 'payment_date' => today()->toDateString()];
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->actingAs($editor)->get(route('orders.edit', $order))->assertOk()->assertSee($addon->name);
        $this->put(route('orders.update', $order), $payload + ['version' => 1, 'addons' => [$addon->id => ['id' => $addon->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame(515000, $order->fresh()->grand_total);
        $this->assertSame(315000, $order->fresh()->balance);
        $this->assertSame(225000, $order->fresh()->hpp);
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee($addon->name)->assertSee('Rp15.000')->assertViewHas('total', 515000)->assertViewHas('paid', 200000);
        $this->put(route('addons.update', $addon), array_replace($addonData, ['name' => 'Wax seal baru', 'unit_price' => 9000, 'active' => 0]))->assertSessionHasNoErrors();
        $this->actingAs($creator)->get(route('orders.edit', $order))->assertOk()->assertSee('Wax seal untuk invoice');
        $this->put(route('orders.update', $order), $payload + ['version' => 2, 'addons' => [$addon->id => ['id' => $addon->id, 'quantity' => 3]]])->assertSessionHasNoErrors();
        $this->assertSame(522500, $order->fresh()->grand_total);
        $this->assertDatabaseHas('order_addons', ['order_id' => $order->id, 'addon_id' => $addon->id, 'name' => 'Wax seal untuk invoice', 'quantity' => 3, 'unit_price' => 7500, 'unit_cost' => 2500]);
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('Wax seal untuk invoice')->assertSee('Rp22.500')->assertViewHas('total', 522500);
    }

    public function test_empty_addon_catalog_and_search_render_without_bank_account_data(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('addons.index'))->assertOk()->assertViewIs('catalog.addons')->assertSee('Belum ada add-on')->assertDontSee('Daftar rekening');
        $this->get(route('addons.index', ['q' => 'pita']))->assertOk()->assertSee('Tidak ada add-on yang cocok')->assertSee('Reset');
    }

    public function test_new_inactive_addons_are_rejected_without_altering_the_order(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        $addon = Addon::factory()->create(['active' => false]);
        $this->putJson(route('orders.update', $order), ['version' => 1, 'customer_name' => $order->customer_name, 'type' => 'lainnya', 'product_name' => $order->product_name, 'quantity' => 1, 'unit_price' => 1000000, 'addons' => [['id' => $addon->id, 'quantity' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('addons');

        $this->assertDatabaseCount('order_addons', 0);
        $this->assertSame(1000000, $order->fresh()->grand_total);
    }
}
