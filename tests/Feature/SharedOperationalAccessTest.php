<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Product;
use App\Models\RentalItem;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SharedOperationalAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(9, 0));
    }

    /** @return array<string, array{string, string}> */
    public static function collaboratingRoles(): array
    {
        return [
            'master admin to admin' => ['master_admin', 'admin'],
            'admin to master admin' => ['admin', 'master_admin'],
            'admin to another admin' => ['admin', 'admin'],
        ];
    }

    #[DataProvider('collaboratingRoles')]
    public function test_users_can_read_update_and_delete_each_others_orders(string $creatorRole, string $otherRole): void
    {
        [$creator, $other] = $this->createCollaboratingUsers($creatorRole, $otherRole);
        $payload = [
            'request_token' => (string) Str::uuid(), 'customer_name' => 'Pelanggan bersama',
            'type' => 'lainnya', 'product_name' => 'Hampers bersama', 'event_date' => '2026-12-19',
            'quantity' => 2, 'unit_price' => 10000, 'unit_cost' => 5000,
        ];
        $this->actingAs($creator)->post(route('orders.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $order = Order::sole();

        $this->actingAs($other)->get(route('orders.index'))->assertOk()->assertSee($order->number);
        $this->get(route('orders.show', $order))->assertOk()->assertSee('Pelanggan bersama');
        $this->get(route('orders.edit', $order))->assertOk()->assertSee('Hampers bersama');
        $this->put(route('orders.update', $order), $payload + ['version' => 1, 'notes' => 'Diubah oleh akun kedua'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'version' => 2, 'notes' => 'Diubah oleh akun kedua']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.created', 'subject_id' => $order->id, 'actor_id' => $creator->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.updated', 'subject_id' => $order->id, 'actor_id' => $other->id]);

        $this->actingAs($creator)->get(route('orders.show', $order))->assertOk()->assertSee('Diubah oleh akun kedua');
        $this->putJson(route('orders.update', $order), $payload + ['version' => 1, 'notes' => 'Form lama'])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->patchJson(route('orders.stage', $order), ['version' => 2, 'stage' => 'Pengerjaan'])->assertOk();
        $this->actingAs($other)->get(route('orders.show', $order))->assertOk()->assertSee('Pengerjaan');
        $this->delete(route('orders.destroy', $order))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.deleted', 'subject_id' => $order->id, 'actor_id' => $other->id]);
        $this->actingAs($creator)->get(route('orders.show', $order))->assertNotFound();
        $this->get(route('orders.index'))->assertOk()->assertDontSee($order->number);
    }

    #[DataProvider('collaboratingRoles')]
    public function test_users_can_manage_each_others_products_and_addons(string $creatorRole, string $otherRole): void
    {
        [$creator, $other] = $this->createCollaboratingUsers($creatorRole, $otherRole);
        $productData = [
            'name' => 'Produk bersama', 'type' => 'undangan_produksi', 'active' => 1,
            'tiers' => [['min_quantity' => 1, 'max_quantity' => null, 'unit_price' => 10000, 'unit_cost' => 5000]],
        ];
        $addonData = ['name' => 'Add-on bersama', 'unit_price' => 1000, 'unit_cost' => 500, 'active' => 1];
        $this->actingAs($creator)->post(route('products.store'), $productData)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('addons.store'), $addonData)->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::sole();
        $addon = Addon::sole();

        $this->actingAs($other)->get(route('products.index', ['edit' => $product->id]))->assertOk()->assertSee('Produk bersama');
        $this->get(route('addons.index', ['edit' => $addon->id]))->assertOk()->assertSee('Add-on bersama');
        $this->put(route('products.update', $product), array_replace($productData, ['name' => 'Produk diperbarui']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->put(route('addons.update', $addon), array_replace($addonData, ['name' => 'Add-on diperbarui']))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($creator)->get(route('products.index'))->assertOk()->assertSee('Produk diperbarui');
        $this->get(route('addons.index'))->assertOk()->assertSee('Add-on diperbarui');
        $this->actingAs($other)->delete(route('products.destroy', $product))->assertSessionHasNoErrors()->assertRedirect();
        $this->delete(route('addons.destroy', $addon))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('addons', ['id' => $addon->id]);
        $this->actingAs($creator)->get(route('products.index'))->assertOk()->assertDontSee('Produk diperbarui');
        $this->get(route('addons.index'))->assertOk()->assertDontSee('Add-on diperbarui');
    }

    #[DataProvider('collaboratingRoles')]
    public function test_users_can_record_and_delete_each_others_payments_and_expenses(string $creatorRole, string $otherRole): void
    {
        [$creator, $other] = $this->createCollaboratingUsers($creatorRole, $otherRole);
        $this->actingAs($creator);
        $order = Order::factory()->create();
        $paymentData = ['request_token' => (string) Str::uuid(), 'amount' => 50000, 'type' => 'DP', 'payment_date' => '2026-11-20'];
        $this->post(route('orders.payments.store', $order), $paymentData)->assertSessionHasNoErrors()->assertRedirect();
        $firstPayment = $order->payments()->sole();
        $this->post(route('expenses.store'), ['description' => 'Beban bersama', 'category' => 'Operasional', 'amount' => 10000, 'expense_date' => '2026-11-20'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $expense = Expense::sole();

        $this->actingAs($other)->get(route('orders.invoice', $order))->assertOk()->assertViewHas('paid', 50000);
        $this->get(route('finance.index', ['month' => '2026-11', 'tab' => 'expenses']))
            ->assertOk()->assertSee('Beban bersama')->assertViewHas('income', 50000)->assertViewHas('expenseTotal', 10000);
        $this->post(route('orders.payments.store', $order), array_replace($paymentData, ['request_token' => (string) Str::uuid(), 'amount' => 25000, 'type' => 'Cicilan']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $secondPayment = $order->payments()->whereKeyNot($firstPayment->id)->sole();
        $this->actingAs($creator)->get(route('invoices.combined', ['orders' => [$order->id]]))->assertOk()->assertViewHas('paid', 75000);

        $this->actingAs($other)->delete(route('payments.destroy', $firstPayment))->assertSessionHasNoErrors()->assertRedirect();
        $this->delete(route('expenses.destroy', $expense))->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($creator)->get(route('orders.invoice', $order))->assertOk()->assertViewHas('paid', 25000);
        $this->get(route('finance.index', ['month' => '2026-11']))->assertOk()->assertViewHas('expenseTotal', 0);
        $this->delete(route('payments.destroy', $secondPayment))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.deleted', 'subject_id' => $firstPayment->id, 'actor_id' => $other->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.deleted', 'subject_id' => $secondPayment->id, 'actor_id' => $creator->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'expense.deleted', 'subject_id' => $expense->id, 'actor_id' => $other->id]);
    }

    #[DataProvider('collaboratingRoles')]
    public function test_users_can_manage_each_others_rental_inventory_and_bookings(string $creatorRole, string $otherRole): void
    {
        [$creator, $other] = $this->createCollaboratingUsers($creatorRole, $otherRole);
        $itemData = ['name' => 'Wadah bersama', 'category' => 'hantaran', 'total_quantity' => 5, 'unit_price' => 10000, 'active' => 1];
        $this->actingAs($creator)->post(route('rental-items.store'), $itemData)->assertSessionHasNoErrors()->assertRedirect();
        $item = RentalItem::sole();
        $this->post(route('rentals.store'), ['rental_item_id' => $item->id, 'quantity' => 2, 'event_date' => '2026-12-19', 'customer_name' => 'Peminjam bersama'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $booking = $item->bookings()->sole();

        $this->actingAs($other)->get(route('rentals.index'))->assertOk()->assertSee('Peminjam bersama');
        $this->get(route('rentals.index', ['tab' => 'inventory', 'edit' => $item->id]))->assertOk()->assertSee('Wadah bersama');
        $this->put(route('rental-items.update', $item), array_replace($itemData, ['name' => 'Wadah diperbarui', 'total_quantity' => 6]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->patch(route('rentals.return', $booking))->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($creator)->get(route('rentals.index', ['tab' => 'inventory']))->assertOk()->assertSee('Wadah diperbarui');
        $this->assertDatabaseHas('rental_items', ['id' => $item->id, 'total_quantity' => 6]);
        $this->assertNotNull($booking->fresh()->returned_at);
        $this->get(route('rentals.index', ['tab' => 'all']))->assertOk()->assertSee('Peminjam bersama');
        $this->actingAs($other)->delete(route('rentals.destroy', $booking))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseMissing('rental_bookings', ['id' => $booking->id]);
        $this->actingAs($creator)->get(route('rentals.index', ['tab' => 'all']))->assertOk()->assertDontSee('Peminjam bersama');
    }

    #[DataProvider('collaboratingRoles')]
    public function test_users_can_reschedule_and_delete_each_others_appointments(string $creatorRole, string $otherRole): void
    {
        [$creator, $other] = $this->createCollaboratingUsers($creatorRole, $otherRole);
        $payload = ['title' => 'Janji bersama', 'customer_name' => 'Pelanggan janji', 'appointment_date' => '2026-11-21', 'appointment_time' => '10:00'];
        $this->actingAs($creator)->post(route('appointments.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $appointment = Appointment::sole();

        $this->actingAs($other)->get(route('appointments.index', ['edit' => $appointment->id]))->assertOk()->assertSee('Janji bersama');
        $this->get(route('calendar', ['month' => '2026-11', 'day' => '2026-11-21']))->assertOk()->assertSee('Janji bersama');
        $this->put(route('appointments.update', $appointment), array_replace($payload, ['title' => 'Janji diperbarui', 'appointment_date' => '2026-11-22', 'appointment_time' => '11:00']))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($creator)->get(route('appointments.index'))->assertOk()->assertSee('Janji diperbarui');
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'appointment_date' => '2026-11-22', 'appointment_time' => '11:00']);
        $this->actingAs($other)->delete(route('appointments.destroy', $appointment))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseMissing('appointments', ['id' => $appointment->id]);
        $this->actingAs($creator)->get(route('appointments.index'))->assertOk()->assertDontSee('Janji diperbarui');
    }

    /** @return array{User, User} */
    private function createCollaboratingUsers(string $creatorRole, string $otherRole): array
    {
        return [User::factory()->create(['role' => $creatorRole]), User::factory()->create(['role' => $otherRole])];
    }
}
