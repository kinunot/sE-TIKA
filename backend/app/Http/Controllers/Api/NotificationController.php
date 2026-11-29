<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserNotificationResource;
use App\Models\UserNotification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $query = UserNotification::where('user_id', $request->user()->id);
        $unreadCount = (clone $query)->whereNull('read_at')->count();
        $notifications = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return [
            'data' => $notifications
                ->map(fn (UserNotification $notification) => (new UserNotificationResource($notification))->resolve($request))
                ->values(),
            'unread_count' => $unreadCount,
        ];
    }

    public function markRead(Request $request)
    {
        $data = $request->validate([
            'ids' => ['sometimes', 'array'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $query = UserNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at');
        if (array_key_exists('ids', $data)) {
            $query->whereIn('id', $data['ids']);
        }
        $query->update(['read_at' => now()]);

        return [
            'unread_count' => UserNotification::where('user_id', $request->user()->id)
                ->whereNull('read_at')
                ->count(),
        ];
    }

    public function destroy(Request $request, int $id)
    {
        $notification = UserNotification::where('user_id', $request->user()->id)
            ->findOrFail($id);
        $notification->delete();

        return response()->noContent();
    }
}
