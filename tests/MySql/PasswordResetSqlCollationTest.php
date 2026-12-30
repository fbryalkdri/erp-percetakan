<?php

namespace Tests\MySql;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class PasswordResetSqlCollationTest extends TestCase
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

    #[TestWith(['utf8mb4_general_ci'])]
    #[TestWith(['utf8mb4_unicode_ci'])]
    #[TestWith(['utf8mb4_bin'])]
    public function test_generated_sql_resets_only_the_target_account_with_different_connection_collations(string $collation): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['id' => 3, 'email' => 'MasterAdmin@Contoh.local', 'role' => 'master_admin']);
        $other = User::factory()->create()->fresh();
        $otherAttributes = $other->getAttributes();
        $password = 'Contoh-collation-test-2026!';
        DB::table('sessions')->insert([
            ['id' => 'target-session-one', 'user_id' => $user->id, 'payload' => 'test', 'last_activity' => time()],
            ['id' => 'target-session-two', 'user_id' => $user->id, 'payload' => 'test', 'last_activity' => time()],
            ['id' => 'other-session', 'user_id' => $other->id, 'payload' => 'test', 'last_activity' => time()],
        ]);

        $this->assertSame('utf8mb4_unicode_ci', DB::scalar('SELECT COLLATION(email) FROM users WHERE id = ?', [$user->id]));
        $this->artisan('app:password-reset-sql', ['email' => $user->email, '--id' => $user->id, '--database' => DB::connection()->getDatabaseName()])
            ->expectsQuestion('Password baru (minimal 12 karakter)', $password)
            ->expectsQuestion('Ulangi password baru', $password)
            ->assertSuccessful();

        $sql = Storage::disk('local')->get(Storage::disk('local')->files()[0]);
        $statements = array_values(array_filter(array_map('trim', explode(';', $sql))));
        $this->assertCount(2, $statements);
        $originalCollation = DB::scalar('SELECT @@collation_connection');
        try {
            DB::statement('SET collation_connection = ?', [$collation]);
            foreach (array_slice($statements, 0, -1) as $statement) {
                DB::unprepared($statement);
            }
            $results = DB::select($statements[array_key_last($statements)]);
            $this->assertCount(1, $results);
            $this->assertSame('PASSWORD_BARU_TERPASANG', $results[0]->hasil_reset);
            $this->assertTrue(password_verify($password, $user->fresh()->password));
            $this->assertSame('master_admin', $user->fresh()->role->value);
            $this->assertNull($user->fresh()->remember_token);
            $this->assertSame($otherAttributes, $other->fresh()->getAttributes());
            $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
            $this->assertDatabaseHas('sessions', ['id' => 'other-session', 'user_id' => $other->id]);
            foreach (['target-session-one', 'target-session-two'] as $sessionId) {
                $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => null, 'payload' => '', 'last_activity' => 0]);
            }
        } finally {
            DB::statement('SET collation_connection = ?', [$originalCollation]);
        }
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_a_mismatched_target_does_not_change_passwords_or_revoke_sessions(bool $wrongEmail): void
    {
        Storage::fake('local');
        $user = User::factory()->create()->fresh();
        $other = User::factory()->create()->fresh();
        $attributes = [$user->getAttributes(), $other->getAttributes()];
        DB::table('sessions')->insert([
            ['id' => 'target-session', 'user_id' => $user->id, 'payload' => 'test', 'last_activity' => time()],
            ['id' => 'other-session', 'user_id' => $other->id, 'payload' => 'test', 'last_activity' => time()],
        ]);
        $password = 'Contoh-reset-mismatch-test';
        $this->artisan('app:password-reset-sql', ['email' => $wrongEmail ? 'missing@contoh.local' : $user->email, '--id' => $wrongEmail ? $user->id : $other->id, '--database' => DB::connection()->getDatabaseName()])
            ->expectsQuestion('Password baru (minimal 12 karakter)', $password)
            ->expectsQuestion('Ulangi password baru', $password)
            ->assertSuccessful();

        $sql = Storage::disk('local')->get(Storage::disk('local')->files()[0]);
        $statements = array_values(array_filter(array_map('trim', explode(';', $sql))));
        foreach (array_slice($statements, 0, -1) as $statement) {
            DB::unprepared($statement);
        }

        $this->assertSame([], DB::select($statements[array_key_last($statements)]));
        $this->assertSame($attributes, [$user->fresh()->getAttributes(), $other->fresh()->getAttributes()]);
        $this->assertDatabaseCount('sessions', 2);
    }

    public function test_reset_works_when_the_account_has_no_sessions(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $password = 'Contoh-no-sessions-test';
        $this->artisan('app:password-reset-sql', ['email' => $user->email, '--id' => $user->id, '--database' => DB::connection()->getDatabaseName()])
            ->expectsQuestion('Password baru (minimal 12 karakter)', $password)
            ->expectsQuestion('Ulangi password baru', $password)
            ->assertSuccessful();
        $sql = Storage::disk('local')->get(Storage::disk('local')->files()[0]);
        $statements = array_values(array_filter(array_map('trim', explode(';', $sql))));

        DB::unprepared($statements[0]);

        $this->assertTrue(password_verify($password, $user->fresh()->password));
        $this->assertSame('PASSWORD_BARU_TERPASANG', DB::select($statements[1])[0]->hasil_reset);
        $this->assertDatabaseCount('sessions', 0);
    }

    public function test_a_session_update_failure_also_rolls_back_the_password_change(): void
    {
        Storage::fake('local');
        $user = User::factory()->create()->fresh();
        $attributes = $user->getAttributes();
        DB::table('sessions')->insert(['id' => 'target-session', 'user_id' => $user->id, 'payload' => 'original-payload', 'last_activity' => time()]);
        $password = 'Contoh-atomic-reset-test';
        $this->artisan('app:password-reset-sql', ['email' => $user->email, '--id' => $user->id, '--database' => DB::connection()->getDatabaseName()])
            ->expectsQuestion('Password baru (minimal 12 karakter)', $password)
            ->expectsQuestion('Ulangi password baru', $password)
            ->assertSuccessful();
        $sql = Storage::disk('local')->get(Storage::disk('local')->files()[0]);
        $statements = array_values(array_filter(array_map('trim', explode(';', $sql))));
        DB::unprepared("CREATE TRIGGER audit_session_update_failure BEFORE UPDATE ON sessions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit session update failure'");

        try {
            try {
                DB::unprepared($statements[0]);
                $this->fail('The reset succeeded despite session invalidation failing.');
            } catch (QueryException $exception) {
                $this->assertSame('45000', $exception->errorInfo[0]);
            }
            $this->assertSame('BELUM_BERUBAH', DB::select($statements[1])[0]->hasil_reset);
            $this->assertSame($attributes, $user->fresh()->getAttributes());
            $this->assertDatabaseHas('sessions', ['id' => 'target-session', 'user_id' => $user->id, 'payload' => 'original-payload']);
        } finally {
            DB::unprepared('DROP TRIGGER audit_session_update_failure');
        }
    }
}
