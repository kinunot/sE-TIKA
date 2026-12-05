<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProgressService
{
    /** Distinct scenarios the user has attempted at least once. */
    public function completedCount(User $user): int
    {
        return Attempt::where('user_id', $user->id)->distinct()->count('scenario_id');
    }

    /** @return Collection<int,int>  module_id => distinct scenarios done */
    public function moduleCounts(User $user): Collection
    {
        return Attempt::where('attempts.user_id', $user->id)
            ->join('scenarios', 'scenarios.id', '=', 'attempts.scenario_id')
            ->join('modules', 'modules.id', '=', 'scenarios.module_id')
            ->where('modules.is_active', true)
            ->where('scenarios.draft', false)
            ->selectRaw('scenarios.module_id, COUNT(DISTINCT attempts.scenario_id) AS done')
            ->groupBy('scenarios.module_id')
            ->pluck('done', 'module_id');
    }

    /**
     * Module completion and answer-based scoring for one trainee.
     *
     * @return array{completed: int, total: int, best_practice_answers: int, answers: int}
     */
    public function moduleCompletionSummary(User $user, Module $module): array
    {
        $total = $module->is_active
            ? Scenario::query()
                ->where('module_id', $module->id)
                ->where('draft', false)
                ->count()
            : 0;

        $summary = DB::table('attempts')
            ->join('scenarios', 'scenarios.id', '=', 'attempts.scenario_id')
            ->join('modules', 'modules.id', '=', 'scenarios.module_id')
            ->where('attempts.user_id', $user->id)
            ->where('scenarios.module_id', $module->id)
            ->where('modules.is_active', true)
            ->where('scenarios.draft', false)
            ->selectRaw(
                'COUNT(DISTINCT scenarios.id) as completed, COUNT(*) as answers, '
                .'COALESCE(SUM(CASE WHEN attempts.is_best_practice = 1 THEN 1 ELSE 0 END), 0) as best_practice_answers',
            )
            ->first();

        return [
            'completed' => (int) ($summary->completed ?? 0),
            'total' => $total,
            'best_practice_answers' => (int) ($summary->best_practice_answers ?? 0),
            'answers' => (int) ($summary->answers ?? 0),
        ];
    }

    /**
     * Active modules in the same locale-aware alphabetical order used by trainee training.
     *
     * @return Collection<int, Module>
     */
    public function activeModulesAlphabetically(): Collection
    {
        $modules = Module::query()
            ->where('is_active', true)
            ->withCount(['scenarios' => fn ($query) => $query->where('draft', false)])
            ->get();

        $collator = class_exists(\Collator::class)
            ? \Collator::create((string) config('app.locale'))
            : null;

        return $modules->sort(function (Module $left, Module $right) use ($collator): int {
            $comparison = $collator
                ? $collator->compare($left->title, $right->title)
                : mb_strtolower($left->title) <=> mb_strtolower($right->title);

            return $comparison ?: ($left->slug <=> $right->slug);
        })->values();
    }

    /**
     * Find the next active module, alphabetically after the current one and wrapping around,
     * that still has an unanswered published scenario for this trainee.
     */
    public function nextIncompleteModule(User $user, Module $current): ?array
    {
        $modules = $this->activeModulesAlphabetically();
        if ($modules->isEmpty()) {
            return null;
        }

        $currentIndex = $modules->search(fn (Module $module) => $module->id === $current->id);
        for ($step = 1; $step <= $modules->count(); $step++) {
            $index = $currentIndex === false
                ? $step - 1
                : ($currentIndex + $step) % $modules->count();
            $module = $modules->get($index);
            if ($module->scenarios_count === 0) {
                continue;
            }

            $scenario = Scenario::query()
                ->where('module_id', $module->id)
                ->where('draft', false)
                ->whereNotExists(function ($query) use ($user) {
                    $query->selectRaw('1')
                        ->from('attempts')
                        ->whereColumn('attempts.scenario_id', 'scenarios.id')
                        ->where('attempts.user_id', $user->id);
                })
                ->orderBy('sort')
                ->first(['slug', 'title']);

            if ($scenario) {
                return [
                    'slug' => $module->slug,
                    'title' => $module->title,
                    'first_scenario' => [
                        'slug' => $scenario->slug,
                        'title' => $scenario->title,
                    ],
                ];
            }
        }

        return null;
    }

    /** Scenarios where the user's FIRST attempt was the recommended option. */
    public function firstTryBest(User $user): int
    {
        return Attempt::where('user_id', $user->id)
            ->where('is_first_try', true)
            ->where('is_best_practice', true)
            ->count();
    }

    /**
     * Next unanswered scenario: same module first, then any other module in order.
     * Returns null when everything has been attempted.
     */
    public function nextScenario(User $user, ?Scenario $current = null): ?Scenario
    {
        $done = Attempt::where('user_id', $user->id)->pluck('scenario_id');

        $base = Scenario::query()
            ->whereNotIn('scenarios.id', $done)
            ->join('modules', 'modules.id', '=', 'scenarios.module_id')
            ->where('modules.is_active', true)
            ->where('scenarios.draft', false)
            ->select('scenarios.*')
            ->orderBy('modules.sort')
            ->orderBy('scenarios.sort');

        if ($current) {
            $sameModule = (clone $base)->where('scenarios.module_id', $current->module_id)->first();
            if ($sameModule) {
                return $sameModule;
            }
        }

        return $base->first();
    }
}
