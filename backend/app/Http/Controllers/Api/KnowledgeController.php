<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeOption;
use App\Models\KnowledgeQuestion;
use App\Models\KnowledgeResult;
use App\Services\AchievementService;
use Illuminate\Http\Request;

class KnowledgeController extends Controller
{
    public function index(Request $request)
    {
        return [
            'questions' => KnowledgeQuestion::where('is_active', true)->count(),
            'results' => KnowledgeResult::where('user_id', $request->user()->id)
                ->whereNotNull('completed_at')
                ->latest('completed_at')
                ->get(['id', 'score', 'total', 'completed_at']),
        ];
    }

    public function start(Request $request)
    {
        $questionCount = KnowledgeQuestion::where('is_active', true)->count();
        $result = KnowledgeResult::create([
            'user_id' => $request->user()->id,
            'total' => $questionCount,
            'answers' => [],
        ]);

        // is_correct is hidden on the model, so it is not sent here.
        $questions = KnowledgeQuestion::where('is_active', true)->with('options')->orderBy('sort')->get()
            ->map(fn ($q) => [
                'id' => $q->id,
                'question' => $q->question,
                'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'label' => $o->label])->values(),
            ]);

        return ['result_id' => $result->id, 'questions' => $questions];
    }

    public function answer(Request $request, KnowledgeResult $result)
    {
        abort_unless($result->user_id === $request->user()->id, 403);
        abort_if($result->completed_at !== null, 409, 'This knowledge check is already finished.');

        $data = $request->validate([
            'question_id' => ['required', 'integer', 'exists:knowledge_questions,id'],
            'option_id' => ['required', 'integer', 'exists:knowledge_options,id'],
        ]);

        $answers = $result->answers ?? [];
        abort_if(isset($answers[$data['question_id']]), 409, 'Question already answered.');

        $question = KnowledgeQuestion::findOrFail($data['question_id']);
        $option = KnowledgeOption::where('id', $data['option_id'])
            ->where('knowledge_question_id', $question->id)
            ->firstOrFail();

        $answers[$question->id] = ['option_id' => $option->id, 'correct' => $option->is_correct];
        $result->update(['answers' => $answers]);

        return [
            'correct' => $option->is_correct,
            'correct_option_id' => $question->options()->where('is_correct', true)->value('id'),
            'explanation' => $question->explanation,
        ];
    }

    public function finish(Request $request, KnowledgeResult $result, AchievementService $achievements)
    {
        abort_unless($result->user_id === $request->user()->id, 403);

        if ($result->completed_at === null) {
            abort_if(count($result->answers ?? []) < $result->total, 422, 'Answer every question first.');

            $score = collect($result->answers)->where('correct', true)->count();
            $result->update(['score' => $score, 'completed_at' => now()]);
            $achievements->evaluate($request->user(), $result->fresh());
        }

        return [
            'score' => $result->score,
            'total' => $result->total,
            'percent' => (int) round($result->score * 100 / max(1, $result->total)),
        ];
    }
}
