<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class SettingsController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();

        return [
            'profile' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role],
            'system' => ['application' => config('app.name'), 'environment' => app()->environment(), 'php' => PHP_VERSION, 'laravel' => app()->version()],
            'single_administrator' => true,
        ];
    }

    public function updateProfile(Request $request, AdminAuditLogger $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$request->user()->id],
        ]);
        $user = $request->user();
        $fieldsChanged = [];
        if ($user->name !== trim(strip_tags($data['name']))) {
            $fieldsChanged[] = 'name';
        }
        if ($user->email !== strtolower(trim($data['email']))) {
            $fieldsChanged[] = 'email';
        }
        DB::transaction(function () use ($request, $data, $user, $fieldsChanged, $audit): void {
            $user->update([
                'name' => trim(strip_tags($data['name'])),
                'email' => strtolower(trim($data['email'])),
            ]);
            $audit->record(
                $request,
                'admin.profile_updated',
                'user',
                $user->id,
                ['profile_fields_changed' => $fieldsChanged],
            );
        });

        return $this->show($request);
    }

    public function updatePassword(Request $request, AdminAuditLogger $audit)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        $user = $request->user();
        DB::transaction(function () use ($request, $user, $data, $audit): void {
            $user->update(['password' => Hash::make($data['password'])]);
            $audit->record($request, 'admin.password_changed', 'user', $user->id, ['credential_changed' => true]);
        });

        return response()->json(['message' => 'Administrator password changed successfully.']);
    }
}
