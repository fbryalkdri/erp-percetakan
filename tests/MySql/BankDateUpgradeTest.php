<?php

namespace Tests\MySql;

use App\Models\BankAccount;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class BankDateUpgradeTest extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as private migrateTestDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
            throw new RuntimeException('Run MySQL tests only against a dedicated database ending in _test.');
        }
        $this->migrateTestDatabase();
    }

    public function test_manual_hosting_upgrade_preserves_existing_data_and_can_be_repeated(): void
    {
        $migrations = ['2026_11_21_115734_make_order_event_dates_nullable', '2026_11_21_115735_create_bank_accounts_table'];
        foreach (array_reverse($migrations) as $name) {
            (require database_path('migrations/'.$name.'.php'))->down();
        }
        DB::table('migrations')->whereIn('migration', $migrations)->delete();
        $user = User::factory()->create()->fresh();
        $order = Order::factory()->create()->fresh();
        $payment = $order->payments()->create(['request_token' => (string) Str::uuid(), 'amount' => 100000, 'type' => 'DP', 'payment_date' => '2026-11-21'])->fresh();
        $before = [$user->getAttributes(), $order->getAttributes(), $payment->getAttributes()];

        $this->runUpgrade();
        $this->assertTrue(Schema::hasTable('bank_accounts'));
        foreach (['orders', 'rental_bookings'] as $table) {
            $column = collect(Schema::getColumns($table))->firstWhere('name', 'event_date');
            $this->assertTrue($column['nullable']);
        }
        $this->assertSame($before, [$user->fresh()->getAttributes(), $order->fresh()->getAttributes(), $payment->fresh()->getAttributes()]);
        $bank = BankAccount::factory()->create(['account' => '00123456789']);
        $bankBefore = $bank->fresh()->getAttributes();
        $undated = Order::factory()->create(['event_date' => null]);
        try {
            $this->runUpgrade();
            $this->assertSame($bankBefore, $bank->fresh()->getAttributes());
            $this->assertNull($undated->fresh()->event_date);
            foreach ($migrations as $name) {
                $this->assertSame(1, DB::table('migrations')->where('migration', $name)->count());
            }
            $this->assertSame($before, [$user->fresh()->getAttributes(), $order->fresh()->getAttributes(), $payment->fresh()->getAttributes()]);
        } finally {
            $undated->delete();
        }
    }

    private function runUpgrade(): void
    {
        $sql = file_get_contents(database_path('upgrade-rekening-tanggal-2026-11-21.sql'));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            if (str_starts_with($statement, 'SELECT ')) {
                $this->assertSame('UPGRADE_REKENING_TANGGAL_SELESAI', DB::select($statement)[0]->hasil_upgrade);
            } else {
                DB::unprepared($statement);
            }
        }
    }
}
