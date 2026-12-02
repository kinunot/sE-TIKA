<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reflection;
use App\Services\AdminAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReflectionController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        return Reflection::query()
            ->with(['user:id,name,email', 'attempt.scenario.module'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('body', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            }))
            ->when($request->query('reviewed') === 'reviewed', fn ($query) => $query->where('reviewed', true))
            ->when($request->query('reviewed') === 'pending', fn ($query) => $query->where('reviewed', false))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->query('to')))
            ->latest()
            ->paginate((int) $request->query('per_page', 20));
    }

    public function update(Request $request, Reflection $reflection, AdminAuditLogger $audit)
    {
        $data = $request->validate([
            'reviewed' => ['required', 'boolean'],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $reflection, $data, $audit): void {
            $beforeReviewed = (bool) $reflection->reviewed;
            $beforeNotes = $reflection->review_notes;
            $reflection->update([
                'reviewed' => $data['reviewed'],
                'review_notes' => isset($data['review_notes']) ? trim(strip_tags($data['review_notes'])) : null,
                'reviewed_by' => $data['reviewed'] ? $request->user()->id : null,
                'reviewed_at' => $data['reviewed'] ? now() : null,
            ]);
            $audit->record(
                $request,
                'reflection.review_updated',
                'reflection',
                $reflection->id,
                [
                    'reviewed' => ['before' => $beforeReviewed, 'after' => (bool) $reflection->reviewed],
                    'review_notes_changed' => $beforeNotes !== $reflection->review_notes,
                ],
            );
        });

        return $reflection->fresh(['user', 'attempt.scenario']);
    }
}
