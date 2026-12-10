<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_deleting_an_account_removes_its_related_records_and_private_images(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $customer = $user->customers()->create(['name' => 'Fictícia']);
        $order = $user->orders()->create(['customer_id' => $customer->id, 'title' => 'Encomenda fictícia']);
        $project = $user->projects()->create(['order_id' => $order->id, 'name' => 'Projeto fictício', 'quantity' => 1]);
        $material = $user->materials()->create(['name' => 'Fio fictício', 'unit' => 'g', 'purchased_quantity' => '100.000', 'paid_amount' => '10.00']);
        $project->materialLinks()->create(['material_id' => $material->id, 'planned_quantity' => '10.000', 'used_quantity' => '0.000', 'available' => true, 'unit_cost_snapshot' => '0.100000', 'cost_snapshot' => '0.00']);
        $group = $user->countingProjects()->create(['name' => 'Grupo fictício']);
        $counter = $group->counters()->create(['name' => 'Contador']);
        $session = $user->workSessions()->create(['project_id' => $project->id, 'status' => 'completed', 'started_at' => now(), 'duration_seconds' => 60]);
        $calculation = $user->pricingCalculations()->create(['project_id' => $project->id, 'order_id' => $order->id, 'name' => 'Cálculo', 'materials_cost' => '1.00', 'work_seconds' => 60, 'hourly_rate' => '10.00', 'extra_costs' => '0.00', 'method' => 'markup', 'percentage' => '20.000', 'total_cost' => '1.17', 'suggested_price' => '1.40', 'final_price' => '1.40']);
        $path = "project-references/{$user->id}/{$project->id}/private.png";
        Storage::disk('local')->put($path, 'fake image bytes');
        $image = $project->images()->create(['path' => $path, 'original_name' => 'private.png', 'mime_type' => 'image/png', 'byte_size' => 16]);

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertNull($user->fresh());
        foreach ([['customers', $customer->id], ['orders', $order->id], ['projects', $project->id], ['materials', $material->id], ['counting_projects', $group->id], ['counters', $counter->id], ['work_sessions', $session->id], ['pricing_calculations', $calculation->id], ['project_images', $image->id]] as [$table, $id]) {
            $this->assertDatabaseMissing($table, ['id' => $id]);
        }
        Storage::disk('local')->assertMissing($path);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
