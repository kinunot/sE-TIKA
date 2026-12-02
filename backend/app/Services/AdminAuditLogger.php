<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AdminAuditLogger
{
    public function record(
        Request $request,
        string $action,
        string $entityType,
        ?int $entityId,
        array $changes = []
    ): void {
        AuditLog::recordAdmin(
            $action,
            (int) $request->user()->id,
            $entityType,
            $entityId,
            $changes,
            $request,
        );
    }

    public function diff(array $before, array $after, array $fields): array
    {
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $before[$field] ?? null;
            $newValue = $after[$field] ?? null;
            if ($oldValue !== $newValue) {
                $changes[$field] = ['before' => $oldValue, 'after' => $newValue];
            }
        }

        return $changes;
    }
}
