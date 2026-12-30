<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CatalogUnitPricingAndSearchTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    #[TestWith(['hantaran'])]
    #[TestWith(['pokok_telur'])]
    #[TestWith(['lainnya'])]
    public function test_non_invitation_products_use_one_price_per_item_without_quantity_limits(string $type): void
    {
        $this->post(route('products.store'), ['name' => 'Barang satuan '.$type, 'type' => $type, 'active' => 1, 'unit_price' => 55000, 'unit_cost' => 20000])
            ->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::sole();
        $this->assertCount(1, $product->tiers);
        $this->assertSame(1, $product->tiers->sole()->min_quantity);
        $this->assertNull($product->tiers->sole()->max_quantity);
        foreach ([1, 10, 11] as $quantity) {
            $this->assertSame(55000, $product->tierFor($quantity)->unit_price);
            $this->assertSame(55000 * $quantity, $product->tierFor($quantity)->unit_price * $quantity);
        }
        $this->get(route('products.index', ['edit' => $product->id]))->assertOk()->assertSee('name="unit_price"', false)->assertSee('Harga per barang');
    }

    public function test_old_non_invitation_tiers_use_the_first_unit_price_for_all_quantities(): void
    {
        $product = Product::factory()->create(['type' => 'hantaran']);
        $product->tiers()->createMany([
            ['min_quantity' => 1, 'max_quantity' => 9, 'unit_price' => 55000, 'unit_cost' => 20000],
            ['min_quantity' => 10, 'max_quantity' => 10, 'unit_price' => 550000, 'unit_cost' => 200000],
        ]);
        $this->assertSame(55000, $product->tierFor(10)->unit_price);
        $this->assertSame(55000, $product->tierFor(11)->unit_price);
        $order = Order::factory()->create(['type' => 'hantaran', 'product_id' => $product->id, 'unit_price' => 95000]);
        $this->put(route('products.update', $product), ['name' => 'Harga satuan diperbaiki', 'type' => 'hantaran', 'active' => 1, 'unit_price' => 55000, 'unit_cost' => 20000])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $product->tiers()->count());
        $this->assertSame(95000, $order->fresh()->unit_price);
    }

    public function test_invitation_tiers_do_not_jump_to_the_first_price_after_the_last_maximum(): void
    {
        $product = Product::factory()->create(['type' => 'undangan_produksi']);
        $product->tiers()->createMany([
            ['min_quantity' => 1, 'max_quantity' => 4, 'unit_price' => 55000, 'unit_cost' => 20000],
            ['min_quantity' => 5, 'max_quantity' => 10, 'unit_price' => 50000, 'unit_cost' => 18000],
        ]);
        $this->assertSame(55000, $product->tierFor(1)->unit_price);
        $this->assertSame(50000, $product->tierFor(10)->unit_price);
        $this->assertSame(50000, $product->tierFor(11)->unit_price);
    }

    public function test_old_non_invitation_requests_remain_compatible_but_save_one_unlimited_price(): void
    {
        $this->post(route('products.store'), ['name' => 'Produk dari form lama', 'type' => 'lainnya', 'active' => 1, 'tiers' => [
            ['min_quantity' => 1, 'max_quantity' => 10, 'unit_price' => 55000, 'unit_cost' => 20000],
        ]])->assertSessionHasNoErrors();
        $this->assertNull(Product::sole()->tiers->sole()->max_quantity);
    }

    public function test_unit_price_is_required_and_must_be_a_positive_integer(): void
    {
        foreach ([0, -1, '55000.50', null] as $amount) {
            $this->postJson(route('products.store'), ['name' => 'Harga invalid', 'type' => 'hantaran', 'unit_price' => $amount, 'unit_cost' => 0])
                ->assertUnprocessable()->assertJsonValidationErrors('unit_price');
        }
        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_search_filters_the_list_without_losing_the_selected_editor(): void
    {
        $match = Product::factory()->create(['name' => 'Hantaran Kaca Gold']);
        $other = Product::factory()->create(['name' => 'Pokok Telur Akrilik']);
        $this->get(route('products.index', ['q' => 'kaca']))->assertOk()->assertViewHas('products', fn ($products): bool => $products->modelKeys() === [$match->id])
            ->assertSee('Cari produk')->assertSee('value="kaca"', false);
        $this->get(route('products.index', ['q' => 'kaca', 'edit' => $other->id]))->assertOk()->assertViewHas('editing.id', $other->id);
        $this->get(route('products.index', ['q' => 'tidak-ada-produk']))->assertOk()->assertViewHas('products', fn ($products): bool => $products->isEmpty())->assertSee('Tidak ada produk yang cocok');
    }

    public function test_addon_search_filters_the_list_without_losing_the_selected_editor(): void
    {
        $match = Addon::factory()->create(['name' => 'Pita Satin']);
        $other = Addon::factory()->create(['name' => 'Amplop Premium']);
        $this->get(route('addons.index', ['q' => 'satin']))->assertOk()->assertViewHas('addons', fn ($addons): bool => $addons->modelKeys() === [$match->id])
            ->assertSee('Cari add-on')->assertSee('value="satin"', false);
        $this->get(route('addons.index', ['q' => 'satin', 'edit' => $other->id]))->assertOk()->assertViewHas('editing.id', $other->id);
        $this->get(route('addons.index', ['q' => 'tidak-ada-addon']))->assertOk()->assertViewHas('addons', fn ($addons): bool => $addons->isEmpty())->assertSee('Tidak ada add-on yang cocok');
    }

    #[TestWith(['products.index'])]
    #[TestWith(['addons.index'])]
    public function test_zero_is_a_valid_search_term(string $route): void
    {
        $firstProduct = Product::factory()->create(['name' => 'Produk 0']);
        Product::factory()->create(['name' => 'Produk lain']);
        $firstAddon = Addon::factory()->create(['name' => 'Add-on 0']);
        Addon::factory()->create(['name' => 'Add-on lain']);
        $collection = $route === 'products.index' ? 'products' : 'addons';
        $expectedId = $route === 'products.index' ? $firstProduct->id : $firstAddon->id;
        $this->get(route($route, ['q' => '0']))->assertOk()->assertViewHas($collection, fn ($items): bool => $items->modelKeys() === [$expectedId])->assertSee('Reset');
    }

    #[TestWith(['products.index'])]
    #[TestWith(['addons.index'])]
    public function test_invalid_search_values_are_rejected(string $route): void
    {
        $this->getJson(route($route, ['q' => ['invalid']]))->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson(route($route, ['q' => str_repeat('a', 151)]))->assertUnprocessable()->assertJsonValidationErrors('q');
    }
}
