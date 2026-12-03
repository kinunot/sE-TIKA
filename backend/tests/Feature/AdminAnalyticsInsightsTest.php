<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\KnowledgeResult;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAnalyticsInsightsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-10 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_guests_and_trainees_are_rejected_from_every_new_analytics_endpoint(): void
    {
        $scenario = $this->makeScenario($this->makeModule('auth-module', 'Auth module'), 'auth-scenario', 1);
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $paths = [
            '/api/v1/admin/analytics/trainees-needing-support',
            '/api/v1/admin/analytics/trainees/'.$trainee->id.'/performance',
            '/api/v1/admin/analytics/question-difficulty',
            '/api/v1/admin/analytics/question-difficulty/'.$scenario->id,
        ];

        foreach ($paths as $path) {
            $this->getJson($path)->assertUnauthorized();
        }

        $this->actingAs($trainee, 'web');
        foreach ($paths as $path) {
            $this->getJson($path)->assertForbidden();
        }
    }

    public function test_trainee_performance_is_aggregated_and_profile_views_are_audited_once_per_ten_minutes(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'name' => 'Jordan Trainee', 'is_active' => true]);
        $peerOne = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $peerTwo = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $module = $this->makeModule('profile-module', 'Profile module');
        $firstScenario = $this->makeScenario($module, 'profile-first', 1);
        $this->makeScenario($module, 'profile-second', 2);

        foreach ([true, true, true, false] as $answer) {
            $this->recordAnswer($trainee, $firstScenario, $answer);
        }
        foreach ([false, false, true] as $answer) {
            $this->recordAnswer($peerOne, $firstScenario, $answer);
        }
        foreach ([true, true, true] as $answer) {
            $this->recordAnswer($peerTwo, $firstScenario, $answer);
        }
        KnowledgeResult::create([
            'user_id' => $trainee->id,
            'score' => 4,
            'total' => 5,
            'answers' => ['private_answer_payload'],
            'completed_at' => now(),
        ]);
        UserAchievement::create([
            'user_id' => $trainee->id,
            'key' => 'profile_test',
            'earned_at' => now(),
        ]);
        Certificate::create([
            'user_id' => $trainee->id,
            'module_id' => $module->id,
            'earned_at' => now(),
            'certificate_number' => 'PROFILE-TEST-1',
        ]);
        $attemptCount = Attempt::count();

        $this->actingAs($admin, 'web')
            ->withHeaders(['User-Agent' => 'AnalyticsProfileTest/1.0'])
            ->getJson('/api/v1/admin/analytics/trainees/'.$trainee->id.'/performance?range=30d')
            ->assertOk()
            ->assertJsonPath('overall_score', 75)
            ->assertJsonPath('answers_in_range', 4)
            ->assertJsonPath('cohort_trainees', 2)
            ->assertJsonPath('cohort_average', 66.7)
            ->assertJsonPath('total_attempts', 4)
            ->assertJsonPath('strongest_module', 'Profile module')
            ->assertJsonPath('weakest_module', 'Profile module')
            ->assertJsonPath('modules.0.score', 75)
            ->assertJsonPath('modules.0.cohort_score', 66.7)
            ->assertJsonPath('modules.0.completed_scenarios', 1)
            ->assertJsonPath('modules.0.remaining_scenarios', 1)
            ->assertJsonPath('knowledge_checks.completed', 1)
            ->assertJsonPath('knowledge_checks.passed', 1)
            ->assertJsonPath('knowledge_checks.average_percent', 80)
            ->assertJsonPath('achievements_earned', 1)
            ->assertJsonPath('certificates_earned', 1)
            ->assertJsonMissingPath('knowledge_checks.answers');

        $profile = $this->getJson('/api/v1/admin/analytics/trainees/'.$trainee->id.'/performance?range=30d')
            ->assertOk()
            ->json();
        $this->assertArrayNotHasKey('answers', $profile);
        $this->assertArrayNotHasKey('attempts', $profile);
        $this->assertStringNotContainsString('"scenario_option_id"', json_encode($profile));
        $this->assertStringNotContainsString('"option_label_snapshot"', json_encode($profile));
        $this->assertStringNotContainsString('Private answer wording', json_encode($profile));
        $this->assertSame($attemptCount, Attempt::count());

        $audit = AuditLog::query()->where('action', 'trainee.performance_viewed')->firstOrFail();
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame($trainee->id, $audit->getAttribute('entity_id'));
        $this->assertSame('trainee', $audit->getAttribute('entity_type'));
        $this->assertSame('127.0.0.1', $audit->getAttribute('ip'));
        $this->assertSame('AnalyticsProfileTest/1.0', $audit->getAttribute('user_agent'));
        $this->assertSame([], $audit->changes);
        $this->assertSame(1, AuditLog::query()->where('action', 'trainee.performance_viewed')->count());
        $this->getJson('/api/v1/admin/audit-logs?action=trainee.performance_viewed')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'trainee.performance_viewed');

        Carbon::setTestNow(now()->addMinutes(5));
        $this->getJson('/api/v1/admin/analytics/trainees/'.$trainee->id.'/performance')->assertOk();
        $this->assertSame(1, AuditLog::query()->where('action', 'trainee.performance_viewed')->count());

        Carbon::setTestNow(now()->addMinutes(11));
        $this->getJson('/api/v1/admin/analytics/trainees/'.$trainee->id.'/performance')->assertOk();
        $this->assertSame(2, AuditLog::query()->where('action', 'trainee.performance_viewed')->count());
    }

    public function test_profile_omits_cohort_comparison_when_fewer_than_two_peers_have_enough_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $peer = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $module = $this->makeModule('cohort-module', 'Cohort module');
        $scenario = $this->makeScenario($module, 'cohort-scenario', 1);
        foreach ([true, true, false] as $answer) {
            $this->recordAnswer($trainee, $scenario, $answer);
        }
        foreach ([true, false, false] as $answer) {
            $this->recordAnswer($peer, $scenario, $answer);
        }

        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/analytics/trainees/'.$trainee->id.'/performance?range=all')
            ->assertOk()
            ->assertJsonPath('cohort_average', null)
            ->assertJsonPath('cohort_trainees', 1)
            ->assertJsonPath('modules.0.cohort_score', null);
    }

    public function test_profile_hides_scores_and_extrema_below_existing_minimum_data_rules(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $peer = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $module = $this->makeModule('low-data-module', 'Low data module');
        $scenario = $this->makeScenario($module, 'low-data-scenario', 1);
        $this->recordAnswer($trainee, $scenario, false);
        $this->recordAnswer($trainee, $scenario, true);
        $this->recordAnswer($peer, $scenario, true);

        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/analytics/trainees/'.$trainee->id.'/performance?range=all')
            ->assertOk()
            ->assertJsonPath('overall_score', null)
            ->assertJsonPath('modules.0.score', null)
            ->assertJsonPath('strongest_module', null)
            ->assertJsonPath('weakest_module', null)
            ->assertJsonPath('cohort_average', null);
    }

    public function test_support_list_reports_reasons_excludes_not_started_by_default_and_separates_them(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'name' => 'Needs guidance', 'is_active' => true]);
        $peer = User::factory()->create(['role' => 'trainee', 'name' => 'Peer trainee', 'is_active' => true]);
        $notStarted = User::factory()->create(['role' => 'trainee', 'name' => 'Not started', 'is_active' => true]);
        $firstModule = $this->makeModule('support-one', 'Support module one', 1);
        $secondModule = $this->makeModule('support-two', 'Support module two', 2);
        $modules = [$firstModule, $secondModule];
        $scenarios = [];
        foreach ($modules as $module) {
            for ($number = 1; $number <= 5; $number++) {
                $scenarios[$module->id][] = $this->makeScenario($module, $module->slug.'-'.$number, $number);
            }
        }

        Carbon::setTestNow(now()->subDays(20));
        foreach ($modules as $module) {
            $this->recordAnswer($trainee, $scenarios[$module->id][0], false);
            for ($answer = 0; $answer < 4; $answer++) {
                $this->recordAnswer($trainee, $scenarios[$module->id][0], false);
            }
        }
        Carbon::setTestNow('2026-03-10 12:00:00');
        foreach ($modules as $module) {
            for ($answer = 0; $answer < 3; $answer++) {
                $this->recordAnswer($peer, $scenarios[$module->id][0], true);
            }
        }

        $attemptCount = Attempt::count();
        $auditCount = AuditLog::count();
        $response = $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/analytics/trainees-needing-support?range=30d')
            ->assertOk()
            ->assertJsonPath('not_started_count', 1)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.name', 'Needs guidance')
            ->assertJsonPath('data.0.overall_score', 0)
            ->assertJsonPath('data.0.unsuccessful_attempts', 10)
            ->assertJsonPath('data.0.completion_percent', 20)
            ->assertJsonPath('data.0.last_activity_at', '2026-02-18T12:00:00+00:00');

        $reasonKeys = array_column($response->json('data.0.reasons'), 'key');
        $this->assertEqualsCanonicalizing([
            'overall_below_threshold',
            'multiple_modules_below_threshold',
            'repeated_non_best_practice',
            'low_completion',
            'inactive',
        ], $reasonKeys);
        $this->assertSame($attemptCount, Attempt::count());
        $this->assertSame($auditCount, AuditLog::count());

        $this->getJson('/api/v1/admin/analytics/trainees-needing-support?range=30d&module_id='.$firstModule->id.'&reason=multiple_modules_below_threshold')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $trainee->id);

        $this->getJson('/api/v1/admin/analytics/trainees-needing-support?range=30d&not_started=1')
            ->assertOk()
            ->assertJsonPath('not_started_count', 1)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $notStarted->id)
            ->assertJsonPath('data.0.not_started', true);
    }

    public function test_question_difficulty_aggregates_active_options_and_retired_answers(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $module = $this->makeModule('difficulty-module', 'Difficulty module');
        $scenario = $this->makeScenario($module, 'difficulty-scenario', 1);
        $underMinimum = $this->makeScenario($module, 'difficulty-under-minimum', 2);
        $options = ScenarioOption::query()->where('scenario_id', $scenario->id)->orderBy('sort')->get();
        $retired = ScenarioOption::create([
            'scenario_id' => $scenario->id,
            'label' => 'Retired option wording',
            'is_best_practice' => true,
            'outcome_text' => 'Retired outcome.',
            'principle' => 'Retired principle',
            'sort' => 255,
            'retired_at' => now(),
        ]);
        ScenarioOption::create([
            'scenario_id' => $underMinimum->id,
            'label' => 'Unanswered retired option',
            'is_best_practice' => false,
            'outcome_text' => 'No selected answer.',
            'principle' => null,
            'sort' => 255,
            'retired_at' => now(),
        ]);

        $this->recordSelectedOption($trainee, $scenario, $options[0], 'Previous best wording');
        $this->recordSelectedOption($trainee, $scenario, $options[0]);
        $this->recordSelectedOption($trainee, $scenario, $options[1]);
        $this->recordSelectedOption($trainee, $scenario, $options[1]);
        $this->recordSelectedOption($trainee, $scenario, $options[2]);
        $this->recordSelectedOption($trainee, $scenario, $retired, null, false);
        for ($answer = 0; $answer < 4; $answer++) {
            $this->recordAnswer($trainee, $underMinimum, $answer === 0);
        }
        $adminUser = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->recordAnswer($adminUser, $scenario, false);

        $attemptCount = Attempt::count();
        $auditCount = AuditLog::count();
        $list = $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/analytics/question-difficulty?range=30d&module_id='.$module->id.'&level=foundation&sort=other_rate_desc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $scenario->id)
            ->assertJsonPath('data.0.answers', 6)
            ->assertJsonPath('data.0.best_practice_count', 2)
            ->assertJsonPath('data.0.other_answer_count', 4)
            ->assertJsonPath('data.0.best_practice_percent', 33.3)
            ->assertJsonPath('data.0.other_answer_percent', 66.7)
            ->assertJsonPath('data.0.snapshot_wording_differs_count', 1)
            ->assertJsonPath('data.0.options.0.answers', 2)
            ->assertJsonPath('data.0.options.0.percent', 33.3)
            ->assertJsonPath('data.0.options.3.answers', 0)
            ->assertJsonPath('data.0.options.4.label', 'Retired option')
            ->assertJsonPath('data.0.options.4.retired', true)
            ->assertJsonPath('data.0.options.4.is_best_practice', false)
            ->assertJsonPath('data.0.options.4.answers', 1)
            ->assertJsonPath('data.0.options.4.best_practice_answers', 0)
            ->assertJsonPath('data.0.options.4.other_answers', 1)
            ->assertJsonPath('data.0.options.4.percent', 16.7)
            ->assertJsonPath('data.1.answers', 4)
            ->assertJsonPath('data.1.enough_data', false)
            ->assertJsonPath('data.1.other_answer_percent', null);

        $this->assertCount(5, $list->json('data.0.options'));
        $this->assertCount(4, $list->json('data.1.options'));
        $detail = $this->getJson('/api/v1/admin/analytics/question-difficulty/'.$scenario->id.'?range=30d')
            ->assertOk()
            ->assertJsonPath('answers', 6)
            ->assertJsonPath('snapshot_wording_differs_count', 1)
            ->assertJsonPath('options.0.is_best_practice', true)
            ->assertJsonPath('options.0.option_id', $options[0]->id)
            ->assertJsonPath('options.0.answers', 2)
            ->assertJsonPath('options.0.percent', 33.3)
            ->assertJsonPath('options.3.answers', 0)
            ->assertJsonPath('options.4.option_id', 'retired')
            ->assertJsonPath('options.4.answers', 1)
            ->assertJsonPath('options.4.best_practice_answers', 0)
            ->assertJsonPath('options.4.other_answers', 1)
            ->assertJsonPath('options.4.percent', 16.7)
            ->assertJsonPath('options.0.outcome_text', 'Outcome for option 0')
            ->assertJsonPath('editor_url', '/admin/scenarios/'.$scenario->id.'/edit');

        $this->assertCount(5, $detail->json('options'));
        $this->assertSame(
            6,
            array_sum(array_column($list->json('data.0.options'), 'answers')),
        );
        $this->assertSame($module->id, $list->json('data.0.module_id'));
        $this->assertSame($attemptCount, Attempt::count());
        $this->assertSame($auditCount, AuditLog::count());
    }

    private function makeModule(string $slug, string $title, int $sort = 1): Module
    {
        return Module::create([
            'slug' => $slug,
            'title' => $title,
            'description' => $title,
            'sort' => $sort,
            'is_active' => true,
        ]);
    }

    private function makeScenario(Module $module, string $slug, int $number): Scenario
    {
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => $slug,
            'number' => $number,
            'title' => ucfirst(str_replace('-', ' ', $slug)),
            'summary' => 'Summary',
            'situation' => 'Private situation text used for admin detail.',
            'level' => 'foundation',
            'recommended_summary' => 'Recommended explanation.',
            'sort' => $number,
            'draft' => false,
        ]);
        for ($index = 0; $index < 4; $index++) {
            ScenarioOption::create([
                'scenario_id' => $scenario->id,
                'label' => 'Current option wording '.$index,
                'is_best_practice' => $index === 0,
                'outcome_text' => 'Outcome for option '.$index,
                'principle' => 'Principle '.$index,
                'sort' => $index + 1,
            ]);
        }

        return $scenario;
    }

    private function recordAnswer(User $user, Scenario $scenario, bool $best): void
    {
        $option = ScenarioOption::query()
            ->where('scenario_id', $scenario->id)
            ->where('is_best_practice', $best)
            ->firstOrFail();
        $this->recordSelectedOption($user, $scenario, $option);
    }

    private function recordSelectedOption(
        User $user,
        Scenario $scenario,
        ScenarioOption $option,
        ?string $snapshot = null,
        ?bool $storedBestPractice = null,
    ): void {
        Attempt::create([
            'user_id' => $user->id,
            'scenario_id' => $scenario->id,
            'scenario_option_id' => $option->id,
            'is_best_practice' => $storedBestPractice ?? $option->is_best_practice,
            'is_first_try' => true,
            'option_label_snapshot' => $snapshot ?? $option->label,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
