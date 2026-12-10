<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('shows account-owned deadline and material alerts on the dashboard', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Projeto atrasado', 'quantity' => 2, 'status' => 'in_progress', 'due_at' => now()->subDay()->toDateString()]);
    $material = $user->materials()->create(['name' => 'Fio', 'unit' => 'g', 'purchased_quantity' => '200.000', 'paid_amount' => '24.00']);
    $project->materialLinks()->create(['material_id' => $material->id, 'planned_quantity' => '50.000', 'used_quantity' => '0.000', 'available' => false, 'unit_cost_snapshot' => '0.120000', 'cost_snapshot' => '0.00']);
    $done = $user->projects()->create(['name' => 'Concluído com prazo', 'quantity' => 1, 'status' => 'completed', 'due_at' => now()->addDays(2)->toDateString()]);
    $done->materialLinks()->create(['material_id' => $material->id, 'planned_quantity' => '10.000', 'used_quantity' => '0.000', 'available' => false, 'unit_cost_snapshot' => '0.120000', 'cost_snapshot' => '0.00']);
    $cancelled = $user->projects()->create(['name' => 'Cancelado com prazo', 'quantity' => 1, 'status' => 'cancelled', 'due_at' => now()->addDays(3)->toDateString()]);
    $cancelled->materialLinks()->create(['material_id' => $material->id, 'planned_quantity' => '10.000', 'used_quantity' => '0.000', 'available' => false, 'unit_cost_snapshot' => '0.120000', 'cost_snapshot' => '0.00']);
    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(fn ($page) => $page->where('stats.projects', 1)->where('stats.late', 1)->where('stats.blocked', 1)->where('stats.pending_materials', 1)->where('stats.due', 0));
});

it('aggregates material costs and work time for active order projects only', function () {
    Carbon::setTestNow('2026-12-10 12:00:00');
    $user = User::factory()->create();
    $customer = $user->customers()->create(['name' => 'Cliente de teste']);
    $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Kit', 'status' => 'in_progress']);
    $active = $user->projects()->create(['order_id' => $order->id, 'name' => 'Ativo', 'quantity' => 1, 'status' => 'in_progress']);
    $cancelled = $user->projects()->create(['order_id' => $order->id, 'name' => 'Cancelado', 'quantity' => 1, 'status' => 'cancelled']);
    $materials = [
        $user->materials()->create(['name' => 'Fio 1', 'unit' => 'g', 'purchased_quantity' => '100.000', 'paid_amount' => '20.00']),
        $user->materials()->create(['name' => 'Fio 2', 'unit' => 'm', 'purchased_quantity' => '100.000', 'paid_amount' => '10.00']),
    ];
    $active->materialLinks()->create(['material_id' => $materials[0]->id, 'planned_quantity' => '50.000', 'used_quantity' => '30.000', 'available' => true, 'unit_cost_snapshot' => '0.200000', 'cost_snapshot' => '6.00']);
    $cancelled->materialLinks()->create(['material_id' => $materials[1]->id, 'planned_quantity' => '20.000', 'used_quantity' => '20.000', 'available' => true, 'unit_cost_snapshot' => '0.100000', 'cost_snapshot' => '2.00']);
    $user->workSessions()->create(['project_id' => $active->id, 'status' => 'completed', 'started_at' => now()->subHour(), 'duration_seconds' => 2400]);
    $user->workSessions()->create(['project_id' => $active->id, 'status' => 'running', 'started_at' => now()->subSeconds(10), 'running_since' => now()->subSeconds(10), 'duration_seconds' => 300]);
    $user->workSessions()->create(['project_id' => $cancelled->id, 'status' => 'completed', 'started_at' => now()->subHours(2), 'duration_seconds' => 900]);

    $this->actingAs($user)->get(route('orders.index'))->assertInertia(fn ($page) => $page
        ->where('orders.0.materials_cost', '6.00')
        ->where('orders.0.work_seconds', 2710)
    );
    Carbon::setTestNow();
});

it('aggregates order progress by total checklist units rather than averaging percentages', function () {
    $user = User::factory()->create();
    $customer = $user->customers()->create(['name' => 'Cliente fictícia']);
    $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Kit', 'status' => 'in_progress']);
    $one = $user->projects()->create(['order_id' => $order->id, 'name' => 'Peça A', 'quantity' => 1, 'status' => 'in_progress']);
    $one->steps()->create(['name' => 'Etapa', 'completed' => 1]);
    $many = $user->projects()->create(['order_id' => $order->id, 'name' => 'Peça B', 'quantity' => 9, 'status' => 'in_progress']);
    $many->steps()->create(['name' => 'Etapa', 'completed' => 0]);
    $cancelled = $user->projects()->create(['order_id' => $order->id, 'name' => 'Cancelado', 'quantity' => 99, 'status' => 'cancelled']);
    $cancelled->steps()->create(['name' => 'Etapa', 'completed' => 0]);
    $this->actingAs($user)->get(route('orders.index'))->assertInertia(fn ($page) => $page->where('orders.0.progress', 10));
});
