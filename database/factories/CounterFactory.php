<?php

namespace Database\Factories;

use App\Models\Counter;
use App\Models\CountingProject;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Counter> */
class CounterFactory extends Factory
{
    public function definition(): array
    {
        return [
            'counting_project_id' => CountingProject::factory(),
            'name' => fake()->randomElement(['Carreiras', 'Pontos', 'Peças']),
            'value' => fake()->numberBetween(0, 100),
        ];
    }
}
