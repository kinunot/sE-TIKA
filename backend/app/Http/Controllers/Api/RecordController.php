<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\KnowledgeResult;
use App\Models\Reflection;
use App\Services\ProgressService;
use Illuminate\Http\Request;

class RecordController extends Controller
{
    public function index(Request $request, ProgressService $progress)
    {
        $user = $request->user();

        $average = KnowledgeResult::where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->selectRaw('AVG(score * 100.0 / total) AS avg')
            ->value('avg');

        $attempts = Attempt::with(['scenario.module', 'scenarioOption', 'reflection'])
            ->where('user_id', $user->id)
            ->latest()
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'slug' => $a->scenario->slug,
                'module' => $a->scenario->module->title,
                'title' => $a->scenario_title_snapshot ?? $a->scenario->title,
                'recommended_summary' => $a->scenario->recommended_summary,
                'option_label' => $a->option_label_snapshot ?? $a->scenarioOption?->label,
                'outcome' => $a->outcome_snapshot ?? $a->scenarioOption?->outcome_text,
                'principle' => $a->principle_snapshot ?? $a->scenarioOption?->principle,
                'first_try_best' => $a->is_first_try && $a->is_best_practice,
                'date' => $a->created_at,
                'reflection' => $a->reflection
                    ? ['id' => $a->reflection->id, 'body' => $a->reflection->body]
                    : null,
            ]);

        return [
            'stats' => [
                'completed' => $progress->completedCount($user),
                'first_try_best' => $progress->firstTryBest($user),
                'reflections' => Reflection::where('user_id', $user->id)->count(),
                'knowledge_average' => $average === null ? null : (int) round($average),
            ],
            'attempts' => $attempts,
            'knowledge' => KnowledgeResult::where('user_id', $user->id)
                ->whereNotNull('completed_at')
                ->latest('completed_at')
                ->get(['id', 'score', 'total', 'completed_at']),
        ];
    }

    /** CSV of the signed-in user's own attempts only. */
    public function export(Request $request)
    {
        $rows = Attempt::with(['scenario.module', 'scenarioOption'])
            ->where('user_id', $request->user()->id)
            ->orderBy('created_at')
            ->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Module', 'Scenario', 'Choice', 'Outcome', 'Principle', 'Recommended on first try']);
            foreach ($rows as $a) {
                fputcsv($out, [
                    $a->created_at->toDateTimeString(),
                    $a->scenario->module->title,
                    $a->scenario_title_snapshot ?? $a->scenario->title,
                    $a->option_label_snapshot ?? $a->scenarioOption?->label,
                    $a->outcome_snapshot ?? $a->scenarioOption?->outcome_text,
                    $a->principle_snapshot ?? $a->scenarioOption?->principle,
                    ($a->is_first_try && $a->is_best_practice) ? 'yes' : 'no',
                ]);
            }
            fclose($out);
        }, 'my-training-records.csv', ['Content-Type' => 'text/csv']);
    }
}
