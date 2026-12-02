<?php

namespace App\Services;

use App\Models\KnowledgeResult;
use App\Models\Module;
use App\Models\User;
use App\Models\UserAchievement;

class AchievementService
{
    /** Milestone keys and their display titles. Certificates use cert_{module-slug}. */
    public const LABELS = [
        'first_scenario' => 'First scenario completed',
        'scenarios_10' => '10 scenarios',
        'scenarios_25' => '25 scenarios',
        'scenarios_50' => '50 scenarios',
        'scenarios_100' => 'All 100 scenarios',
        'first_certificate' => 'First module certificate',
        'knowledge_80' => 'Knowledge check score of 80% or higher',
        'all_certificates' => 'All five certificates',
    ];

    public function __construct(
        private ProgressService $progress,
        private UserNotificationService $notifications,
    ) {}

    /** Award anything newly earned. Safe to call repeatedly. */
    public function evaluate(User $user, ?KnowledgeResult $completedKnowledgeResult = null): void
    {
        $earned = [];

        $count = $this->progress->completedCount($user);
        $thresholds = [
            1 => 'first_scenario', 10 => 'scenarios_10', 25 => 'scenarios_25',
            50 => 'scenarios_50', 100 => 'scenarios_100',
        ];
        foreach ($thresholds as $n => $key) {
            if ($count >= $n) {
                $earned[] = $key;
            }
        }

        $done = $this->progress->moduleCounts($user);
        $modules = Module::where('is_active', true)
            ->withCount(['scenarios' => fn ($query) => $query->where('draft', false)])
            ->get();
        $certificates = 0;
        foreach ($modules as $module) {
            if ($module->scenarios_count > 0 && ($done[$module->id] ?? 0) >= $module->scenarios_count) {
                $earned[] = 'cert_'.$module->slug;
                $certificates++;
            }
        }
        if ($certificates >= 1) {
            $earned[] = 'first_certificate';
        }
        if ($modules->count() === 5 && $certificates === 5) {
            $earned[] = 'all_certificates';
        }

        $isCompletedHighScore = $completedKnowledgeResult
            && $completedKnowledgeResult->user_id === $user->id
            && $completedKnowledgeResult->completed_at !== null
            && $completedKnowledgeResult->total > 0
            && $completedKnowledgeResult->score * 100 >= $completedKnowledgeResult->total * 80;
        $highScore = $isCompletedHighScore
            ? $completedKnowledgeResult
            : KnowledgeResult::where('user_id', $user->id)
                ->whereNotNull('completed_at')
                ->where('total', '>', 0)
                ->whereRaw('score * 100 >= total * 80')
                ->orderBy('completed_at')
                ->first();
        if ($highScore) {
            $earned[] = 'knowledge_80';
        }

        foreach ($earned as $key) {
            $row = UserAchievement::firstOrCreate(
                ['user_id' => $user->id, 'key' => $key],
                ['earned_at' => now()]
            );

            if ($row->wasRecentlyCreated) {
                if (str_starts_with($key, 'cert_')) {
                    $module = $modules->firstWhere('slug', substr($key, 5));
                    if ($module) {
                        $this->notifications->create(
                            $user,
                            'certificate_earned',
                            $key,
                            'Certificate earned',
                            "You completed every {$module->title} scenario.",
                            '/achievements',
                        );
                    }

                    continue;
                }

                if ($key === 'knowledge_80' && $highScore) {
                    $percent = (int) round($highScore->score * 100 / max(1, $highScore->total));
                    $this->notifications->create(
                        $user,
                        'knowledge_high_score',
                        $key,
                        'Knowledge check high score',
                        "You scored {$percent}% on a knowledge check.",
                        '/knowledge',
                    );

                    continue;
                }

                $this->notifications->create(
                    $user,
                    'milestone_reached',
                    $key,
                    'Milestone reached',
                    self::LABELS[$key],
                    '/achievements',
                );
            }
        }
    }
}
