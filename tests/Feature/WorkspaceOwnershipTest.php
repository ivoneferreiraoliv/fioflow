<?php

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('restricts customer records to the authenticated owner', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $customer = $other->customers()->create(['name' => 'Pessoa de teste']);
    $this->actingAs($owner)->get(route('customers.index'))->assertOk()->assertDontSee('Pessoa de teste');
    $this->actingAs($owner)->put(route('customers.update', $customer), ['name' => 'Alterado'])->assertNotFound();
    $this->actingAs($owner)->delete(route('customers.destroy', $customer))->assertNotFound();
});

it('allows independent projects and rejects an order owned by another account', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $foreignOrder = $other->orders()->create(['customer_id' => $other->customers()->create(['name' => 'Fictícia'])->id, 'title' => 'Alheia']);
    $this->actingAs($owner)->post(route('projects.store'), ['name' => 'Peça de hobby', 'quantity' => 4, 'status' => 'planned'])->assertRedirect(route('projects.index'));
    $this->assertDatabaseHas('projects', ['user_id' => $owner->id, 'name' => 'Peça de hobby', 'order_id' => null]);
    $this->actingAs($owner)->post(route('projects.store'), ['name' => 'Inválida', 'quantity' => 1, 'order_id' => $foreignOrder->id, 'status' => 'planned'])->assertSessionHasErrors('order_id');
});

it('calculates and exposes a checklist progress without dividing when there are no steps', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Teste', 'quantity' => 4, 'status' => 'planned']);
    $this->actingAs($user)->get(route('projects.index'))->assertOk()->assertSee('Teste');
    expect($project->steps)->toHaveCount(0);
});

it('calculates weighted checklist progress and prevents negative or excess work', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Sousplats', 'quantity' => 6, 'status' => 'in_progress']);
    $base = $project->steps()->create(['name' => 'Base', 'completed' => 6]);
    $edge = $project->steps()->create(['name' => 'Bico', 'completed' => 3]);
    $project->steps()->create(['name' => 'Acabamento', 'completed' => 0]);
    $this->actingAs($user)->get(route('projects.index'))->assertInertia(fn ($page) => $page->where('projects.0.progress', 50));
    $this->actingAs($user)->post(route('projects.steps.adjust', [$project, $base]), ['delta' => 1])->assertStatus(422);
    $this->actingAs($user)->post(route('projects.steps.adjust', [$project, $edge]), ['delta' => -1])->assertRedirect();
    expect($edge->fresh()->completed)->toBe(2);
    $this->actingAs($user)->put(route('projects.update', $project), ['name' => 'Sousplats', 'quantity' => 1, 'status' => 'in_progress'])->assertSessionHasErrors('quantity');
});

it('stores material cost snapshots and calculates suggested prices in cents', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Bolsa', 'quantity' => 1, 'status' => 'planned']);
    $material = $user->materials()->create(['name' => 'Barbante', 'unit' => 'g', 'purchased_quantity' => '200.000', 'paid_amount' => '24.00']);
    $this->actingAs($user)->post(route('projects.materials.attach', $project), ['material_id' => $material->id, 'planned_quantity' => 50, 'used_quantity' => 50, 'available' => true])->assertCreated();
    $this->assertDatabaseHas('project_materials', ['project_id' => $project->id, 'material_id' => $material->id, 'cost_snapshot' => '6.00']);
    $material->update(['paid_amount' => '40.00']);
    $this->assertDatabaseHas('project_materials', ['project_id' => $project->id, 'material_id' => $material->id, 'cost_snapshot' => '6.00']);
    $payload = ['name' => 'Bolsa artesanal', 'materials_cost' => '100.00', 'work_seconds' => 0, 'hourly_rate' => '0.00', 'extra_costs' => '0.00', 'method' => 'markup', 'percentage' => '20.00'];
    $this->actingAs($user)->post(route('pricing.calculations.store'), $payload)->assertCreated()->assertJsonPath('calculation.suggested_price', '120.00');
    $payload['method'] = 'margin';
    $this->actingAs($user)->post(route('pricing.calculations.store'), $payload)->assertCreated()->assertJsonPath('calculation.suggested_price', '125.00');
    $payload['percentage'] = '100';
    $this->actingAs($user)->post(route('pricing.calculations.store'), $payload)->assertSessionHasErrors('percentage');
});

it('serializes counter changes and supports undo', function () {
    $user = User::factory()->create();
    $group = $user->countingProjects()->create(['name' => 'Teste de ponto']);
    $counter = $group->counters()->create(['name' => 'Carreiras']);
    $this->actingAs($user)->post(route('studio.counters.adjust', $counter), ['delta' => 1])->assertOk();
    $this->actingAs($user)->post(route('studio.counters.adjust', $counter), ['delta' => 1])->assertOk();
    $this->assertDatabaseHas('counters', ['id' => $counter->id, 'value' => 2]);
    $this->actingAs($user)->post(route('studio.counters.undo', $counter))->assertOk();
    $this->assertDatabaseHas('counters', ['id' => $counter->id, 'value' => 1]);
    $this->actingAs($user)->post(route('studio.counters.adjust', $counter), ['delta' => -1])->assertOk();
    $this->actingAs($user)->post(route('studio.counters.adjust', $counter), ['delta' => -1])->assertStatus(422);
});

it('keeps one timer session open and preserves accumulated time over pause and resume', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Carbon::setTestNow('2026-12-10 10:00:00');
    $this->post(route('studio.sessions.start'), [])->assertCreated();
    $session = $user->workSessions()->firstOrFail();
    $this->post(route('studio.sessions.start'), [])->assertStatus(409);
    Carbon::setTestNow('2026-12-10 10:00:12');
    $this->post(route('studio.sessions.transition', $session), ['action' => 'pause'])->assertOk();
    expect($session->fresh()->duration_seconds)->toBe(12);
    Carbon::setTestNow('2026-12-10 10:05:00');
    $this->post(route('studio.sessions.transition', $session), ['action' => 'resume'])->assertOk();
    Carbon::setTestNow('2026-12-10 10:05:08');
    $this->post(route('studio.sessions.transition', $session), ['action' => 'finish'])->assertOk();
    expect($session->fresh()->duration_seconds)->toBe(20)->and($session->fresh()->status)->toBe('completed');
    Carbon::setTestNow();
});

it('serves private project reference images only to their owner', function () {
    Storage::fake('local');
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $project = $owner->projects()->create(['name' => 'Referência', 'quantity' => 1, 'status' => 'planned']);
    $path = 'project-references/'.$owner->id.'/'.$project->id.'/private.png';
    Storage::disk('local')->put($path, 'fictitious image');
    $image = $project->images()->create(['path' => $path, 'original_name' => 'private.png', 'mime_type' => 'image/png', 'byte_size' => 15]);
    $this->actingAs($owner)->get(route('projects.images.show', [$project, $image]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($other)->get(route('projects.images.show', [$project, $image]))->assertNotFound();
    $this->actingAs($owner)->get(route('projects.index'))->assertDontSee($path);
});

it('generates fictitious orders linked to a customer from the same demo account', function () {
    $order = Order::factory()->create();

    expect($order->user_id)->toBe($order->customer->user_id)
        ->and($order->customer->email)->toEndWith('.test');
});
