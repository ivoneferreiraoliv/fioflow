<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->optional()->paragraph(),
            'started_at' => fake()->date(),
            'due_at' => fake()->optional()->dateTimeBetween('+1 day', '+2 months')?->format('Y-m-d'),
            'agreed_price' => fake()->randomFloat(2, 0, 3000),
            'status' => fake()->randomElement(['planned', 'in_progress', 'completed', 'delivered', 'cancelled']),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Order $order): void {
            $order->user_id = $order->customer()->value('user_id');
        });
    }
}
