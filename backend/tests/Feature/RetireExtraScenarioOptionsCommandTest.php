<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\AuditLog;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RetireExtraScenarioOptionsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_dry_run_reports_candidates_without_writing(): void
    {
        $fixture = $this->makeScenarioFixture();
        $attempt = Attempt::create([
            'user_id' => $fixture['user']->id,
            'scenario_id' => $fixture['scenario']->id,
            'scenario_option_id' => $fixture['extra']->id,
            'is_best_practice' => false,
            'is_first_try' => true,
        ]);
        $auditCount = AuditLog::count();

        $this->artisan('scenarios:retire-extra-options')
            ->expectsOutputToContain('DRY RUN: no rows will be changed.')
            ->expectsOutputToContain('Affected scenarios: 1')
            ->expectsOutputToContain('Candidates with attempts: 1 scenario(s), 1 attempt(s).')
            ->expectsOutputToContain('Option ID')
            ->expectsOutputToContain((string) $fixture['extra']->id)
            ->assertExitCode(0);

        $this->assertNull($fixture['extra']->fresh()->retired_at);
        $this->assertSame($auditCount, AuditLog::count());
        $this->assertDatabaseHas('attempts', [
            'id' => $attempt->id,
            'scenario_option_id' => $fixture['extra']->id,
        ]);
        $this->assertSame(5, $fixture['scenario']->options()->count());
    }

    public function test_dry_run_lists_flagged_extra_separately_when_visible_four_have_one_best_answer(): void
    {
        $fixture = $this->makeScenarioFixture(extraIsBestPractice: true);
        $attempt = Attempt::create([
            'user_id' => $fixture['user']->id,
            'scenario_id' => $fixture['scenario']->id,
            'scenario_option_id' => $fixture['extra']->id,
            'is_best_practice' => false,
            'is_first_try' => true,
        ]);

        $this->artisan('scenarios:retire-extra-options')
            ->expectsOutputToContain('Unresolved scenarios: 0')
            ->expectsOutputToContain('Resolved stale best-practice flags: 1')
            ->expectsOutputToContain('Retired option is flagged best-practice but the visible four have exactly one:')
            ->assertExitCode(0);

        $this->assertNull($fixture['extra']->fresh()->retired_at);
        $this->assertSame(false, $attempt->fresh()->is_best_practice);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_apply_retires_flagged_extra_without_changing_attempt_scoring_or_row_data(): void
    {
        $fixture = $this->makeScenarioFixture(extraIsBestPractice: true);
        $attempt = Attempt::create([
            'user_id' => $fixture['user']->id,
            'scenario_id' => $fixture['scenario']->id,
            'scenario_option_id' => $fixture['extra']->id,
            'is_best_practice' => false,
            'is_first_try' => true,
        ]);
        $prompt = 'Retire 1 extra scenario option(s)? Historical attempts will be preserved.';

        $this->artisan('scenarios:retire-extra-options', ['--apply' => true])
            ->expectsConfirmation($prompt, 'yes')
            ->expectsOutputToContain('Retired options: 1')
            ->assertExitCode(0);

        $retiredAt = $fixture['extra']->fresh()->retired_at;
        $this->assertNotNull($retiredAt);
        $this->assertSame(4, $fixture['scenario']->activeOptions()->count());
        $this->assertSame('Retired extra option', $fixture['extra']->fresh()->label);
        $this->assertTrue($fixture['extra']->fresh()->is_best_practice);
        $this->assertDatabaseHas('attempts', [
            'id' => $attempt->id,
            'scenario_option_id' => $fixture['extra']->id,
            'is_best_practice' => false,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'scenario_options.retirement_run',
            'entity_type' => 'scenario_option_retirement',
        ]);
        $this->assertSame(
            'Retired extra option',
            $this->actingAs($fixture['user'], 'web')
                ->getJson('/api/v1/records')
                ->assertOk()
                ->json('attempts.0.option_label'),
        );
        $this->assertFalse($this->getJson('/api/v1/records')
            ->assertOk()
            ->json('attempts.0.first_try_best'));
        $this->assertFalse($attempt->fresh()->is_best_practice);

        $this->artisan('scenarios:retire-extra-options', ['--apply' => true])
            ->expectsConfirmation('Retire 0 extra scenario option(s)? Historical attempts will be preserved.', 'yes')
            ->expectsOutputToContain('Retired options: 0')
            ->assertExitCode(0);

        $this->assertSame($retiredAt->toDateTimeString(), $fixture['extra']->fresh()->retired_at->toDateTimeString());
        $this->assertSame(2, AuditLog::where('action', 'scenario_options.retirement_run')->count());
        $this->assertSame(4, $fixture['scenario']->activeOptions()->count());
    }

    public function test_apply_refuses_when_visible_four_have_zero_or_two_best_answers(): void
    {
        foreach ([
            'zero' => [],
            'two' => [1, 2],
        ] as $suffix => $bestPracticeSorts) {
            $fixture = $this->makeScenarioFixture(
                visibleBestPracticeSorts: $bestPracticeSorts,
                suffix: '-'.$suffix,
            );

            $this->artisan('scenarios:retire-extra-options', ['--apply' => true])
                ->expectsOutputToContain('the visible four must have exactly one best-practice option')
                ->expectsOutputToContain('no changes were made')
                ->assertExitCode(1);

            $this->assertNull($fixture['extra']->fresh()->retired_at);
            $this->assertSame(5, $fixture['scenario']->activeOptions()->count());
        }

        $this->assertSame(0, AuditLog::count());
    }

    /**
     * @return array{scenario: Scenario, extra: ScenarioOption, visible_best: ScenarioOption, user: User}
     */
    private function makeScenarioFixture(
        bool $extraIsBestPractice = false,
        array $visibleBestPracticeSorts = [2],
        string $suffix = '',
    ): array
    {
        $module = Module::create([
            'slug' => 'retirement-module'.$suffix,
            'title' => 'Retirement module',
            'description' => 'A module used in option retirement tests.',
            'sort' => 1,
            'is_active' => true,
        ]);
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => 'retirement-scenario'.$suffix,
            'number' => 1,
            'title' => 'Retirement scenario',
            'summary' => 'A complete summary.',
            'situation' => 'A complete situation.',
            'level' => 'foundation',
            'recommended_summary' => 'A recommendation.',
            'sort' => 1,
            'draft' => false,
        ]);
        foreach (range(1, 4) as $sort) {
            $scenario->options()->create([
                'label' => "Visible option {$sort}",
                'is_best_practice' => \in_array($sort, $visibleBestPracticeSorts, true),
                'outcome_text' => "Outcome {$sort}.",
                'principle' => 'Integrity',
                'sort' => $sort,
            ]);
        }
        $extra = $scenario->options()->create([
            'label' => 'Retired extra option',
            'is_best_practice' => $extraIsBestPractice,
            'outcome_text' => 'Historical outcome.',
            'principle' => 'Historical principle.',
            'sort' => 255,
        ]);
        $visibleBest = $scenario->activeOptions()
            ->whereIn('sort', $visibleBestPracticeSorts)
            ->first();

        return [
            'scenario' => $scenario,
            'extra' => $extra,
            'visible_best' => $visibleBest,
            'user' => User::factory()->create(['role' => 'trainee', 'is_active' => true]),
        ];
    }
}
