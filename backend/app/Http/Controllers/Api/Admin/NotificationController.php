<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class NotificationController extends Controller
{
    public function index(Request $request): array
    {
        $admin = $request->user();
        $seenAt = $admin->admin_notifications_seen_at;
        $readThrough = $this->readThrough($admin);
        $items = $this->notificationEvents()
            ->map(fn (array $item) => [
                'id' => $item['id'],
                'title' => $item['title'],
                'description' => $item['description'],
                'created_at' => $this->serializeTimestamp($item['created_at']),
                'url' => $item['url'],
                'unread' => $this->isUnread(
                    $item['source'],
                    $item['source_id'],
                    $item['created_at'],
                    $seenAt,
                    $readThrough,
                ),
            ])
            ->all();

        return [
            'unread_count' => $this->unreadCount($seenAt, $readThrough),
            'items' => $items,
        ];
    }

    public function markAllRead(Request $request)
    {
        // Per-source IDs keep new events unread even if the cutoff is ahead due to clock skew.
        $watermarks = $this->currentWatermarks();
        $items = $this->notificationEvents();
        $seenAt = now()->utc()->startOfSecond();
        $latestItemAt = $items->first()['created_at'] ?? null;

        if ($latestItemAt instanceof Carbon && $latestItemAt->greaterThan($seenAt)) {
            $seenAt = $latestItemAt->copy()->utc();
            if ($seenAt->micro > 0) {
                $seenAt->addSecond()->startOfSecond();
            }
        }

        $request->user()->forceFill(['admin_notifications_seen_at' => $seenAt])->save();
        AuditLog::recordAdmin(
            'admin.notifications_marked_read',
            (int) $request->user()->id,
            'admin_notifications',
            null,
            ['read_through' => $watermarks],
            $request,
        );

        return response()->json([
            'seen_at' => $this->serializeTimestamp($seenAt),
            'unread_count' => $this->unreadCount($seenAt, $watermarks),
        ]);
    }

    private function notificationEvents(): Collection
    {
        $items = Feedback::query()
            ->where('status', 'new')
            ->latest('created_at')
            ->limit(10)
            ->get(['id', 'category', 'created_at'])
            ->map(fn (Feedback $feedback) => [
                'id' => 'feedback-'.$feedback->id,
                'title' => 'New feedback',
                'description' => ucfirst($feedback->category).' category',
                'created_at' => $feedback->created_at,
                'url' => '/admin/feedback/'.$feedback->id,
                'source' => 'feedback',
                'source_id' => (int) $feedback->id,
            ])
            ->concat(User::query()
                ->where('role', 'trainee')
                ->latest('created_at')
                ->limit(10)
                ->get(['id', 'created_at'])
                ->map(fn (User $user) => [
                    'id' => 'registration-'.$user->id,
                    'title' => 'New trainee registration',
                    'description' => 'A trainee account was registered.',
                    'created_at' => $user->created_at,
                    'url' => '/admin/users/'.$user->id,
                    'source' => 'registrations',
                    'source_id' => (int) $user->id,
                ]))
            ->concat(AuditLog::query()
                ->where('action', 'password_reset_requested')
                ->latest('created_at')
                ->limit(10)
                ->get(['id', 'user_id', 'created_at'])
                ->map(fn (AuditLog $event) => [
                    'id' => 'password-reset-'.$event->id,
                    'title' => 'Password reset requested',
                    'description' => 'A user requested a password reset.',
                    'created_at' => $event->created_at,
                    'url' => $event->user_id ? '/admin/users/'.$event->user_id : '/admin/users',
                    'source' => 'password_resets',
                    'source_id' => (int) $event->id,
                ]));

        return $items
            ->sortByDesc(fn (array $item) => $item['created_at']?->getTimestamp() ?? 0)
            ->take(10)
            ->values();
    }

    private function unreadCount(?Carbon $seenAt, array $readThrough): int
    {
        $feedback = $this->countUnread(
            Feedback::query()->where('status', 'new'),
            'feedback',
            $seenAt,
            $readThrough,
        );
        $registrations = $this->countUnread(
            User::query()->where('role', 'trainee'),
            'registrations',
            $seenAt,
            $readThrough,
        );
        $passwordResets = $this->countUnread(
            AuditLog::query()->where('action', 'password_reset_requested'),
            'password_resets',
            $seenAt,
            $readThrough,
        );

        return $feedback + $registrations + $passwordResets;
    }

    private function countUnread($query, string $source, ?Carbon $seenAt, array $readThrough): int
    {
        if ($seenAt === null) {
            return (int) $query->count();
        }

        return (int) $query->where(function ($query) use ($seenAt, $source, $readThrough) {
            $query->where('created_at', '>', $seenAt);
            if (array_key_exists($source, $readThrough)) {
                $query->orWhere('id', '>', (int) $readThrough[$source]);
            }
        })->count();
    }

    private function isUnread(
        string $source,
        int $sourceId,
        ?Carbon $createdAt,
        ?Carbon $seenAt,
        array $readThrough,
    ): bool {
        if ($seenAt === null) {
            return true;
        }

        return ($createdAt !== null && $createdAt->greaterThan($seenAt))
            || (array_key_exists($source, $readThrough) && $sourceId > (int) $readThrough[$source]);
    }

    private function readThrough(User $admin): array
    {
        $marker = AuditLog::query()
            ->where('user_id', $admin->id)
            ->where('action', 'admin.notifications_marked_read')
            ->latest('id')
            ->first(['changes']);
        $changes = $marker?->changes;
        $watermarks = is_array($changes) ? ($changes['read_through'] ?? null) : null;

        return is_array($watermarks) ? $watermarks : [];
    }

    private function currentWatermarks(): array
    {
        return [
            'feedback' => (int) (Feedback::query()->where('status', 'new')->max('id') ?? 0),
            'registrations' => (int) (User::query()->where('role', 'trainee')->max('id') ?? 0),
            'password_resets' => (int) (AuditLog::query()->where('action', 'password_reset_requested')->max('id') ?? 0),
        ];
    }

    private function serializeTimestamp(?Carbon $timestamp): ?string
    {
        return $timestamp?->copy()->utc()->toIso8601String();
    }
}
