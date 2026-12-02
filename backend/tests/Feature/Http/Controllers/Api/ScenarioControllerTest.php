<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Attempt;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\User;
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
            255 => ['Retired option', false, 'Retired outcome'],
        ] as $position => [$label, $isBestPractice, $outcome]) {
            $options[$position] = ScenarioOption::create([
                'scenario_id' => $scenario->id,
                'label' => $label,
                'is_best_practice' => $isBestPractice,
                'outcome_text' => $outcome,
                'principle' => $isBestPractice ? 'Integrity' : 'Accountability',
                'sort' => $position,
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
}
