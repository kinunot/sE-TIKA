<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_trainee_cannot_access_admin_routes(): void
    {
        $trainee = User::factory()->create([
            'role' => 'trainee',
            'is_active' => true,
        ]);

        $this->actingAs($trainee, 'web')
            ->getJson('/api/v1/admin/summary')
            ->assertForbidden();
    }

    public function test_admin_can_list_and_create_trainees(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/users')
            ->assertOk();

        $this->postJson('/api/v1/admin/users', [
            'name' => 'New Trainee',
            'email' => 'new-trainee@example.test',
            'password' => 'StrongPassword-2026!',
            'password_confirmation' => 'StrongPassword-2026!',
        ])->assertCreated()
            ->assertJsonPath('role', 'trainee');

        $this->assertDatabaseHas('users', [
            'email' => 'new-trainee@example.test',
            'role' => 'trainee',
            'is_active' => true,
        ]);
    }

    public function test_inactive_trainee_cannot_use_session_login(): void
    {
        $trainee = User::factory()->create([
            'role' => 'trainee',
            'is_active' => false,
            'password' => 'StrongPassword-2026!',
            'email' => 'inactive@example.test',
        ]);

        $this->postJson('/api/v1/login', [
            'email' => 'inactive@example.test',
            'password' => 'StrongPassword-2026!',
        ])->assertSessionHasErrors('email');
    }
}
