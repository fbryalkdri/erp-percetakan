<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Order;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_all_operational_screens_render_with_empty_database(): void
    {
        foreach (['/', '/orders', '/orders/create', '/products', '/addons', '/finance', '/rentals', '/calendar', '/appointments'] as $url) {
            $this->get($url)->assertOk()->assertSee('Contoh');
        }
    }

    public function test_order_list_renders_its_actions_empty_state_and_saved_records(): void
    {
        $this->get(route('orders.index'))->assertOk()->assertViewIs('orders.index')
            ->assertSee('Order baru')->assertSee('Belum ada order');
        $order = Order::factory()->create(['event_date' => null]);

        $this->get(route('orders.index'))->assertOk()->assertViewIs('orders.index')
            ->assertSee($order->number)->assertSee($order->customer_name)->assertSee('Belum ditentukan')
            ->assertSee('invoice-selection', false)->assertSee('Invoice gabungan')->assertDontSee('Belum ada order');
    }

    public function test_rental_rejects_excess_capacity_and_return_releases_units(): void
    {
        $item = RentalItem::factory()->create(['total_quantity' => 1]);
        $payload = ['rental_item_id' => $item->id, 'quantity' => 1, 'event_date' => '2026-12-01', 'customer_name' => 'Alya'];
        $this->post('/rentals', $payload)->assertSessionHasNoErrors()->assertRedirect();
        $booking = $item->bookings()->first();

        $this->post('/rentals', $payload)->assertSessionHasErrors('rentals');
        $this->assertDatabaseCount('rental_bookings', 1);
        $this->patch('/rentals/'.$booking->id.'/return')->assertRedirect();

        $this->assertNotNull($booking->fresh()->returned_at);
        $this->assertSame(1, $item->fresh()->available);
    }

    public function test_future_booking_already_holds_stock_when_earlier_booking_is_entered_later(): void
    {
        $item = RentalItem::factory()->create(['total_quantity' => 1]);
        $this->post('/rentals', ['rental_item_id' => $item->id, 'quantity' => 1, 'event_date' => '2026-12-30', 'customer_name' => 'Alya'])->assertSessionHasNoErrors();

        $this->post('/rentals', ['rental_item_id' => $item->id, 'quantity' => 1, 'event_date' => '2026-12-29', 'customer_name' => 'Nadia'])->assertSessionHasErrors('rentals');

        $this->assertDatabaseCount('rental_bookings', 1);
    }

    public function test_expenses_and_monthly_report_use_effective_money_dates(): void
    {
        $order = Order::factory()->create(['created_at' => '2026-10-15 10:00:00']);
        $order->payments()->create(['request_token' => '11111111-1111-4111-8111-111111111111', 'amount' => 500000, 'type' => 'DP', 'payment_date' => '2026-11-02']);

        $this->post('/expenses', ['category' => 'Operasional', 'description' => 'Listrik studio', 'amount' => 50000, 'expense_date' => '2026-11-03'])->assertSessionHasNoErrors()->assertRedirect();

        $this->get('/finance?month=2026-11')->assertOk()->assertViewHas('income', 500000)->assertViewHas('expenseTotal', 50000)->assertViewHas('hpp', 250000)->assertViewHas('net', 200000);
        $this->delete('/expenses/'.Expense::first()->id)->assertRedirect();
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_appointment_can_be_created_rescheduled_and_deleted(): void
    {
        $this->post('/appointments', ['title' => 'Konsultasi hantaran', 'appointment_date' => '2026-12-01', 'appointment_time' => '10:30', 'customer_name' => 'Alya'])->assertSessionHasNoErrors()->assertRedirect();
        $appointment = Appointment::first();

        $this->put('/appointments/'.$appointment->id, ['title' => 'Konsultasi hantaran', 'appointment_date' => '2026-12-02', 'appointment_time' => '11:00'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'appointment_date' => '2026-12-02', 'appointment_time' => '11:00']);
        $this->delete('/appointments/'.$appointment->id)->assertRedirect();
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_reseller_h14_indicator_is_late_even_while_event_is_in_the_future(): void
    {
        $this->travelTo(Carbon::parse('2026-11-19 09:00:00'));
        $order = Order::factory()->create(['type' => 'undangan_reseller', 'event_date' => '2026-12-01', 'current_stage' => 'Design Mitra']);

        $deadline = $order->deadline;

        $this->assertSame('late', $deadline['level']);
        $this->assertSame('2026-11-17', $deadline['date']->toDateString());
        $this->assertSame('Target tiba H-14', $deadline['label']);
    }

    public function test_rental_return_deadline_stays_visible_after_production_is_finished(): void
    {
        $order = Order::factory()->create(['type' => 'hantaran', 'event_date' => '2026-12-01', 'current_stage' => 'Selesai']);
        $item = RentalItem::factory()->create();
        $item->bookings()->create(['order_id' => $order->id, 'quantity' => 1, 'unit_price' => 50000, 'customer_name' => $order->customer_name, 'event_date' => '2026-12-01']);

        $events = app(ScheduleService::class)->events(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

        $this->assertNotEmpty($events->where('kind', 'rental')->where('date', '2026-12-05')->all());
    }
}
