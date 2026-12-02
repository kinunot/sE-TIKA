<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeOption;
use App\Models\KnowledgeQuestion;
use App\Models\KnowledgeQuestionVersion;
use App\Models\KnowledgeResult;
use App\Models\KnowledgeResultAnswer;
use App\Services\AdminAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KnowledgeController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $questions = KnowledgeQuestion::query()
            ->with(['options', 'module'])
            ->when($search !== '', fn ($query) => $query->where('question', 'like', "%{$search}%"))
            ->when($request->query('module'), fn ($query) => $query->where('module_id', $request->query('module')))
            ->when($request->query('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->query('status') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('sort')
            ->paginate((int) $request->query('per_page', 20));

        return $questions->through(function (KnowledgeQuestion $question) {
            $question->options->each(fn (KnowledgeOption $option) => $option->makeVisible('is_correct'));

            return $question;
        });
    }

    public function store(Request $request, AdminAuditLogger $audit)
    {
        $data = $request->validate([
            'question' => ['required', 'string'],
            'explanation' => ['required', 'string'],
            'module_id' => ['nullable', 'exists:modules,id'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'options' => ['required', 'array', 'size:4'],
            'options.*.label' => ['required', 'string', 'max:255'],
            'options.*.is_correct' => ['required', 'boolean'],
        ]);
        abort_if(collect($data['options'])->where('is_correct', true)->count() !== 1, 422, 'Exactly one answer must be correct.');

        $question = DB::transaction(function () use ($data, $request, $audit) {
            $question = KnowledgeQuestion::create([
                'question' => trim(strip_tags($data['question'])),
                'explanation' => trim(strip_tags($data['explanation'])),
                'module_id' => $data['module_id'] ?? null,
                'sort' => $data['sort'] ?? 0,
                'is_active' => $data['is_active'] ?? true,
            ]);
            foreach ($data['options'] as $index => $option) {
                KnowledgeOption::create([
                    'knowledge_question_id' => $question->id,
                    'label' => trim(strip_tags($option['label'])),
                    'is_correct' => $option['is_correct'],
                    'sort' => $index + 1,
                ]);
            }
            $question->load('options');
            $after = $this->auditValues($question);
            $audit->record(
                $request,
                'knowledge.created',
                'knowledge_question',
                $question->id,
                $audit->diff([], $after, array_keys($after)),
            );

            return $question;
        });

        $question->load(['module', 'options']);
        $question->options->each(fn (KnowledgeOption $option) => $option->makeVisible('is_correct'));

        return response()->json($question, 201);
    }

    public function show(KnowledgeQuestion $question)
    {
        $question->load(['module', 'options']);
        $question->options->each(fn (KnowledgeOption $option) => $option->makeVisible('is_correct'));

        return $question;
    }

    public function update(Request $request, KnowledgeQuestion $question, AdminAuditLogger $audit)
    {
        $data = $request->validate([
            'question' => ['sometimes', 'required', 'string'],
            'explanation' => ['sometimes', 'required', 'string'],
            'module_id' => ['sometimes', 'nullable', 'exists:modules,id'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'options' => ['sometimes', 'array', 'size:4'],
            'options.*.label' => ['required', 'string', 'max:255'],
            'options.*.is_correct' => ['required', 'boolean'],
        ]);
        if (isset($data['options'])) {
            abort_if(collect($data['options'])->where('is_correct', true)->count() !== 1, 422, 'Exactly one answer must be correct.');
        }

        DB::transaction(function () use ($question, $data, $request, $audit) {
            $oldOptions = $question->options()->orderBy('sort')->get(['id', 'label', 'is_correct', 'sort'])
                ->map(fn ($option) => [
                    'label' => $option->label,
                    'is_correct' => (bool) $option->is_correct,
                    'sort' => (int) $option->sort,
                ])
                ->all();
            $before = $this->auditValues($question, $oldOptions);
            $after = [
                'question' => isset($data['question']) ? trim(strip_tags($data['question'])) : $question->question,
                'explanation' => isset($data['explanation']) ? trim(strip_tags($data['explanation'])) : $question->explanation,
                'module_id' => $data['module_id'] ?? $question->module_id,
                'sort' => $data['sort'] ?? $question->sort,
                'is_active' => (bool) ($data['is_active'] ?? $question->is_active),
                'options' => isset($data['options'])
                    ? array_map(fn ($option, $index) => [
                        'label' => trim(strip_tags($option['label'])),
                        'is_correct' => (bool) $option['is_correct'],
                        'sort' => $index + 1,
                    ], $data['options'], array_keys($data['options']))
                    : $oldOptions,
            ];

            KnowledgeQuestionVersion::updateOrCreate([
                'knowledge_question_id' => $question->id,
                'version' => $question->version,
            ], [
                'question' => $question->question,
                'explanation' => $question->explanation,
                'module_id' => $question->module_id,
                'options' => $oldOptions,
            ]);

            $question->update(collect($data)->except('options')->all());
            if (isset($data['options'])) {
                $question->options()->delete();
                foreach ($data['options'] as $index => $option) {
                    KnowledgeOption::create([
                        'knowledge_question_id' => $question->id,
                        'label' => trim(strip_tags($option['label'])),
                        'is_correct' => $option['is_correct'],
                        'sort' => $index + 1,
                    ]);
                }
            }
            $question->increment('version');

            $action = (bool) $before['is_active'] !== (bool) $after['is_active']
                ? ($after['is_active'] ? 'knowledge.activated' : 'knowledge.deactivated')
                : 'knowledge.updated';
            $audit->record(
                $request,
                $action,
                'knowledge_question',
                $question->id,
                $audit->diff($before, $after, ['question', 'explanation', 'module_id', 'sort', 'is_active', 'options']),
            );
        });

        $question = $question->fresh(['module', 'options']);
        $question->options->each(fn (KnowledgeOption $option) => $option->makeVisible('is_correct'));

        return $question;
    }

    public function destroy(Request $request, KnowledgeQuestion $question, AdminAuditLogger $audit)
    {
        if ($this->hasHistoricalAnswers($question)) {
            DB::transaction(function () use ($request, $question, $audit): void {
                $before = $this->auditValues($question);
                $question->update(['is_active' => false]);
                $after = $this->auditValues($question);
                $audit->record(
                    $request,
                    'knowledge.archived',
                    'knowledge_question',
                    $question->id,
                    $audit->diff($before, $after, ['is_active']),
                );
            });

            return response()->json([
                'message' => 'Question has historical answers and was archived instead of deleted.',
                'is_active' => false,
            ]);
        }

        DB::transaction(function () use ($request, $question, $audit): void {
            $before = $this->auditValues($question);
            $audit->record(
                $request,
                'knowledge.deleted',
                'knowledge_question',
                $question->id,
                $audit->diff($before, [], ['question', 'explanation', 'module_id', 'sort', 'is_active', 'options']),
            );
            $question->delete();
        });

        return response()->noContent();
    }

    private function auditValues(KnowledgeQuestion $question, ?array $options = null): array
    {
        return [
            'question' => $question->question,
            'explanation' => $question->explanation,
            'module_id' => $question->module_id,
            'sort' => $question->sort,
            'is_active' => (bool) $question->is_active,
            'options' => $options ?? $question->options()->orderBy('sort')->get()
                ->map(fn ($option) => [
                    'label' => $option->label,
                    'is_correct' => (bool) $option->is_correct,
                    'sort' => (int) $option->sort,
                ])
                ->all(),
        ];
    }

    private function hasHistoricalAnswers(KnowledgeQuestion $question): bool
    {
        if (KnowledgeResultAnswer::where('knowledge_question_id', $question->id)->exists()) {
            return true;
        }

        foreach (KnowledgeResult::query()->whereNotNull('answers')->cursor() as $result) {
            $answers = $result->answers ?? [];
            if (array_key_exists((string) $question->id, $answers) || array_key_exists($question->id, $answers)) {
                return true;
            }
        }

        return false;
    }
}
