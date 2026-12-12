<?php

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

it('preserves an order when its customer is archived and isolates order mutations', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $customer = $owner->customers()->create(['name' => 'Cliente arquivável']);
    $order = $owner->orders()->create(['customer_id' => $customer->id, 'title' => 'Histórico preservado', 'status' => 'planned']);

    $this->actingAs($owner)->put(route('orders.update', $order), ['customer_id' => $customer->id, 'title' => 'Encomenda editada', 'status' => 'in_progress'])->assertRedirect();
    $this->actingAs($owner)->delete(route('customers.destroy', $customer))->assertRedirect();
    $this->assertNotNull($customer->fresh()->archived_at);
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'customer_id' => $customer->id, 'title' => 'Encomenda editada']);
    $this->actingAs($owner)->delete(route('orders.destroy', $order))->assertRedirect();
    $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
    $this->actingAs($other)->put(route('orders.update', $order), ['customer_id' => $customer->id, 'title' => 'Intrusão', 'status' => 'planned'])->assertNotFound();
    $this->actingAs($other)->delete(route('orders.destroy', $order))->assertNotFound();
    $this->actingAs($other)->get(route('orders.index'))->assertDontSee('Encomenda editada');
});

it('allows independent projects and rejects an order owned by another account', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $foreignOrder = $other->orders()->create(['customer_id' => $other->customers()->create(['name' => 'Fictícia'])->id, 'title' => 'Alheia']);
    $this->actingAs($owner)->post(route('projects.store'), ['name' => 'Peça de hobby', 'quantity' => 4, 'status' => 'planned'])->assertRedirect(route('projects.index'));
    $this->assertDatabaseHas('projects', ['user_id' => $owner->id, 'name' => 'Peça de hobby', 'order_id' => null]);
    $this->actingAs($owner)->post(route('projects.store'), ['name' => 'Inválida', 'quantity' => 1, 'order_id' => $foreignOrder->id, 'status' => 'planned'])->assertSessionHasErrors('order_id');
});

