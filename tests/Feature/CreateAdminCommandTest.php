<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_command_creates_either_role_with_a_hashed_password(string $role): void
    {
        $this->artisan('app:create-admin', ['email' => 'Admin@Contoh.local', '--name' => 'Contoh Admin', '--role' => $role])
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', 'Contoh-test-password-2026')
            ->assertSuccessful();

        $user = User::firstOrFail();
        $this->assertSame('admin@contoh.local', $user->email);
        $this->assertSame('Contoh Admin', $user->name);
        $this->assertSame($role, $user->role->value);
        $this->assertTrue(Hash::check('Contoh-test-password-2026', $user->password));
    }

    public function test_command_rejects_unknown_roles_without_creating_a_user(): void
    {
        $this->artisan('app:create-admin', ['email' => 'admin@contoh.local', '--role' => 'owner'])->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_command_rejects_invalid_email_and_short_password(): void
    {
        $this->artisan('app:create-admin', ['email' => 'invalid'])->assertFailed();
        $this->artisan('app:create-admin', ['email' => 'admin@contoh.local'])
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', 'short')->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_command_does_not_overwrite_an_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'admin@contoh.local'])->fresh();

        $this->artisan('app:create-admin', ['email' => $user->email, '--role' => 'master_admin'])->assertFailed();

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($user->getAttributes(), $user->fresh()->getAttributes());
    }

    public function test_noninteractive_command_generates_a_usable_random_password(): void
    {
        $exitCode = Artisan::call('app:create-admin', ['email' => 'admin@contoh.local', '--no-interaction' => true]);

        $this->assertSame(0, $exitCode);
        $this->assertSame(1, preg_match('/Kata sandi: ([a-zA-Z0-9]{24})/', Artisan::output(), $matches));
        $this->assertTrue(Hash::check($matches[1], User::firstOrFail()->password));
    }

    #[DataProvider('passwordByteBoundaries')]
    public function test_command_enforces_the_bcrypt_byte_limit(string $password, bool $accepted): void
    {
        $command = $this->artisan('app:create-admin', ['email' => 'admin@contoh.local'])
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', $password);

        if ($accepted) {
            $command->assertSuccessful()->run();
            $this->assertTrue(Hash::check($password, User::sole()->password));
        } else {
            $command->assertFailed()->run();
            $this->assertDatabaseCount('users', 0);
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function passwordByteBoundaries(): array
    {
        return [
            '72 ASCII bytes' => [str_repeat('a', 72), true],
            '73 ASCII bytes' => [str_repeat('a', 73), false],
            '72 multibyte bytes' => [str_repeat("\u{00E9}", 36), true],
            '74 multibyte bytes' => [str_repeat("\u{00E9}", 37), false],
            'null byte' => ["Contoh-password\0-test", false],
            'line break' => ["Contoh-password\n-test", false],
            'tab' => ["Contoh-password\t-test", false],
        ];
    }

    public function test_a_hash_shaped_password_is_treated_as_the_literal_password(): void
    {
        $password = Hash::make('short');
        $this->artisan('app:create-admin', ['email' => 'admin@contoh.local'])
            ->expectsQuestion('Kata sandi (minimal 12 karakter)', $password)
            ->assertSuccessful();

        $stored = User::sole()->password;
        $this->assertNotSame($password, $stored);
        $this->assertTrue(Hash::check($password, $stored));
        $this->assertFalse(Hash::check('short', $stored));
    }
}
