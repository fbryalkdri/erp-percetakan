<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderAddon extends Model
{
    protected $fillable = ['order_id', 'addon_id', 'name', 'quantity', 'unit_price', 'unit_cost'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price' => 'integer', 'unit_cost' => 'integer'];
    }
}
