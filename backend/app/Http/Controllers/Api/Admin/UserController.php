<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeResult;
use App\Models\Reflection;
use App\Models\User;
use App\Models\UserAchievement;
use App\Services\AdminAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');

        return User::query()
            ->where('role', 'trainee')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%");
            }))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->withCount('attempts')
            ->latest('created_at')
            ->paginate((int) $request->query('per_page', 20));
    }

    public function store(Request $request, AdminAuditLogger $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'username' => ['nullable', 'string', 'max:255', 'unique:users,username'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($data, $request, $audit) {
            $user = new User([
                'name' => trim(strip_tags($data['name'])),
                'email' => strtolower(trim($data['email'])),
                'password' => Hash::make($data['password']),
            ]);
            $user->forceFill([
                'username' => isset($data['username']) ? trim($data['username']) : null,
                'role' => 'trainee',
                'is_active' => true,
                'email_verified_at' => now(),
            ])->save();
            $audit->record($request, 'user.created', 'user', $user->id, ['account_created' => true]);

            return $user;
        });

        return response()->json($user, 201);
    }

    public function show(User $user)
    {
        abort_unless($user->role === 'trainee', 404);

        return [
            'profile' => $user,
            'attempts' => $user->attempts()->with(['scenario.module', 'scenarioOption', 'reflection'])->latest()->limit(50)->get(),
            'reflections' => Reflection::where('user_id', $user->id)->with('attempt.scenario')->latest()->get(),
            'achievements' => UserAchievement::where('user_id', $user->id)->latest('earned_at')->get(),
            'knowledge_results' => KnowledgeResult::where('user_id', $user->id)->latest('completed_at')->get(),
        ];
    }

    public function update(Request $request, User $user, AdminAuditLogger $audit)
    {
        abort_unless($user->role === 'trainee', 404);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'username' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('users', 'username')->ignore($user->id)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['name'])) {
            $data['name'] = trim(strip_tags($data['name']));
        }
        if (isset($data['email'])) {
            $data['email'] = strtolower(trim($data['email']));
        }
        $beforeActive = (bool) $user->is_active;
        $profileFieldsChanged = array_values(array_intersect(['name', 'email', 'username'], array_keys($data)));
        DB::transaction(function () use ($user, $data, $beforeActive, $profileFieldsChanged, $request, $audit): void {
            $user->forceFill($data)->save();
            $changes = [];
            if ($beforeActive !== (bool) $user->is_active) {
                $changes['is_active'] = ['before' => $beforeActive, 'after' => (bool) $user->is_active];
            }
            if ($profileFieldsChanged !== []) {
                $changes['profile_fields_changed'] = $profileFieldsChanged;
            }

            $action = $beforeActive !== (bool) $user->is_active
                ? 'user.status_changed'
                : 'user.profile_updated';
            $audit->record($request, $action, 'user', $user->id, $changes);
        });

        return $user->fresh();
    }

    public function resetPassword(Request $request, User $user, AdminAuditLogger $audit)
    {
        abort_unless($user->role === 'trainee', 404);
        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        DB::transaction(function () use ($user, $request, $audit, $data): void {
            $user->update(['password' => Hash::make($data['password'])]);
            $audit->record($request, 'user.password_reset', 'user', $user->id, ['credential_reset' => true]);
        });

        return response()->json(['message' => 'Trainee password reset successfully.']);
    }
}
