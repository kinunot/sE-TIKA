<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ScenarioController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $module = $request->query('module');
        $status = $request->query('status');

        return Scenario::query()
            ->with('module')
            ->withCount('options')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%");
            }))
            ->when($module, fn ($query) => $query->whereHas('module', fn ($query) => $query->where('slug', $module)))
            ->when($status === 'draft', fn ($query) => $query->where('draft', true))
            ->when($status === 'published', fn ($query) => $query->where('draft', false))
            ->orderBy('sort')
            ->paginate((int) $request->query('per_page', 20));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'module_id' => ['required', 'exists:modules,id'],
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['required', 'string'],
            'situation' => ['required', 'string'],
            'level' => ['required', Rule::in(['foundation', 'intermediate', 'advanced'])],
            'recommended_summary' => ['required', 'string'],
            'number' => ['required', 'integer', 'min:1'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'draft' => ['sometimes', 'boolean'],
            'options' => ['required', 'array', 'size:4'],
            'options.*.label' => ['required', 'string', 'max:1000'],
            'options.*.outcome_text' => ['required', 'string'],
            'options.*.is_best_practice' => ['required', 'boolean'],
            'options.*.principle' => ['nullable', 'string', 'max:255'],
        ]);
        abort_if(collect($data['options'])->where('is_best_practice', true)->count() !== 1, 422, 'Exactly one choice must be best practice.');

        $scenario = DB::transaction(function () use ($data) {
            $slugBase = Str::slug($data['title']);
            $slug = $slugBase;
            $counter = 2;
            while (Scenario::where('slug', $slug)->exists()) {
                $slug = $slugBase.'-'.$counter++;
            }
            $scenario = Scenario::create([
                'module_id' => $data['module_id'],
                'slug' => $slug,
                'number' => $data['number'],
                'title' => trim(strip_tags($data['title'])),
                'summary' => trim(strip_tags($data['summary'])),
                'situation' => trim(strip_tags($data['situation'])),
                'level' => $data['level'],
                'recommended_summary' => trim(strip_tags($data['recommended_summary'])),
                'sort' => $data['sort'] ?? 0,
                'draft' => $data['draft'] ?? true,
            ]);
            foreach ($data['options'] as $index => $option) {
                ScenarioOption::create([
                    'scenario_id' => $scenario->id,
                    'label' => trim(strip_tags($option['label'])),
                    'is_best_practice' => $option['is_best_practice'],
                    'outcome_text' => trim(strip_tags($option['outcome_text'])),
                    'principle' => isset($option['principle']) ? trim(strip_tags($option['principle'])) : null,
                    'sort' => $index + 1,
                ]);
            }

            return $scenario;
        });

        return response()->json($scenario->load(['module', 'options']), 201);
    }

    public function show(Scenario $scenario)
    {
        return $scenario->load(['module', 'options']);
    }

    public function update(Request $request, Scenario $scenario)
    {
        $data = $request->validate([
            'module_id' => ['sometimes', 'required', 'exists:modules,id'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'summary' => ['sometimes', 'required', 'string'],
            'situation' => ['sometimes', 'required', 'string'],
            'level' => ['sometimes', 'required', Rule::in(['foundation', 'intermediate', 'advanced'])],
            'recommended_summary' => ['sometimes', 'required', 'string'],
            'number' => ['sometimes', 'required', 'integer', 'min:1'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'draft' => ['sometimes', 'boolean'],
            'options' => ['sometimes', 'array', 'size:4'],
            'options.*.label' => ['required', 'string', 'max:1000'],
            'options.*.outcome_text' => ['required', 'string'],
            'options.*.is_best_practice' => ['required', 'boolean'],
            'options.*.principle' => ['nullable', 'string', 'max:255'],
        ]);
        if (isset($data['options'])) {
            abort_if(collect($data['options'])->where('is_best_practice', true)->count() !== 1, 422, 'Exactly one choice must be best practice.');
        }

        DB::transaction(function () use ($scenario, $data) {
            $scenario->update(collect($data)->except('options')->all());
            if (isset($data['options'])) {
                foreach ($scenario->options()->orderBy('sort')->get()->values() as $index => $existing) {
                    $option = $data['options'][$index] ?? null;
                    if ($option) {
                        $existing->update([
                            'label' => trim(strip_tags($option['label'])),
                            'is_best_practice' => $option['is_best_practice'],
                            'outcome_text' => trim(strip_tags($option['outcome_text'])),
                            'principle' => isset($option['principle']) ? trim(strip_tags($option['principle'])) : null,
                        ]);
                    }
                }
            }
        });

        return $scenario->fresh(['module', 'options']);
    }

    public function destroy(Scenario $scenario)
    {
        if (Attempt::where('scenario_id', $scenario->id)->exists()) {
            $scenario->update(['draft' => true]);

            return response()->json(['message' => 'Scenario has training records and was moved to draft instead of deleted.']);
        }
        $scenario->delete();

        return response()->noContent();
    }
}
