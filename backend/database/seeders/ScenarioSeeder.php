<?php

namespace Database\Seeders;

use App\Models\Module;
use App\Models\Scenario;
use Illuminate\Database\Seeder;

class ScenarioSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['integrity', 'accountability', 'service', 'professionalism', 'courage'] as $slug) {
            $path = database_path("seed-data/scenarios/{$slug}.json");
            if (!file_exists($path)) {
                $this->command?->warn("No file for module: {$slug}");
                continue;
            }

            $module = Module::where('slug', $slug)->firstOrFail();
            $items = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

            foreach ($items as $i => $s) {
                $scenario = Scenario::updateOrCreate(
                    ['slug' => $s['slug']],
                    [
                        'module_id' => $module->id,
                        'number' => $s['number'],
                        'title' => $s['title'],
                        'summary' => $s['summary'],
                        'situation' => $s['situation'],
                        'level' => $s['level'],
                        'recommended_summary' => $s['recommended_summary'],
                        'sort' => $i + 1,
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

                // Remove options that no longer exist (e.g. you went from 4 to 3).
                $scenario->options()->where('sort', '>', count($s['options']))->delete();
            }
        }
    }
}