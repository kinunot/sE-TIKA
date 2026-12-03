<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Scenario;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\AdminAuditLogger;
use Illuminate\Http\Request;

class OverviewController extends Controller
{
    public function __invoke(Request $request, AnalyticsService $analytics): array
    {
        $data = $request->validate([
            'range' => ['sometimes', 'in:7d,30d,90d,12m,all'],
        ]);

        return $analytics->overview($data['range'] ?? '30d');
    }

    public function traineePerformance(
        Request $request,
        User $user,
        AnalyticsService $analytics,
        AdminAuditLogger $audit
    ): array {
        $data = $request->validate([
            'range' => ['sometimes', 'in:7d,30d,90d,12m,all'],
        ]);
        abort_unless($user->role === 'trainee', 404);
        $profile = $analytics->traineePerformanceProfile($user->id, $data['range'] ?? '30d');
        abort_if($profile === null, 404);

        $alreadyRecorded = AuditLog::query()
            ->where('user_id', $request->user()->id)
            ->where('action', 'trainee.performance_viewed')
            ->where('entity_type', 'trainee')
            ->where('entity_id', $user->id)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->exists();
        if (! $alreadyRecorded) {
            $audit->record($request, 'trainee.performance_viewed', 'trainee', $user->id);
        }

        return $profile;
    }

    public function traineesNeedingSupport(Request $request, AnalyticsService $analytics): array
    {
        $data = $request->validate([
            'range' => ['sometimes', 'in:7d,30d,90d,12m,all'],
            'module_id' => ['sometimes', 'integer', 'min:1', 'exists:modules,id'],
            'reason' => ['sometimes', 'in:overall_below_threshold,multiple_modules_below_threshold,repeated_non_best_practice,low_completion,inactive'],
            'not_started' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return $analytics->traineesNeedingSupport(
            $data['range'] ?? '30d',
            isset($data['module_id']) ? (int) $data['module_id'] : null,
            $data['reason'] ?? null,
            $request->boolean('not_started'),
            (int) ($data['page'] ?? 1),
            (int) ($data['per_page'] ?? 25),
        );
    }

    public function questionDifficulty(Request $request, AnalyticsService $analytics): array
    {
        $data = $request->validate([
            'range' => ['sometimes', 'in:7d,30d,90d,12m,all'],
            'module_id' => ['sometimes', 'integer', 'min:1', 'exists:modules,id'],
            'level' => ['sometimes', 'in:foundation,intermediate,advanced'],
            'sort' => ['sometimes', 'in:other_rate_desc,other_rate_asc,answers_desc,title_asc'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return $analytics->questionDifficulty(
            $data['range'] ?? '30d',
            isset($data['module_id']) ? (int) $data['module_id'] : null,
            $data['level'] ?? null,
            $data['sort'] ?? 'other_rate_desc',
            (int) ($data['page'] ?? 1),
            (int) ($data['per_page'] ?? 25),
        );
    }

    public function scenarioDifficulty(
        Request $request,
        Scenario $scenario,
        AnalyticsService $analytics
    ): array {
        $data = $request->validate([
            'range' => ['sometimes', 'in:7d,30d,90d,12m,all'],
        ]);
        $detail = $analytics->scenarioDifficultyDetail($scenario->id, $data['range'] ?? '30d');
        abort_if($detail === null, 404);

        return $detail;
    }
}
