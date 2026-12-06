<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $products = [
            'Wireless Mouse',
            'Mechanical Keyboard',
            'USB-C Hub',
            'Laptop Stand',
            'Webcam',
            'Bluetooth Headphones',
            'Monitor',
            'External SSD',
            'Power Bank',
            'Laptop Backpack',
            'Ethernet Cable',
            'Wireless Charger',
            'Desk Lamp',
            'HDMI Cable',
            'Smartphone Stand',
            'Portable Speaker',
            'Keyboard Wrist Rest',
            'Cooling Pad',
            'Microphone',
            'USB Flash Drive',
        ];

        $name = fake()->randomElement($products);

        return [
            'name' => $name . ' ' . fake()->unique()->numberBetween(100, 999),
            'sku' => fake()->unique()->bothify('SKU-####-????'),
            'description' => fake()->sentence(12),
            'price' => fake()->randomFloat(2, 199, 75000),
            'stock_quantity' => fake()->numberBetween(0, 100),
            'status' => fake()->randomElement([
                'active',
                'inactive',
            ]),
        ];
    }
}
