<?php

namespace Database\Factories;

use App\Models\Material;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Material> */
class MaterialFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->randomElement(['Fio de algodão', 'Lã merino', 'Barbante cru']),
            'category' => fake()->randomElement(['Fio', 'Linha', 'Barbante']),
            'color' => fake()->safeColorName(),
            'unit' => fake()->randomElement(['g', 'm', 'unit']),
            'purchased_quantity' => fake()->randomFloat(3, 10, 1000),
            'paid_amount' => fake()->randomFloat(2, 1, 500),
        ];
    }
}
