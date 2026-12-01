<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Feedback;
use App\Models\KnowledgeResult;
use App\Models\Module;
use App\Models\Reflection;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PrivacyAccountTest extends TestCase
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

    public function test_me_includes_privacy_consent_and_authenticated_user_can_record_it(): void
    {
        config(['privacy.notice_version' => '2026-11-29']);
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.privacy_consented_at', null)
            ->assertJsonPath('data.privacy_notice_version', null);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'type' => 'privacy_notice_updated',
            'reference' => '2026-11-29',
        ]);

        $this->postJson('/api/v1/me/privacy-consent')
            ->assertOk()
            ->assertJsonPath('data.privacy_notice_version', '2026-11-29');

        $user->refresh();
        $this->assertNotNull($user->privacy_consented_at);
        $this->assertSame('2026-11-29', $user->privacy_notice_version);
    }

    public function test_profile_name_is_validated_and_stripped_of_tags(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->patchJson('/api/v1/me', ['name' => '<b>Updated Trainee</b>'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Trainee');

        $this->assertSame('Updated Trainee', $user->fresh()->name);

        $this->patchJson('/api/v1/me', ['name' => '<script></script>'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_locale_can_be_saved_as_tl_rejected_as_fr_and_requires_authentication(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->patchJson('/api/v1/me', ['name' => $user->name, 'locale' => 'tl'])
            ->assertOk()
            ->assertJsonPath('data.locale', 'tl');
        $this->assertSame('tl', $user->fresh()->locale);

        $this->actingAs($user, 'web')
            ->patchJson('/api/v1/me', ['name' => $user->name, 'locale' => 'fr'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('locale');

        Auth::forgetGuards();
        $this->patchJson('/api/v1/me', ['name' => $user->name, 'locale' => 'tl'])
            ->assertUnauthorized();
    }

    public function test_export_contains_only_the_authenticated_users_records(): void
    {
        $owner = User::factory()->create(['name' => 'Owner Trainee']);
        $owner->forceFill([
            'privacy_consented_at' => now(),
            'privacy_notice_version' => config('privacy.notice_version'),
        ])->save();
        $other = User::factory()->create(['email' => 'other-user@example.test']);
        [$scenario, $option] = $this->makeScenario();
        $attempt = Attempt::create([
            'user_id' => $owner->id,
            'scenario_id' => $scenario->id,
            'scenario_option_id' => $option->id,
            'is_best_practice' => true,
            'is_first_try' => true,
        ]);
        Reflection::create([
            'attempt_id' => $attempt->id,
            'user_id' => $owner->id,
            'body' => 'My private reflection.',
        ]);
        KnowledgeResult::create([
            'user_id' => $owner->id,
            'score' => 1,
            'total' => 1,
            'answers' => ['1' => ['option_id' => 1, 'correct' => true]],
            'completed_at' => now(),
        ]);
        Feedback::create([
            'user_id' => $owner->id,
            'category' => 'suggestion',
            'message' => 'My feedback.',
        ]);
        Feedback::create([
            'user_id' => $other->id,
            'category' => 'suggestion',
            'message' => 'Other user private feedback.',
        ]);
        UserNotification::create([
            'user_id' => $owner->id,
            'type' => 'certificate_earned',
            'reference' => 'cert_integrity',
            'title' => 'Certificate earned',
            'body' => 'You completed every Integrity scenario.',
            'link' => '/achievements',
        ]);

        $response = $this->actingAs($owner, 'web')->get('/api/v1/me/export');
        $response->assertOk()
            ->assertHeader('content-type', 'application/json; charset=utf-8')
            ->assertHeader('content-disposition', 'attachment; filename=etika-my-data-'.now()->format('Y-m-d').'.json');

        $json = $response->streamedContent();
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($owner->email, $data['profile']['email']);
        $this->assertSame('My private reflection.', $data['reflections'][0]['body']);
        $this->assertSame('My feedback.', $data['feedback'][0]['message']);
        $this->assertSame('Certificate earned', $data['notifications'][0]['title']);
        $this->assertSame('You completed every Integrity scenario.', $data['notifications'][0]['body']);
        $this->assertSame(['title', 'body', 'read_at', 'created_at'], array_keys($data['notifications'][0]));
        $this->assertStringNotContainsString($other->email, $json);
        $this->assertStringNotContainsString('Other user private feedback.', $json);
        $this->assertStringNotContainsString($owner->password, $json);
    }

    public function test_wrong_password_does_not_delete_the_account(): void
    {
        $user = User::factory()->create(['password' => 'Correct-Password-12345']);

        $this->actingAs($user, 'web')
            ->deleteJson('/api/v1/me', ['password' => 'Incorrect-Password-12345'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_account_deletion_removes_owned_records_and_sessions(): void
    {
        $user = User::factory()->create(['password' => 'Correct-Password-12345']);
        [$scenario, $option] = $this->makeScenario();
        $attempt = Attempt::create([
            'user_id' => $user->id,
            'scenario_id' => $scenario->id,
            'scenario_option_id' => $option->id,
            'is_best_practice' => true,
            'is_first_try' => true,
        ]);
        Reflection::create([
            'attempt_id' => $attempt->id,
            'user_id' => $user->id,
            'body' => 'Remove this reflection.',
        ]);
        KnowledgeResult::create([
            'user_id' => $user->id,
            'score' => 0,
            'total' => 1,
            'answers' => ['1' => ['option_id' => 1, 'correct' => false]],
        ]);
        Feedback::create([
            'user_id' => $user->id,
            'category' => 'suggestion',
            'message' => 'Remove this feedback.',
        ]);
        UserAchievement::create([
            'user_id' => $user->id,
            'key' => 'first_scenario',
            'earned_at' => now(),
        ]);
        UserNotification::create([
            'user_id' => $user->id,
            'title' => 'Test notification',
            'body' => 'Remove this notification.',
        ]);
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => $user->getMorphClass(),
            'tokenable_id' => $user->id,
            'name' => 'test',
            'token' => str_repeat('a', 64),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => str_repeat('b', 64),
            'created_at' => now(),
        ]);
        DB::table('email_verifications')->insert([
            'email' => $user->email,
            'name' => 'Pending registration',
            'password_hash' => str_repeat('c', 60),
            'code_hash' => str_repeat('d', 60),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'last_sent_at' => now(),
            'created_at' => now(),
        ]);
        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'action' => 'login',
            'ip' => '127.0.0.1',
            'user_agent' => 'test',
            'created_at' => now(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'privacy-test-session',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $before = [
            'attempts' => Attempt::where('user_id', $user->id)->count(),
            'reflections' => Reflection::where('user_id', $user->id)->count(),
            'knowledge_results' => KnowledgeResult::where('user_id', $user->id)->count(),
            'feedback' => Feedback::where('user_id', $user->id)->count(),
            'achievements' => UserAchievement::where('user_id', $user->id)->count(),
            'notifications' => UserNotification::where('user_id', $user->id)->count(),
            'personal_access_tokens' => DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->count(),
            'password_reset_tokens' => DB::table('password_reset_tokens')->where('email', $user->email)->count(),
            'email_verifications' => DB::table('email_verifications')->where('email', $user->email)->count(),
            'audit_logs' => DB::table('audit_logs')->where('user_id', $user->id)->count(),
            'sessions' => DB::table('sessions')->where('user_id', $user->id)->count(),
        ];

        $this->actingAs($user, 'web')
            ->withSession([])
            ->deleteJson('/api/v1/me', ['password' => 'Correct-Password-12345'])
            ->assertNoContent();

        $after = [
            'attempts' => Attempt::where('user_id', $user->id)->count(),
            'reflections' => Reflection::where('user_id', $user->id)->count(),
            'knowledge_results' => KnowledgeResult::where('user_id', $user->id)->count(),
            'feedback' => Feedback::where('user_id', $user->id)->count(),
            'achievements' => UserAchievement::where('user_id', $user->id)->count(),
            'notifications' => UserNotification::where('user_id', $user->id)->count(),
            'personal_access_tokens' => DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->count(),
            'password_reset_tokens' => DB::table('password_reset_tokens')->where('email', $user->email)->count(),
            'email_verifications' => DB::table('email_verifications')->where('email', $user->email)->count(),
            'audit_logs' => DB::table('audit_logs')->where('user_id', $user->id)->count(),
            'sessions' => DB::table('sessions')->where('user_id', $user->id)->count(),
        ];

        $this->assertSame([
            'attempts' => 1,
            'reflections' => 1,
            'knowledge_results' => 1,
            'feedback' => 1,
            'achievements' => 1,
            'notifications' => 1,
            'personal_access_tokens' => 1,
            'password_reset_tokens' => 1,
            'email_verifications' => 1,
            'audit_logs' => 1,
            'sessions' => 1,
        ], $before);
        $this->assertSame([
            'attempts' => 0,
            'reflections' => 0,
            'knowledge_results' => 0,
            'feedback' => 0,
            'achievements' => 0,
            'notifications' => 0,
            'personal_access_tokens' => 0,
            'password_reset_tokens' => 0,
            'email_verifications' => 0,
            'audit_logs' => 0,
            'sessions' => 0,
        ], $after);
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_last_admin_cannot_delete_themselves(): void
    {
        $admin = User::factory()->create(['password' => 'Correct-Password-12345']);
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAs($admin, 'web')
            ->deleteJson('/api/v1/me', ['password' => 'Correct-Password-12345'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('account');

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
    }

    public function test_retention_command_is_disabled_by_default_and_dry_run_lists_ids_only(): void
    {
        config(['privacy.retention_months_inactive' => null]);
        $this->artisan('privacy:purge-inactive')
            ->expectsOutput('Inactive-account retention is disabled.')
            ->assertExitCode(0);

        config(['privacy.retention_months_inactive' => 12]);
        $inactive = User::factory()->create(['role' => 'trainee']);
        $old = now()->subYears(2);
        DB::table('users')->where('id', $inactive->id)->update([
            'created_at' => $old,
            'updated_at' => $old,
            'last_login_at' => $old,
        ]);

        $this->artisan('privacy:purge-inactive --dry-run')
            ->expectsOutput((string) $inactive->id)
            ->assertExitCode(0);
        $this->assertDatabaseHas('users', ['id' => $inactive->id]);

        $this->artisan('privacy:purge-inactive')
            ->expectsOutput((string) $inactive->id)
            ->assertExitCode(0);
        $this->assertDatabaseMissing('users', ['id' => $inactive->id]);
    }

    /**
     * @return array{0: Scenario, 1: ScenarioOption}
     */
    private function makeScenario(): array
    {
        $module = Module::create([
            'slug' => 'integrity',
            'title' => 'Integrity',
            'description' => 'Test module.',
            'sort' => 1,
        ]);
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => 'int-01',
            'number' => 1,
            'title' => 'Test scenario',
            'summary' => 'Test summary.',
            'situation' => 'Test situation.',
            'level' => 'foundation',
            'recommended_summary' => 'Recommended action.',
            'sort' => 1,
            'draft' => true,
        ]);
        $option = ScenarioOption::create([
            'scenario_id' => $scenario->id,
            'label' => 'Recommended action.',
            'is_best_practice' => true,
            'outcome_text' => 'A safe outcome.',
            'principle' => 'A principle.',
            'sort' => 1,
        ]);

        return [$scenario, $option];
    }
}
