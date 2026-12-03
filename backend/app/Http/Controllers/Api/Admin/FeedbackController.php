<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use App\Services\AdminAuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeedbackController extends Controller
{
    public function index(Request $request): LengthAwarePaginator
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:new,reviewed,resolved'],
            'category' => ['nullable', 'in:bug,content,idea,other'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));

        return Feedback::query()
            ->with('user:id,name,email')
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['category']), fn ($query) => $query->where('category', $filters['category']))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('message', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($user) => $user
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            }))
            ->latest()
            ->paginate((int) ($filters['per_page'] ?? 20));
    }

    public function show(Feedback $feedback): Feedback
    {
        return $feedback->load('user:id,name,email');
    }

    public function update(Request $request, Feedback $feedback, AdminAuditLogger $audit): Feedback
    {
        if ($request->exists('message')) {
            abort(422, 'Original feedback cannot be edited.');
        }

        $data = $request->validate([
            'status' => ['sometimes', 'required', 'in:new,reviewed,resolved'],
            'admin_note' => ['sometimes', 'required', 'string', 'max:5000'],
        ]);

        if (isset($data['admin_note'])) {
            $data['admin_note'] = trim($data['admin_note']);
            if ($data['admin_note'] === '') {
                abort(422, 'The internal note cannot be empty.');
            }
        }
        abort_if($data === [], 422, 'Provide a status or internal note to update.');

        $oldStatus = $feedback->status;
        $statusChanged = isset($data['status']) && $data['status'] !== $oldStatus;
        $noteChanged = isset($data['admin_note']) && $data['admin_note'] !== $feedback->admin_note;

        DB::transaction(function () use (
            $feedback,
            $data,
            $statusChanged,
            $noteChanged,
            $oldStatus,
            $request,
            $audit
        ): void {
            $feedback->forceFill($data)->save();

            if ($statusChanged) {
                $audit->record($request, 'feedback.status_changed', 'feedback', $feedback->id, [
                    'status' => ['before' => $oldStatus, 'after' => $feedback->status],
                ]);
            }

            if ($noteChanged) {
                $audit->record($request, 'feedback.internal_note_updated', 'feedback', $feedback->id, [
                    'internal_note_updated' => true,
                ]);
            }
        });

        return $feedback->fresh()->load('user:id,name,email');
    }
}
