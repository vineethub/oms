<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'created_by' => User::factory(),
            'assigned_to' => null,
            'order_date' => fake()->dateTimeBetween('-6 months', 'now'),
            'status' => fake()->randomElement([
                'draft',
                'pending',
                'confirmed',
                'processing',
                'ready',
                'completed',
                'cancelled',
            ]),
            'priority' => fake()->randomElement([
                'low',
                'normal',
                'high',
                'urgent',
            ]),
            'discount' => fake()->randomFloat(2, 0, 500),
        ];
    }
}
