<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('translates duplicate registration and gives the same message for invalid credentials', function () {
    $user = User::factory()->create();
    $this->postJson(route('register'), [
        'name' => 'Pessoa fictícia', 'email' => $user->email,
        'password' => 'senha-de-teste', 'password_confirmation' => 'senha-de-teste',
    ])->assertUnprocessable()->assertJsonPath('errors.email.0', 'Este e-mail já está cadastrado. Utilize outro e-mail ou acesse sua conta.');

    foreach ([$user->email, 'ausente@example.test'] as $email) {
        $this->postJson(route('login'), ['email' => $email, 'password' => 'incorreta'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'E-mail ou senha incorretos. Confira os dados e tente novamente.');
    }
});

it('stores a reference without purchase quantities and keeps project costs independent', function () {
    $user = User::factory()->create();
    $reference = [
        'reference' => true, 'name' => 'Barroco', 'category' => 'Barbante', 'color' => 'Café',
        'unit' => 'm', 'presentation_name' => 'Novelo', 'quantity_per_package' => '400', 'price_per_package' => '41',
    ];
    $id = $this->actingAs($user)->postJson(route('materials.store'), $reference)->assertCreated()->json('material.id');
    $first = $user->projects()->create(['name' => 'A', 'status' => 'planned', 'quantity' => 1]);
    $second = $user->projects()->create(['name' => 'B', 'status' => 'planned', 'quantity' => 1]);
    $base = ['material_id' => $id, 'planned_quantity' => '2', 'by_package' => true, 'available' => true];
    $this->postJson(route('projects.materials.attach', $first), $base)->assertCreated()
        ->assertJsonPath('material.planned_quantity', '800.000')->assertJsonPath('material.planned_cost_snapshot', '82.00')
        ->assertJsonPath('material.cost_snapshot', null);
    $this->postJson(route('projects.materials.attach', $second), $base + ['used_quantity' => '200'])->assertCreated()
        ->assertJsonPath('material.cost_snapshot', '20.50');
    $this->putJson(route('materials.update', $id), array_replace($reference, ['price_per_package' => '50']))->assertOk();
    $this->postJson(route('projects.materials.attach', $first), $base + ['used_quantity' => 0])->assertCreated()
        ->assertJsonPath('material.planned_cost_snapshot', '82.00')->assertJsonPath('material.cost_snapshot', '0.00');
    expect($second->materialLinks()->firstOrFail()->cost_snapshot)->toBe('20.50');
});

it('deletes empty projects but preserves project and order history', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $empty = $user->projects()->create(['name' => 'Engano', 'quantity' => 1, 'status' => 'planned']);
    $this->actingAs($other)->delete(route('projects.destroy', $empty), ['permanent' => true])->assertNotFound();
    $this->actingAs($user)->delete(route('projects.destroy', $empty), ['permanent' => true])->assertRedirect();
    $this->assertModelMissing($empty);

    $customer = $user->customers()->create(['name' => 'Pessoa fictícia']);
    $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Pedido', 'status' => 'planned']);
    $history = $user->projects()->create(['order_id' => $order->id, 'name' => 'Peça', 'quantity' => 1, 'status' => 'planned']);
    $history->steps()->create(['name' => 'Base', 'position' => 0, 'completed' => 1]);
    $this->deleteJson(route('projects.destroy', $history), ['permanent' => true])->assertUnprocessable();
    $this->delete(route('orders.projects.detach', [$order, $history]))->assertRedirect(route('orders.show', $order));
    $this->delete(route('projects.destroy', $history))->assertRedirect();
    expect($history->fresh()->order_id)->toBeNull()->and($history->fresh()->status)->toBe('cancelled')
        ->and($history->steps()->firstOrFail()->completed)->toBe(1);
});

it('scopes the session step to the selected project and keeps progress separate', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'A', 'quantity' => 1, 'status' => 'planned']);
    $other = User::factory()->create()->projects()->create(['name' => 'B', 'quantity' => 1, 'status' => 'planned']);
    $step = $project->steps()->create(['name' => 'Base', 'position' => 0]);
    $foreign = $other->steps()->create(['name' => 'Privada', 'position' => 0]);
    $this->actingAs($user)->postJson(route('studio.sessions.start'), ['project_step_id' => $step->id])->assertUnprocessable();
    $this->postJson(route('studio.sessions.start'), ['project_id' => $project->id, 'project_step_id' => $foreign->id])->assertUnprocessable();
    $session = $this->postJson(route('studio.sessions.start'), ['project_id' => $project->id, 'project_step_id' => $step->id])
        ->assertCreated()->assertJsonPath('session.project_step_id', $step->id)->json('session.id');
    $this->postJson(route('studio.sessions.transition', $session), ['action' => 'finish'])->assertOk();
    expect((int) $step->fresh()->completed)->toBe(0);
    $this->deleteJson(route('projects.steps.destroy', [$project, $step]))->assertUnprocessable();
    $this->putJson(route('studio.sessions.correct', $session), ['duration_seconds' => 60, 'project_step_id' => null])
        ->assertOk()->assertJsonPath('session.project_step_id', null);
});

it('returns only matching customers owned by the current account', function () {
    $user = User::factory()->create();
    $user->customers()->create(['name' => 'Cliente Aquarela']);
    $user->customers()->create(['name' => 'Outro contato']);
    User::factory()->create()->customers()->create(['name' => 'Aquarela privada']);
    $this->actingAs($user)->get(route('customers.index', ['q' => 'aQuArela']))->assertInertia(
        fn ($page) => $page->component('Workspace/Customers')->has('customers', 1)->where('customers.0.name', 'Cliente Aquarela')
    );
});
