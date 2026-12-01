<?php

namespace Tests\Feature\Translations;

use App\Models\Attempt;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\User;
use Database\Seeders\KnowledgeSeeder;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportTranslationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_is_idempotent_and_does_not_change_attempts_or_option_ids(): void
    {
        $this->seed([ModuleSeeder::class, ScenarioSeeder::class, KnowledgeSeeder::class]);
        $scenario = Scenario::where('slug', 'int-01')->firstOrFail();
        $option = ScenarioOption::where('scenario_id', $scenario->id)->where('sort', 2)->firstOrFail();
        $user = User::factory()->create();
        $attempt = Attempt::create([
            'user_id' => $user->id,
            'scenario_id' => $scenario->id,
            'scenario_option_id' => $option->id,
            'is_best_practice' => $option->is_best_practice,
            'is_first_try' => true,
        ]);
        $englishTitle = $scenario->title;
        $originalOptionId = $option->id;

        $this->artisan('translations:import')->assertExitCode(0);
        $createdAt = DB::table('scenario_translations')
            ->where('scenario_id', $scenario->id)->value('created_at');
        $this->artisan('translations:import')->assertExitCode(0);

        $this->assertSame($englishTitle, $scenario->fresh()->title);
        $this->assertSame($originalOptionId, $option->fresh()->id);
        $this->assertDatabaseHas('attempts', [
            'id' => $attempt->id,
            'scenario_option_id' => $originalOptionId,
            'is_best_practice' => true,
        ]);
        $this->assertSame(1, Attempt::count());
        $this->assertSame(
            $createdAt,
            DB::table('scenario_translations')->where('scenario_id', $scenario->id)->value('created_at'),
        );
        $this->assertSame(5, DB::table('module_translations')->count());
        $this->assertSame(100, DB::table('scenario_translations')->count());
        $this->assertSame(400, DB::table('scenario_option_translations')->count());
        $this->assertSame(
            0,
            DB::table('scenario_option_translations')
                ->join('scenario_options', 'scenario_options.id', '=', 'scenario_option_translations.scenario_option_id')
                ->where('scenario_options.sort', 255)
                ->count(),
        );
        $this->assertSame(8, DB::table('knowledge_question_translations')->count());
        $this->assertSame(32, DB::table('knowledge_option_translations')->count());
        $this->assertSame(13, DB::table('achievement_translations')->count());
        $this->assertSame(5, Module::count());
    }
}
