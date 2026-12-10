<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WorkSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkSession> */
class WorkSessionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'project_id' => null,
            'status' => 'completed',
            'started_at' => now()->subHours(2),
            'duration_seconds' => 3600,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
