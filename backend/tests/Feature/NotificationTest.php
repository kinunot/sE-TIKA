<?php

namespace Tests\Feature;

use App\Models\KnowledgeOption;
use App\Models\KnowledgeQuestion;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AccountDeletionService;
use App\Services\UserNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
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

    public function test_index_returns_the_newest_twenty_and_total_unread_count_for_the_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        foreach (range(1, 23) as $minute) {
            UserNotification::create([
                'user_id' => $user->id,
                'type' => 'milestone_reached',
                'title' => 'Milestone reached',
                'body' => "Milestone {$minute}",
                'link' => '/achievements',
                'created_at' => now()->subMinutes($minute),
                'updated_at' => now()->subMinutes($minute),
                'read_at' => $minute > 20 ? null : now(),
            ]);
        }
        UserNotification::create([
            'user_id' => $other->id,
            'type' => 'milestone_reached',
            'title' => 'Milestone reached',
            'body' => 'Private to another user',
            'link' => '/achievements',
        ]);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'type', 'title', 'body', 'link', 'read_at', 'created_at']],
                'unread_count',
            ])
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('unread_count', 3)
            ->assertJsonPath('data.0.body', 'Milestone 1')
            ->assertJsonPath('data.19.body', 'Milestone 20')
            ->assertJsonMissing(['body' => 'Private to another user']);
    }

    public function test_read_and_delete_actions_only_change_the_authenticated_users_notifications(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $first = $this->makeNotification($user);
        $second = $this->makeNotification($user);
        $private = $this->makeNotification($other);

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/notifications/read', ['ids' => [$first->id, $private->id]])
            ->assertOk()
            ->assertJsonPath('unread_count', 1);
        $this->assertNotNull($first->fresh()->read_at);
        $this->assertNull($private->fresh()->read_at);

        $this->postJson('/api/v1/notifications/read')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
        $this->assertNotNull($second->fresh()->read_at);

        $this->deleteJson("/api/v1/notifications/{$private->id}")->assertNotFound();
        $this->assertDatabaseHas('user_notifications', ['id' => $private->id]);
        $this->deleteJson("/api/v1/notifications/{$first->id}")->assertNoContent();
        $this->assertDatabaseMissing('user_notifications', ['id' => $first->id]);
    }

    public function test_scenario_completion_creates_certificate_and_milestone_notifications_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $module = Module::create([
            'slug' => 'integrity',
            'title' => 'Integrity',
            'description' => 'Test module.',
            'sort' => 1,
        ]);
        $scenarios = [];
        foreach ([1, 2] as $number) {
            $scenario = Scenario::create([
                'module_id' => $module->id,
                'slug' => "int-0{$number}",
                'number' => $number,
                'title' => "Test scenario {$number}",
                'summary' => 'Test summary.',
                'situation' => 'Test situation.',
                'level' => 'foundation',
                'recommended_summary' => 'Recommended action.',
                'sort' => $number,
                'draft' => false,
            ]);
            $option = ScenarioOption::create([
                'scenario_id' => $scenario->id,
                'label' => 'Recommended action.',
                'is_best_practice' => true,
                'outcome_text' => 'A safe outcome.',
                'sort' => 1,
            ]);
            $scenarios[] = [$scenario, $option];
        }

        $this->postJson("/api/v1/scenarios/{$scenarios[0][0]->slug}/answer", [
            'option_id' => $scenarios[0][1]->id,
        ])->assertOk();
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'type' => 'milestone_reached',
            'title' => 'Milestone reached',
            'body' => 'First scenario completed',
            'link' => '/achievements',
        ]);
        $this->assertDatabaseMissing('user_notifications', [
            'user_id' => $user->id,
            'type' => 'certificate_earned',
        ]);

        $secondPath = "/api/v1/scenarios/{$scenarios[1][0]->slug}/answer";
        $secondInput = ['option_id' => $scenarios[1][1]->id];
        $this->postJson($secondPath, $secondInput)->assertOk();
        $this->postJson($secondPath, $secondInput)->assertOk();

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'type' => 'certificate_earned',
            'title' => 'Certificate earned',
            'body' => 'You completed every Integrity scenario.',
            'link' => '/achievements',
        ]);
        $this->assertSame(3, UserNotification::where('user_id', $user->id)->count());
    }

    public function test_first_knowledge_check_score_over_eighty_percent_creates_fixed_wording_notification_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $question = KnowledgeQuestion::create([
            'question' => 'Test question?',
            'explanation' => 'Test explanation.',
            'sort' => 1,
        ]);
        $option = KnowledgeOption::create([
            'knowledge_question_id' => $question->id,
            'label' => 'Correct answer',
            'is_correct' => true,
            'sort' => 1,
        ]);

        $started = $this->postJson('/api/v1/knowledge/start')->assertOk();
        $resultId = $started->json('result_id');
        $this->postJson("/api/v1/knowledge/{$resultId}/answer", [
            'question_id' => $question->id,
            'option_id' => $option->id,
        ])->assertOk();
        $this->postJson("/api/v1/knowledge/{$resultId}/finish")
            ->assertOk()
            ->assertJsonPath('percent', 100);
        $this->postJson("/api/v1/knowledge/{$resultId}/finish")->assertOk();

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'type' => 'knowledge_high_score',
            'title' => 'Knowledge check high score',
            'body' => 'You scored 100% on a knowledge check.',
            'link' => '/knowledge',
        ]);
        $this->assertSame(1, UserNotification::where('user_id', $user->id)->count());
    }

    public function test_privacy_notice_is_created_once_per_outdated_version_and_external_links_are_rejected(): void
    {
        config(['privacy.notice_version' => '2026-11-29']);
        $user = User::factory()->create(['privacy_notice_version' => '2026-11-28']);
        $this->actingAs($user, 'web')
            ->getJson('/api/v1/me')
            ->assertOk();
        $this->getJson('/api/v1/me')->assertOk();

        $this->assertSame(1, UserNotification::where('user_id', $user->id)
            ->where('type', 'privacy_notice_updated')
            ->count());

        $this->expectException(\InvalidArgumentException::class);
        app(UserNotificationService::class)->create(
            $user,
            'milestone_reached',
            'test-link',
            'Milestone reached',
            'First scenario completed',
            'https://example.com/',
        );
    }

    public function test_prune_removes_only_read_notifications_older_than_ninety_days(): void
    {
        $user = User::factory()->create();
        $old = now()->subDays(91);
        $read = $this->makeNotification($user, ['read_at' => $old, 'created_at' => $old]);
        $unread = $this->makeNotification($user, ['read_at' => null, 'created_at' => $old]);
        $recent = $this->makeNotification($user, ['read_at' => now(), 'created_at' => now()]);

        $this->artisan('notifications:prune')
            ->expectsOutput('Deleted 1 read notifications older than 90 days.')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('user_notifications', ['id' => $read->id]);
        $this->assertDatabaseHas('user_notifications', ['id' => $unread->id]);
        $this->assertDatabaseHas('user_notifications', ['id' => $recent->id]);
    }

    public function test_account_deletion_cascades_to_owned_notifications(): void
    {
        $user = User::factory()->create();
        $notification = $this->makeNotification($user);

        app(AccountDeletionService::class)->delete($user);

        $this->assertDatabaseMissing('user_notifications', ['id' => $notification->id]);
    }

    private function makeNotification(User $user, array $attributes = []): UserNotification
    {
        return UserNotification::create(array_merge([
            'user_id' => $user->id,
            'type' => 'milestone_reached',
            'title' => 'Milestone reached',
            'body' => 'First scenario completed',
            'link' => '/achievements',
        ], $attributes));
    }
}
