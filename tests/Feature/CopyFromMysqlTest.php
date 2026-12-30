<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CopyFromMysqlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.legacy_mysql' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::purge('legacy_mysql');
        $this->artisan('migrate', ['--database' => 'legacy_mysql'])->assertSuccessful();

        $order = Order::factory()->make(['grand_total' => 750000])->getAttributes();
        $source = DB::connection('legacy_mysql');
        $source->table('orders')->insert(['id' => 41, 'product_id' => null] + $order);
        $source->table('payments')->insert(['order_id' => 41, 'request_token' => (string) Str::uuid(), 'amount' => 250000, 'type' => 'DP', 'payment_date' => '2026-12-01']);
    }

    public function test_dry_run_saves_nothing_and_the_real_run_copies_everything(): void
    {
        $this->artisan('app:copy-from-mysql', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('orders', 0);

        $this->artisan('app:copy-from-mysql')->assertSuccessful();
        $this->assertDatabaseHas('orders', ['id' => 41, 'grand_total' => 750000]);
        $this->assertDatabaseHas('payments', ['order_id' => 41, 'amount' => 250000]);
    }

    public function test_it_refuses_a_target_that_already_has_data(): void
    {
        User::factory()->create();
        $this->artisan('app:copy-from-mysql')->assertFailed();
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_it_refuses_an_outdated_source_schema(): void
    {
        DB::connection('legacy_mysql')->table('migrations')->orderByDesc('id')->limit(1)->delete();
        $this->artisan('app:copy-from-mysql')->assertFailed();
        $this->assertDatabaseCount('orders', 0);
    }
}
