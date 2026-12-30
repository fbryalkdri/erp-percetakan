<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_overlapping_price_tiers_are_rejected_without_saving_product(): void
    {
        $this->post('/products', ['name' => 'Softcover Linen', 'type' => 'undangan_produksi', 'active' => 1, 'tiers' => [
            ['min_quantity' => 1, 'max_quantity' => 100, 'unit_price' => 10000, 'unit_cost' => 5000],
            ['min_quantity' => 100, 'max_quantity' => null, 'unit_price' => 9000, 'unit_cost' => 5000],
        ]])->assertSessionHasErrors('tiers');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_and_addon_can_be_created_and_used_product_is_archived(): void
    {
        $this->post('/products', ['name' => 'Hardcover Floral', 'type' => 'undangan_produksi', 'active' => 1, 'tiers' => [['min_quantity' => 1, 'max_quantity' => null, 'unit_price' => 14000, 'unit_cost' => 8000]]])->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::first();
        Order::factory()->create(['product_id' => $product->id]);

        $this->post('/addons', ['name' => 'Pita satin', 'unit_price' => 1000, 'unit_cost' => 400, 'active' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->delete('/products/'.$product->id)->assertRedirect();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'active' => false]);
        $this->assertDatabaseHas('addons', ['name' => 'Pita satin', 'unit_price' => 1000]);
        $this->assertDatabaseCount('product_price_tiers', 1);
    }

    public function test_failed_form_reindexes_remaining_tiers_before_adding_another_row(): void
    {
        $tier = ['min_quantity' => 1, 'max_quantity' => 100, 'unit_price' => 10000, 'unit_cost' => 5000];

        $this->withSession(['_old_input' => ['tiers' => [0 => $tier, 2 => $tier]]])->get('/products')
            ->assertOk()->assertSee('name="tiers[1][min_quantity]"', false)->assertSee('data-next-index="2"', false);
    }
}
