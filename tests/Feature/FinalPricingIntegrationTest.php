<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('imports historical costs and completed time once per considered project, and fills unknown usage only in the simulation', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $customer = $user->customers()->create(['name' => 'Cliente de teste']);
    $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Kit', 'status' => 'in_progress']);
    $material = $user->materials()->create(['name' => 'Fio', 'unit' => 'm', 'purchased_quantity' => 400, 'paid_amount' => 40]);
    $project = function (string $name, int $quantity, string $status, ?int $orderId, ?string $usage, int $seconds) use ($user, $material) {
        $project = $user->projects()->create(['name' => $name, 'quantity' => $quantity, 'status' => $status, 'order_id' => $orderId]);
        $this->postJson(route('projects.materials.attach', $project), [
            'material_id' => $material->id, 'planned_quantity' => '50.000', 'used_quantity' => $usage,
            'available' => true, 'notes' => 'Histórico da associação',
        ])->assertCreated();
        $user->workSessions()->create(['project_id' => $project->id, 'status' => 'completed', 'started_at' => now()->subHour(), 'duration_seconds' => $seconds]);

        return $project;
    };

    $first = $project('Passadeira', 1, 'in_progress', $order->id, null, 600);
    $second = $project('Sousplats', 4, 'completed', $order->id, '0.000', 1200);
    $project('Cancelado', 9, 'cancelled', $order->id, '100.000', 3600);
    $project('Pessoal', 1, 'planned', null, '25.000', 500);
    $user->workSessions()->create(['project_id' => $first->id, 'status' => 'running', 'started_at' => now()->subMinute(), 'duration_seconds' => 60]);
    $material->update(['paid_amount' => 80]);

    $import = fn (string $mode, int $id, string $basis) => $this->postJson(route('pricing.import'), [
        'mode' => $mode, 'source_id' => $id, 'basis' => $basis,
    ])->assertOk();

    $import('project', $first->id, 'planned')
        ->assertJsonPath('source.pieces_count', 1)->assertJsonPath('source.work_seconds', 600)
        ->assertJsonCount(1, 'source.items')->assertJsonPath('source.items.0.quantity', '50.000')
        ->assertJsonPath('source.items.0.unit_price', '0.100000');
    $import('project', $first->id, 'actual')
        ->assertJsonPath('source.items.0.quantity', null)->assertJsonPath('source.open_sessions', 1);
    $import('order', $order->id, 'planned')
        ->assertJsonCount(2, 'source.items')->assertJsonPath('source.items.1.quantity', '50.000')
        ->assertJsonPath('source.items.1.unit_price', '0.100000');

    $source = $import('order', $order->id, 'actual')
        ->assertJsonPath('source.pieces_count', 5)->assertJsonPath('source.work_seconds', 1800)
        ->assertJsonPath('source.cancelled_projects', 1)->assertJsonCount(2, 'source.items')->json('source');
    $items = collect($source['items'])->keyBy('project_id');
    expect($items[$first->id]['quantity'])->toBeNull()
        ->and($items[$second->id]['quantity'])->toBe('0.000')
        ->and($items[$first->id]['material_id'])->toBe($items[$second->id]['material_id']);

    $payload = [
        'name' => 'Custo real', 'mode' => 'order', 'order_id' => $order->id,
        'basis' => 'actual', 'quantity' => 5, 'work_seconds' => $source['work_seconds'],
        'hourly_rate' => '20', 'extra_costs' => '0', 'method' => 'markup', 'percentage' => '20',
    ];

    $id = $this->postJson(route('pricing.calculations.store'), $payload + ['items' => [$items[$first->id], $items[$second->id]]])
        ->assertCreated()->assertJsonPath('calculation.items.0.amount', null)
        ->assertJsonPath('calculation.items.1.amount', '0.00')->assertJsonPath('calculation.metadata.unknown_materials', 1)
        ->json('calculation.id');

    $filled = array_replace($items[$first->id], ['quantity' => '30.000']);
    $this->putJson(route('pricing.calculations.update', $id), $payload + ['items' => [$filled, $items[$second->id]]])
        ->assertOk()->assertJsonPath('calculation.items.0.amount', '3.00')
        ->assertJsonPath('calculation.materials_cost', '3.00')->assertJsonPath('calculation.labor_cost', '10.00')
        ->assertJsonPath('calculation.quantity', 5)->assertJsonPath('calculation.metadata.unknown_materials', 0);

    $this->postJson(route('pricing.calculations.store'), $payload + ['items' => [$filled, $filled]])
        ->assertUnprocessable()->assertJsonValidationErrors('items.1.material_id');
    $this->assertDatabaseHas('project_materials', [
        'project_id' => $first->id, 'material_id' => $material->id,
        'used_quantity' => null, 'cost_snapshot' => null, 'notes' => 'Histórico da associação',
        'planned_cost_snapshot' => '5.00',
    ]);
});
