<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class LiveWorkspaceTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_either_role_can_detect_changes_without_receiving_customer_data(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $revision = $this->getJson('/workspace/updates')->assertOk()->assertJsonStructure(['revision'])->json('revision');
        $order = Order::factory()->create(['customer_name' => 'Nama pribadi tidak dikirim']);
        $changed = $this->getJson('/workspace/updates')->assertOk()->assertDontSee($order->customer_name)->json('revision');
        $this->assertNotSame($revision, $changed);
        $this->assertIsString($changed);
        $auditCount = DB::table('audit_logs')->count();
        $this->getJson('/workspace/updates')->assertOk()->assertExactJson(['revision' => $changed]);
        $this->assertDatabaseCount('audit_logs', $auditCount);
    }

    public function test_update_checks_require_authentication(): void
    {
        $this->getJson('/workspace/updates')->assertUnauthorized();
    }

    public function test_a_live_html_save_returns_the_saved_catalog_and_usable_validation_errors(): void
    {
        $this->actingAs(User::factory()->create());
        $headers = ['Accept' => 'text/html', 'X-Requested-With' => 'XMLHttpRequest'];
        $this->withHeaders($headers)->from(route('addons.index'))->post(route('addons.store'), ['name' => 'Pita realtime', 'unit_price' => 7500, 'unit_cost' => 2500, 'active' => 1])
            ->assertSessionHasNoErrors()->assertRedirect(route('addons.index'));
        $this->get(route('addons.index'))->assertOk()->assertSee('Pita realtime')->assertSee('data-live-page="addons.index"', false);
        $this->post(route('addons.store'), ['name' => 'Isian dipertahankan', 'unit_price' => -1, 'unit_cost' => 0])->assertSessionHasErrors('unit_price');
        $this->get(route('addons.index'))->assertOk()->assertSee('Isian dipertahankan');
        $this->assertDatabaseCount('addons', 1);
    }

    public function test_filtered_pages_keep_the_query_and_active_navigation_contract(): void
    {
        $this->actingAs(User::factory()->create());
        Addon::factory()->create(['name' => 'Pita hijau Contoh']);
        Addon::factory()->create(['name' => 'Amplop krem']);
        $html = $this->get(route('addons.index', ['q' => 'Pita']))->assertOk()->assertSee('Pita hijau Contoh')->assertDontSee('Amplop krem')->assertSee('value="Pita"', false)->getContent();
        $this->assertMatchesRegularExpression('/<a[^>]+href="'.preg_quote(route('addons.index'), '/').'"[^>]+aria-current="page"/', $html);
    }

    public function test_order_child_pages_keep_order_as_the_current_sidebar_item(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();
        foreach ([route('orders.show', $order), route('orders.edit', $order), route('orders.invoice', $order)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<a[^>]+href="'.preg_quote(route('orders.index'), '/').'"[^>]+aria-current="page"/', $html);
        }
    }

    public function test_layout_only_exposes_live_controls_to_authenticated_pages(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('data-updates-url', false);
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()
            ->assertSee('data-updates-url=', false)->assertSee('workspace-live.js')->assertSee('data-live-status', false);
    }
}
