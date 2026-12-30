<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_token' => (string) Str::uuid(), 'number' => 'LNY-'.fake()->unique()->numerify('########'), 'invoice_number' => 'INV_TEST_'.fake()->unique()->numerify('########'), 'customer_name' => 'Nadia & Farhan', 'type' => 'lainnya', 'product_name' => 'Hampers', 'event_date' => '2026-12-19', 'quantity' => 1, 'unit_price' => 1000000, 'unit_cost' => 500000, 'base_total' => 1000000, 'normal_total' => 1000000, 'grand_total' => 1000000, 'dp_target' => 500000, 'current_stage' => 'Order Masuk', 'stage_updated_at' => now(),
        ];
    }
}
