<?php

namespace Database\Factories;

use App\Models\PricingCalculation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PricingCalculation> */
class PricingCalculationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'project_id' => null,
            'order_id' => null,
            'name' => 'Simulação de demonstração',
            'materials_cost' => '20.00',
            'work_seconds' => 3600,
            'hourly_rate' => '18.00',
            'extra_costs' => '2.00',
            'method' => 'markup',
            'percentage' => '20.000',
            'total_cost' => '40.00',
            'suggested_price' => '48.00',
            'final_price' => '48.00',
        ];
    }
}
