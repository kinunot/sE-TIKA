<?php

namespace App\Services;

use App\Models\KnowledgeResult;
use App\Models\Module;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserNotification;

class AchievementService
{
    /** Milestone keys and their display titles. Certificates use cert_{module-slug}. */
    public const LABELS = [
        'first_scenario'    => 'First scenario completed',
        'scenarios_10'      => '10 scenarios',
        'scenarios_25'      => '25 scenarios',
        'scenarios_50'      => '50 scenarios',
        'scenarios_100'     => 'All 100 scenarios',
        'first_certificate' => 'First module certificate',
        'knowledge_80'      => 'Knowledge check score of 80% or higher',
        'all_certificates'  => 'All five certificates',
    ];

    public function __construct(private ProgressService $progress)
    {
    }

    /** Award anything newly earned. Safe to call repeatedly. */
    public function evaluate(User $user): void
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
        $modules = Module::withCount('scenarios')->get();
        $certificates = 0;
        foreach ($modules as $module) {
            if ($module->scenarios_count > 0 && ($done[$module->id] ?? 0) >= $module->scenarios_count) {
                $earned[] = 'cert_' . $module->slug;
                $certificates++;
            }
        }
        if ($certificates >= 1) {
            $earned[] = 'first_certificate';
        }
        if ($modules->count() > 0 && $certificates === $modules->count()) {
            $earned[] = 'all_certificates';
        }

        $hasHighScore = KnowledgeResult::where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->whereRaw('score * 100 >= total * 80')
            ->exists();
        if ($hasHighScore) {
            $earned[] = 'knowledge_80';
        }

        foreach ($earned as $key) {
            $row = UserAchievement::firstOrCreate(
                ['user_id' => $user->id, 'key' => $key],
                ['earned_at' => now()]
            );

            if ($row->wasRecentlyCreated) {
                UserNotification::create([
                    'user_id' => $user->id,
                    'title' => 'Achievement unlocked',
                    'body' => self::LABELS[$key] ?? 'Module certificate earned',
                ]);
            }
        }
    }
}