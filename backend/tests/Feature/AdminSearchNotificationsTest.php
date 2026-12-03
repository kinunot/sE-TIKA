<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\KnowledgeQuestion;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    public function test_mark_all_clears_past_present_and_future_events_and_new_events_remain_unread(): void
    {
        $now = now()->startOfSecond();
        $seenAt = $now->copy()->subHour();
        $future = $now->copy()->addMinutes(2);
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'admin_notifications_seen_at' => $seenAt,
        ]);
        $eventUsers = collect([
            $now->copy()->subHours(2),
            $now,
            $future,
        ])->map(fn (Carbon $createdAt) => User::factory()->create([
            'role' => 'trainee',
            'is_active' => true,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]));

        foreach ([$now->copy()->subHours(2), $now, $future] as $index => $createdAt) {
            Feedback::create([
                'user_id' => $eventUsers[$index]->id,
                'category' => 'idea',
                'message' => 'Notification test feedback.',
                'status' => 'new',
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
            AuditLog::create([
                'user_id' => $eventUsers[$index]->id,
                'action' => 'password_reset_requested',
                'ip' => '127.0.0.1',
                'user_agent' => 'test',
                'created_at' => $createdAt,
            ]);
        }

        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 6);

        $this->postJson('/api/v1/admin/notifications/read')
            ->assertOk()
            ->assertJsonPath('unread_count', 0)
            ->assertJsonPath('seen_at', $future->toIso8601String());

        $cleared = $this->getJson('/api/v1/admin/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
        foreach ($cleared->json('items') as $item) {
            $this->assertFalse($item['unread']);
        }

        $newFeedback = Feedback::create([
            'user_id' => $eventUsers[1]->id,
            'category' => 'idea',
            'message' => 'Created after mark-all.',
            'status' => 'new',
            'created_at' => now()->startOfSecond(),
            'updated_at' => now()->startOfSecond(),
        ]);

        $this->getJson('/api/v1/admin/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonFragment(['id' => 'feedback-'.$newFeedback->id, 'unread' => true]);
    }

    public function test_admin_notification_timestamps_serialize_as_utc_iso8601_with_offset(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $createdAt = Carbon::parse('2026-03-10 12:34:56', 'UTC');
        $feedback = Feedback::create([
            'user_id' => $trainee->id,
            'category' => 'idea',
            'message' => 'Timezone serialization fixture.',
            'status' => 'new',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $items = $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/notifications')
            ->assertOk()
            ->json('items');
        $feedbackItem = collect($items)->firstWhere('id', 'feedback-'.$feedback->id);

        $this->assertNotNull($feedbackItem);
        $this->assertSame($createdAt->toIso8601String(), $feedbackItem['created_at']);
        $this->assertStringEndsWith('+00:00', $feedbackItem['created_at']);
    }
}
