<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('calculates package contents and price totals without requiring manual conversion', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson(route('materials.store'), [
        'name' => 'Barroco',
        'category' => 'Fio',
        'color' => 'Café',
        'unit' => 'm',
        'purchased_quantity' => '1.000',
        'paid_amount' => '0.00',
        'presentation_name' => 'novelo',
        'package_count' => 2,
        'quantity_per_package' => '400.000',
        'price_per_package' => '41.00',
    ])->assertCreated();

    $this->assertDatabaseHas('materials', [
        'id' => $response->json('material.id'),
        'purchased_quantity' => '800.000',
        'paid_amount' => '82.00',
        'presentation_name' => 'novelo',
        'package_count' => 2,
    ]);

    $project = $user->projects()->create(['name' => 'Passadeira', 'quantity' => 1, 'status' => 'planned']);
    $this->actingAs($user)->postJson(route('projects.materials.attach', $project), [
        'material_id' => $response->json('material.id'),
        'planned_quantity' => '200.000',
        'available' => true,
    ])->assertCreated();
    $this->assertDatabaseHas('project_materials', ['project_id' => $project->id, 'planned_cost_snapshot' => '20.50', 'used_quantity' => null, 'cost_snapshot' => null]);
});

it('distinguishes unknown material consumption from a reported zero and preserves old zero records', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Sousplat', 'quantity' => 4, 'status' => 'in_progress']);
    $material = $user->materials()->create(['name' => 'Algodão', 'unit' => 'g', 'purchased_quantity' => '200.000', 'paid_amount' => '24.00']);

    $this->actingAs($user)->postJson(route('projects.materials.attach', $project), ['material_id' => $material->id, 'planned_quantity' => '50.000', 'available' => true])->assertCreated();
    $unknown = $project->materialLinks()->firstOrFail();
    expect($unknown->used_quantity)->toBeNull()->and($unknown->cost_snapshot)->toBeNull();
    $customer = $user->customers()->create(['name' => 'Cliente']);
    $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Pedido com consumo pendente', 'status' => 'in_progress']);
    $project->update(['order_id' => $order->id]);
    $this->actingAs($user)->get(route('orders.index'))->assertOk()->assertInertia(fn ($page) => $page->where('orders.0.materials_cost', '0.00'));

    $this->actingAs($user)->postJson(route('projects.materials.attach', $project), ['material_id' => $material->id, 'planned_quantity' => '50.000', 'used_quantity' => '0.000', 'available' => true])->assertCreated();
    $this->assertDatabaseHas('project_materials', ['id' => $unknown->id, 'used_quantity' => '0.000', 'cost_snapshot' => '0.00']);
});

it('imports only the selected project and excludes open sessions from completed work time', function () {
    $user = User::factory()->create();
    $first = $user->projects()->create(['name' => 'Passadeira', 'quantity' => 1, 'status' => 'in_progress']);
    $second = $user->projects()->create(['name' => 'Sousplat', 'quantity' => 4, 'status' => 'in_progress']);
    $material = $user->materials()->create(['name' => 'Fio sálvia', 'unit' => 'g', 'purchased_quantity' => '100.000', 'paid_amount' => '10.00']);
    $first->materialLinks()->create(['material_id' => $material->id, 'planned_quantity' => '40.000', 'used_quantity' => null, 'available' => true, 'unit_cost_snapshot' => '0.100000', 'planned_cost_snapshot' => '4.00', 'cost_snapshot' => null]);
    $second->materialLinks()->create(['material_id' => $material->id, 'planned_quantity' => '80.000', 'used_quantity' => '30.000', 'available' => true, 'unit_cost_snapshot' => '0.100000', 'planned_cost_snapshot' => '8.00', 'cost_snapshot' => '3.00']);
    $user->workSessions()->create(['project_id' => $first->id, 'status' => 'completed', 'started_at' => now()->subMinutes(10), 'duration_seconds' => 600]);
    $user->workSessions()->create(['project_id' => $first->id, 'status' => 'running', 'started_at' => now()->subHours(2), 'running_since' => now()->subHours(2), 'duration_seconds' => 300]);

    $response = $this->actingAs($user)->postJson(route('pricing.import'), ['mode' => 'project', 'source_id' => $first->id, 'basis' => 'planned'])->assertOk();
    $response->assertJsonPath('source.pieces_count', 1)->assertJsonPath('source.work_seconds', 600)->assertJsonCount(1, 'source.items')->assertJsonPath('source.items.0.name', 'Fio sálvia')->assertJsonPath('source.items.0.quantity', '40.000')->assertJsonPath('source.open_sessions', 1)->assertJsonPath('source.unknown_materials', 0);

    $actual = $this->actingAs($user)->postJson(route('pricing.import'), ['mode' => 'project', 'source_id' => $first->id, 'basis' => 'actual'])->assertOk();
    $actual->assertJsonCount(1, 'source.items')->assertJsonPath('source.items.0.quantity', null)->assertJsonPath('source.unknown_materials', 1);

    $foreign = User::factory()->create()->projects()->create(['name' => 'Privado', 'quantity' => 1, 'status' => 'planned']);
    $this->actingAs($user)->postJson(route('pricing.import'), ['mode' => 'project', 'source_id' => $foreign->id, 'basis' => 'planned'])->assertNotFound();
});

