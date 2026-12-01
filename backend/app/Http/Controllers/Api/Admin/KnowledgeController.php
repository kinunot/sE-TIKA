<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeOption;
use App\Models\KnowledgeQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KnowledgeController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        return KnowledgeQuestion::query()
            ->with(['options', 'module'])
            ->when($search !== '', fn ($query) => $query->where('question', 'like', "%{$search}%"))
            ->when($request->query('module'), fn ($query) => $query->where('module_id', $request->query('module')))
            ->when($request->query('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->query('status') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('sort')
            ->paginate((int) $request->query('per_page', 20));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'question' => ['required', 'string'],
            'explanation' => ['required', 'string'],
            'module_id' => ['nullable', 'exists:modules,id'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*.label' => ['required', 'string', 'max:255'],
            'options.*.is_correct' => ['required', 'boolean'],
        ]);
        abort_if(collect($data['options'])->where('is_correct', true)->count() !== 1, 422, 'Exactly one answer must be correct.');

        $question = DB::transaction(function () use ($data) {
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

            return $question;
        });

        return response()->json($question->load(['module', 'options']), 201);
    }

    public function show(KnowledgeQuestion $question)
    {
        return $question->load(['module', 'options']);
    }

    public function update(Request $request, KnowledgeQuestion $question)
    {
        $data = $request->validate([
            'question' => ['sometimes', 'required', 'string'],
            'explanation' => ['sometimes', 'required', 'string'],
            'module_id' => ['sometimes', 'nullable', 'exists:modules,id'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'options' => ['sometimes', 'array', 'min:2', 'max:6'],
            'options.*.label' => ['required', 'string', 'max:255'],
            'options.*.is_correct' => ['required', 'boolean'],
        ]);
        if (isset($data['options'])) {
            abort_if(collect($data['options'])->where('is_correct', true)->count() !== 1, 422, 'Exactly one answer must be correct.');
        }

        DB::transaction(function () use ($question, $data) {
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
        });

        return $question->fresh(['module', 'options']);
    }

    public function destroy(KnowledgeQuestion $question)
    {
        $question->delete();

        return response()->noContent();
    }
}
