<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Services\AdminAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ScenarioController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $module = $request->query('module');
        $status = $request->query('status');
        $level = $request->query('level');

        $scenarios = Scenario::query()
            ->with('module')
            ->withCount([
                'activeOptions as options_count' => fn ($query) => $query->whereBetween('sort', [1, 4]),
                'attempts',
            ])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%");
            }))
            ->when($module, fn ($query) => $query->whereHas('module', fn ($query) => $query->where('slug', $module)))
            ->when($level, fn ($query) => $query->where('level', $level))
            ->when($status === 'draft', fn ($query) => $query->where('draft', true))
            ->when($status === 'published', fn ($query) => $query->where('draft', false))
            ->orderBy('sort')
            ->paginate(min(100, max(1, (int) $request->query('per_page', 20))));

        return $scenarios->through(fn (Scenario $scenario) => $scenario->makeVisible('draft'));
    }

    public function optionLabels()
    {
        return ScenarioOption::query()
            ->active()
            ->with('scenario:id,title')
            ->whereBetween('sort', [1, 4])
            ->get(['id', 'scenario_id', 'label'])
            ->map(fn ($option) => [
                'label' => $option->label,
                'scenario_id' => $option->scenario_id,
                'scenario_title' => $option->scenario?->title,
            ]);
    }

    public function store(Request $request, AdminAuditLogger $audit)
    {
        $data = $request->validate([
            'module_id' => ['required', Rule::exists('modules', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['required', 'string'],
            'situation' => ['required', 'string'],
            'level' => ['required', Rule::in(['foundation', 'intermediate', 'advanced'])],
            'recommended_summary' => ['required', 'string'],
            'number' => [
                'sometimes',
                'integer',
                'min:1',
                Rule::unique('scenarios', 'number')->where('module_id', $request->input('module_id')),
            ],
            'sort' => ['nullable', 'integer', 'min:0'],
            'options' => ['required', 'array', 'size:4'],
            'options.*.label' => ['required', 'string', 'max:1000'],
            'options.*.outcome_text' => ['required', 'string'],
            'options.*.is_best_practice' => ['required', 'boolean'],
            'options.*.principle' => ['nullable', 'string', 'max:255'],
        ]);
        $this->assertRequiredText($data, ['title', 'summary', 'situation', 'recommended_summary']);
        $this->assertUniqueLabels($data['options']);
        abort_if(collect($data['options'])->where('is_best_practice', true)->count() !== 1, 422, 'Exactly one choice must be best practice.');

        $scenario = DB::transaction(function () use ($data, $request, $audit) {
            $module = Module::whereKey($data['module_id'])->lockForUpdate()->firstOrFail();
            $number = $data['number'] ?? ((int) Scenario::where('module_id', $module->id)->max('number') + 1);
            $sort = $data['sort'] ?? ((int) Scenario::where('module_id', $module->id)->max('sort') + 1);
            $slugBase = Str::slug($this->clean($data['title']));
            $slugBase = $slugBase !== '' ? $slugBase : 'scenario';
            $slug = $slugBase;
            $counter = 2;
            while (Scenario::where('slug', $slug)->exists()) {
                $slug = $slugBase.'-'.$counter++;
            }
            $scenario = Scenario::create([
                'module_id' => $data['module_id'],
                'seed_key' => null,
                'slug' => $slug,
                'number' => $number,
                'title' => $this->clean($data['title']),
                'summary' => $this->clean($data['summary']),
                'situation' => $this->clean($data['situation']),
                'level' => $data['level'],
                'recommended_summary' => $this->clean($data['recommended_summary']),
                'sort' => $sort,
                'draft' => true,
            ]);
            foreach ($data['options'] as $index => $option) {
                ScenarioOption::create([
                    'scenario_id' => $scenario->id,
                    'label' => $this->clean($option['label']),
                    'is_best_practice' => $option['is_best_practice'],
                    'outcome_text' => $this->clean($option['outcome_text']),
                    'principle' => isset($option['principle']) ? $this->clean($option['principle']) : null,
                    'sort' => $index + 1,
                ]);
            }

            $after = $this->auditValues($scenario->fresh('activeOptions'));
            $audit->record(
                $request,
                'scenario.created',
                'scenario',
                $scenario->id,
                $audit->diff([], $after, array_keys($after)),
            );

            return $scenario;
        });

        $this->loadEditorOptions($scenario);
        $scenario->makeVisible('draft');
        $this->exposeOptionFields($scenario);

        return response()->json($scenario, 201);
    }

    public function show(Scenario $scenario)
    {
        $this->loadEditorOptions($scenario);
        $scenario->makeVisible('draft');
        $this->exposeOptionFields($scenario);

        return $scenario;
    }

    public function update(Request $request, Scenario $scenario, AdminAuditLogger $audit)
    {
        $moduleId = $request->input('module_id', $scenario->module_id);
        $data = $request->validate([
            'module_id' => ['sometimes', 'required', Rule::exists('modules', 'id')->where('is_active', true)],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'summary' => ['sometimes', 'required', 'string'],
            'situation' => ['sometimes', 'required', 'string'],
            'level' => ['sometimes', 'required', Rule::in(['foundation', 'intermediate', 'advanced'])],
            'recommended_summary' => ['sometimes', 'required', 'string'],
            'number' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                Rule::unique('scenarios', 'number')->where('module_id', $moduleId)->ignore($scenario->id),
            ],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'draft' => ['sometimes', 'boolean'],
            'options' => ['sometimes', 'array', 'size:4'],
            'options.*.label' => ['required', 'string', 'max:1000'],
            'options.*.outcome_text' => ['required', 'string'],
            'options.*.is_best_practice' => ['required', 'boolean'],
            'options.*.principle' => ['nullable', 'string', 'max:255'],
        ]);
        if (isset($data['options'])) {
            $this->assertUniqueLabels($data['options']);
            abort_if(collect($data['options'])->where('is_best_practice', true)->count() !== 1, 422, 'Exactly one choice must be best practice.');
        }
        $this->assertRequiredText($data, ['title', 'summary', 'situation', 'recommended_summary']);

        DB::transaction(function () use ($scenario, $data, $request, $audit) {
            $scenario = Scenario::whereKey($scenario->id)->lockForUpdate()->firstOrFail();
            $before = $this->auditValues($scenario->fresh('activeOptions'));
            $updates = collect($data)->except('options')->all();
            foreach (['title', 'summary', 'situation', 'recommended_summary'] as $field) {
                if (isset($updates[$field])) {
                    $updates[$field] = $this->clean($updates[$field]);
                }
            }
            $scenario->update($updates);
            if (isset($data['options'])) {
                foreach ($data['options'] as $index => $option) {
                    $scenarioOption = ScenarioOption::active()
                        ->where('scenario_id', $scenario->id)
                        ->where('sort', $index + 1)
                        ->first();
                    $values = [
                        'label' => $this->clean($option['label']),
                        'is_best_practice' => $option['is_best_practice'],
                        'outcome_text' => $this->clean($option['outcome_text']),
                        'principle' => isset($option['principle']) ? $this->clean($option['principle']) : null,
                    ];
                    if ($scenarioOption) {
                        $scenarioOption->update($values);
                    } else {
                        $scenario->options()->create($values + ['sort' => $index + 1]);
                    }
                }
            }

            $scenario->refresh()->load('activeOptions');
            if (! $scenario->draft) {
                $this->assertPublishable($scenario);
            }
            $after = $this->auditValues($scenario);
            $action = $before['draft'] !== $after['draft']
                ? ($after['draft'] ? 'scenario.unpublished' : 'scenario.published')
                : 'scenario.updated';
            $audit->record(
                $request,
                $action,
                'scenario',
                $scenario->id,
                $audit->diff($before, $after, array_keys($before)),
            );
        });

        $scenario = $scenario->fresh(['module']);
        $this->loadEditorOptions($scenario);
        $scenario->makeVisible('draft');
        $this->exposeOptionFields($scenario);

        return $scenario;
    }

    public function destroy(Request $request, Scenario $scenario, AdminAuditLogger $audit)
    {
        $result = DB::transaction(function () use ($request, $scenario, $audit) {
            $scenario = Scenario::whereKey($scenario->id)->lockForUpdate()->firstOrFail();
            $before = $this->auditValues($scenario->fresh('activeOptions'));

            if (Attempt::where('scenario_id', $scenario->id)->exists()) {
                $scenario->update(['draft' => true]);
                $audit->record(
                    $request,
                    'scenario.archived',
                    'scenario',
                    $scenario->id,
                    $audit->diff($before, $this->auditValues($scenario->fresh('activeOptions')), ['draft']),
                );

                return false;
            }

            $audit->record(
                $request,
                'scenario.deleted',
                'scenario',
                $scenario->id,
                $audit->diff($before, [], array_keys($before)),
            );
            $scenario->delete();

            return true;
        });

        return $result
            ? response()->noContent()
            : response()->json(['message' => 'Scenario has training records and was archived as a draft instead of deleted.']);
    }

    private function assertUniqueLabels(array $options): void
    {
        $labels = array_map(fn (array $option) => mb_strtolower($this->clean($option['label'])), $options);
        if (\in_array('', $labels, true)) {
            throw ValidationException::withMessages([
                'options' => 'Every option needs a non-empty label.',
            ]);
        }
        if (\count($labels) !== \count(\array_unique($labels))) {
            throw ValidationException::withMessages([
                'options' => 'Option labels must be unique within a scenario.',
            ]);
        }
    }

    private function assertPublishable(Scenario $scenario): void
    {
        $required = ['title', 'summary', 'situation', 'recommended_summary'];
        foreach ($required as $field) {
            if ($this->clean((string) $scenario->{$field}) === '') {
                throw ValidationException::withMessages([$field => 'This field is required before publishing.']);
            }
        }

        $options = $scenario->activeOptions()->whereBetween('sort', [1, 4])->get();
        if ($options->count() !== 4) {
            throw ValidationException::withMessages(['options' => 'A published scenario must have exactly four options.']);
        }
        $labels = $options->map(fn (ScenarioOption $option) => mb_strtolower($this->clean($option->label)));
        if ($labels->unique()->count() !== 4) {
            throw ValidationException::withMessages(['options' => 'Option labels must be unique within a scenario.']);
        }
        if ($options->where('is_best_practice', true)->count() !== 1) {
            throw ValidationException::withMessages(['options' => 'Exactly one option must be marked best practice.']);
        }
        foreach ($options as $option) {
            if ($this->clean($option->label) === '' || $this->clean($option->outcome_text) === '') {
                throw ValidationException::withMessages(['options' => 'Each option needs a label and outcome.']);
            }
        }
    }

    private function assertRequiredText(array $data, array $fields): void
    {
        foreach ($fields as $field) {
            if (\array_key_exists($field, $data) && $this->clean((string) $data[$field]) === '') {
                throw ValidationException::withMessages([$field => 'This field is required.']);
            }
        }
    }

    private function auditValues(Scenario $scenario): array
    {
        return [
            'module_id' => (int) $scenario->module_id,
            'slug' => $scenario->slug,
            'number' => (int) $scenario->number,
            'title' => $scenario->title,
            'summary' => $scenario->summary,
            'situation' => $scenario->situation,
            'level' => $scenario->level,
            'recommended_summary' => $scenario->recommended_summary,
            'sort' => (int) $scenario->sort,
            'draft' => (bool) $scenario->draft,
            'options' => $scenario->activeOptions()->whereBetween('sort', [1, 4])->get()
                ->map(fn (ScenarioOption $option) => [
                    'label' => $option->label,
                    'outcome_text' => $option->outcome_text,
                    'principle' => $option->principle,
                    'is_best_practice' => (bool) $option->is_best_practice,
                    'sort' => (int) $option->sort,
                ])
                ->all(),
        ];
    }

    private function clean(string $value): string
    {
        return trim(strip_tags($value));
    }

    private function exposeOptionFields(Scenario $scenario): void
    {
        $scenario->options->each(fn (ScenarioOption $option) => $option->makeVisible([
            'is_best_practice',
            'outcome_text',
            'principle',
        ]));
    }

    private function loadEditorOptions(Scenario $scenario): void
    {
        $scenario->load('module');
        $scenario->setRelation(
            'options',
            $scenario->activeOptions()->whereBetween('sort', [1, 4])->get(),
        );
    }
}
