<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected $fillable = ['type', 'name', 'active', 'package_pricing'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'package_pricing' => 'array'];
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class)->orderBy('min_quantity');
    }

    public function tierFor(int $quantity): ?ProductPriceTier
    {
        if (! self::usesPriceTiers($this->type)) {
            return $this->tiers->first();
        }

        return $this->tiers->first(fn (ProductPriceTier $tier): bool => $quantity >= $tier->min_quantity && ($tier->max_quantity === null || $quantity <= $tier->max_quantity))
            ?? $this->tiers->last(fn (ProductPriceTier $tier): bool => $quantity >= $tier->min_quantity)
            ?? $this->tiers->first();
    }

    public static function usesPriceTiers(string $type): bool
    {
        return str_starts_with($type, 'undangan_');
    }
}
