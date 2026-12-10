<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows account-owned deadline and material alerts on the dashboard', function () {
    $user = User::factory()->create();
    $project = $user->projects()->create(['name' => 'Projeto atrasado', 'quantity' => 2, 'status' => 'in_progress', 'due_at' => now()->subDay()->toDateString()]);
    $material = $user->materials()->create(['name' => 'Fio', 'unit' => 'g', 'purchased_quantity' => '200.000', 'paid_amount' => '24.00']);
    $project->materialLinks()->create(['material_id' => $material->id, 'planned_quantity' => '50.000', 'used_quantity' => '0.000', 'available' => false, 'unit_cost_snapshot' => '0.120000', 'cost_snapshot' => '0.00']);
    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(fn ($page) => $page->where('stats.projects', 1)->where('stats.late', 1)->where('stats.blocked', 1)->where('stats.due', 0));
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
