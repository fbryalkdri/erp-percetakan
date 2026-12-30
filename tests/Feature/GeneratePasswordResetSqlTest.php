<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GeneratePasswordResetSqlTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_command_generates_a_verified_bcrypt_reset_without_querying_a_database(): void
    {
        $password = 'Contoh-test-only-é-2026!';
        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $this->artisan('app:password-reset-sql', $this->arguments())
            ->expectsQuestion('Password baru (minimal 12 karakter)', $password)
            ->expectsQuestion('Ulangi password baru', $password)
            ->assertSuccessful();

        $files = Storage::disk('local')->files();
        $this->assertCount(1, $files);
        $sql = Storage::disk('local')->get($files[0]);
        $this->assertSame(1, preg_match('/SET `reset_user`\.`password` = \'([^\']+)\'/', $sql, $matches));
        $this->assertTrue(password_verify($password, $matches[1]));
        $this->assertSame(12, password_get_info($matches[1])['options']['cost']);
        $this->assertStringContainsString('UPDATE `contoh_contoh_erp`.`users`', $sql);
        $this->assertStringContainsString('WHERE `reset_user`.`id` = 3 AND `reset_user`.`email` = CONVERT(0x'.bin2hex('masteradmin@example.com').' USING utf8mb4)', $sql);
        $this->assertStringContainsString('PASSWORD_BARU_TERPASANG', $sql);
        $this->assertStringNotContainsString($password, $sql);
        $this->assertStringNotContainsString('INSERT INTO', $sql);
        $this->assertStringContainsString('LEFT JOIN `contoh_contoh_erp`.`sessions`', $sql);
        $this->assertStringContainsString("`reset_session`.`payload` = ''", $sql);
        $this->assertStringContainsString('`reset_session`.`user_id` = NULL', $sql);
        $this->assertStringContainsString('`reset_session`.`last_activity` = 0', $sql);
        $this->assertStringNotContainsString('SET `role`', $sql);
        $this->assertSame(0, $queryCount);
    }

    #[TestWith(['short', 'short'])]
    #[TestWith(['Contoh-password-one-2026!', 'Contoh-password-two-2026!'])]
    #[TestWith(['1234567890123456789012345678901234567890123456789012345678901234567890123', '1234567890123456789012345678901234567890123456789012345678901234567890123'])]
    #[TestWith(["Contoh-password\t-test", "Contoh-password\t-test"])]
    public function test_invalid_passwords_do_not_generate_sql(string $password, string $confirmation): void
    {
        $this->artisan('app:password-reset-sql', $this->arguments())
            ->expectsQuestion('Password baru (minimal 12 karakter)', $password)
            ->expectsQuestion('Ulangi password baru', $confirmation)
            ->assertFailed();

        $this->assertSame([], Storage::disk('local')->files());
    }

    #[TestWith(['email', 'invalid-email'])]
    #[TestWith(['--id', '0'])]
    #[TestWith(['--database', 'database`; DROP TABLE users;'])]
    public function test_invalid_targets_do_not_generate_sql(string $field, string $value): void
    {
        $this->artisan('app:password-reset-sql', array_replace($this->arguments(), [$field => $value]))->assertFailed();

        $this->assertSame([], Storage::disk('local')->files());
    }

    public function test_noninteractive_execution_does_not_generate_a_default_password(): void
    {
        $result = Artisan::call('app:password-reset-sql', $this->arguments() + ['--no-interaction' => true]);

        $this->assertSame(1, $result);
        $this->assertSame([], Storage::disk('local')->files());
    }

    /** @return array{email: string, '--id': int, '--database': string} */
    private function arguments(): array
    {
        return ['email' => 'masteradmin@example.com', '--id' => 3, '--database' => 'contoh_contoh_erp'];
    }
}
