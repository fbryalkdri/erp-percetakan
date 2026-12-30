<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditLoggingTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_failed_login_is_logged_without_credentials(): void
    {
        Log::spy();
        $this->post('/login', ['email' => 'missing@example.com', 'password' => 'never-log-this-password'])->assertSessionHasErrors('email');
        $entry = DB::table('audit_logs')->where('action', 'auth.failed')->first();

        $this->assertNotNull($entry);
        $this->assertNull($entry->actor_id);
        $this->assertStringNotContainsString('missing@example.com', $entry->changes);
        $this->assertStringNotContainsString('never-log-this-password', $entry->changes);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_login_and_logout_record_the_actor(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->post('/logout')->assertRedirect('/login');

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'actor_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'actor_id' => $user->id]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'auth.login')->count());
    }

    public function test_payment_creation_and_deletion_record_amounts_and_actor_without_customer_notes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $order = Order::factory()->create(['customer_name' => 'Private customer name', 'phone' => '081234567890']);
        $this->post('/orders/'.$order->id.'/payments', ['request_token' => (string) Str::uuid(), 'amount' => 500000, 'type' => 'DP', 'payment_date' => '2026-11-20', 'notes' => 'Private payment notes'])->assertSessionHasNoErrors();
        $payment = $order->payments()->firstOrFail();
        $this->delete('/payments/'.$payment->id)->assertSessionHasNoErrors();

        foreach (['payment.created', 'payment.deleted'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'actor_id' => $user->id, 'subject_id' => $payment->id]);
        }
        $deleted = DB::table('audit_logs')->where('action', 'payment.deleted')->first();
        $this->assertSame(500000, json_decode($deleted->changes, true)['before']['amount']);
        $serialized = DB::table('audit_logs')->get()->toJson();
        foreach (['Private customer name', '081234567890', 'Private payment notes', $user->password] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $serialized);
        }
    }

    public function test_audit_entries_roll_back_with_the_business_transaction(): void
    {
        $this->actingAs(User::factory()->create());
        $before = DB::table('audit_logs')->count();
        DB::beginTransaction();
        Order::factory()->create();
        DB::rollBack();

        $this->assertDatabaseCount('audit_logs', $before);
        $this->assertDatabaseCount('orders', 0);
    }
}
