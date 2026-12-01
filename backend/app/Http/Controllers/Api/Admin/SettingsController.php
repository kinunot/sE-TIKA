<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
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

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$request->user()->id],
        ]);
        $request->user()->update([
            'name' => trim(strip_tags($data['name'])),
            'email' => strtolower(trim($data['email'])),
        ]);

        return $this->show($request);
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        $request->user()->update(['password' => Hash::make($data['password'])]);

        return response()->json(['message' => 'Administrator password changed successfully.']);
    }
}
