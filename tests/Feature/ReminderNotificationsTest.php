<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Order;
use App\Models\RentalItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ReminderNotificationsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta'));
    }

    public function test_notification_endpoints_require_login(): void
    {
        $this->getJson('/notifications')->assertUnauthorized();
        $this->patchJson('/notifications/read-all')->assertUnauthorized();
        $this->patchJson('/notifications/00000000-0000-4000-8000-000000000000/read')->assertUnauthorized();
        $this->get('/')->assertRedirect('/login');
    }

    public function test_reminders_include_upcoming_and_late_orders_but_exclude_distant_and_completed_orders(): void
    {
        $this->actingAs(User::factory()->create());
        Order::factory()->create(['customer_name' => 'Terlambat', 'event_date' => '2026-11-19']);
        Order::factory()->create(['customer_name' => 'Tujuh hari', 'event_date' => '2026-11-27']);
        Order::factory()->create(['customer_name' => 'Masih jauh', 'event_date' => '2026-11-28']);
        Order::factory()->create(['customer_name' => 'Sudah selesai', 'event_date' => '2026-11-20', 'current_stage' => 'Selesai']);

        $response = $this->getJson('/notifications')->assertOk()->assertJsonPath('unread_count', 2)->assertJsonCount(2, 'items');

        $this->assertStringContainsString('Terlambat', $response->json('items.0.body'));
        $response->assertJsonPath('items.0.caption', 'Terlambat 1 hari')->assertJsonPath('items.0.level', 'late');
        $this->assertStringContainsString('Tujuh hari', $response->json('items.1.body'));
        $this->assertDatabaseCount('notifications', 2);
    }

    #[TestWith(['undangan_reseller', '2026-12-04', 'Target tiba H-14'])]
    #[TestWith(['hantaran', '2026-11-27', 'Barang masuk H-7'])]
    #[TestWith(['pokok_telur', '2026-11-27', 'Mulai produksi H-7'])]
    public function test_order_reminders_follow_existing_business_deadlines(string $type, string $eventDate, string $title): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['type' => $type, 'event_date' => $eventDate]);

        $this->getJson('/notifications')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', $title)->assertJsonPath('items.0.caption', 'Jatuh tempo hari ini')
            ->assertJsonPath('items.0.url', route('orders.show', $order));
    }

    public function test_earlier_supplier_deadline_is_used_for_reseller_reminders(): void
    {
        $this->actingAs(User::factory()->create());
        Order::factory()->create(['type' => 'undangan_reseller', 'event_date' => '2026-12-20', 'mitra_due_date' => '2026-11-21']);

        $this->getJson('/notifications')->assertOk()->assertJsonPath('items.0.title', 'Selesai Mitra')
            ->assertJsonPath('items.0.caption', '1 hari lagi');
    }

    public function test_appointments_remind_today_and_tomorrow_and_exclude_finished_times(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([['Konsultasi hari ini', '2026-11-20', '11:00'], ['Tanpa jam', '2026-11-20', null], ['Konsultasi besok', '2026-11-21', '09:00'], ['Sudah lewat', '2026-11-20', '09:00'], ['Minggu depan', '2026-11-27', '10:00']] as [$title, $date, $time]) {
            Appointment::create(['title' => $title, 'appointment_date' => $date, 'appointment_time' => $time]);
        }

        $response = $this->getJson('/notifications')->assertOk()->assertJsonCount(3, 'items')->assertJsonPath('unread_count', 3);

        $this->assertSame(['Tanpa jam', 'Konsultasi hari ini', 'Konsultasi besok'], array_column($response->json('items'), 'title'));
        $response->assertJsonPath('items.1.caption', 'Hari ini · 11:00 WIB')->assertJsonPath('items.2.caption', 'Besok · 09:00 WIB');
    }

    public function test_unreturned_hantaran_rentals_remind_at_h_plus_four_even_after_order_completion(): void
    {
        $this->actingAs(User::factory()->create());
        $item = RentalItem::factory()->create(['name' => 'Box hantaran']);
        $order = Order::factory()->create(['type' => 'hantaran', 'event_date' => '2026-11-16', 'current_stage' => 'Selesai']);
        $booking = $item->bookings()->create(['order_id' => $order->id, 'customer_name' => $order->customer_name, 'event_date' => '2026-11-16', 'quantity' => 2, 'unit_price' => 50000]);

        $this->getJson('/notifications')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'Box kembali H+4')->assertJsonPath('items.0.caption', 'Jatuh tempo hari ini');

        $booking->update(['returned_at' => now()]);
        $this->getJson('/notifications')->assertOk()->assertJsonCount(0, 'items')->assertJsonPath('unread_count', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_other_rentals_prompt_a_return_check_after_the_event_without_inventing_a_deadline(): void
    {
        $this->actingAs(User::factory()->create());
        $item = RentalItem::factory()->create(['category' => 'lainnya']);
        $item->bookings()->create(['customer_name' => 'Pelanggan kemarin', 'event_date' => '2026-11-19', 'quantity' => 1, 'unit_price' => 50000]);
        $item->bookings()->create(['customer_name' => 'Pelanggan besok', 'event_date' => '2026-11-21', 'quantity' => 1, 'unit_price' => 50000]);

        $this->getJson('/notifications')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'Periksa pengembalian sewa')->assertJsonPath('items.0.level', 'warning');
    }

    #[TestWith(['master_admin'])]
    #[TestWith(['admin'])]
    public function test_read_state_persists_without_duplicates_and_unresolved_work_reminds_again_the_next_day(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);
        Order::factory()->create(['event_date' => '2026-11-20']);
        $id = $this->getJson('/notifications')->assertOk()->json('items.0.id');

        $this->patchJson('/notifications/'.$id.'/read')->assertOk()->assertJsonPath('unread_count', 0);
        $this->getJson('/notifications')->assertOk()->assertJsonPath('unread_count', 0)->assertJsonPath('items.0.read', true);
        $this->get('/')->assertOk()->assertSee('notification-center', false);
        $this->assertDatabaseCount('notifications', 1);

        $this->post('/logout')->assertRedirect('/login');
        $this->travel(1)->days();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $response = $this->getJson('/notifications')->assertOk()->assertJsonPath('unread_count', 1);
        $this->assertNotSame($id, $response->json('items.0.id'));
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_read_and_read_all_actions_cannot_modify_another_users_notifications(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        Order::factory()->create(['event_date' => '2026-11-20']);
        $id = $this->actingAs($first)->getJson('/notifications')->assertOk()->json('items.0.id');

        $this->actingAs($second)->patchJson('/notifications/'.$id.'/read')->assertNotFound();
        $this->getJson('/notifications')->assertOk()->assertJsonPath('unread_count', 1);
        $this->patchJson('/notifications/read-all')->assertOk()->assertJsonPath('unread_count', 0);
        $this->actingAs($first)->getJson('/notifications')->assertOk()->assertJsonPath('unread_count', 1);
    }

    public function test_rescheduling_and_resolving_work_remove_outdated_reminders(): void
    {
        $this->actingAs(User::factory()->create());
        $order = Order::factory()->create(['event_date' => '2026-11-20']);
        $appointment = Appointment::create(['title' => 'Konsultasi', 'appointment_date' => '2026-11-21', 'appointment_time' => '11:00']);
        $this->getJson('/notifications')->assertOk()->assertJsonCount(2, 'items');
        $this->patchJson('/notifications/read-all')->assertOk()->assertJsonPath('unread_count', 0);

        $order->update(['current_stage' => 'Selesai']);
        $appointment->update(['appointment_time' => '12:00']);

        $this->getJson('/notifications')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.caption', 'Besok · 12:00 WIB');
        $appointment->delete();
        $this->getJson('/notifications')->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_notification_content_is_escaped_and_read_actions_work_without_javascript(): void
    {
        $this->actingAs(User::factory()->create());
        Order::factory()->create(['customer_name' => '<script>alert("xss")</script>', 'event_date' => '2026-11-20']);
        $id = $this->getJson('/notifications')->assertOk()->json('items.0.id');

        $this->get('/')->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert("xss")</script>', false);
        $this->from('/')->patch('/notifications/'.$id.'/read')->assertRedirect('/');

        $this->assertNotNull(auth()->user()->notifications()->findOrFail($id)->read_at);
    }
}