it('imports order costs and time by active project without adding cancelled project data', function () {
    $user = User::factory()->create();
    $customer = $user->customers()->create(['name' => 'Cliente de teste']);
    $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Kit sala', 'status' => 'in_progress']);
    $material = $user->materials()->create(['name' => 'Linha', 'unit' => 'm', 'purchased_quantity' => '100.000', 'paid_amount' => '10.00']);
    $one = $user->projects()->create(['order_id' => $order->id, 'name' => 'Passadeira', 'quantity' => 1, 'status' => 'in_progress']);
    $two = $user->projects()->create(['order_id' => $order->id, 'name' => 'Sousplats', 'quantity' => 4, 'status' => 'paused']);
    $cancelled = $user->projects()->create(['order_id' => $order->id, 'name' => 'Projeto cancelado', 'quantity' => 99, 'status' => 'cancelled']);
    foreach ([[$one, '20.000', '2.00'], [$two, '30.000', '3.00'], [$cancelled, '70.000', '7.00']] as [$project, $quantity, $cost]) {
        $project->materialLinks()->create(['material_id' => $material->id, 'planned_quantity' => $quantity, 'used_quantity' => $quantity, 'available' => true, 'unit_cost_snapshot' => '0.100000', 'planned_cost_snapshot' => $cost, 'cost_snapshot' => $cost]);
    }
    $user->workSessions()->create(['project_id' => $one->id, 'status' => 'completed', 'started_at' => now()->subMinutes(10), 'duration_seconds' => 600]);
    $user->workSessions()->create(['project_id' => $two->id, 'status' => 'completed', 'started_at' => now()->subMinutes(8), 'duration_seconds' => 480]);
    $user->workSessions()->create(['project_id' => $cancelled->id, 'status' => 'completed', 'started_at' => now()->subMinutes(30), 'duration_seconds' => 1800]);

    $this->actingAs($user)->postJson(route('pricing.import'), ['mode' => 'order', 'source_id' => $order->id, 'basis' => 'actual'])->assertOk()
        ->assertJsonPath('source.pieces_count', 5)
        ->assertJsonPath('source.work_seconds', 1080)
        ->assertJsonPath('source.cancelled_projects', 1)
        ->assertJsonCount(2, 'source.items')
        ->assertJsonPath('source.items.0.project_id', $one->id)
        ->assertJsonPath('source.items.1.project_id', $two->id);
});

it('updates project quantity through an order without discarding completed checklist progress', function () {
    $user = User::factory()->create();
    $customer = $user->customers()->create(['name' => 'Cliente']);
    $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Peças', 'status' => 'in_progress']);
    $project = $user->projects()->create(['order_id' => $order->id, 'name' => 'Sousplat', 'quantity' => 6, 'status' => 'in_progress']);
    $step = $project->steps()->create(['name' => 'Base', 'position' => 0, 'completed' => 4]);

    $this->actingAs($user)->patchJson(route('orders.projects.quantity', [$order, $project]), ['quantity' => 3])->assertUnprocessable()->assertJsonValidationErrors('quantity');
    expect($project->fresh()->quantity)->toBe(6)->and($step->fresh()->completed)->toBe(4);
    $this->actingAs($user)->patchJson(route('orders.projects.quantity', [$order, $project]), ['quantity' => 4])->assertOk()->assertJsonPath('project.quantity', 4);
    expect($project->fresh()->quantity)->toBe(4)->and($step->fresh()->completed)->toBe(4);
});

