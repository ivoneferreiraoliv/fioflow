<?php

namespace Database\Factories;

use App\Models\CountingProject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CountingProject> */
class CountingProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'project_id' => null,
            'name' => fake()->randomElement(['Passadeira', 'Sousplats', 'Amostra de ponto']),
        ];
    }
}
