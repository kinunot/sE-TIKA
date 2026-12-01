<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLog extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    public static function record(string $action, ?int $userId, Request $request): void
    {
        static::create([
            'user_id' => $userId,
            'action' => $action,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);
    }
}
