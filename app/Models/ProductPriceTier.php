<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductPriceTier extends Model
{
    protected $fillable = ['product_id', 'min_quantity', 'max_quantity', 'unit_price', 'unit_cost'];

    protected function casts(): array
    {
        return ['min_quantity' => 'integer', 'max_quantity' => 'integer', 'unit_price' => 'integer', 'unit_cost' => 'integer'];
    }
}
