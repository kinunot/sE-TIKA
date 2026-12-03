<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Services\AdminAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ModuleController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        return Module::query()
            ->withCount([
                'scenarios',
                'scenarios as drafts_count' => fn ($query) => $query->where('draft', true),
                'knowledgeQuestions',
            ])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            }))
            ->orderBy('sort')
            ->get();
    }

    public function store(Request $request, AdminAuditLogger $audit)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'slug' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('modules', 'slug')],
            'sort' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $slug = $data['slug'] ?? Str::slug($data['title']);
        $slug = $slug !== '' ? $slug : 'module';
        $counter = 2;
        $baseSlug = $slug;
        while (Module::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter++;
        }

        $module = DB::transaction(function () use ($data, $slug, $request, $audit) {
            $module = Module::create([
                'slug' => $slug,
                'seed_key' => null,
                'title' => trim(strip_tags($data['title'])),
                'description' => trim(strip_tags($data['description'])),
                'sort' => $data['sort'] ?? ((int) Module::max('sort') + 1),
                'is_active' => $data['is_active'] ?? true,
            ]);
            $audit->record(
                $request,
                'module.created',
                'module',
                $module->id,
                $audit->diff([], $module->only(['slug', 'title', 'description', 'sort', 'is_active']), [
                    'slug', 'title', 'description', 'sort', 'is_active',
                ]),
            );

            return $module;
        });

        return response()->json($module, 201);
    }

    public function update(Request $request, Module $module, AdminAuditLogger $audit)
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string'],
            'slug' => ['sometimes', 'required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('modules', 'slug')->ignore($module->id)],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $before = $module->only(['slug', 'title', 'description', 'sort', 'is_active']);
        $after = [
            'title' => isset($data['title']) ? trim(strip_tags($data['title'])) : $module->title,
            'description' => isset($data['description']) ? trim(strip_tags($data['description'])) : $module->description,
            'slug' => $data['slug'] ?? $module->slug,
            'sort' => (int) ($data['sort'] ?? $module->sort),
            'is_active' => (bool) ($data['is_active'] ?? $module->is_active),
        ];

        $module = DB::transaction(function () use ($module, $before, $after, $request, $audit) {
            $module->update($after);
            $action = $before['is_active'] !== $after['is_active']
                ? ($after['is_active'] ? 'module.restored' : 'module.archived')
                : 'module.updated';
            $audit->record(
                $request,
                $action,
                'module',
                $module->id,
                $audit->diff($before, $after, ['slug', 'title', 'description', 'sort', 'is_active']),
            );

            return $module->fresh();
        });

        return $module;
    }
}
