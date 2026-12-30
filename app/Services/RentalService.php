<?php

namespace App\Services;

use App\Models\Order;
use App\Models\RentalBooking;
use App\Models\RentalItem;
use Illuminate\Validation\ValidationException;

class RentalService
{
    public function book(array $data, ?Order $order = null): RentalBooking
    {
        $item = RentalItem::query()->lockForUpdate()->findOrFail($data['rental_item_id']);
        $this->assertAvailable($item, (int) $data['quantity']);

        return $item->bookings()->create([
            'order_id' => $order?->id, 'customer_name' => $data['customer_name'], 'event_date' => $data['event_date'],
            'quantity' => $data['quantity'], 'unit_price' => $item->unit_price, 'notes' => $data['notes'] ?? null,
        ]);
    }

    /** Items stay out until they are returned, whatever the event date, so every unreturned booking counts. */
    public function assertAvailable(RentalItem $item, int $quantity, ?int $exceptBooking = null): void
    {
        $used = $item->bookings()->whereNull('returned_at')
            ->when($exceptBooking, fn ($query) => $query->where('id', '!=', $exceptBooking))
            ->lockForUpdate()->get(['id', 'quantity'])->sum('quantity');
        if ((! $item->active && $exceptBooking === null) || $quantity > $item->total_quantity - $used) {
            throw ValidationException::withMessages(['rentals' => 'Jumlah '.$item->name.' tidak mencukupi untuk peminjaman ini.']);
        }
    }
}
