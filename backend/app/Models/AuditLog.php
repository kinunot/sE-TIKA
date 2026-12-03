<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $action
 * @property Carbon|null $created_at
 */
class AuditLog extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];

    public function actor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function record(string $action, ?int $userId, Request $request): void
    {
        static::create([
            'user_id' => $userId,
            'action' => $action,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }

    public static function recordAdmin(
        string $action,
        int $actorId,
        string $entityType,
        ?int $entityId,
        array $changes,
        Request $request
    ): void {
        static::create([
            'user_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'changes' => $changes,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }
}
