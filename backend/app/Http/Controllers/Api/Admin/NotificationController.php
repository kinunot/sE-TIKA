<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\User;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $seenAt = $request->user()->admin_notifications_seen_at;
        $unreadFeedback = Feedback::query()->where('status', 'new')
            ->when($seenAt, fn ($query) => $query->where('created_at', '>', $seenAt));
        $unreadRegistrations = User::query()->where('role', 'trainee')
            ->when($seenAt, fn ($query) => $query->where('created_at', '>', $seenAt));
        $unreadPasswordResets = AuditLog::query()->where('action', 'password_reset_requested')
            ->when($seenAt, fn ($query) => $query->where('created_at', '>', $seenAt));

        $items = Feedback::query()
            ->where('status', 'new')
            ->latest('created_at')
            ->limit(10)
            ->get(['id', 'category', 'created_at'])
            ->map(fn ($feedback) => [
                'id' => 'feedback-'.$feedback->id,
                'title' => 'New feedback',
                'description' => ucfirst($feedback->category).' category',
                'created_at' => $feedback->created_at?->toISOString(),
                'url' => '/admin/feedback/'.$feedback->id,
                'unread' => ! $seenAt || $feedback->created_at?->gt($seenAt),
            ])
            ->concat(User::query()
                ->where('role', 'trainee')
                ->latest('created_at')
                ->limit(10)
                ->get(['id', 'created_at'])
                ->map(fn ($user) => [
                    'id' => 'registration-'.$user->id,
                    'title' => 'New trainee registration',
                    'description' => 'A trainee account was registered.',
                    'created_at' => $user->created_at?->toISOString(),
                    'url' => '/admin/users/'.$user->id,
                    'unread' => ! $seenAt || $user->created_at?->gt($seenAt),
                ]))
            ->concat(AuditLog::query()
                ->where('action', 'password_reset_requested')
                ->latest('created_at')
                ->limit(10)
                ->get(['id', 'user_id', 'created_at'])
                ->map(fn ($event) => [
                    'id' => 'password-reset-'.$event->id,
                    'title' => 'Password reset requested',
                    'description' => 'A user requested a password reset.',
                    'created_at' => $event->created_at?->toISOString(),
                    'url' => $event->user_id ? '/admin/users/'.$event->user_id : '/admin/users',
                    'unread' => ! $seenAt || $event->created_at?->gt($seenAt),
                ]))
            ->sortByDesc('created_at')
            ->take(10)
            ->values();

        return [
            'unread_count' => $unreadFeedback->count()
                + $unreadRegistrations->count()
                + $unreadPasswordResets->count(),
            'items' => $items,
        ];
    }

    public function markAllRead(Request $request)
    {
        $seenAt = now();
        $request->user()->forceFill(['admin_notifications_seen_at' => $seenAt])->save();

        return response()->json([
            'seen_at' => $seenAt->toISOString(),
            'unread_count' => 0,
        ]);
    }
}
