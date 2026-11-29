<?php

namespace Database\Seeders;

use App\Models\Module;
use App\Models\Scenario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ScenarioSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (['integrity', 'accountability', 'service', 'professionalism', 'courage'] as $slug) {
                $path = database_path("seed-data/scenarios/{$slug}.json");
                if (! file_exists($path)) {
                    $this->command?->warn("No file for module: {$slug}");

                    continue;
                }

                $module = Module::where('slug', $slug)->firstOrFail();
                $items = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

                foreach ($items as $i => $s) {
                    $scenario = Scenario::updateOrCreate(
                        ['slug' => $s['slug']],
                        [
                            'module_id' => $module->getKey(),
                            'number' => $s['number'],
                            'title' => $s['title'],
                            'summary' => $s['summary'],
                            'situation' => $s['situation'],
                            'level' => strtolower($s['level']),
                            'recommended_summary' => $s['recommended_summary'],
                            'sort' => $i + 1,
                            'draft' => $s['draft'] ?? true,
                        ]
                    );

                    foreach ($s['options'] as $j => $o) {
                        $scenario->options()->updateOrCreate(
                            ['sort' => $j + 1],
                            [
                                'label' => $o['label'],
                                'is_best_practice' => $o['best'],
                                'outcome_text' => $o['outcome'],
                                'principle' => $o['principle'] ?? null,
                            ]
                        );
                    }
                }
            }
        });
    }
}
