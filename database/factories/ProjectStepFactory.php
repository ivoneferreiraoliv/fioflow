<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectStep;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProjectStep> */
class ProjectStepFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => fake()->randomElement(['Base', 'Corpo', 'Acabamento', 'Bico']),
            'position' => fake()->numberBetween(0, 5),
            'completed' => 0,
        ];
    }
}
