<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'order_id' => null,
            'name' => fake()->words(2, true),
            'category' => fake()->optional()->word(),
            'description' => fake()->optional()->sentence(),
            'quantity' => fake()->numberBetween(1, 8),
            'colors' => [fake()->safeColorName()],
            'started_at' => fake()->optional()->date(),
            'due_at' => fake()->optional()->dateTimeBetween('+1 day', '+3 months')?->format('Y-m-d'),
            'status' => fake()->randomElement(['planned', 'in_progress', 'paused', 'completed', 'cancelled']),
        ];
    }
}
