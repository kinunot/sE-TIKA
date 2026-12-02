<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\KnowledgeQuestion;
use App\Models\KnowledgeResult;
use App\Models\Reflection;
use App\Models\Scenario;
use App\Services\ProgressService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ProgressService $progress)
    {
        $user = $request->user();
        $done = $progress->completedCount($user);
        $reflections = Reflection::where('user_id', $user->id)->count();
        $next = $progress->nextScenario($user);

        $nextPayload = null;
        if ($next) {
            $next->load('module');
            // Overall position across modules, e.g. "Scenario 22".
            $position = Scenario::join('modules', 'modules.id', '=', 'scenarios.module_id')
                ->where(function ($q) use ($next) {
                    $q->where('modules.sort', '<', $next->module->sort)
                        ->orWhere(function ($q2) use ($next) {
                            $q2->where('modules.sort', $next->module->sort)
                                ->where('scenarios.sort', '<=', $next->sort);
                        });
                })->count();

            $nextPayload = [
                'slug' => $next->slug,
                'position' => $position,
                'title' => $next->title,
                'module' => $next->module->title,
            ];
        }

        $milestone = collect([10, 25, 50, 100])->first(fn ($m) => $m > $done);
        $lastResult = KnowledgeResult::where('user_id', $user->id)
            ->whereNotNull('completed_at')->latest('completed_at')->first();

        return [
            'attempts_total' => $done,
            'scenario_total' => Scenario::where('draft', false)
                ->whereHas('module', fn ($query) => $query->where('is_active', true))
                ->count(),
            'last_attempt_at' => Attempt::where('user_id', $user->id)->latest()->value('created_at'),
            'first_try_best' => $progress->firstTryBest($user),
            'reflections_saved' => $reflections,
            'waiting_for_reflection' => max(0, $done - $reflections),
            'next' => $nextPayload,
            'milestone' => $milestone ? ['target' => $milestone, 'to_go' => $milestone - $done] : null,
            'modules' => app(ModuleController::class)->index($request, $progress),
            'knowledge' => [
                'questions' => KnowledgeQuestion::where('is_active', true)
                    ->where(fn ($query) => $query->whereNull('module_id')->orWhereHas('module', fn ($module) => $module->where('is_active', true)))
                    ->count(),
                'last' => $lastResult ? "{$lastResult->score} of {$lastResult->total}" : null,
            ],
        ];
    }
}
