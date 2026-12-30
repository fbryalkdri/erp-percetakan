<?php

namespace Database\Factories;

use App\Models\RentalItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RentalItem>
 */
class RentalItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true), 'category' => 'hantaran', 'total_quantity' => 10, 'unit_price' => 50000, 'active' => true,
        ];
    }
}