it('creates and associates projects from the order detail while keeping ownership boundaries', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $customer = $user->customers()->create(['name' => 'Cliente']);
    $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Kit', 'status' => 'planned']);
    $personal = $user->projects()->create(['name' => 'Projeto pessoal', 'quantity' => 3, 'status' => 'planned']);
    $foreign = $other->projects()->create(['name' => 'Projeto privado', 'quantity' => 1, 'status' => 'planned']);

    $this->actingAs($user)->post(route('orders.projects.attach', $order), ['project_id' => $personal->id])->assertRedirect(route('orders.show', $order));
    expect($personal->fresh()->order_id)->toBe($order->id);
    $this->actingAs($user)->post(route('orders.projects.attach', $order), ['project_id' => $foreign->id])->assertSessionHasErrors('project_id');
    $this->actingAs($user)->post(route('orders.projects.attach', $order), ['name' => 'Passadeira', 'quantity' => 1, 'status' => 'planned'])->assertRedirect(route('orders.show', $order));
    $this->assertDatabaseHas('projects', ['user_id' => $user->id, 'order_id' => $order->id, 'name' => 'Passadeira']);
    $this->actingAs($user)->get(route('orders.show', $order))->assertOk()->assertInertia(fn ($page) => $page->component('Workspace/OrderDetail')->where('order.title', 'Kit')->has('projects', 2));
    $this->actingAs($user)->get(route('projects.show', $personal))->assertOk()->assertInertia(fn ($page) => $page->component('Workspace/ProjectDetail')->where('project.name', 'Projeto pessoal'));
});

it('saves detailed cost snapshots for three pricing modes and rejects foreign source items', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Passadeira', 'quantity' => 2, 'status' => 'in_progress']);
    $foreignMaterial = $other->materials()->create(['name' => 'Material privado', 'unit' => 'g', 'purchased_quantity' => '100.000', 'paid_amount' => '10.00']);
    $item = ['name' => 'Linha de algodão', 'material_id' => null, 'project_id' => null, 'unit' => 'cost', 'quantity' => '1.000', 'unit_price' => '100.000000', 'origin' => 'manual', 'is_estimate' => true];
    $payload = ['name' => 'Simulação independente', 'mode' => 'independent', 'quantity' => 1, 'items' => [$item], 'work_seconds' => 3600, 'hourly_rate' => '15.00', 'extra_costs' => '5.00', 'method' => 'markup', 'percentage' => '20.00', 'final_price' => null];
    $response = $this->actingAs($user)->postJson(route('pricing.calculations.store'), $payload)->assertCreated()
        ->assertJsonPath('calculation.materials_cost', '100.00')
        ->assertJsonPath('calculation.labor_cost', '15.00')
        ->assertJsonPath('calculation.total_cost', '120.00')
        ->assertJsonPath('calculation.suggested_price', '144.00')
        ->assertJsonPath('calculation.items.0.amount', '100.00');
    $calculation = $user->pricingCalculations()->firstOrFail();
    $this->assertDatabaseHas('pricing_calculations', ['id' => $calculation->id, 'mode' => 'independent', 'quantity' => 1]);

    $payload['items'][0]['material_id'] = $foreignMaterial->id;
    $this->actingAs($user)->postJson(route('pricing.calculations.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('items.0.material_id');
    $payload['items'][0]['material_id'] = null;
    $payload['items'][0]['unit_price'] = '10000000000.000000';
    $this->actingAs($user)->postJson(route('pricing.calculations.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('items.0.unit_price');
    $payload['items'][0]['unit_price'] = '100.000000';

    $projectPayload = [...$payload, 'mode' => 'project', 'project_id' => $project->id, 'order_id' => null, 'quantity' => 2, 'basis' => 'planned'];
    $projectPayload['items'] = [['name' => 'Linha congelada', 'material_id' => null, 'project_id' => $project->id, 'unit' => 'm', 'quantity' => '10.000', 'unit_price' => '2.000000', 'origin' => 'project-planned', 'is_estimate' => true]];
    $this->actingAs($user)->postJson(route('pricing.calculations.store'), $projectPayload)->assertCreated()->assertJsonPath('calculation.mode', 'project')->assertJsonPath('calculation.quantity', 2)->assertJsonPath('calculation.materials_cost', '20.00');

    $customer = $user->customers()->create(['name' => 'Cliente']);
    $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Encomenda', 'status' => 'planned']);
    $project->update(['order_id' => $order->id]);
    $orderPayload = [...$projectPayload, 'mode' => 'order', 'project_id' => null, 'order_id' => $order->id, 'basis' => 'planned'];
    $this->actingAs($user)->postJson(route('pricing.calculations.store'), $orderPayload)->assertCreated()->assertJsonPath('calculation.mode', 'order')->assertJsonPath('calculation.order_id', $order->id);

    $this->actingAs($user)->get(route('pricing'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Workspace/Pricing')
        ->has('materials', 0)
        ->has('projects', 1)
        ->has('orders', 1)
        ->where('projects.0.id', $project->id)
        ->where('orders.0.id', $order->id));
});
