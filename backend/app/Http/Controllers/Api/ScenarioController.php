<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\UserAchievement;
use App\Services\AchievementService;
use App\Services\ProgressService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ScenarioController extends Controller
{
    public function show(Request $request, Scenario $scenario)
    {
        $scenario->load('module:id,slug,title,is_active');
        abort_if(
            ($scenario->draft || ! $scenario->module->is_active) && $request->user()->role !== 'admin',
            404,
        );
        $options = $scenario->activeOptions()
            ->whereBetween('sort', [1, 4])
            ->get()
            ->shuffle()
            ->values();

        return [
            'id' => $scenario->id,
            'slug' => $scenario->slug,
            'number' => $scenario->number,
            'title' => $scenario->title,
            'level' => $scenario->level,
            'situation' => $scenario->situation,
            'module' => ['slug' => $scenario->module->slug, 'title' => $scenario->module->title],
            // Only id and label: the correct answer is never sent before answering.
            'options' => $options->map(fn ($o) => ['id' => $o->id, 'label' => $o->label])->values(),
            'attempted' => Attempt::where('user_id', $request->user()->id)
                ->where('scenario_id', $scenario->id)->exists(),
        ];
    }

    public function answer(
        Request $request,
        Scenario $scenario,
        ProgressService $progress,
        AchievementService $achievements
    ) {
        $scenario->load('module:id,is_active');
        abort_if(
            ($scenario->draft || ! $scenario->module->is_active) && $request->user()->role !== 'admin',
            404,
        );
        $data = $request->validate([
            'option_id' => [
                'required', 'integer',
                Rule::exists('scenario_options', 'id')
                    ->where('scenario_id', $scenario->id)
                    ->whereNull('retired_at')
                    ->whereIn('sort', [1, 2, 3, 4]),
            ],
        ]);

        return DB::transaction(function () use ($request, $scenario, $data, $progress, $achievements) {
            $user = $request->user();
            $scenario = Scenario::whereKey($scenario->id)->lockForUpdate()->firstOrFail();
            $module = $scenario->module()->lockForUpdate()->firstOrFail();
            abort_if(
                ($scenario->draft || ! $module->is_active) && $user->role !== 'admin',
                404,
            );
            $completionBefore = $progress->moduleCompletionSummary($user, $module);

            $option = ScenarioOption::active()
                ->where('scenario_id', $scenario->id)
                ->whereBetween('sort', [1, 4])
                ->findOrFail($data['option_id']);

            $isFirstTry = ! Attempt::where('user_id', $user->id)
                ->where('scenario_id', $scenario->id)->exists();

            $attempt = Attempt::create([
                'user_id' => $user->id,
                'scenario_id' => $scenario->id,
                'scenario_option_id' => $option->id,
                'is_best_practice' => $option->is_best_practice,
                'is_first_try' => $isFirstTry,
                'scenario_title_snapshot' => $scenario->title,
                'option_label_snapshot' => $option->label,
                'outcome_snapshot' => $option->outcome_text,
                'principle_snapshot' => $option->principle,
            ]);

            $achievements->evaluate($user);

            $completionAfter = $progress->moduleCompletionSummary($user, $module);
            $moduleJustCompleted = $module->is_active
                && ! $scenario->draft
                && $completionBefore['total'] > 0
                && $completionBefore['completed'] < $completionBefore['total']
                && $completionAfter['completed'] === $completionAfter['total'];
            $certificateEarned = UserAchievement::query()
                ->where('user_id', $user->id)
                ->where('key', 'cert_'.$module->slug)
                ->exists();
            $nextModule = $module->is_active && ! $scenario->draft
                ? $progress->nextIncompleteModule($user, $module)
                : null;

            $best = $scenario->activeOptions()
                ->whereBetween('sort', [1, 4])
                ->where('is_best_practice', true)
                ->first();
            $next = $progress->nextScenario($user, $scenario);

            return [
                'attempt_id' => $attempt->id,
                'scenario_title' => $attempt->scenario_title_snapshot ?? $scenario->title,
                'option_label' => $attempt->option_label_snapshot ?? $option->label,
                'is_best_practice' => $option->is_best_practice,
                'outcome' => $attempt->outcome_snapshot ?? $option->outcome_text,
                'principle' => $attempt->principle_snapshot ?? $option->principle,
                'recommended' => [
                    'id' => $best?->id,
                    'label' => $best?->label,
                    'summary' => $scenario->recommended_summary,
                ],
                'module_completion' => [
                    'module' => ['slug' => $module->slug, 'title' => $module->title],
                    'completed' => $completionAfter['completed'],
                    'total' => $completionAfter['total'],
                    'module_just_completed' => $moduleJustCompleted,
                    'best_practice_answers' => $completionAfter['best_practice_answers'],
                    'answers' => $completionAfter['answers'],
                    'certificate_earned' => $certificateEarned,
                    'next_module' => $nextModule,
                ],
                'next' => $next ? ['slug' => $next->slug, 'title' => $next->title] : null,
            ];
        });
    }
}
