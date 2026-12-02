<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Module;
use App\Services\ProgressService;
use Illuminate\Http\Request;

class ModuleController extends Controller
{
    public function index(Request $request, ProgressService $progress)
    {
        $done = $progress->moduleCounts($request->user());

        return Module::where('is_active', true)
            ->withCount(['scenarios' => fn ($query) => $query->where('draft', false)])
            ->orderBy('sort')
            ->get()
            ->map(fn ($module) => [
                'slug' => $module->slug,
                'title' => $module->title,
                'description' => $module->description,
                'total' => $module->scenarios_count,
                'completed' => (int) ($done[$module->id] ?? 0),
            ]);
    }

    public function scenarios(Request $request, Module $module)
    {
        abort_if(! $module->is_active, 404);

        $attempted = Attempt::where('user_id', $request->user()->id)
            ->pluck('scenario_id')
            ->flip();

        return $module->scenarios()->where('draft', false)->get()->map(fn ($scenario) => [
            'slug' => $scenario->slug,
            'number' => $scenario->number,
            'title' => $scenario->title,
            'summary' => $scenario->summary,
            'level' => $scenario->level,
            'attempted' => $attempted->has($scenario->id),
        ]);
    }
}
