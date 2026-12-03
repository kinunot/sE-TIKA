<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\AuditLog;
use App\Models\KnowledgeResult;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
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

    public function test_guest_and_trainee_are_rejected_from_every_user_admin_endpoint(): void
    {
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $paths = [
            ['GET', '/api/v1/admin/users'],
            ['GET', "/api/v1/admin/users/{$trainee->id}"],
            ['POST', '/api/v1/admin/users'],
            ['PATCH', "/api/v1/admin/users/{$trainee->id}"],
            ['POST', "/api/v1/admin/users/{$trainee->id}/reset-password"],
        ];

        foreach ($paths as [$method, $path]) {
            $this->json($method, $path)->assertUnauthorized();
        }

        $this->actingAs($trainee, 'web');
        foreach ($paths as [$method, $path]) {
            $this->json($method, $path)->assertForbidden();
        }
    }

    public function test_admin_user_detail_exposes_only_profile_and_aggregate_counts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true, 'locale' => 'en']);
        $module = Module::create([
            'slug' => 'admin-detail-module',
            'title' => 'Module',
            'description' => 'Module for user detail.',
            'sort' => 1,
        ]);
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => 'admin-detail-scenario',
            'number' => 1,
            'title' => 'Scenario',
            'summary' => 'Summary.',
            'situation' => 'Situation.',
            'level' => 'foundation',
            'recommended_summary' => 'Recommended.',
            'sort' => 1,
        ]);
        $option = ScenarioOption::create([
            'scenario_id' => $scenario->id,
            'label' => 'Option',
            'is_best_practice' => true,
            'outcome_text' => 'Outcome.',
            'sort' => 1,
        ]);
        Attempt::create([
            'user_id' => $trainee->id,
            'scenario_id' => $scenario->id,
            'scenario_option_id' => $option->id,
            'is_best_practice' => true,
            'is_first_try' => true,
        ]);
        KnowledgeResult::create([
            'user_id' => $trainee->id,
            'total' => 1,
            'score' => 1,
            'answers' => [],
            'completed_at' => now(),
        ]);
        UserAchievement::create([
            'user_id' => $trainee->id,
            'key' => 'first_scenario',
            'earned_at' => now(),
        ]);

        $response = $this->actingAs($admin, 'web')
            ->getJson("/api/v1/admin/users/{$trainee->id}")
            ->assertOk()
            ->assertJsonPath('profile.name', $trainee->name)
            ->assertJsonPath('profile.email', $trainee->email)
            ->assertJsonPath('profile.locale', 'en')
            ->assertJsonPath('attempts_count', 1)
            ->assertJsonPath('knowledge_checks_count', 1)
            ->assertJsonPath('achievements_earned_count', 1);

        $response->assertJsonMissingPath('attempts')
            ->assertJsonMissingPath('knowledge_results')
            ->assertJsonMissingPath('achievements');
        $this->assertStringNotContainsString('"score"', $response->getContent());
    }

    public function test_admin_can_edit_profile_and_admin_actions_are_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);

        $this->actingAs($admin, 'web')
            ->patchJson("/api/v1/admin/users/{$trainee->id}", [
                'name' => 'Updated Trainee',
                'email' => 'updated-trainee@example.test',
            ])->assertOk()
            ->assertJsonPath('name', 'Updated Trainee')
            ->assertJsonPath('email', 'updated-trainee@example.test');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.profile_updated',
            'entity_type' => 'user',
            'entity_id' => $trainee->id,
        ]);
    }

    public function test_email_updates_are_case_insensitively_unique_and_admin_roles_cannot_be_changed(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['email' => 'first@example.test']);
        User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($admin, 'web')
            ->patchJson("/api/v1/admin/users/{$trainee->id}", [
                'email' => 'TAKEN@example.test',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->patchJson("/api/v1/admin/users/{$trainee->id}", [
            'role' => 'admin',
        ])->assertUnprocessable();
        $this->assertSame('trainee', $trainee->fresh()->role);
    }

    public function test_admin_can_create_temporary_password_and_audit_only_metadata(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $response = $this->actingAs($admin, 'web')
            ->postJson('/api/v1/admin/users', [
                'name' => 'Temporary Account',
                'email' => 'temporary@example.test',
                'password_mode' => 'temporary',
            ])->assertCreated()
            ->assertJsonPath('role', 'trainee')
            ->assertJsonPath('must_change_password', true);
        $temporaryPassword = $response->json('temporary_password');
        $this->assertIsString($temporaryPassword);
        $this->assertGreaterThanOrEqual(12, strlen($temporaryPassword));
        $this->assertMatchesRegularExpression('/[A-Za-z]/', $temporaryPassword);
        $this->assertMatchesRegularExpression('/[0-9]/', $temporaryPassword);

        $trainee = User::query()->where('email', 'temporary@example.test')->firstOrFail();
        $this->assertTrue($trainee->must_change_password);
        $auditChanges = AuditLog::query()->where('action', 'user.created')->value('changes');
        $this->assertStringNotContainsString($temporaryPassword, json_encode($auditChanges));
    }

    public function test_temporary_password_login_forces_password_change_before_api_access(): void
    {
        $temporaryPassword = 'TemporaryPass2026';
        $trainee = User::factory()->create([
            'role' => 'trainee',
            'is_active' => true,
            'must_change_password' => true,
            'email' => 'forced-change@example.test',
            'password' => $temporaryPassword,
        ]);
        $this->postJson('/api/v1/login', [
            'email' => $trainee->email,
            'password' => $temporaryPassword,
        ])->assertOk()
            ->assertJsonPath('data.must_change_password', true);
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.must_change_password', true);
        $this->getJson('/api/v1/dashboard')->assertStatus(423);
        $this->postJson('/api/v1/change-password', [
            'current_password' => $temporaryPassword,
            'password' => 'PermanentPass2026',
            'password_confirmation' => 'PermanentPass2026',
        ])->assertOk()
            ->assertJsonPath('data.must_change_password', false);
        $this->assertFalse($trainee->fresh()->must_change_password);

        $this->postJson('/api/v1/login', [
            'email' => $trainee->email,
            'password' => $temporaryPassword,
        ])->assertUnprocessable();
        $this->postJson('/api/v1/login', [
            'email' => $trainee->email,
            'password' => 'PermanentPass2026',
        ])->assertOk()
            ->assertJsonPath('data.must_change_password', false);
    }

    public function test_admin_reset_password_is_temporary_audited_and_self_deactivation_is_blocked(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);

        $response = $this->actingAs($admin, 'web')
            ->postJson("/api/v1/admin/users/{$trainee->id}/reset-password")
            ->assertOk()
            ->assertJsonStructure(['temporary_password']);
        $temporaryPassword = $response->json('temporary_password');

        $this->assertTrue($trainee->fresh()->must_change_password);
        $this->assertTrue(Hash::check($temporaryPassword, $trainee->fresh()->password));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.password_reset',
            'entity_id' => $trainee->id,
        ]);
        $auditChanges = AuditLog::query()->where('action', 'user.password_reset')->value('changes');
        $this->assertStringNotContainsString($temporaryPassword, json_encode($auditChanges));

        $this->patchJson("/api/v1/admin/users/{$admin->id}", ['is_active' => false])
            ->assertForbidden();
        $this->assertTrue($admin->fresh()->is_active);
    }
}
