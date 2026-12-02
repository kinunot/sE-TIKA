<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Support\Collection;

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
