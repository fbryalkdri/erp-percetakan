<?php

namespace App\Models;

use App\Casts\CalendarDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalBooking extends Model
{
    protected $fillable = ['rental_item_id', 'order_id', 'customer_name', 'event_date', 'quantity', 'unit_price', 'notes', 'returned_at'];

    protected function casts(): array
    {
        return ['event_date' => CalendarDate::class, 'returned_at' => 'datetime', 'quantity' => 'integer', 'unit_price' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(RentalItem::class, 'rental_item_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
