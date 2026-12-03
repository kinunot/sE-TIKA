<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeResult;
use App\Models\User;
use App\Models\UserAchievement;
use App\Services\AccountAccessRevoker;
use App\Services\AdminAuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request): LengthAwarePaginator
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

    public function store(Request $request, AdminAuditLogger $audit): JsonResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $passwordMode = $request->input('password_mode', $request->filled('password') ? 'custom' : 'temporary');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'username' => ['nullable', 'string', 'max:255', 'unique:users,username'],
            'password_mode' => ['sometimes', 'in:custom,temporary'],
            'password' => [
                Rule::requiredIf($passwordMode === 'custom'),
                'nullable',
                'string',
                Password::min(12)->letters()->numbers(),
                'confirmed',
            ],
        ]);
        $temporaryPassword = $passwordMode === 'temporary'
            ? 'A'.Str::random(16).'7'
            : null;

        $user = DB::transaction(function () use ($data, $request, $audit, $temporaryPassword) {
            $user = new User([
                'name' => trim(strip_tags($data['name'])),
                'email' => strtolower(trim($data['email'])),
                'password' => Hash::make($temporaryPassword ?? $data['password']),
            ]);
            $user->forceFill([
                'username' => isset($data['username']) ? trim($data['username']) : null,
                'role' => 'trainee',
                'is_active' => true,
                'email_verified_at' => now(),
                'must_change_password' => $temporaryPassword !== null,
            ])->save();
            $audit->record($request, 'user.created', 'user', $user->id, [
                'account_created' => true,
                'temporary_password' => $temporaryPassword !== null,
            ]);

            return $user;
        });

        return response()->json(array_merge($user->toArray(), [
            'temporary_password' => $temporaryPassword,
        ]), 201);
    }

    public function show(User $user): array
    {
        abort_unless($user->role === 'trainee', 404);

        return [
            'profile' => $user->only([
                'id', 'name', 'email', 'is_active', 'locale', 'created_at', 'must_change_password',
            ]),
            'attempts_count' => $user->attempts()->count(),
            'knowledge_checks_count' => KnowledgeResult::query()
                ->where('user_id', $user->id)
                ->count(),
            'achievements_earned_count' => UserAchievement::query()
                ->where('user_id', $user->id)
                ->count(),
        ];
    }

    public function update(
        Request $request,
        User $user,
        AdminAuditLogger $audit,
        AccountAccessRevoker $revoker
    ): User {
        if ($request->exists('role')) {
            abort(422, 'Administrator role changes are not allowed here.');
        }

        if ($request->exists('email')) {
            $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        }

        if ($user->id === $request->user()->id
            && $request->exists('is_active')
            && ! $request->boolean('is_active')) {
            abort(403, 'Administrators cannot deactivate their own account.');
        }

        if ($user->role === 'admin'
            && $request->exists('is_active')
            && ! $request->boolean('is_active')
            && User::query()->where('role', 'admin')->where('is_active', true)->count() <= 1) {
            abort(422, 'The last active administrator cannot be deactivated.');
        }

        abort_unless($user->role === 'trainee', 404);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['name'])) {
            $data['name'] = trim(strip_tags($data['name']));
        }
        if (isset($data['email'])) {
            $data['email'] = strtolower(trim($data['email']));
        }
        $beforeActive = (bool) $user->is_active;
        $profileFieldsChanged = array_values(array_intersect(['name', 'email'], array_keys($data)));
        DB::transaction(function () use (
            $user,
            $data,
            $beforeActive,
            $profileFieldsChanged,
            $request,
            $audit,
            $revoker
        ): void {
            $user->forceFill($data)->save();
            if ($beforeActive && ! $user->is_active) {
                $revoker->revoke($user, $request);
            }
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

    public function resetPassword(
        Request $request,
        User $user,
        AdminAuditLogger $audit,
        AccountAccessRevoker $revoker
    ): JsonResponse {
        abort_unless($user->role === 'trainee', 404);
        $temporaryPassword = 'A'.Str::random(16).'7';

        DB::transaction(function () use ($user, $request, $audit, $revoker, $temporaryPassword): void {
            $user->forceFill([
                'password' => Hash::make($temporaryPassword),
                'must_change_password' => true,
            ])->save();
            $revoker->revoke($user, $request);
            $audit->record($request, 'user.password_reset', 'user', $user->id, [
                'credential_reset' => true,
                'temporary_password' => true,
            ]);
        });

        return response()->json([
            'message' => 'Temporary password generated. Share it securely; it will not be shown again.',
            'temporary_password' => $temporaryPassword,
        ]);
    }
}
