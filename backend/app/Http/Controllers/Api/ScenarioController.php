<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Services\AchievementService;
use App\Services\ProgressService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ScenarioController extends Controller
{
    public function show(Request $request, Scenario $scenario)
    {
        abort_if($scenario->draft && $request->user()->role !== 'admin', 404);
        $scenario->load('module:id,slug,title');
        $options = $scenario->options()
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
        abort_if($scenario->draft && $request->user()->role !== 'admin', 404);
        $data = $request->validate([
            'option_id' => [
                'required', 'integer',
                Rule::exists('scenario_options', 'id')
                    ->where('scenario_id', $scenario->id)
                    ->whereIn('sort', [1, 2, 3, 4]),
            ],
        ]);

        return DB::transaction(function () use ($request, $scenario, $data, $progress, $achievements) {
            $user = $request->user();
            $option = ScenarioOption::findOrFail($data['option_id']);

            $isFirstTry = ! Attempt::where('user_id', $user->id)
                ->where('scenario_id', $scenario->id)->exists();

            $attempt = Attempt::create([
                'user_id' => $user->id,
                'scenario_id' => $scenario->id,
                'scenario_option_id' => $option->id,
                'is_best_practice' => $option->is_best_practice,
                'is_first_try' => $isFirstTry,
            ]);

            $achievements->evaluate($user);

            $best = $scenario->options()
                ->whereBetween('sort', [1, 4])
                ->where('is_best_practice', true)
                ->first();
            $next = $progress->nextScenario($user, $scenario);

            return [
                'attempt_id' => $attempt->id,
                'is_best_practice' => $option->is_best_practice,
                'outcome' => $option->outcome_text,
                'principle' => $option->principle,
                'recommended' => [
                    'id' => $best?->id,
                    'label' => $best?->label,
                    'summary' => $scenario->recommended_summary,
                ],
                'next' => $next ? ['slug' => $next->slug, 'title' => $next->title] : null,
            ];
        });
    }
}
