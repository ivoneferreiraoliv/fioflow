<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('saves labor-only pricing with an explicitly adjusted zero price', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('pricing.calculations.store'), [
        'name' => 'Peça fictícia', 'mode' => 'independent', 'quantity' => 1,
        'items' => [], 'work_seconds' => 3600, 'hourly_rate' => '100.00',
        'extra_costs' => '0.00', 'method' => 'margin', 'percentage' => '20',
        'final_price' => 0,
    ])->assertCreated()
        ->assertJsonPath('calculation.suggested_price', '125.00')
        ->assertJsonPath('calculation.final_price', '0.00')
        ->assertJsonPath('calculation.estimated_profit', '-100.00');
    $this->getJson(route('pricing.calculations.index'))->assertJsonCount(1, 'calculations');
});