it('associates a project with a same-owner order and keeps relation validation on update', function () {
    $user = User::factory()->create();
    $customer = $user->customers()->create(['name' => 'Cliente']);
    $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Kit']);
    $project = $user->projects()->create(['name' => 'Projeto pessoal', 'quantity' => 1, 'status' => 'planned']);

    $this->actingAs($user)->put(route('projects.update', $project), ['order_id' => $order->id, 'name' => 'Projeto vinculado', 'quantity' => 1, 'status' => 'planned'])->assertRedirect();
    expect($project->fresh()->order_id)->toBe($order->id);
    $this->actingAs($user)->put(route('projects.update', $project), ['order_id' => null, 'name' => 'Projeto independente', 'quantity' => 1, 'status' => 'planned'])->assertRedirect();
    expect($project->fresh()->order_id)->toBeNull();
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

it('renames steps and requires explicit confirmation before discarding recorded progress', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Peça', 'quantity' => 2, 'status' => 'in_progress']);
    $step = $project->steps()->create(['name' => 'Base', 'completed' => 1]);

    $this->actingAs($user)->put(route('projects.steps.update', [$project, $step]), ['name' => 'Base em ponto baixo'])->assertRedirect();
    expect($step->fresh()->name)->toBe('Base em ponto baixo');
    $this->actingAs($user)->delete(route('projects.steps.destroy', [$project, $step]))->assertSessionHasErrors('step');
    $this->actingAs($user)->delete(route('projects.steps.destroy', [$project, $step]), ['confirm_progress_loss' => true])->assertRedirect();
    $this->assertDatabaseMissing('project_steps', ['id' => $step->id]);
});

it('stores material cost snapshots and calculates suggested prices in cents', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Bolsa', 'quantity' => 1, 'status' => 'planned']);
    $material = $user->materials()->create(['name' => 'Barbante', 'unit' => 'g', 'purchased_quantity' => '200.000', 'paid_amount' => '24.00']);
    $this->actingAs($user)->post(route('projects.materials.attach', $project), ['material_id' => $material->id, 'planned_quantity' => 50, 'used_quantity' => 50, 'available' => true])->assertCreated();
    $invalidProject = $user->projects()->create(['name' => 'Consumo inválido', 'quantity' => 1, 'status' => 'planned']);
    $this->actingAs($user)->postJson(route('projects.materials.attach', $invalidProject), ['material_id' => $material->id, 'planned_quantity' => 250, 'used_quantity' => -1, 'available' => true])->assertUnprocessable();
    $this->assertDatabaseMissing('project_materials', ['project_id' => $invalidProject->id, 'material_id' => $material->id]);
    $highValueMaterial = $user->materials()->create(['name' => 'Renda especial', 'unit' => 'm', 'purchased_quantity' => '0.001', 'paid_amount' => '99999999.00']);
    $precisionProject = $user->projects()->create(['name' => 'Precisão decimal', 'quantity' => 1, 'status' => 'planned']);
    $this->actingAs($user)->post(route('projects.materials.attach', $precisionProject), ['material_id' => $highValueMaterial->id, 'planned_quantity' => '0.001', 'used_quantity' => '0.001', 'available' => true])->assertCreated();
    $this->assertDatabaseHas('project_materials', ['project_id' => $precisionProject->id, 'material_id' => $highValueMaterial->id, 'unit_cost_snapshot' => '99999999000.000000', 'cost_snapshot' => '99999999.00']);
    $this->assertDatabaseHas('project_materials', ['project_id' => $project->id, 'material_id' => $material->id, 'unit_cost_snapshot' => '0.120000', 'cost_snapshot' => '6.00']);
    $material->update(['paid_amount' => '40.00']);
    $this->assertDatabaseHas('project_materials', ['project_id' => $project->id, 'material_id' => $material->id, 'cost_snapshot' => '6.00']);
    $link = $project->materialLinks()->firstOrFail();
    $this->actingAs($user)->post(route('projects.materials.attach', $project), ['material_id' => $material->id, 'planned_quantity' => 120, 'used_quantity' => 75, 'available' => true])->assertCreated();
    $this->assertDatabaseHas('project_materials', ['id' => $link->id, 'unit_cost_snapshot' => '0.120000', 'cost_snapshot' => '9.00']);
    $this->actingAs($user)->put(route('materials.update', $material), ['name' => $material->name, 'unit' => 'm', 'purchased_quantity' => '200.000', 'paid_amount' => '40.00'])->assertSessionHasErrors('unit');
    $this->actingAs($user)->delete(route('projects.materials.detach', [$project, $link]))->assertStatus(409);
    $this->actingAs($user)->delete(route('materials.destroy', $material))->assertStatus(409);
    $payload = ['name' => 'Bolsa artesanal', 'mode' => 'independent', 'quantity' => 1, 'items' => [['name' => 'Materiais informados', 'quantity' => '1.000', 'unit_price' => '100.000000', 'unit' => 'cost', 'origin' => 'manual', 'is_estimate' => true]], 'work_seconds' => 0, 'hourly_rate' => '0.00', 'extra_costs' => '0.00', 'method' => 'markup', 'percentage' => '20.00'];
    $this->actingAs($user)->post(route('pricing.calculations.store'), $payload)->assertCreated()->assertJsonPath('calculation.suggested_price', '120.00');
    $payload['method'] = 'margin';
    $this->actingAs($user)->post(route('pricing.calculations.store'), $payload)->assertCreated()->assertJsonPath('calculation.suggested_price', '125.00')->assertJsonPath('calculation.estimated_profit', '25.00')->assertJsonPath('calculation.effective_margin', '20.00');
    $payload['final_price'] = '50.00';
    $this->actingAs($user)->post(route('pricing.calculations.store'), $payload)->assertCreated()->assertJsonPath('calculation.estimated_profit', '-50.00')->assertJsonPath('calculation.effective_margin', '-100.00');
    $payload['method'] = 'markup';
    $payload['percentage'] = '150.00';
    $payload['final_price'] = null;
    $this->actingAs($user)->post(route('pricing.calculations.store'), $payload)->assertCreated()->assertJsonPath('calculation.suggested_price', '250.00');
    $payload['method'] = 'margin';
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

it('persists independent counter groups, manual corrections, reset, and undo history', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Projeto', 'quantity' => 1, 'status' => 'planned']);
    $first = $user->countingProjects()->create(['name' => 'Teste de ponto']);
    $second = $user->countingProjects()->create(['name' => 'Passadeira', 'project_id' => $project->id]);
    $counter = $first->counters()->create(['name' => 'Carreiras']);
    $second->counters()->create(['name' => 'Pontos']);

    $this->actingAs($user)->get(route('studio.counters.index'))->assertOk()->assertJsonCount(2, 'groups');
    $this->actingAs($user)->put(route('studio.counters.update', $counter), ['value' => 12])->assertOk();
    $this->actingAs($user)->post(route('studio.counters.undo', $counter))->assertOk();
    $this->assertDatabaseHas('counters', ['id' => $counter->id, 'value' => 0]);
    $this->actingAs($user)->post(route('studio.counters.adjust', $counter), ['delta' => 1])->assertOk();
    $this->actingAs($user)->post(route('studio.counters.reset', $counter))->assertOk();
    $this->actingAs($user)->post(route('studio.counters.undo', $counter))->assertOk();
    $this->assertDatabaseHas('counters', ['id' => $counter->id, 'value' => 1]);
});

it('keeps one timer session open and preserves accumulated time over pause and resume', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    Carbon::setTestNow('2026-12-10 10:00:00');
    $this->post(route('studio.sessions.start'), [])->assertCreated();
    $session = $user->workSessions()->firstOrFail();
    $this->get(route('studio.sessions.index'))->assertOk()->assertJsonPath('active.id', $session->id);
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

it('registers a previous session and permits correction after it is closed', function () {
    Carbon::setTestNow('2026-12-10 12:00:00');
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Hobby', 'quantity' => 1, 'status' => 'planned']);
    $this->actingAs($user)->post(route('studio.sessions.manual'), ['project_id' => $project->id, 'started_at' => '2026-12-09 09:00:00', 'duration_seconds' => 5400])->assertCreated()->assertJsonPath('session.status', 'completed');
    $session = $user->workSessions()->firstOrFail();
    $this->put(route('studio.sessions.correct', $session), ['duration_seconds' => 600])->assertOk();
    $this->assertDatabaseHas('work_sessions', ['id' => $session->id, 'project_id' => $project->id, 'duration_seconds' => 600, 'status' => 'completed']);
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

it('validates private image uploads and permits deletion only to the project owner', function () {
    Storage::fake('local');
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $project = $owner->projects()->create(['name' => 'Peça', 'quantity' => 1, 'status' => 'planned']);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lHwAAAAASUVORK5CYII=');
    $response = $this->actingAs($owner)->post(route('projects.images.store', $project), ['image' => UploadedFile::fake()->createWithContent('referencia.png', $png)])->assertCreated();
    $image = $project->images()->firstOrFail();
    Storage::disk('local')->assertExists($image->path);
    $this->actingAs($other)->delete(route('projects.images.destroy', [$project, $image]))->assertNotFound();
    $this->actingAs($owner)->delete(route('projects.images.destroy', [$project, $image]))->assertOk();
    Storage::disk('local')->assertMissing($image->path);
});

it('generates fictitious orders linked to a customer from the same demo account', function () {
    $order = Order::factory()->create();

    expect($order->user_id)->toBe($order->customer->user_id)
        ->and($order->customer->email)->toEndWith('.test');
});

it('rejects mutations of another account’s counters, groups, sessions, pricing, and materials', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $group = $owner->countingProjects()->create(['name' => 'Grupo']);
    $counter = $group->counters()->create(['name' => 'Carreiras']);
    $project = $owner->projects()->create(['name' => 'Projeto', 'quantity' => 1, 'status' => 'planned']);
    $material = $owner->materials()->create(['name' => 'Fio', 'unit' => 'g', 'purchased_quantity' => '100.000', 'paid_amount' => '12.00']);
    $session = $owner->workSessions()->create(['project_id' => $project->id, 'status' => 'running', 'started_at' => now(), 'running_since' => now(), 'duration_seconds' => 0]);
    $calculation = $owner->pricingCalculations()->create(['project_id' => $project->id, 'name' => 'Preço', 'materials_cost' => '0.00', 'work_seconds' => 0, 'hourly_rate' => '0.00', 'extra_costs' => '0.00', 'method' => 'markup', 'percentage' => '20.000', 'total_cost' => '0.00', 'suggested_price' => '0.00', 'final_price' => '0.00']);
    $this->actingAs($other)->post(route('studio.counters.adjust', $counter), ['delta' => 1])->assertNotFound();
    $this->actingAs($other)->put(route('studio.counters.groups.update', $group), ['name' => 'Intrusão', 'project_id' => null])->assertNotFound();
    $this->actingAs($other)->post(route('studio.sessions.transition', $session), ['action' => 'pause'])->assertNotFound();
    $this->actingAs($other)->put(route('pricing.calculations.update', $calculation), ['name' => 'Intrusão'])->assertNotFound();
    $this->actingAs($other)->delete(route('materials.destroy', $material))->assertNotFound();
    $this->assertDatabaseHas('counters', ['id' => $counter->id, 'value' => 0]);
});
