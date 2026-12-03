<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\KnowledgeQuestion;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSearchNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_trainee_are_rejected_from_search_and_notification_endpoints(): void
    {
        $paths = [
            ['GET', '/api/v1/admin/search?q=etika'],
            ['GET', '/api/v1/admin/notifications'],
            ['POST', '/api/v1/admin/notifications/read'],
        ];

        foreach ($paths as [$method, $path]) {
            $this->json($method, $path)->assertUnauthorized();
        }

        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $this->actingAs($trainee, 'web');
        foreach ($paths as [$method, $path]) {
            $this->json($method, $path)->assertForbidden();
        }
    }

    public function test_admin_search_requires_two_characters_and_returns_only_safe_grouped_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create([
            'role' => 'trainee',
            'name' => 'Search Alex',
            'email' => 'alex@example.test',
            'password' => 'SensitivePassword-2026!',
        ]);
        $module = Module::create([
            'slug' => 'search-module',
            'title' => 'Search module',
            'description' => 'A searchable module.',
            'sort' => 1,
            'is_active' => true,
        ]);
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => 'search-scenario',
            'number' => 1,
            'title' => 'Search scenario',
            'summary' => 'Summary',
            'situation' => 'Situation',
            'level' => 'foundation',
            'recommended_summary' => 'Recommendation',
            'sort' => 1,
            'draft' => true,
        ]);
        $question = KnowledgeQuestion::create([
            'module_id' => $module->id,
            'question' => 'Search knowledge question?',
            'explanation' => 'Private explanation is not returned.',
            'sort' => 1,
        ]);
        $feedback = Feedback::create([
            'user_id' => $trainee->id,
            'category' => 'idea',
            'message' => 'Search feedback excerpt.',
            'status' => 'new',
        ]);

        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/search?q=x')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');

        $response = $this->getJson('/api/v1/admin/search?q=Search')
            ->assertOk()
            ->assertJsonPath('trainees.0.title', 'Search Alex')
            ->assertJsonPath('scenarios.0.id', $scenario->id)
            ->assertJsonPath('scenarios.0.description', $module->title)
            ->assertJsonPath('modules.0.id', $module->id)
            ->assertJsonPath('knowledge_questions.0.id', $question->id)
            ->assertJsonPath('feedback.0.id', $feedback->id);

        foreach ($response->json() as $group) {
            $this->assertLessThanOrEqual(5, count($group));
            foreach ($group as $result) {
                foreach (['password', 'token', 'remember_token', 'email_verified_at', 'explanation', 'message'] as $sensitiveField) {
                    $this->assertArrayNotHasKey($sensitiveField, $result);
                }
            }
        }
    }

    public function test_admin_notifications_count_new_events_and_mark_all_read(): void
    {
        $seenAt = now()->subHour();
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'admin_notifications_seen_at' => $seenAt,
        ]);
        $oldTrainee = User::factory()->create([
            'role' => 'trainee',
            'created_at' => $seenAt->copy()->subMinute(),
        ]);
        $newTrainee = User::factory()->create([
            'role' => 'trainee',
            'created_at' => $seenAt->copy()->addMinute(),
        ]);
        $oldFeedback = Feedback::create([
            'user_id' => $oldTrainee->id,
            'category' => 'idea',
            'message' => 'Old feedback.',
            'status' => 'new',
            'created_at' => $seenAt->copy()->subMinute(),
        ]);
        $newFeedback = Feedback::create([
            'user_id' => $newTrainee->id,
            'category' => 'bug',
            'message' => 'New feedback.',
            'status' => 'new',
            'created_at' => $seenAt->copy()->addMinutes(2),
        ]);
        AuditLog::create([
            'user_id' => $newTrainee->id,
            'action' => 'password_reset_requested',
            'ip' => '127.0.0.1',
            'user_agent' => 'test',
            'created_at' => $seenAt->copy()->addMinutes(3),
        ]);

        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 3)
            ->assertJsonFragment(['id' => 'registration-'.$newTrainee->id, 'unread' => true])
            ->assertJsonFragment(['id' => 'feedback-'.$newFeedback->id, 'unread' => true])
            ->assertJsonFragment(['id' => 'feedback-'.$oldFeedback->id, 'unread' => false]);

        $this->postJson('/api/v1/admin/notifications/read')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertNotNull($admin->fresh()->admin_notifications_seen_at);
        $this->getJson('/api/v1/admin/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }
}
