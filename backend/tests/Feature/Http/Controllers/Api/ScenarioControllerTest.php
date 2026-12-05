<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Attempt;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\User;
use Database\Seeders\KnowledgeSeeder;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScenarioControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_returns_only_four_active_options_without_answer_metadata(): void
    {
        $fixture = $this->makeScenarioFixture();

        $response = $this->actingAs($fixture['user'], 'web')
            ->getJson("/api/v1/scenarios/{$fixture['scenario']->slug}");

        $response->assertOk()
            ->assertJsonCount(4, 'options')
            ->assertJsonMissing(['label' => $fixture['retired']->label])
            ->assertJsonMissing(['is_best_practice' => true])
            ->assertJsonMissing(['outcome_text' => 'Correct outcome']);
        $returnedIds = collect($response->json('options'))->pluck('id')->sort()->values()->all();
        $expectedIds = collect([
            $fixture['first']->id,
            $fixture['correct']->id,
            $fixture['third']->id,
            $fixture['fourth']->id,
        ])->sort()->values()->all();
        $this->assertSame($expectedIds, $returnedIds);
    }

    public function test_answer_returns_the_active_option_outcome_and_persists_the_attempt(): void
    {
        $fixture = $this->makeScenarioFixture();

        $response = $this->actingAs($fixture['user'], 'web')
            ->postJson("/api/v1/scenarios/{$fixture['scenario']->slug}/answer", [
                'option_id' => $fixture['correct']->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('is_best_practice', true)
            ->assertJsonPath('outcome', 'Correct outcome');
        $this->assertDatabaseHas('attempts', [
            'scenario_id' => $fixture['scenario']->id,
            'scenario_option_id' => $fixture['correct']->id,
            'is_best_practice' => true,
        ]);
    }

    public function test_module_completion_is_reported_only_for_the_trainees_transition(): void
    {
        $fixture = $this->makeScenarioFixture();
        $module = $fixture['scenario']->module;
        $lastScenario = $this->makeScenario($module, 'test-scenario-last', 2);
        $draftScenario = $this->makeScenario($module, 'test-scenario-draft', 3, true);
        $otherTrainee = User::factory()->create(['role' => 'trainee']);
        Attempt::create([
            'user_id' => $otherTrainee->id,
            'scenario_id' => $lastScenario->id,
            'scenario_option_id' => $lastScenario->options()->first()->id,
            'is_best_practice' => true,
            'is_first_try' => true,
        ]);
        Attempt::create([
            'user_id' => $fixture['user']->id,
            'scenario_id' => $draftScenario->id,
            'scenario_option_id' => $draftScenario->options()->first()->id,
            'is_best_practice' => true,
            'is_first_try' => true,
        ]);

        $firstAnswer = $this->actingAs($fixture['user'], 'web')
            ->postJson("/api/v1/scenarios/{$fixture['scenario']->slug}/answer", [
                'option_id' => $fixture['first']->id,
            ])
            ->assertOk()
            ->assertJsonPath('module_completion.completed', 1)
            ->assertJsonPath('module_completion.total', 2)
            ->assertJsonPath('module_completion.module_just_completed', false);
        $firstAttempt = Attempt::findOrFail($firstAnswer->json('attempt_id'));
        $firstAttempt->update(['is_best_practice' => true]);

        $completion = $this->postJson("/api/v1/scenarios/{$lastScenario->slug}/answer", [
            'option_id' => $lastScenario->options()->where('is_best_practice', false)->firstOrFail()->id,
        ])->assertOk()
            ->assertJsonPath('module_completion.completed', 2)
            ->assertJsonPath('module_completion.total', 2)
            ->assertJsonPath('module_completion.module_just_completed', true)
            ->assertJsonPath('module_completion.best_practice_answers', 1)
            ->assertJsonPath('module_completion.answers', 2)
            ->assertJsonPath('module_completion.certificate_earned', true)
            ->assertJsonPath('module_completion.next_module.slug', null);

        $this->assertSame($fixture['user']->id, $firstAttempt->fresh()->user_id);
        $this->postJson("/api/v1/scenarios/{$lastScenario->slug}/answer", [
            'option_id' => $lastScenario->options()->where('is_best_practice', false)->firstOrFail()->id,
        ])->assertOk()
            ->assertJsonPath('module_completion.completed', 2)
            ->assertJsonPath('module_completion.total', 2)
            ->assertJsonPath('module_completion.module_just_completed', false);
        $this->assertSame(1, $completion->json('module_completion.best_practice_answers'));
    }

    public function test_new_published_scenario_makes_a_completed_module_incomplete_again(): void
    {
        $fixture = $this->makeScenarioFixture();
        $this->actingAs($fixture['user'], 'web');

        $this->postJson("/api/v1/scenarios/{$fixture['scenario']->slug}/answer", [
            'option_id' => $fixture['first']->id,
        ])->assertOk()
            ->assertJsonPath('module_completion.module_just_completed', true)
            ->assertJsonPath('module_completion.total', 1);

        $newScenario = $this->makeScenario($fixture['scenario']->module, 'added-after-completion', 2);

        $this->postJson("/api/v1/scenarios/{$fixture['scenario']->slug}/answer", [
            'option_id' => $fixture['first']->id,
        ])->assertOk()
            ->assertJsonPath('module_completion.completed', 1)
            ->assertJsonPath('module_completion.total', 2)
            ->assertJsonPath('module_completion.module_just_completed', false);

        $this->postJson("/api/v1/scenarios/{$newScenario->slug}/answer", [
            'option_id' => $newScenario->options()->first()->id,
        ])->assertOk()
            ->assertJsonPath('module_completion.completed', 2)
            ->assertJsonPath('module_completion.total', 2)
            ->assertJsonPath('module_completion.module_just_completed', true);
    }

    public function test_next_module_uses_alphabetical_active_incomplete_order_and_skips_archived(): void
    {
        $fixture = $this->makeScenarioFixture();
        $user = $fixture['user'];
        $alpha = $this->makeModule('alpha', 'Alpha module', 2);
        $alphaScenario = $this->makeScenario($alpha, 'alpha-first', 1);
        Attempt::create([
            'user_id' => $user->id,
            'scenario_id' => $alphaScenario->id,
            'scenario_option_id' => $alphaScenario->options()->first()->id,
            'is_best_practice' => false,
            'is_first_try' => true,
        ]);
        $archived = $this->makeModule('training-support', 'Training Support', 3, false);
        $archivedScenario = $this->makeScenario($archived, 'archived-module-scenario', 1);
        $zulu = $this->makeModule('zulu', 'Zulu module', 4);
        $zuluScenario = $this->makeScenario($zulu, 'zulu-first', 1);

        $this->actingAs($user, 'web')
            ->postJson("/api/v1/scenarios/{$fixture['scenario']->slug}/answer", [
                'option_id' => $fixture['first']->id,
            ])
            ->assertOk()
            ->assertJsonPath('module_completion.next_module.slug', $zulu->slug)
            ->assertJsonPath('module_completion.next_module.first_scenario.slug', $zuluScenario->slug);

        $this->assertDatabaseMissing('attempts', [
            'user_id' => $user->id,
            'scenario_id' => $archivedScenario->id,
        ]);
    }

    public function test_guests_cannot_submit_scenario_answers(): void
    {
        $fixture = $this->makeScenarioFixture();

        $this->postJson("/api/v1/scenarios/{$fixture['scenario']->slug}/answer", [
            'option_id' => $fixture['correct']->id,
        ])->assertUnauthorized();

        $this->assertDatabaseCount('attempts', 0);
    }

    public function test_training_modules_are_ordered_by_title_and_exclude_archived_modules(): void
    {
        $fixture = $this->makeScenarioFixture();
        $this->makeModule('alpha', 'alpha module', 2);
        $this->makeModule('archived', 'Bravo module', 3, false);
        $this->makeModule('zulu', 'Zulu module', 4);

        $this->actingAs($fixture['user'], 'web')
            ->getJson('/api/v1/modules')
            ->assertOk()
            ->assertJsonPath('0.title', 'alpha module')
            ->assertJsonPath('1.title', 'Test module')
            ->assertJsonPath('2.title', 'Zulu module')
            ->assertJsonMissing(['title' => 'Bravo module']);
    }

    public function test_answer_rejects_a_retired_option_without_creating_an_attempt(): void
    {
        $fixture = $this->makeScenarioFixture();

        $response = $this->actingAs($fixture['user'], 'web')
            ->postJson("/api/v1/scenarios/{$fixture['scenario']->slug}/answer", [
                'option_id' => $fixture['retired']->id,
            ]);

        $response->assertUnprocessable()
            ->assertJsonPath('errors.option_id.0', 'The selected option id is invalid.');
        $this->assertDatabaseCount('attempts', 0);
    }

    public function test_retired_option_with_a_visible_sort_is_not_shown_or_accepted(): void
    {
        $fixture = $this->makeScenarioFixture();
        $fixture['fourth']->update(['retired_at' => now()]);
        $replacement = ScenarioOption::create([
            'scenario_id' => $fixture['scenario']->id,
            'label' => 'Replacement fourth option',
            'is_best_practice' => false,
            'outcome_text' => 'Replacement outcome',
            'principle' => 'Accountability',
            'sort' => 4,
        ]);

        $this->actingAs($fixture['user'], 'web')
            ->getJson("/api/v1/scenarios/{$fixture['scenario']->slug}")
            ->assertOk()
            ->assertJsonCount(4, 'options')
            ->assertJsonMissing(['label' => $fixture['fourth']->label])
            ->assertJsonFragment(['id' => $replacement->id, 'label' => $replacement->label]);

        $this->postJson("/api/v1/scenarios/{$fixture['scenario']->slug}/answer", [
            'option_id' => $fixture['fourth']->id,
        ])->assertUnprocessable();
        $this->postJson("/api/v1/scenarios/{$fixture['scenario']->slug}/answer", [
            'option_id' => $replacement->id,
        ])->assertOk();
    }

    public function test_records_resolve_retired_options_without_snapshots(): void
    {
        $fixture = $this->makeScenarioFixture();
        Attempt::create([
            'user_id' => $fixture['user']->id,
            'scenario_id' => $fixture['scenario']->id,
            'scenario_option_id' => $fixture['retired']->id,
            'is_best_practice' => false,
            'is_first_try' => true,
        ]);

        $this->actingAs($fixture['user'], 'web')
            ->getJson('/api/v1/records')
            ->assertOk()
            ->assertJsonPath('attempts.0.option_label', $fixture['retired']->label)
            ->assertJsonPath('attempts.0.outcome', $fixture['retired']->outcome_text)
            ->assertJsonPath('attempts.0.first_try_best', false);
    }

    public function test_insert_missing_seeders_leave_retired_scenario_options_unchanged(): void
    {
        $module = Module::create([
            'slug' => 'integrity',
            'title' => 'Integrity',
            'description' => 'Integrity module.',
            'sort' => 1,
        ]);
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => 'int-01',
            'number' => 1,
            'title' => 'Integrity scenario',
            'summary' => 'Summary.',
            'situation' => 'Situation.',
            'level' => 'foundation',
            'recommended_summary' => 'Recommendation.',
            'sort' => 1,
            'draft' => true,
        ]);
        foreach (range(1, 3) as $position) {
            $scenario->options()->create([
                'label' => "Active option {$position}",
                'is_best_practice' => $position === 1,
                'outcome_text' => "Active outcome {$position}",
                'principle' => 'Integrity',
                'sort' => $position,
            ]);
        }
        $retired = $scenario->options()->create([
            'label' => 'Retired content preserved',
            'is_best_practice' => false,
            'outcome_text' => 'Historical outcome.',
            'principle' => 'Historical principle.',
            'sort' => 255,
            'retired_at' => now(),
        ]);

        app(ModuleSeeder::class)->run();
        app(ScenarioSeeder::class)->run();
        app(KnowledgeSeeder::class)->run();

        $this->assertDatabaseHas('scenario_options', [
            'id' => $retired->id,
            'scenario_id' => $scenario->id,
            'label' => 'Retired content preserved',
            'sort' => 255,
        ]);
        $this->assertNotNull($retired->fresh()->retired_at);
        $this->assertSame(4, $scenario->options()->count());
        $this->assertSame(3, $scenario->activeOptions()->count());
    }

    public function test_seeder_hides_a_retired_option_without_deleting_its_attempt(): void
    {
        $this->seed(ModuleSeeder::class);
        $module = Module::where('slug', 'integrity')->firstOrFail();
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => 'int-04',
            'number' => 4,
            'title' => 'Old borrowed fuel scenario',
            'summary' => 'Old summary.',
            'situation' => 'Old situation.',
            'level' => 'foundation',
            'recommended_summary' => 'Old recommendation.',
            'sort' => 4,
            'draft' => true,
        ]);
        $options = [];
        foreach (range(1, 4) as $position) {
            $options[$position] = ScenarioOption::create([
                'scenario_id' => $scenario->id,
                'label' => "Old option {$position}",
                'is_best_practice' => $position === 3,
                'outcome_text' => "Old outcome {$position}",
                'principle' => 'Integrity',
                'sort' => $position,
            ]);
        }
        $user = User::factory()->create();
        $attempt = Attempt::create([
            'user_id' => $user->id,
            'scenario_id' => $scenario->id,
            'scenario_option_id' => $options[4]->id,
            'is_best_practice' => false,
            'is_first_try' => true,
        ]);

        app(ScenarioSeeder::class)->run(true);

        $this->assertDatabaseHas('scenario_options', [
            'id' => $options[4]->id,
            'scenario_id' => $scenario->id,
            'sort' => 255,
        ]);
        $this->assertDatabaseHas('attempts', [
            'id' => $attempt->id,
            'scenario_option_id' => $options[4]->id,
        ]);
    }

    public function test_seeded_scenario_options_hide_answers_for_each_module(): void
    {
        $this->seedScenarioData();
        $user = User::factory()->create();
        $scenarioSlugs = [
            'integrity' => 'int-01',
            'accountability' => 'acc-01',
            'service' => 'ser-01',
            'professionalism' => 'pro-01',
            'courage' => 'cou-01',
        ];

        foreach ($scenarioSlugs as $moduleSlug => $scenarioSlug) {
            $scenario = Scenario::where('slug', $scenarioSlug)->firstOrFail();
            $options = $scenario->options()->whereBetween('sort', [1, 4])->get();
            $response = $this->actingAs($user, 'web')->getJson("/api/v1/scenarios/{$scenarioSlug}");

            $response->assertOk()
                ->assertJsonPath('module.slug', $moduleSlug)
                ->assertJsonCount(4, 'options')
                ->assertJsonMissing(['is_best_practice' => true]);
            $returnedIds = collect($response->json('options'))->pluck('id')->sort()->values()->all();
            $expectedIds = $options->pluck('id')->sort()->values()->all();
            expect($returnedIds)->toBe($expectedIds);
        }
    }

    public function test_seeded_scenario_display_order_can_vary_without_changing_scoring(): void
    {
        $this->seedScenarioData();
        $user = User::factory()->create();
        $scenario = Scenario::where('slug', 'int-01')->firstOrFail();
        $correct = $scenario->options()
            ->whereBetween('sort', [1, 4])
            ->where('is_best_practice', true)
            ->firstOrFail();
        $orders = [];

        foreach (range(1, 8) as $_) {
            $response = $this->actingAs($user, 'web')
                ->getJson('/api/v1/scenarios/int-01')
                ->assertOk()
                ->assertJsonCount(4, 'options');
            $orders[] = implode('-', collect($response->json('options'))->pluck('id')->all());
        }

        $this->assertGreaterThan(1, count(array_unique($orders)));

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/scenarios/int-01/answer', ['option_id' => $correct->id])
            ->assertOk()
            ->assertJsonPath('is_best_practice', true)
            ->assertJsonPath('outcome', $correct->outcome_text);
    }

    public function test_seeded_scenario_answers_return_the_selected_outcome_for_each_module(): void
    {
        $this->seedScenarioData();
        $user = User::factory()->create();
        $scenarioSlugs = ['int-01', 'acc-01', 'ser-01', 'pro-01', 'cou-01'];

        foreach ($scenarioSlugs as $scenarioSlug) {
            $scenario = Scenario::where('slug', $scenarioSlug)->firstOrFail();
            $correct = $scenario->options()
                ->whereBetween('sort', [1, 4])
                ->where('is_best_practice', true)
                ->firstOrFail();
            $response = $this->actingAs($user, 'web')->postJson(
                "/api/v1/scenarios/{$scenarioSlug}/answer",
                ['option_id' => $correct->id],
            );

            $response->assertOk()
                ->assertJsonPath('is_best_practice', true)
                ->assertJsonPath('outcome', $correct->outcome_text);
        }
    }

    /**
     * @return array{user: User, scenario: Scenario, first: ScenarioOption, correct: ScenarioOption, third: ScenarioOption, fourth: ScenarioOption, retired: ScenarioOption}
     */
    private function makeScenarioFixture(): array
    {
        $module = Module::create([
            'slug' => 'test-module',
            'title' => 'Test module',
            'description' => 'Test module description.',
            'sort' => 1,
        ]);
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => 'test-scenario',
            'number' => 1,
            'title' => 'Test scenario',
            'summary' => 'Test summary.',
            'situation' => 'Test situation.',
            'level' => 'foundation',
            'recommended_summary' => 'Recommended action.',
            'sort' => 1,
            'draft' => false,
        ]);
        $options = [];
        foreach ([
            1 => ['First option', false, 'First outcome'],
            2 => ['Correct option', true, 'Correct outcome'],
            3 => ['Third option', false, 'Third outcome'],
            4 => ['Fourth option', false, 'Fourth outcome'],
            255 => ['Retired option', true, 'Retired outcome'],
        ] as $position => [$label, $isBestPractice, $outcome]) {
            $options[$position] = ScenarioOption::create([
                'scenario_id' => $scenario->id,
                'label' => $label,
                'is_best_practice' => $isBestPractice,
                'outcome_text' => $outcome,
                'principle' => $isBestPractice ? 'Integrity' : 'Accountability',
                'sort' => $position,
                'retired_at' => $position === 255 ? now() : null,
            ]);
        }

        return [
            'user' => User::factory()->create(),
            'scenario' => $scenario,
            'first' => $options[1],
            'correct' => $options[2],
            'third' => $options[3],
            'fourth' => $options[4],
            'retired' => $options[255],
        ];
    }

    private function seedScenarioData(): void
    {
        $this->seed(ModuleSeeder::class);
        $this->seed(ScenarioSeeder::class);
        Scenario::whereIn('slug', ['int-01', 'acc-01', 'ser-01', 'pro-01', 'cou-01'])
            ->update(['draft' => false]);
    }

    private function makeScenario(Module $module, string $slug, int $number, bool $draft = false): Scenario
    {
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => $slug,
            'number' => $number,
            'title' => ucfirst(str_replace('-', ' ', $slug)),
            'summary' => 'Scenario summary.',
            'situation' => 'Scenario situation.',
            'level' => 'foundation',
            'recommended_summary' => 'Recommended action.',
            'sort' => $number,
            'draft' => $draft,
        ]);
        foreach (range(1, 4) as $position) {
            $scenario->options()->create([
                'label' => "Option {$position} for {$slug}",
                'is_best_practice' => $position === 1,
                'outcome_text' => "Outcome {$position}.",
                'principle' => 'Integrity',
                'sort' => $position,
            ]);
        }

        return $scenario;
    }

    private function makeModule(string $slug, string $title, int $sort, bool $active = true): Module
    {
        return Module::create([
            'slug' => $slug,
            'title' => $title,
            'description' => $title,
            'sort' => $sort,
            'is_active' => $active,
        ]);
    }
}
