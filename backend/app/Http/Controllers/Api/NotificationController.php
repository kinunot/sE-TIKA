<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $query = UserNotification::where('user_id', $request->user()->id);

        return [
            'unread' => (clone $query)->whereNull('read_at')->count(),
            'items' => $query->latest()->take(20)->get(['id', 'title', 'body', 'read_at', 'created_at']),
        ];
    }

    public function markRead(Request $request)
    {
        UserNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->noContent();
    }
}