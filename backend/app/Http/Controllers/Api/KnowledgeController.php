<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeOption;
use App\Models\KnowledgeQuestion;
use App\Models\KnowledgeQuestionVersion;
use App\Models\KnowledgeResult;
use App\Models\KnowledgeResultAnswer;
use App\Services\AchievementService;
use App\Services\TranslationService;
use Illuminate\Http\Request;

class KnowledgeController extends Controller
{
    public function index(Request $request)
    {
        return [
            'questions' => KnowledgeQuestion::where('is_active', true)
                ->where(fn ($query) => $query->whereNull('module_id')->orWhereHas('module', fn ($module) => $module->where('is_active', true)))
                ->count(),
            'results' => KnowledgeResult::where('user_id', $request->user()->id)
                ->whereNotNull('completed_at')
                ->latest('completed_at')
                ->get(['id', 'score', 'total', 'completed_at']),
        ];
    }

    public function questions(Request $request, TranslationService $translations): array
    {
        $locale = $translations->locale($request);

        return [
            'questions' => KnowledgeQuestion::query()
                ->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('module_id')
                    ->orWhereHas('module', fn ($module) => $module->where('is_active', true)))
                ->with('options')
                ->orderBy('sort')
                ->get()
                ->map(fn ($question) => [
                    'id' => $question->id,
                    ...$translations->knowledgeQuestion($question, $locale),
                    'options' => $question->options->map(fn ($option) => [
                        'id' => $option->id,
                        ...$translations->knowledgeOption($option, $locale),
                    ])->values(),
                ]),
        ];
    }

    public function feedback(
        Request $request,
        KnowledgeResult $result,
        KnowledgeQuestion $question,
        TranslationService $translations
    ): array {
        abort_unless($result->user_id === $request->user()->id, 403);
        $answer = ($result->answers ?? [])[$question->id] ?? null;
        abort_unless($answer !== null, 404);
        $locale = $translations->locale($request);
        $content = $translations->knowledgeQuestion($question, $locale);

        return [
            'correct' => (bool) $answer['correct'],
            'correct_option_id' => $question->options()->where('is_correct', true)->value('id'),
            'explanation' => $content['explanation'],
        ];
    }

    public function start(Request $request)
    {
        $questionCountQuery = KnowledgeQuestion::where('is_active', true)
            ->where(fn ($query) => $query->whereNull('module_id')->orWhereHas('module', fn ($module) => $module->where('is_active', true)));
        $questionCount = (clone $questionCountQuery)->count();
        $result = KnowledgeResult::create([
            'user_id' => $request->user()->id,
            'total' => $questionCount,
            'answers' => [],
        ]);

        // is_correct is hidden on the model, so it is not sent here.
        $questions = (clone $questionCountQuery)->with('options')->orderBy('sort')->get()
            ->map(fn ($q) => [
                'id' => $q->id,
                'question' => $q->question,
                'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'label' => $o->label])->values(),
            ]);

        return ['result_id' => $result->id, 'questions' => $questions];
    }

    public function answer(
        Request $request,
        KnowledgeResult $result,
        TranslationService $translations
    ): array {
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
        abort_unless($question->is_active, 409, 'This question is no longer active.');

        $answers[$question->id] = ['option_id' => $option->id, 'correct' => $option->is_correct];
        $result->update(['answers' => $answers]);

        $optionsSnapshot = $question->options()->orderBy('sort')->get(['id', 'label', 'is_correct', 'sort'])
            ->map(fn ($row) => $row->toArray())
            ->all();
        $versionId = KnowledgeQuestionVersion::where('knowledge_question_id', $question->id)
            ->where('version', $question->version)
            ->value('id');
        KnowledgeResultAnswer::create([
            'knowledge_result_id' => $result->id,
            'knowledge_question_id' => $question->id,
            'knowledge_question_version_id' => $versionId,
            'option_id' => $option->id,
            'question_snapshot' => $question->question,
            'options_snapshot' => $optionsSnapshot,
            'option_snapshot' => $option->label,
            'is_correct' => (bool) $option->is_correct,
            'answered_at' => now(),
        ]);

        $content = $translations->knowledgeQuestion($question, $translations->locale($request));

        return [
            'correct' => $option->is_correct,
            'correct_option_id' => $question->options()->where('is_correct', true)->value('id'),
            'explanation' => $content['explanation'],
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
