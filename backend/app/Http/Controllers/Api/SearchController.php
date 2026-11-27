<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Scenario;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']]);

        // Escape LIKE wildcards so users cannot craft broad patterns.
        $term = '%' . addcslashes($data['q'], '%_\\') . '%';

        return Scenario::with('module:id,title')
            ->where(fn ($q) => $q->where('title', 'like', $term)->orWhere('summary', 'like', $term))
            ->orderBy('sort')
            ->limit(10)
            ->get()
            ->map(fn ($s) => ['slug' => $s->slug, 'title' => $s->title, 'module' => $s->module->title]);
    }
}