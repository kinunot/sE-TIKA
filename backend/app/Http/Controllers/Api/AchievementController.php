<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeResult;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\UserAchievement;
use App\Services\AchievementService;
use App\Services\ProgressService;
use Illuminate\Http\Request;

class AchievementController extends Controller
{
    private const DESCRIPTIONS = [
        'first_scenario' => 'Complete your first scenario.',
        'scenarios_10' => 'Complete 10 different scenarios.',
        'scenarios_25' => 'Complete 25 different scenarios.',
        'scenarios_50' => 'Complete 50 different scenarios.',
        'scenarios_100' => 'Complete all 100 scenarios.',
        'first_certificate' => 'Earn a certificate in any module.',
        'knowledge_80' => 'Score at least 80% on a knowledge check.',
        'all_certificates' => 'Earn a certificate in every module.',
    ];

    public function __invoke(Request $request, ProgressService $progress)
    {
        $user = $request->user();
        $earned = UserAchievement::where('user_id', $user->id)->pluck('earned_at', 'key');
        $done = $progress->moduleCounts($user);

        $certificates = Module::where('is_active', true)
            ->withCount(['scenarios' => fn ($query) => $query->where('draft', false)])
            ->orderBy('sort')
            ->get()
            ->map(function ($module) use ($earned, $done) {
                $key = 'cert_'.$module->slug;

                return [
                    'slug' => $module->slug,
                    'title' => $module->title,
                    'completed' => (int) ($done[$module->id] ?? 0),
                    'total' => $module->scenarios_count,
                    'earned' => isset($earned[$key]),
                    'earned_at' => $earned[$key] ?? null,
                ];
            });

        $milestones = collect(AchievementService::LABELS)->map(fn ($title, $key) => [
            'key' => $key,
            'title' => $title,
            'description' => self::DESCRIPTIONS[$key] ?? '',
            'earned' => isset($earned[$key]),
        ])->values();

        $best = KnowledgeResult::where('user_id', $user->id)->whereNotNull('completed_at')
            ->selectRaw('MAX(score * 100.0 / total) AS best')->value('best');

        return [
            'stats' => [
                'certificates_earned' => $certificates->where('earned', true)->count(),
                'certificates_total' => $certificates->count(),
                'scenarios_completed' => $progress->completedCount($user),
                'scenarios_total' => Scenario::where('draft', false)
                    ->whereHas('module', fn ($query) => $query->where('is_active', true))
                    ->count(),
                'best_knowledge_percent' => $best === null ? null : (int) round($best),
            ],
            'certificates' => $certificates,
            'milestones' => $milestones,
        ];
    }
}
