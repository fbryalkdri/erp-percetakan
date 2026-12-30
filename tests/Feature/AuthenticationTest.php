<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_login_form_uses_existing_brand_and_preserves_only_email_after_failure(): void
    {
        $this->get('/login')->assertOk()->assertSee('assets/logo.png')->assertSee('assets/contoh-favicon.png')->assertSee('Masuk ke Contoh');

        $this->from('/login')->post('/login', ['email' => 'missing@example.com', 'password' => 'wrong-password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi tidak sesuai.'])
            ->assertSessionHasInput('email', 'missing@example.com')
            ->assertSessionMissing('_old_input.password');

        $this->assertGuest();
    }

    public function test_guests_cannot_read_or_modify_operational_data(): void
    {
        foreach (['/', '/orders', '/orders/create', '/products', '/addons', '/finance', '/rentals', '/calendar', '/appointments', '/invoices/combined'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        foreach (['/orders', '/products', '/addons', '/expenses', '/rental-items', '/rentals', '/appointments', '/orders/1/payments', '/invoices/combined/payments'] as $url) {
            $this->post($url, [])->assertRedirect('/login');
        }

        $this->patch('/orders/1/stage', [])->assertRedirect('/login');
        $this->delete('/payments/1')->assertRedirect('/login');
        $this->getJson('/orders/conflicts')->assertUnauthorized();
        $this->assertDatabaseCount('orders', 0);
    }

    #[TestWith(['master_admin', 'Master Admin'])]
    #[TestWith(['admin', 'Admin'])]
    public function test_both_roles_can_login_and_have_identical_read_and_write_access(string $role, string $label): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withSession(['_token' => 'before-login']);
        $sessionId = session()->getId();

        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'role' => 'master_admin'])
            ->assertSessionHasNoErrors()->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertSame($role, $user->fresh()->role->value);
        foreach (['/', '/orders', '/orders/create', '/products', '/addons', '/finance', '/rentals', '/calendar', '/appointments'] as $url) {
            $this->get($url)->assertOk()->assertSee($label)->assertSee('Keluar');
        }
        $this->post('/addons', ['name' => 'Pita satin', 'unit_price' => 1000, 'unit_cost' => 400, 'active' => 1])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('addons', ['name' => 'Pita satin', 'unit_price' => 1000]);
    }

    public function test_login_returns_to_the_originally_requested_page(): void
    {
        $user = User::factory()->create();
        $this->get('/finance')->assertRedirect('/login');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/finance');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_validates_required_fields_and_email_format(): void
    {
        $this->post('/login', [])->assertSessionHasErrors(['email', 'password']);
        $this->post('/login', ['email' => 'invalid', 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_correct_email_with_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi tidak sesuai.']);

        $this->assertGuest();
    }

    public function test_remember_option_cannot_create_a_persistent_session(): void
    {
        $user = User::factory()->create();
        $originalToken = $user->remember_token;

        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 1])
            ->assertRedirect('/')->assertCookieMissing(auth()->getRecallerName());

        $this->assertSame($originalToken, $user->fresh()->remember_token);
    }

    public function test_repeated_failed_logins_are_limited_and_recover_after_one_minute(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam 60 detik.']);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors()->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_authenticated_users_are_redirected_away_from_login(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/login')->assertRedirect('/');
        $this->post('/login', [])->assertRedirect('/');
    }

    public function test_successful_login_clears_previous_failed_attempts(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->post('/logout')->assertRedirect('/login');

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors()->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_clears_session_and_protects_the_dashboard_again(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['private_data' => 'private', '_token' => 'before-logout']);

        $this->post('/logout')->assertRedirect('/login')->assertSessionMissing('private_data');

        $this->assertGuest();
        $this->assertNotSame('before-logout', session()->token());
        $this->get('/')->assertRedirect('/login');
    }

    public function test_new_users_receive_the_admin_role_by_default(): void
    {
        $user = User::factory()->create();

        $this->assertSame('admin', $user->fresh()->role->value);
    }

    public function test_password_changes_reject_existing_html_and_background_sessions(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->get('/')->assertOk();
        $oldSession = session()->all();

        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('Contoh-new-test-password'), 'remember_token' => null]);

        $this->app['auth']->forgetGuards();
        $this->withSession($oldSession)->get('/')->assertRedirect('/login');
        $this->assertGuest();

        $this->app['auth']->forgetGuards();
        $this->withSession($oldSession)->getJson('/workspace/updates')->assertUnauthorized();
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'Contoh-new-test-password'])->assertRedirect('/');
        $this->get('/')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_another_accounts_password_change_does_not_end_the_current_session(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->get('/')->assertOk();

        DB::table('users')->where('id', $other->id)->update(['password' => Hash::make('Other-new-test-password'), 'remember_token' => null]);
        $this->app['auth']->forgetGuards();

        $this->getJson('/workspace/updates')->assertOk();
        $this->assertAuthenticatedAs($user);
    }
}
