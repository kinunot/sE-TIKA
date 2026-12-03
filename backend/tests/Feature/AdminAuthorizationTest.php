<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders([
            'Origin' => 'http://localhost',
            'Referer' => 'http://localhost/',
        ]);
    }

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

    public function test_individual_attempt_and_achievement_admin_views_are_not_exposed(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/records')
            ->assertNotFound();
        $this->getJson('/api/v1/admin/achievements')->assertNotFound();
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
        ])->assertJsonValidationErrors('email');
    }

    public function test_deactivated_user_session_is_rejected_and_reactivation_allows_a_fresh_login(): void
    {
        $trainee = User::factory()->create([
            'role' => 'trainee',
            'is_active' => true,
            'password' => 'StrongPassword-2026!',
            'email' => 'reactivation@example.test',
        ]);

        $this->postJson('/api/v1/login', [
            'email' => $trainee->email,
            'password' => 'StrongPassword-2026!',
        ])->assertOk();

        $trainee->forceFill(['is_active' => false])->save();

        $this->getJson('/api/v1/me')->assertForbidden();

        $trainee->refresh();
        $this->assertFalse($trainee->is_active);

        $trainee->forceFill(['is_active' => true])->save();
        $this->postJson('/api/v1/login', [
            'email' => $trainee->email,
            'password' => 'StrongPassword-2026!',
        ])->assertOk();
        $this->getJson('/api/v1/me')->assertOk();
    }

    public function test_admin_deactivation_revokes_tokens_and_database_sessions(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => User::class,
            'tokenable_id' => $trainee->id,
            'name' => 'test',
            'token' => hash('sha256', 'test-token'),
            'abilities' => '["*"]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'trainee-session',
            'user_id' => $trainee->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($admin, 'web')
            ->patchJson("/api/v1/admin/users/{$trainee->id}", ['is_active' => false])
            ->assertOk();

        $this->assertSame(1, (int) $trainee->fresh()->auth_version);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $trainee->id]);
        $this->assertDatabaseMissing('sessions', ['user_id' => $trainee->id]);
    }
}
