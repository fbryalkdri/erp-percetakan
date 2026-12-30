<?php

namespace App\Models;

use Database\Factories\RentalItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalItem extends Model
{
    /** @use HasFactory<RentalItemFactory> */
    use HasFactory;

    protected $fillable = ['name', 'category', 'total_quantity', 'unit_price', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'total_quantity' => 'integer', 'unit_price' => 'integer'];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(RentalBooking::class);
    }

    public function getAvailableAttribute(): int
    {
        return max(0, $this->total_quantity - (int) $this->bookings()->whereNull('returned_at')->sum('quantity'));
    }
}
