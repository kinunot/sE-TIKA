<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Certificate;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAnalyticsOverviewTest extends TestCase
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

    public function test_guests_and_trainees_are_rejected_and_range_is_validated(): void
    {
        $this->getJson('/api/v1/admin/analytics/overview?range=30d')->assertUnauthorized();

        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $this->actingAs($trainee, 'web')
            ->getJson('/api/v1/admin/analytics/overview?range=30d')
            ->assertForbidden();
    }

    public function test_admin_range_is_validated(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/analytics/overview?range=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('range');
    }

    public function test_overview_aggregates_real_metrics_and_excludes_admin_and_ineligible_scenarios_from_completion(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $first = User::factory()->create(['role' => 'trainee', 'name' => 'Avery One', 'is_active' => true]);
        $second = User::factory()->create(['role' => 'trainee', 'name' => 'Bailey Two', 'is_active' => true]);
        User::factory()->create(['role' => 'trainee', 'name' => 'Casey Three', 'is_active' => true]);

        $activeModule = Module::create([
            'slug' => 'analytics-active',
            'title' => 'Ethics',
            'description' => 'Active module',
            'sort' => 1,
            'is_active' => true,
        ]);
        $archivedModule = Module::create([
            'slug' => 'analytics-archived',
            'title' => 'Archived',
            'description' => 'Archived module',
            'sort' => 2,
            'is_active' => false,
        ]);

        $publishedOne = $this->makeScenario($activeModule, 'published-one', 1, false);
        $publishedTwo = $this->makeScenario($activeModule, 'published-two', 2, false);
        $draft = $this->makeScenario($activeModule, 'draft-only', 3, true);
        $archivedScenario = $this->makeScenario($archivedModule, 'archived-scenario', 1, false);

        $this->recordAttempt($first, $publishedOne, true);
        $this->recordAttempt($first, $publishedOne, false);
        $this->recordAttempt($first, $publishedTwo, true);
        $this->recordAttempt($second, $publishedOne, true);
        $this->recordAttempt($second, $publishedOne, false);
        $this->recordAttempt($second, $publishedOne, false);
        $this->recordAttempt($second, $draft, false);
        $this->recordAttempt($first, $archivedScenario, true);
        $this->recordAttempt($admin, $publishedTwo, true);
        Certificate::create([
            'user_id' => $first->id,
            'module_id' => $activeModule->id,
            'earned_at' => now()->subHour(),
            'certificate_number' => 'ANALYTICS-TEST-1',
        ]);

        $attemptCount = Attempt::count();
        $auditCount = DB::table('audit_logs')->count();
        $response = $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/analytics/overview?range=7d')
            ->assertOk()
            ->assertJsonPath('stats.total_trainees.value', 3)
            ->assertJsonPath('stats.active_trainees.value', 2)
            ->assertJsonPath('stats.attempts.value', 8)
            ->assertJsonPath('stats.average_performance.value', 50)
            ->assertJsonPath('stats.certificates_earned.value', 1)
            ->assertJsonPath('modules.0.title', 'Ethics')
            ->assertJsonPath('modules.0.published_scenarios', 2)
            ->assertJsonPath('modules.0.answers', 7)
            ->assertJsonPath('modules.0.score', 42.9)
            ->assertJsonPath('modules.0.completion', 75)
            ->assertJsonPath('modules.0.incorrect_rate', 57.1)
            ->assertJsonPath('modules.0.below_target_count', 2)
            ->assertJsonPath('modules.0.below_target_percent', 100)
            ->assertJsonPath('modules.0.classification', 'Requires attention')
            ->assertJsonPath('modules.0.enough_data', true)
            ->assertJsonPath('trend.6.score', 50)
            ->assertJsonPath('trend.6.answers', 8)
            ->assertJsonPath('distribution.total_trainees', 3)
            ->assertJsonPath('distribution.not_enough_data_count', 1)
            ->assertJsonPath('distribution.categories.2.count', 1)
            ->assertJsonPath('distribution.categories.3.count', 1)
            ->assertJsonPath('top_performers.0.id', $first->id)
            ->assertJsonPath('top_performers.0.score', 75);

        $this->assertArrayNotHasKey('change_percent', $response->json('stats.average_performance'));
        $this->assertCount(1, $response->json('modules'));
        $this->assertSame($attemptCount, Attempt::count());
        $this->assertSame($auditCount, DB::table('audit_logs')->count());
        $this->assertNotContains($admin->id, array_column($response->json('top_performers'), 'id'));
        $this->assertNotContains($admin->id, array_column($response->json('distribution.categories.0.members'), 'id'));
    }

    public function test_not_enough_data_is_not_reported_as_zero_percent(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $module = Module::create([
            'slug' => 'analytics-minimum',
            'title' => 'Minimum data',
            'description' => 'Minimum data module',
            'sort' => 1,
            'is_active' => true,
        ]);
        $scenario = $this->makeScenario($module, 'minimum-data-scenario', 1, false);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->recordAttempt($trainee, $scenario, true);
        }

        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/analytics/overview?range=30d')
            ->assertOk()
            ->assertJsonPath('stats.average_performance.value', null)
            ->assertJsonPath('distribution.enough_data', false)
            ->assertJsonPath('distribution.not_enough_data_count', 2)
            ->assertJsonPath('modules.0.score', null)
            ->assertJsonPath('modules.0.classification', 'Not enough data')
            ->assertJsonPath('top_performers', []);
    }

    private function makeScenario(Module $module, string $slug, int $number, bool $draft): Scenario
    {
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => $slug,
            'number' => $number,
            'title' => ucfirst(str_replace('-', ' ', $slug)),
            'summary' => 'Summary',
            'situation' => 'Situation',
            'level' => 'foundation',
            'recommended_summary' => 'Recommendation',
            'sort' => $number,
            'draft' => $draft,
        ]);
        ScenarioOption::create([
            'scenario_id' => $scenario->id,
            'label' => 'Best option',
            'is_best_practice' => true,
            'outcome_text' => 'Outcome',
            'sort' => 1,
        ]);
        ScenarioOption::create([
            'scenario_id' => $scenario->id,
            'label' => 'Other option',
            'is_best_practice' => false,
            'outcome_text' => 'Outcome',
            'sort' => 2,
        ]);

        return $scenario;
    }

    private function recordAttempt(User $user, Scenario $scenario, bool $best): void
    {
        $option = ScenarioOption::where('scenario_id', $scenario->id)
            ->where('is_best_practice', $best)
            ->firstOrFail();
        Attempt::create([
            'user_id' => $user->id,
            'scenario_id' => $scenario->id,
            'scenario_option_id' => $option->id,
            'is_best_practice' => $best,
            'is_first_try' => true,
            'created_at' => now()->subMinutes(20),
            'updated_at' => now()->subMinutes(20),
        ]);
    }
}
