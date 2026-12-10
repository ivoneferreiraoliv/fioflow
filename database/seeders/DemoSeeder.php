<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('FIOFLOW_DEMO_PASSWORD');
        if (! $password) {
            throw new \RuntimeException('Defina FIOFLOW_DEMO_PASSWORD no .env local para habilitar a conta de demonstração.');
        }
        $user = User::firstOrCreate(['email' => 'fioflow.demo@example.test'], ['name' => 'Lia Demonstração', 'password' => Hash::make($password)]);
        $customer = $user->customers()->firstOrCreate(['email' => 'cliente.ficticia@example.test'], ['name' => 'Rosa de Exemplo', 'phone' => '(85) 90000-0000', 'notes' => 'Cadastro inteiramente fictício.']);
        $order = $user->orders()->firstOrCreate(['title' => 'Kit de mesa artesanal'], ['customer_id' => $customer->id, 'status' => 'in_progress', 'started_at' => now()->subDays(4)->toDateString(), 'due_at' => now()->addDays(5)->toDateString(), 'agreed_price' => '180.00', 'specifications' => 'Tons naturais; demonstração fictícia.']);
        $runner = $user->projects()->firstOrCreate(['name' => 'Passadeira'], ['order_id' => $order->id, 'quantity' => 1, 'category' => 'Casa', 'status' => 'in_progress', 'due_at' => now()->addDays(5)->toDateString(), 'colors' => ['sálvia', 'creme']]);
        $coasters = $user->projects()->firstOrCreate(['name' => 'Sousplats'], ['order_id' => $order->id, 'quantity' => 4, 'category' => 'Mesa posta', 'status' => 'in_progress', 'due_at' => now()->addDays(5)->toDateString(), 'colors' => ['terracota', 'creme']]);
        $hobby = $user->projects()->firstOrCreate(['name' => 'Amigurumi de hobby'], ['quantity' => 1, 'category' => 'Hobby', 'status' => 'planned', 'colors' => ['lavanda']]);
        foreach ([[$runner, 'Base', 1, 1], [$runner, 'Acabamento', 0, 2], [$coasters, 'Círculo inicial', 4, 1], [$coasters, 'Textura', 2, 2], [$coasters, 'Arremate', 0, 3], [$hobby, 'Corpo', 0, 1]] as [$project,$name,$completed,$position]) {
            $project->steps()->firstOrCreate(['name' => $name], ['completed' => $completed, 'position' => $position]);
        }
        $cotton = $user->materials()->firstOrCreate(['name' => 'Fio de algodão natural'], ['unit' => 'g', 'purchased_quantity' => '200.000', 'paid_amount' => '24.00', 'color' => 'Creme']);
        $coasters->materialLinks()->firstOrCreate(['material_id' => $cotton->id], ['planned_quantity' => '120.000', 'used_quantity' => '50.000', 'available' => false, 'unit_cost_snapshot' => '0.120000', 'cost_snapshot' => '6.00', 'notes' => 'Reposição pendente (demonstração).']);
        $group = $user->countingProjects()->firstOrCreate(['name' => 'Amostra de pontos'], ['project_id' => $hobby->id]);
        $group->counters()->firstOrCreate(['name' => 'Carreiras'], ['value' => 12]);
        $group->counters()->firstOrCreate(['name' => 'Pontos do motivo'], ['value' => 28]);
        $user->workSessions()->firstOrCreate(['project_id' => $runner->id, 'status' => 'completed', 'started_at' => now()->subDay()], ['duration_seconds' => 3600, 'notes' => 'Sessão fictícia de demonstração.']);
        $user->pricingCalculations()->firstOrCreate(['name' => 'Simulação da passadeira'], ['project_id' => $runner->id, 'order_id' => $order->id, 'materials_cost' => '6.00', 'work_seconds' => 3600, 'hourly_rate' => '18.00', 'extra_costs' => '2.00', 'method' => 'markup', 'percentage' => '25.000', 'total_cost' => '26.00', 'suggested_price' => '32.50', 'final_price' => '32.50']);
    }
}
