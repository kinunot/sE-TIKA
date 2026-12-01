<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use Illuminate\Http\Request;

class RecordController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $module = $request->query('module');

        $records = Attempt::query()
            ->with(['user:id,name,email', 'scenario.module', 'scenarioOption', 'reflection'])
            ->when($search !== '', fn ($query) => $query->whereHas('user', fn ($query) => $query->where('name', 'like', "%{$search}%")))
            ->when($module, fn ($query) => $query->whereHas('scenario.module', fn ($query) => $query->where('slug', $module)))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->query('to')))
            ->latest()
            ->paginate((int) $request->query('per_page', 20));

        return $records;
    }

    public function show(Attempt $attempt)
    {
        return $attempt->load(['user:id,name,email', 'scenario.module', 'scenarioOption', 'reflection']);
    }
}
