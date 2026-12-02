<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Certificate;
use App\Models\KnowledgeResult;
use App\Models\Module;
use App\Models\Reflection;
use App\Models\Scenario;
use App\Models\User;
use App\Models\UserAchievement;

class SummaryController extends Controller
{
    public function __invoke()
    {
        $perModule = Attempt::join('scenarios', 'scenarios.id', '=', 'attempts.scenario_id')
            ->selectRaw('scenarios.module_id, COUNT(*) AS attempts, COUNT(DISTINCT attempts.user_id) AS participants')
            ->groupBy('scenarios.module_id')
            ->get()
            ->keyBy('module_id');

        return [
            'trainees' => User::where('role', 'trainee')->count(),
            'active_trainees' => User::where('role', 'trainee')->where('is_active', true)->count(),
            'scenarios' => Scenario::count(),
            'attempts' => Attempt::count(),
            'average_performance' => (int) round(Attempt::count() ? Attempt::where('is_best_practice', true)->count() * 100 / Attempt::count() : 0),
            'pending_reflections' => Reflection::where('reviewed', false)->count(),
            'achievements_earned' => UserAchievement::count(),
            'certificates_earned' => Certificate::count(),
            'modules' => Module::withCount('scenarios')->orderBy('sort')->get()->map(fn ($m) => [
                'title' => $m->title,
                'scenarios' => $m->scenarios_count,
                'attempts' => (int) ($perModule[$m->id]->attempts ?? 0),
                'participants' => (int) ($perModule[$m->id]->participants ?? 0),
            ]),
            'knowledge' => [
                'completed' => KnowledgeResult::whereNotNull('completed_at')->count(),
                'average_percent' => (int) round(
                    KnowledgeResult::whereNotNull('completed_at')
                        ->selectRaw('AVG(score * 100.0 / total) AS avg')->value('avg') ?? 0
                ),
            ],
        ];
    }
}
