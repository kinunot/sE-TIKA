<?php

namespace Database\Seeders;

use App\Models\Module;
use App\Models\Scenario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ScenarioSeeder extends Seeder
{
    public function run(bool $overwrite = false): void
    {
        DB::transaction(function () use ($overwrite) {
            foreach (['integrity', 'accountability', 'service', 'professionalism', 'courage'] as $slug) {
                $path = database_path("seed-data/scenarios/{$slug}.json");
                if (! file_exists($path)) {
                    $this->command?->warn("No file for module: {$slug}");

                    continue;
                }

                $module = Module::where('seed_key', 'module:'.$slug)->first()
                    ?? Module::where('slug', $slug)->firstOrFail();
                $items = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

                foreach ($items as $i => $s) {
                    $seedKey = 'scenario:'.$s['slug'];
                    $values = [
                        'seed_key' => $seedKey,
                        'module_id' => $module->getKey(),
                        'slug' => $s['slug'],
                        'number' => $s['number'],
                        'title' => $s['title'],
                        'summary' => $s['summary'],
                        'situation' => $s['situation'],
                        'level' => strtolower($s['level']),
                        'recommended_summary' => $s['recommended_summary'],
                        'sort' => $i + 1,
                        'draft' => $s['draft'] ?? true,
                    ];
                    $scenario = Scenario::where('seed_key', $seedKey)->first()
                        ?? Scenario::where('slug', $s['slug'])->first();

                    if (! $scenario) {
                        $scenario = Scenario::create($values);
                    } elseif ($overwrite) {
                        $scenario->update($values);
                    }

                    foreach ($s['options'] as $j => $o) {
                        $position = $j + 1;
                        $optionValues = [
                            'label' => $o['label'],
                            'is_best_practice' => $o['best'],
                            'outcome_text' => $o['outcome'],
                            'principle' => $o['principle'] ?? null,
                        ];
                        $option = $scenario->activeOptions()->where('sort', $position)->first();

                        if ($option && $overwrite && $position === 4
                            && DB::table('attempts')->where('scenario_option_id', $option->getKey())->exists()) {
                            $option->update(['sort' => 255]);
                            $option = null;
                        }

                        if ($option) {
                            if ($overwrite) {
                                $option->update($optionValues);
                            }
                        } else {
                            if ($scenario->options()->whereNotNull('retired_at')->exists()) {
                                continue;
                            }
                            $scenario->options()->create($optionValues + ['sort' => $position]);
                        }
                    }

                    if ($overwrite) {
                        $scenario->activeOptions()
                            ->where('sort', '>', count($s['options']))
                            ->update(['sort' => 255]);
                    }
                }
            }
        });
    }
}
