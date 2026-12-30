<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SessionAndAttachmentsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_session_expires_after_thirty_minutes_even_when_updates_are_polled(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->get(route('dashboard'))->assertOk();

        $this->travel(29)->minutes();
        $this->get(route('workspace.updates'))->assertOk();
        $this->travel(2)->minutes();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_activity_heartbeat_keeps_an_active_session_open(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('dashboard'))->assertOk();

        $this->travel(20)->minutes();
        $this->post(route('session.activity'))->assertNoContent();
        $this->travel(20)->minutes();

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_payment_invoice_and_expense_attachments_are_private_and_downloadable(): void
    {
        Storage::fake('local');
        $order = Order::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->post(route('orders.payments.store', $order), [
            'request_token' => (string) Str::uuid(), 'amount' => 100000, 'type' => 'DP',
            'payment_date' => '2026-12-12', 'proof' => UploadedFile::fake()->create('transfer.png', 1, 'image/png'),
        ])->assertSessionHasNoErrors();
        $payment = Payment::firstOrFail();
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->get(route('payments.proof', $payment))->assertDownload();
        $originalPaymentPath = $payment->proof_path;
        $this->post(route('payments.proof.store', $payment), [
            'proof' => UploadedFile::fake()->create('pengganti.png', 1, 'image/png'),
        ])->assertSessionHasNoErrors();
        $payment->refresh();
        Storage::disk('local')->assertMissing($originalPaymentPath);
        Storage::disk('local')->assertExists($payment->proof_path);

        $this->post(route('orders.invoice.attachment.store', $order), [
            'attachment' => UploadedFile::fake()->create('invoice.png', 1, 'image/png'),
        ])->assertSessionHasNoErrors();
        $order->refresh();
        Storage::disk('local')->assertExists($order->invoice_attachment_path);
        $this->get(route('orders.invoice.attachment.show', $order))->assertDownload();

        $this->post(route('expenses.store'), [
            'category' => config('contoh.expense_categories')[0], 'description' => 'Nota pemasok',
            'amount' => 25000, 'expense_date' => '2026-12-12',
            'proof' => UploadedFile::fake()->create('nota.png', 1, 'image/png'),
        ])->assertSessionHasNoErrors();
        $expense = Expense::firstOrFail();
        Storage::disk('local')->assertExists($expense->proof_path);
        $this->get(route('expenses.proof', $expense))->assertDownload();
        $originalExpensePath = $expense->proof_path;
        $this->post(route('expenses.proof.store', $expense), [
            'proof' => UploadedFile::fake()->create('nota-baru.png', 1, 'image/png'),
        ])->assertSessionHasNoErrors();
        $expense->refresh();
        Storage::disk('local')->assertMissing($originalExpensePath);
        Storage::disk('local')->assertExists($expense->proof_path);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->get(route('payments.proof', $payment))->assertRedirect(route('login'));
        $this->get(route('orders.invoice.attachment.show', $order))->assertRedirect(route('login'));
        $this->get(route('expenses.proof', $expense))->assertRedirect(route('login'));
    }

    public function test_unsupported_attachment_is_rejected_without_storing_a_file(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create();

        $this->post(route('orders.invoice.attachment.store', $order), [
            'attachment' => UploadedFile::fake()->create('unsafe.svg', 1, 'image/svg+xml'),
        ])->assertSessionHasErrors('attachment');

        $this->assertNull($order->fresh()->invoice_attachment_path);
        $this->assertSame([], Storage::disk('local')->allFiles('invoices'));
    }

    public function test_later_proof_upload_covers_every_payment_in_a_combined_transaction(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $orders = Order::factory()->count(2)->create();
        $this->post(route('invoices.payments.store'), [
            'orders' => $orders->modelKeys(), 'request_token' => (string) Str::uuid(),
            'amount' => 500000, 'type' => 'DP', 'payment_date' => '2026-12-12',
        ])->assertSessionHasNoErrors();

        $this->post(route('payments.proof.store', Payment::firstOrFail()), [
            'proof' => UploadedFile::fake()->create('gabungan.png', 1, 'image/png'),
        ])->assertSessionHasNoErrors();

        $paths = Payment::pluck('proof_path')->unique();
        $this->assertCount(1, $paths);
        Storage::disk('local')->assertExists($paths->first());
    }
}
