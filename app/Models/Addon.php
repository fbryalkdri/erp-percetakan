<?php

namespace App\Models;

use Database\Factories\AddonFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Addon extends Model
{
    /** @use HasFactory<AddonFactory> */
    use HasFactory;

    protected $fillable = ['name', 'unit_price', 'unit_cost', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'unit_price' => 'integer', 'unit_cost' => 'integer'];
    }
}
