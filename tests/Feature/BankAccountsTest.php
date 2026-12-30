<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BankAccountsTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['master_admin', 'admin'])]
    #[TestWith(['admin', 'master_admin'])]
    #[TestWith(['admin', 'admin'])]
    public function test_accounts_can_be_added_from_an_order_and_managed_by_other_users(string $creatorRole, string $otherRole): void
    {
        config(['contoh.banks' => []]);
        $creator = User::factory()->create(['role' => $creatorRole]);
        $other = User::factory()->create(['role' => $otherRole]);
        $data = ['name' => 'Bank Contoh', 'account' => '001234567890', 'holder' => 'Pemilik rekening privat', 'active' => true];
        $response = $this->actingAs($creator)->postJson(route('bank-accounts.store'), $data)->assertCreated();
        $bank = BankAccount::sole();
        $response->assertJsonPath('key', $bank->key);
        $response->assertJsonPath('label', $data['name']." \u{00B7} ".$data['account']);
        $this->get(route('orders.create'))->assertOk()->assertSee('Tambah rekening')->assertSee($data['account']);
        $this->post(route('orders.store'), ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan rekening', 'type' => 'lainnya', 'product_name' => 'Hampers', 'quantity' => 1, 'unit_price' => 100000, 'bank_key' => $bank->key])->assertSessionHasNoErrors();
        $order = Order::sole();
        $this->assertSame($bank->key, $order->bank_key);
        $this->get(route('orders.invoice', $order))->assertOk()->assertViewHas('bank', array_intersect_key($data, array_flip(['name', 'account', 'holder'])));

        $this->actingAs($other)->get(route('bank-accounts.index', ['edit' => $bank->key]))->assertOk()->assertSee('001234567890');
        $this->put(route('bank-accounts.update', $bank->key), array_replace($data, ['account' => '009876543210']))->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('009876543210');
        $this->delete(route('bank-accounts.destroy', $bank->key))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($bank->fresh()->active);
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('009876543210');
        $this->get(route('orders.create'))->assertOk()->assertDontSee('009876543210');
        $this->get(route('orders.edit', $order))->assertOk()->assertSee('009876543210');
        $this->put(route('orders.update', $order), ['version' => 1, 'customer_name' => $order->customer_name, 'type' => 'lainnya', 'product_name' => 'Hampers', 'quantity' => 1, 'unit_price' => 100000, 'bank_key' => $bank->key, 'event_date' => '2026-12-19'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['subject_type' => 'bank_account', 'subject_id' => $bank->id, 'actor_id' => $other->id]);
        $logs = DB::table('audit_logs')->get()->toJson();
        $this->assertStringNotContainsString('001234567890', $logs);
        $this->assertStringNotContainsString('Pemilik rekening privat', $logs);
    }

    public function test_existing_configured_accounts_can_be_edited_and_disabled_without_reappearing(): void
    {
        $this->actingAs(User::factory()->create());
        config(['contoh.banks' => ['utama' => ['name' => 'Bank lama', 'account' => '000111222', 'holder' => 'Contoh']]]);
        $order = Order::factory()->create(['bank_key' => 'utama']);
        $this->get(route('bank-accounts.index', ['edit' => 'utama']))->assertOk()->assertSee('Bank lama');
        $this->put(route('bank-accounts.update', 'utama'), ['name' => 'Bank diperbarui', 'account' => '000111333', 'holder' => 'Contoh', 'active' => true])->assertSessionHasNoErrors();
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('000111333');
        $this->delete(route('bank-accounts.destroy', 'utama'))->assertSessionHasNoErrors();
        $this->get(route('orders.create'))->assertOk()->assertDontSee('000111222')->assertDontSee('000111333');
        $this->get(route('orders.invoice', $order))->assertOk()->assertSee('000111333');
        $this->assertDatabaseCount('bank_accounts', 1);
    }

    public function test_guests_cannot_read_or_modify_bank_accounts(): void
    {
        $this->get(route('bank-accounts.index'))->assertRedirect(route('login'));
        $this->postJson(route('bank-accounts.store'), [])->assertUnauthorized();
        $this->putJson(route('bank-accounts.update', 'unknown'), [])->assertUnauthorized();
        $this->deleteJson(route('bank-accounts.destroy', 'unknown'))->assertUnauthorized();
        $this->assertDatabaseCount('bank_accounts', 0);
    }

    public function test_bank_fields_are_validated_and_inactive_accounts_cannot_be_used_on_new_orders(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson(route('bank-accounts.store'), ['name' => '', 'account' => '', 'holder' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name', 'account', 'holder']);
        $bank = BankAccount::factory()->create(['active' => false]);
        $this->postJson(route('orders.store'), ['request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan', 'type' => 'lainnya', 'product_name' => 'Hampers', 'quantity' => 1, 'unit_price' => 100000, 'bank_key' => $bank->key])
            ->assertUnprocessable()->assertJsonValidationErrors('bank_key');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_optional_import_of_configured_accounts_preserves_existing_changes(): void
    {
        config(['contoh.banks' => ['utama' => ['name' => 'Bank konfigurasi', 'account' => '000999', 'holder' => 'Contoh']]]);
        $bank = BankAccount::factory()->create(['key' => 'utama', 'name' => 'Bank di aplikasi', 'active' => false]);
        $this->artisan('db:seed', ['--class' => 'BankAccountSeeder', '--no-interaction' => true])->assertSuccessful();
        $this->assertSame('Bank di aplikasi', $bank->fresh()->name);
        $this->assertFalse($bank->fresh()->active);
        $this->assertDatabaseCount('bank_accounts', 1);
    }
}
