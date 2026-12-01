<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\Attempt;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\KnowledgeResult;
use App\Models\Reflection;
use App\Models\UserAchievement;
use App\Models\UserNotification;
use App\Services\AccountDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $name = trim(strip_tags($request->validated('name')));

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'The name field is required.']);
        }

        $user = $request->user();
        $updates = ['name' => $name];
        if ($request->has('locale')) {
            $updates['locale'] = $request->validated('locale');
        }
        $user->forceFill($updates)->save();

        return new UserResource($user);
    }

    public function recordPrivacyConsent(Request $request): UserResource
    {
        $user = $request->user();
        $user->forceFill([
            'privacy_consented_at' => now(),
            'privacy_notice_version' => config('privacy.notice_version'),
        ])->save();

        return new UserResource($user);
    }

    public function export(Request $request)
    {
        $user = $request->user();
        $userId = (int) $user->getKey();

        $attempts = Attempt::with(['scenario.module', 'scenarioOption'])
            ->where('user_id', $userId)
            ->orderBy('created_at')
            ->get()
            ->map(fn ($attempt) => [
                'scenario' => [
                    'slug' => $attempt->scenario->slug,
                    'title' => $attempt->scenario->title,
                    'module' => $attempt->scenario->module->title,
                ],
                'option_chosen' => $attempt->scenarioOption->label,
                'outcome' => $attempt->scenarioOption->outcome_text,
                'is_best_practice' => $attempt->is_best_practice,
                'attempted_at' => $attempt->created_at?->toIso8601String(),
            ]);

        $reflections = Reflection::with('attempt.scenario')
            ->where('user_id', $userId)
            ->orderBy('created_at')
            ->get()
            ->map(fn ($reflection) => [
                'scenario' => $reflection->attempt->scenario->title,
                'body' => $reflection->body,
                'created_at' => $reflection->created_at?->toIso8601String(),
                'updated_at' => $reflection->updated_at?->toIso8601String(),
            ]);

        $achievements = UserAchievement::where('user_id', $userId)
            ->orderBy('earned_at')
            ->get(['key', 'earned_at']);

        $data = [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'created_at' => $user->created_at?->toIso8601String(),
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'privacy_consented_at' => $user->privacy_consented_at?->toIso8601String(),
                'privacy_notice_version' => $user->privacy_notice_version,
                'locale' => $user->locale,
            ],
            'scenario_attempts' => $attempts,
            'reflections' => $reflections,
            'knowledge_results' => KnowledgeResult::where('user_id', $userId)
                ->orderBy('created_at')
                ->get(['score', 'total', 'answers', 'completed_at', 'created_at']),
            'certificates' => $achievements
                ->filter(fn ($achievement) => str_starts_with($achievement->key, 'cert_'))
                ->values(),
            'milestones' => $achievements
                ->reject(fn ($achievement) => str_starts_with($achievement->key, 'cert_'))
                ->values(),
            'feedback' => Feedback::where('user_id', $userId)
                ->orderBy('created_at')
                ->get(['category', 'message', 'created_at']),
            'notifications' => UserNotification::where('user_id', $userId)
                ->orderBy('created_at')
                ->get(['title', 'body', 'read_at', 'created_at']),
            'security_activity' => AuditLog::where('user_id', $userId)
                ->whereIn('action', ['login', 'logout', 'register'])
                ->orderBy('created_at')
                ->get(['action', 'created_at']),
        ];

        $json = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        return response()->streamDownload(
            static function () use ($json): void {
                echo $json;
            },
            'etika-my-data-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }

    public function destroy(Request $request, AccountDeletionService $deletion)
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
        ]);
        $user = $request->user();

        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'The current password is incorrect.',
            ]);
        }

        $deletion->delete($user);

        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }
}
