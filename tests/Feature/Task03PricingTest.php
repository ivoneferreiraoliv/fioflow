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

it('requires a name only for persistence and stores piece counts without multiplying costs', function () {
    $user = User::factory()->create();
    $payload = [
        'mode' => 'independent', 'quantity' => 4, 'items' => [],
        'work_seconds' => 0, 'hourly_rate' => '0', 'extra_costs' => '100',
        'method' => 'markup', 'percentage' => '20',
    ];
    $this->actingAs($user)->postJson(route('pricing.calculations.store'), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('name');
    expect($user->pricingCalculations()->count())->toBe(0);
    $stored = $this->postJson(route('pricing.calculations.store'), $payload + ['name' => 'Quatro peças'])
        ->assertCreated()->assertJsonPath('calculation.total_cost', '100.00')
        ->assertJsonPath('calculation.suggested_price', '120.00')
        ->assertJsonPath('calculation.quantity', 4)->assertJsonPath('calculation.percentage', '20.00')->json('calculation');
    $this->putJson(route('pricing.calculations.update', $stored['id']), array_replace($payload, [
        'name' => 'Ajustada', 'final_price' => '110', 'percentage' => $stored['percentage'],
    ]))
        ->assertOk()->assertJsonPath('calculation.estimated_profit', '10.00')
        ->assertJsonPath('calculation.effective_margin', '9.09');
});

it('derives project quantities on creation and preserves the count when editing saved pricing', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Projeto fictício', 'quantity' => 3, 'status' => 'planned']);
    $payload = [
        'name' => 'Projeto', 'mode' => 'project', 'project_id' => $project->id, 'basis' => 'actual',
        'quantity' => 12, 'items' => [], 'work_seconds' => 0, 'hourly_rate' => '0',
        'extra_costs' => '100', 'method' => 'margin', 'percentage' => '20',
    ];
    $id = $this->actingAs($user)->postJson(route('pricing.calculations.store'), $payload)
        ->assertCreated()->assertJsonPath('calculation.quantity', 3)
        ->assertJsonPath('calculation.suggested_price', '125.00')->json('calculation.id');
    $project->update(['quantity' => 5]);
    $this->putJson(route('pricing.calculations.update', $id), $payload)
        ->assertOk()->assertJsonPath('calculation.quantity', 3)->assertJsonPath('calculation.metadata.basis', 'actual');
});

it('opens pricing links with malformed source IDs without querying invalid bigint values', function () {
    $this->actingAs(User::factory()->create())->get(route('pricing', [
        'mode' => 'order', 'order_id' => 'orders',
    ]))->assertInertia(fn ($page) => $page->component('Workspace/Pricing')->where('initialOrderId', null));
});
