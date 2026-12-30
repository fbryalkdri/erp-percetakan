<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

#[Signature('app:copy-from-mysql {--dry-run : Salin dan periksa, lalu batalkan semuanya}')]
#[Description('Salin data Contoh dari koneksi legacy_mysql ke database aplikasi yang masih kosong')]
class CopyFromMysql extends Command
{
    /** Parents come before children so foreign keys hold. */
    private const TABLES = [
        'users', 'products', 'product_price_tiers', 'addons', 'number_sequences', 'orders', 'order_addons', 'payments',
        'payment_requests', 'expenses', 'rental_items', 'rental_bookings', 'appointments', 'bank_accounts', 'notifications', 'audit_logs',
    ];

    private const MONEY = ['orders' => 'grand_total', 'payments' => 'amount', 'expenses' => 'amount'];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $source = DB::connection('legacy_mysql');
        $missing = DB::table('migrations')->pluck('migration')->diff($source->table('migrations')->pluck('migration'));
        if ($missing->isNotEmpty()) {
            $this->error('Skema sumber belum mutakhir. Migrasi yang kurang: '.$missing->implode(', '));

            return self::FAILURE;
        }
        foreach (self::TABLES as $table) {
            if (DB::table($table)->exists()) {
                $this->error("Tabel tujuan {$table} sudah berisi data. Tidak ada yang disalin.");

                return self::FAILURE;
            }
        }

        DB::beginTransaction();
        try {
            foreach (self::TABLES as $table) {
                $key = match ($table) {
                    'number_sequences' => 'scope',
                    'payment_requests' => 'request_token',
                    default => 'id',
                };
                $source->table($table)->orderBy($key)->chunk(200, function (Collection $rows) use ($table): void {
                    DB::table($table)->insert($rows->map(fn (object $row): array => (array) $row)->all());
                });
                $this->verify($table);
            }
            if ($this->option('dry-run')) {
                DB::rollBack();
                $this->info('Uji coba berhasil. Tidak ada data yang disimpan.');

                return self::SUCCESS;
            }
            $this->advanceSequences();
            DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
        $this->info('Semua data berhasil disalin.');

        return self::SUCCESS;
    }

    private function verify(string $table): void
    {
        $source = DB::connection('legacy_mysql')->table($table);
        $count = DB::table($table)->count();
        $matches = $source->count() === $count;
        if ($column = self::MONEY[$table] ?? null) {
            $matches = $matches && (int) $source->sum($column) === (int) DB::table($table)->sum($column);
        }
        if (! $matches) {
            throw new RuntimeException("Hasil salinan tabel {$table} tidak sama dengan sumber.");
        }
        $this->line("{$table}: {$count} baris");
    }

    /** Copied ids do not move PostgreSQL sequences, so the next insert would collide. */
    private function advanceSequences(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach (array_diff(self::TABLES, ['number_sequences', 'payment_requests', 'notifications']) as $table) {
            if ($max = DB::table($table)->max('id')) {
                DB::select('select setval(pg_get_serial_sequence(?, ?), ?)', [$table, 'id', $max]);
            }
        }
    }
}
