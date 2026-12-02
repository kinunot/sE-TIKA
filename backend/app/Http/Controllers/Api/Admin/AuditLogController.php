<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'actor' => ['sometimes', 'integer', 'min:1'],
            'action' => ['sometimes', 'string', 'max:60'],
            'entity' => ['sometimes', 'string', 'max:80'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return AuditLog::query()
            ->when(isset($data['from']), fn ($query) => $query->whereDate('created_at', '>=', $data['from']))
            ->when(isset($data['to']), fn ($query) => $query->whereDate('created_at', '<=', $data['to']))
            ->when(isset($data['actor']), fn ($query) => $query->where('user_id', $data['actor']))
            ->when(isset($data['action']), fn ($query) => $query->where('action', 'like', '%'.$data['action'].'%'))
            ->when(isset($data['entity']), fn ($query) => $query->where('entity_type', $data['entity']))
            ->latest('created_at')
            ->latest('id')
            ->paginate($data['per_page'] ?? 25);
    }
}
